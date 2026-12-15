<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import OrderInputModeTabs from '@/Components/OrderInputModeTabs.vue';
import { Head, useForm, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { ArrowLeft, Sparkles, ChevronDown, ChevronUp, HelpCircle, Lock } from 'lucide-vue-next';
import { resolveAdvertiserCogsInfo, modalRoleLabel } from '@/utils/performance';
import { INDONESIA_PROVINCES } from '@/utils/regions';
import { todayJakartaYmd } from '@/utils/date';
import { paymentMethodMeta } from '@/utils/badges';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';

const props = defineProps<{
    bundles: any[];
    couriers: any[];
    paymentMethods: any[];
    teams: any[];
    activeTeamId: string;
    permissions?: any;
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const lockAdvToSelf = computed(() => Boolean(effectivePermissions.value?.lock_advertiser_to_self));
const lockCsToSelf = computed(() => Boolean(effectivePermissions.value?.lock_cs_to_self));
const canInputOrder = computed(() => effectivePermissions.value?.can_input_order !== false);

const initialTeamId = props.activeTeamId && props.activeTeamId !== 'all' ? Number(props.activeTeamId) : (props.teams[0]?.id || '');

const form = useForm({
    team_id: initialTeamId,
    order_date: todayJakartaYmd(),
    customer_name: '',
    customer_phone: '',
    customer_address: '',
    customer_province: '',
    customer_city: '',
    customer_subdistrict: '',
    advertiser_user_id: (lockAdvToSelf.value ? currentUserId.value : '') as string | number,
    cs_user_id: (lockCsToSelf.value ? currentUserId.value : '') as string | number,
    closing_type: 'O',
    lead_source_code: 'IKLAN',
    product_bundle_id: props.bundles[0]?.id || '',
    courier_id: props.couriers[0]?.id || '',
    tracking_number: '',
    payment_method_id: props.paymentMethods.find(p => p.code === 'COD')?.id || props.paymentMethods[0]?.id || '',
    shipping_cost: 0,
    promo_other_cost: 0,
    shipping_status: 'dalam_proses',
});

// Selected objects for real-time calculation preview
const selectedBundle = computed(() => props.bundles.find(b => b.id === Number(form.product_bundle_id)));
const selectedPayment = computed(() => props.paymentMethods.find(p => p.id === Number(form.payment_method_id)));
const selectedTeam = computed(() => props.teams.find(t => t.id === Number(form.team_id)));

const availableAdvertisers = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const list = members.filter((m: any) => m.pivot?.is_advertiser || ['advertiser', 'leader'].includes(m.pivot?.team_role));
    if (lockAdvToSelf.value) {
        return list.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return list;
});

const availableCs = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const csList = members.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = csList.length > 0 ? csList : members;
    if (lockCsToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
});

// Default CS / Advertiser automatically based on user role portion
watch(
    () => [selectedTeam.value?.id, lockAdvToSelf.value, lockCsToSelf.value],
    () => {
        if (lockAdvToSelf.value && currentUserId.value) {
            form.advertiser_user_id = currentUserId.value;
        }
        if (lockCsToSelf.value && currentUserId.value) {
            form.cs_user_id = currentUserId.value;
        }
        if (!lockAdvToSelf.value && lockCsToSelf.value && !form.advertiser_user_id && availableAdvertisers.value.length > 0) {
            const handlingMode = effectivePermissions.value?.handling_mode;
            const preferred = handlingMode === 'dedicated_cs'
                ? availableAdvertisers.value.find((a: any) => a.pivot?.is_junior_dealer)
                : availableAdvertisers.value.find((a: any) => a.pivot?.team_role === 'leader');
            if (preferred) {
                form.advertiser_user_id = preferred.id;
            }
        }
    },
    { immediate: true }
);

const selectedAdvertiser = computed(() =>
    availableAdvertisers.value.find((a: any) => a.id === Number(form.advertiser_user_id))
);

watch(() => form.advertiser_user_id, (newAdvId) => {
    if (!newAdvId) return;
    const adv = availableAdvertisers.value.find((a: any) => a.id === Number(newAdvId));
    if (adv) {
        form.lead_source_code = `IKLAN-${(adv.cs_code || adv.name).toUpperCase()}`;
        if (adv.pivot?.handling_mode === 'self_cs' || adv.pivot?.is_cs) {
            form.cs_user_id = adv.id;
        }
    }
});

function formatHandlingLabel(mode?: string): string {
    if (mode === 'self_cs') return 'Balas Chat & Closing Sendiri';
    if (mode === 'dedicated_cs') return 'Pakai CS Khusus Sendiri';
    return 'Pakai CS Tim Bersama';
}

// Resolve tagihan (COGS) tier: Ketua Tim & Advertiser Modal Tim = Entry Dealer; hanya JD (Modal Sendiri) = Junior Dealer
const activeCogsInfo = computed(() =>
    resolveAdvertiserCogsInfo(selectedBundle.value, selectedTeam.value, form.advertiser_user_id)
);

const activeTierLabel = computed(() => activeCogsInfo.value.tierLabel);

const activeTierShort = computed(() => activeCogsInfo.value.tierShort);

function getBundleCogsForForm(b: any): number {
    return resolveAdvertiserCogsInfo(b, selectedTeam.value, form.advertiser_user_id).cogs;
}

// Real-time computations
const isReturnStatus = computed(() => form.shipping_status === 'return');
const grossRevenue = computed(() => selectedBundle.value ? Number(selectedBundle.value.selling_price) : 0);
const cogsTotal = computed(() => getBundleCogsForForm(selectedBundle.value));
const selectedPaymentCode = computed(() => String(selectedPayment.value?.code || '').toUpperCase());
const isTransferPayment = computed(() => selectedPaymentCode.value === 'TRANSFER');
const isCodPayment = computed(() => selectedPaymentCode.value === 'COD');
const codFee = computed(() => {
    if (isReturnStatus.value || !selectedPayment.value || isTransferPayment.value) {
        return 0;
    }
    if (isCodPayment.value) {
        const feePct = Number(selectedPayment.value.fee_percent || 0) > 0 ? Number(selectedPayment.value.fee_percent) : 0.03;
        const taxPct = Number(selectedPayment.value.tax_on_fee_percent || 0) > 0 ? Number(selectedPayment.value.tax_on_fee_percent) : 0.11;
        const base = grossRevenue.value * feePct;
        return Math.round((base + base * taxPct) * 100) / 100;
    }
    const feePct = Number(selectedPayment.value.fee_percent || 0);
    const taxPct = Number(selectedPayment.value.tax_on_fee_percent || 0);
    if (feePct <= 0) {
        return selectedPaymentCode.value === 'CC' ? Math.round(grossRevenue.value * 0.03 * 100) / 100 : 0;
    }
    const base = grossRevenue.value * feePct;
    return Math.round((base + base * taxPct) * 100) / 100;
});
const estimatedProfit = computed(() => {
    if (isReturnStatus.value) {
        return -2 * Number(form.shipping_cost || 0);
    }
    return grossRevenue.value - cogsTotal.value - Number(form.shipping_cost) - codFee.value - Number(form.promo_other_cost);
});

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}

const showOptionalFields = ref(false);

function submit() {
    form.post(route('orders.store'));
}
</script>

<template>
    <Head title="Input Paket & Orderan Baru" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Input Order Satuan
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Isi data pembeli &amp; pilih paket — Omset, Tagihan, dan Profit langsung dihitung otomatis.
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <OrderInputModeTabs />
                        <Link
                            :href="route('guide.tutorial')"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 transition"
                        >
                            <HelpCircle class="w-3.5 h-3.5" />
                            <span>Cara Pakai</span>
                        </Link>
                    </div>
                </div>
                <Link :href="route('orders.index')" class="self-start sm:self-auto text-xs font-semibold text-slate-600 hover:text-slate-900 flex items-center gap-1.5 bg-white border border-slate-200 px-3.5 py-2 rounded-xl shadow-xs transition">
                    <ArrowLeft class="w-3.5 h-3.5" />
                    <span>Daftar Order</span>
                </Link>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 items-start">
                <!-- Left 2 Cols: Compact 2-Step Form -->
                <div class="md:col-span-2 space-y-5 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                    <div>
                        <h3 class="text-xs font-extrabold text-slate-900 border-b border-slate-100 pb-2 uppercase tracking-wider">
                            1. Pembeli &amp; Tim Penangan
                        </h3>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 mt-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tim *</label>
                                <select v-model="form.team_id" class="w-full text-xs rounded-lg border-slate-300 py-2">
                                    <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }} — {{ t.code }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Order *</label>
                                <input type="date" v-model="form.order_date" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Customer *</label>
                                <input type="text" v-model="form.customer_name" placeholder="cth: Ibu Siti Rahma" class="w-full text-xs rounded-lg border-slate-300 py-2" required />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor WhatsApp *</label>
                                <input type="text" v-model="form.customer_phone" placeholder="cth: 08123456789" class="w-full text-xs rounded-lg border-slate-300 py-2" required />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Advertiser • Iklan
                                    <span v-if="lockAdvToSelf" class="inline-flex items-center gap-0.5 text-[10px] text-indigo-600 font-bold ml-1">
                                        <Lock class="w-3 h-3" /> Porsi Akun Anda
                                    </span>
                                </label>
                                <select
                                    v-model="form.advertiser_user_id"
                                    :disabled="lockAdvToSelf"
                                    class="w-full text-xs rounded-lg border-slate-300 py-2 disabled:bg-slate-100 disabled:text-slate-700"
                                >
                                    <option v-if="!lockAdvToSelf" value="">Tanpa Advertiser</option>
                                    <option v-for="adv in availableAdvertisers" :key="adv.id" :value="adv.id">
                                        {{ adv.name }} — {{ modalRoleLabel(adv.pivot?.team_role === 'leader', adv.pivot?.is_junior_dealer) }}
                                    </option>
                                </select>
                                <p class="text-[10px] text-slate-500 mt-1">
                                    Tarif otomatis: <strong class="text-indigo-700">{{ activeTierLabel }}</strong>
                                </p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    CS Closing *
                                    <span v-if="lockCsToSelf" class="inline-flex items-center gap-0.5 text-[10px] text-indigo-600 font-bold ml-1">
                                        <Lock class="w-3 h-3" /> Porsi Akun Anda
                                    </span>
                                </label>
                                <select
                                    v-model="form.cs_user_id"
                                    :disabled="lockCsToSelf"
                                    class="w-full text-xs rounded-lg border-slate-300 py-2 disabled:bg-slate-100 disabled:text-slate-700"
                                    required
                                >
                                    <option v-if="!lockCsToSelf" value="" disabled>Pilih CS...</option>
                                    <option v-for="cs in availableCs" :key="cs.id" :value="cs.id">
                                        {{ cs.name }} {{ cs.pivot?.is_advertiser ? '• Adv + CS Mandiri' : '' }}
                                    </option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-xs font-extrabold text-slate-900 border-b border-slate-100 pb-2 uppercase tracking-wider">
                            2. Paket, Ekspedisi &amp; Pembayaran
                        </h3>

                        <div class="space-y-3.5 mt-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Paket Produk *</label>
                                <select v-model="form.product_bundle_id" class="w-full text-xs rounded-lg border-slate-300 py-2">
                                    <option v-for="b in bundles" :key="b.id" :value="b.id">
                                        {{ b.name }} — Omset {{ formatCurrency(b.selling_price) }} (Tagihan {{ formatCurrency(getBundleCogsForForm(b)) }} • {{ b.total_box }} Box)
                                    </option>
                                </select>
                                <div v-if="selectedBundle" class="mt-1.5 flex items-center gap-1.5">
                                    <ProductBrandBadges :label="selectedBundle.name" :code="selectedBundle.code" size="xs" />
                                    <span class="text-[11px] text-slate-500 truncate">{{ selectedBundle.code }}</span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Ekspedisi *</label>
                                    <select v-model="form.courier_id" class="w-full text-xs rounded-lg border-slate-300 py-2">
                                        <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.name }} ({{ c.code }})</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pembayaran *</label>
                                    <select
                                        v-model="form.payment_method_id"
                                        class="w-full text-xs rounded-lg border-0 py-2 font-bold ring-1 ring-inset transition cursor-pointer"
                                        :class="paymentMethodMeta(selectedPayment?.code).selectClass"
                                    >
                                        <option v-for="p in paymentMethods" :key="p.id" :value="p.id">{{ p.name }}</option>
                                    </select>
                                    <p
                                        class="text-[10px] mt-1.5 px-2 py-0.5 rounded-md border font-semibold inline-block"
                                        :class="paymentMethodMeta(selectedPayment?.code).hintClass"
                                    >
                                        <template v-if="isCodPayment">
                                            COD 3,33%: <strong>{{ formatCurrency(codFee) }}</strong>
                                        </template>
                                        <template v-else-if="isTransferPayment">
                                            Transfer (TF): <strong>Rp 0</strong> biaya COD
                                        </template>
                                        <template v-else>
                                            {{ selectedPayment?.name || selectedPayment?.code }}
                                        </template>
                                    </p>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Ongkir • Rp *</label>
                                    <input type="number" v-model="form.shipping_cost" min="0" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Collapsible Optional Details -->
                    <div class="pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showOptionalFields = !showOptionalFields"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-700 hover:text-indigo-900 cursor-pointer"
                        >
                            <ChevronUp v-if="showOptionalFields" class="w-3.5 h-3.5" />
                            <ChevronDown v-else class="w-3.5 h-3.5" />
                            <span>
                                {{ showOptionalFields ? 'Sembunyikan Detail Tambahan' : 'Detail Tambahan: Alamat Lengkap, No. Resi, Tipe Closing & Promo' }}
                            </span>
                        </button>

                        <div v-if="showOptionalFields" class="mt-3 space-y-3 bg-slate-50/70 p-3.5 rounded-xl border border-slate-200/80">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Provinsi Customer</label>
                                    <input type="text" list="create-province-options" v-model="form.customer_province" placeholder="Cth: Jawa Barat" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                    <datalist id="create-province-options">
                                        <option v-for="prov in INDONESIA_PROVINCES" :key="prov" :value="prov" />
                                    </datalist>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kota / Kabupaten</label>
                                    <input type="text" v-model="form.customer_city" placeholder="Cth: Kota Bandung" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kecamatan</label>
                                    <input type="text" v-model="form.customer_subdistrict" placeholder="Cth: Coblong" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat Lengkap Pengiriman</label>
                                <textarea v-model="form.customer_address" rows="2" placeholder="Nama Jalan, No. Rumah, RT/RW, Kode Pos" class="w-full text-xs rounded-lg border-slate-300 py-2"></textarea>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tipe Closing *</label>
                                    <select v-model="form.closing_type" class="w-full text-xs rounded-lg border-slate-300 py-2">
                                        <option value="O">Order Baru — O</option>
                                        <option value="F">Follow Up — F</option>
                                        <option value="R">Repeat Order — R</option>
                                        <option value="F_DB">FU Database — F-DB</option>
                                        <option value="R_DB">Repeat Database — R-DB</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Sumber Lead</label>
                                    <input type="text" v-model="form.lead_source_code" placeholder="IKLAN META" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Resi</label>
                                    <input type="text" v-model="form.tracking_number" placeholder="Opsional" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Biaya Promo &amp; Lainnya</label>
                                    <input type="number" v-model="form.promo_other_cost" min="0" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Col: Sticky Financial Real-Time Summary -->
                <div class="space-y-4 md:sticky md:top-6">
                    <div class="bg-slate-900 text-white p-6 rounded-2xl shadow-lg border border-slate-800 space-y-4">
                        <div class="text-xs uppercase font-extrabold tracking-wider text-indigo-400">
                            Preview Kalkulasi Keuangan
                        </div>

                        <div class="space-y-2 border-b border-white/10 pb-4 text-xs">
                            <div class="flex justify-between">
                                <span class="text-slate-400">Paket:</span>
                                <span class="font-semibold">{{ selectedBundle?.name || '-' }}</span>
                            </div>
                            <div v-if="selectedBundle" class="flex justify-between">
                                <span class="text-slate-400">Point Value (PV):</span>
                                <span class="font-bold font-mono" :class="isReturnStatus ? 'text-slate-400 line-through' : 'text-violet-300'">
                                    {{ Number(selectedBundle.pv || 0).toLocaleString('id-ID') }} PV
                                </span>
                            </div>
                            <template v-if="isReturnStatus">
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Omset Diakui:</span>
                                    <span class="font-semibold text-slate-300">Rp 0 (Paket Return)</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Tagihan HPP, COD, &amp; Lainnya:</span>
                                    <span class="font-semibold text-emerald-300">Rp 0 • Bebas Biaya</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-rose-300 font-semibold">Biaya Return (2× Ongkir):</span>
                                    <span class="text-rose-300 font-bold">- {{ formatCurrency(Number(form.shipping_cost || 0) * 2) }}</span>
                                </div>
                            </template>
                            <template v-else>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Omset • Harga Jual:</span>
                                    <span class="font-bold text-white">{{ formatCurrency(grossRevenue) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Tagihan • {{ activeTierShort }}:</span>
                                    <span class="text-slate-300">- {{ formatCurrency(cogsTotal) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Ongkir:</span>
                                    <span class="text-slate-300">- {{ formatCurrency(Number(form.shipping_cost)) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">
                                        {{ isCodPayment ? 'Tagihan COD 3,33% Produk:' : isTransferPayment ? 'Tagihan COD Transfer 0%:' : 'Biaya Pembayaran:' }}
                                    </span>
                                    <span :class="isTransferPayment ? 'text-emerald-300 font-semibold' : 'text-slate-300'">
                                        {{ isTransferPayment ? 'Rp 0 • Gratis' : `- ${formatCurrency(codFee)}` }}
                                    </span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Biaya Promo &amp; Lainnya:</span>
                                    <span class="text-slate-300">- {{ formatCurrency(Number(form.promo_other_cost)) }}</span>
                                </div>
                            </template>
                        </div>

                        <div>
                            <div class="text-xs text-slate-400">Estimasi Gross Profit Paket</div>
                            <div class="text-2xl font-black mt-1" :class="estimatedProfit >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                                {{ formatCurrency(estimatedProfit) }}
                            </div>
                        </div>

                        <div v-if="selectedBundle?.bonus_product" class="bg-indigo-900/50 p-3 rounded-lg border border-indigo-700/50 text-xs text-indigo-200 flex items-center gap-2">
                            <Sparkles class="w-4 h-4 text-amber-300 shrink-0" />
                            <span><strong>Bonus Otomatis:</strong> Pembelian paket ini berhak mendapatkan {{ selectedBundle.bonus_product.name }}!</span>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing || !canInputOrder"
                            class="w-full bg-indigo-500 hover:bg-indigo-600 disabled:opacity-50 text-white font-bold py-3 rounded-xl shadow-lg transition text-sm text-center"
                        >
                            {{ form.processing ? 'Menyimpan Order...' : (!canInputOrder ? 'Akun Belum Terhubung Tim' : 'Simpan Transaksi Order') }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </AuthenticatedLayout>
</template>

