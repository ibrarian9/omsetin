<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import OrderInputModeTabs from '@/Components/OrderInputModeTabs.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { Plus, Copy, Trash2, AlertTriangle, Check, Save, ArrowLeft, Loader2, X, SlidersHorizontal, HelpCircle, Lock } from 'lucide-vue-next';
import { resolveAdvertiserCogsInfo } from '@/utils/performance';
import { INDONESIA_PROVINCES } from '@/utils/regions';
import { todayJakartaYmd } from '@/utils/date';
import { paymentMethodMeta } from '@/utils/badges';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';

const props = defineProps<{
    bundles: any[];
    couriers: any[];
    paymentMethods: any[];
    teams: any[];
    csUsers: any[];
    activeTeamId: string | number;
    permissions?: any;
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const lockAdvToSelf = computed(() => Boolean(effectivePermissions.value?.lock_advertiser_to_self));
const lockCsToSelf = computed(() => Boolean(effectivePermissions.value?.lock_cs_to_self));
const canInputOrder = computed(() => effectivePermissions.value?.can_input_order !== false);

interface OrderBatchRow {
    team_id: number;
    order_date: string;
    customer_name: string;
    customer_phone: string;
    customer_address: string;
    customer_province: string;
    customer_city: string;
    customer_subdistrict: string;
    advertiser_user_id: number | string;
    cs_user_id: number | string;
    closing_type: string;
    lead_source_code: string;
    product_bundle_id: number;
    courier_id: number;
    tracking_number: string;
    payment_method_id: number;
    shipping_cost: number;
    promo_other_cost: number;
    shipping_status: string;
}

const defaultTeamId = props.activeTeamId !== 'all' && props.activeTeamId
    ? Number(props.activeTeamId)
    : (props.teams[0]?.id || 1);

const activeTeamMembers = computed(() => {
    const team = props.teams.find(t => t.id === Number(preset.value.team_id)) || props.teams[0];
    return team?.active_members || [];
});

const advertiserUsers = computed(() => {
    const list = activeTeamMembers.value.filter((m: any) => m.pivot?.is_advertiser || ['advertiser', 'leader'].includes(m.pivot?.team_role));
    if (lockAdvToSelf.value) {
        return list.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return list;
});

const availableCsUsers = computed(() => {
    const filtered = activeTeamMembers.value.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = filtered.length > 0 ? filtered : props.csUsers;
    if (lockCsToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
});

const defaultPaymentId = props.paymentMethods.find(p => p.code === 'COD')?.id || props.paymentMethods[0]?.id || 1;
const defaultCourierId = props.couriers[0]?.id || 1;
const defaultBundleId = props.bundles[0]?.id || 1;
const defaultAdvId = lockAdvToSelf.value ? currentUserId.value : '';
const defaultCsId = lockCsToSelf.value ? currentUserId.value : (props.csUsers[0]?.id || '');

// Global Preset Form
const preset = ref({
    team_id: defaultTeamId,
    order_date: todayJakartaYmd(),
    advertiser_user_id: defaultAdvId as number | string,
    cs_user_id: defaultCsId,
    closing_type: 'O',
    lead_source_code: 'META-ADS',
    product_bundle_id: defaultBundleId,
    courier_id: defaultCourierId,
    payment_method_id: defaultPaymentId,
    shipping_cost: 0,
    shipping_status: 'dalam_proses',
});

function createEmptyRow(): OrderBatchRow {
    return {
        team_id: preset.value.team_id,
        order_date: preset.value.order_date,
        customer_name: '',
        customer_phone: '',
        customer_address: '',
        customer_province: '',
        customer_city: '',
        customer_subdistrict: '',
        advertiser_user_id: preset.value.advertiser_user_id,
        cs_user_id: preset.value.cs_user_id,
        closing_type: preset.value.closing_type,
        lead_source_code: preset.value.lead_source_code,
        product_bundle_id: preset.value.product_bundle_id,
        courier_id: preset.value.courier_id,
        tracking_number: '',
        payment_method_id: preset.value.payment_method_id,
        shipping_cost: preset.value.shipping_cost,
        promo_other_cost: 0,
        shipping_status: preset.value.shipping_status,
    };
}

// Initial 5 rows
const rows = ref<OrderBatchRow[]>([
    createEmptyRow(),
    createEmptyRow(),
    createEmptyRow(),
    createEmptyRow(),
    createEmptyRow(),
]);

const submitting = ref(false);
const errorMessage = ref('');
const showDefaultBar = ref(false);
const showPerRowAssign = ref(false);

// When per-row Tim & CS columns are hidden, keep all rows automatically synced with the top default bar
watch(
    () => [
        preset.value.team_id,
        preset.value.order_date,
        preset.value.advertiser_user_id,
        preset.value.cs_user_id,
        preset.value.closing_type,
    ],
    () => {
        if (showPerRowAssign.value) return;
        for (const r of rows.value) {
            r.team_id = preset.value.team_id;
            r.order_date = preset.value.order_date;
            r.advertiser_user_id = preset.value.advertiser_user_id;
            r.cs_user_id = preset.value.cs_user_id;
            r.closing_type = preset.value.closing_type;
        }
    }
);

function addRows(count: number) {
    for (let i = 0; i < count; i++) {
        rows.value.push(createEmptyRow());
    }
}

function duplicateRow(index: number) {
    const original = rows.value[index];
    rows.value.splice(index + 1, 0, {
        ...original,
        customer_name: '',
        customer_phone: '',
        tracking_number: '',
    });
}

function removeRow(index: number) {
    rows.value.splice(index, 1);
}

function onPresetAdvertiserChange() {
    const adv = advertiserUsers.value.find((a: any) => a.id === Number(preset.value.advertiser_user_id));
    if (adv && (adv.pivot?.handling_mode === 'self_cs' || adv.pivot?.is_cs)) {
        preset.value.cs_user_id = adv.id;
    }
}

function onRowAdvertiserChange(row: OrderBatchRow) {
    const adv = advertiserUsers.value.find((a: any) => a.id === Number(row.advertiser_user_id));
    if (adv) {
        row.lead_source_code = `IKLAN-${(adv.cs_code || adv.name).toUpperCase()}`;
        if (adv.pivot?.handling_mode === 'self_cs' || adv.pivot?.is_cs) {
            row.cs_user_id = adv.id;
        }
    }
}

function applyPresetToAll() {
    for (const r of rows.value) {
        r.team_id = preset.value.team_id;
        r.order_date = preset.value.order_date;
        r.advertiser_user_id = preset.value.advertiser_user_id;
        r.cs_user_id = preset.value.cs_user_id;
        r.closing_type = preset.value.closing_type;
        r.courier_id = preset.value.courier_id;
        r.payment_method_id = preset.value.payment_method_id;
        r.shipping_status = preset.value.shipping_status;
    }
}

function getBundle(bundleId: number) {
    return props.bundles.find(b => b.id === Number(bundleId));
}

function getRowCogsInfo(row: OrderBatchRow) {
    const bundle = getBundle(row.product_bundle_id);
    const team = props.teams.find(t => t.id === Number(row.team_id));
    return resolveAdvertiserCogsInfo(bundle, team, row.advertiser_user_id);
}

function getPayment(paymentId: number) {
    return props.paymentMethods.find(p => p.id === Number(paymentId));
}

function calculateRowCodFee(row: OrderBatchRow): number {
    if (row.shipping_status === 'return') return 0;
    const bundle = getBundle(row.product_bundle_id);
    if (!bundle) return 0;
    const rev = Number(bundle.selling_price || 0);
    const payment = getPayment(row.payment_method_id);
    const code = String(payment?.code || '').toUpperCase();

    if (code === 'TRANSFER') {
        return 0;
    }
    if (code === 'COD') {
        const feePct = Number(payment?.fee_percent || 0) > 0 ? Number(payment.fee_percent) : 0.03;
        const taxPct = Number(payment?.tax_on_fee_percent || 0) > 0 ? Number(payment.tax_on_fee_percent) : 0.11;
        const base = rev * feePct;
        return Math.round((base + base * taxPct) * 100) / 100;
    }
    const feePct = Number(payment?.fee_percent || 0);
    const taxPct = Number(payment?.tax_on_fee_percent || 0);
    if (feePct > 0) {
        const base = rev * feePct;
        return Math.round((base + base * taxPct) * 100) / 100;
    }
    if (code === 'CC') {
        return Math.round(rev * 0.03 * 100) / 100;
    }
    return 0;
}

function calculateRowProfit(row: OrderBatchRow) {
    const bundle = getBundle(row.product_bundle_id);
    if (!bundle) return 0;
    const rev = Number(bundle.selling_price || 0);
    const cogs = getRowCogsInfo(row).cogs;
    const fee = calculateRowCodFee(row);

    if (row.shipping_status === 'return') {
        return -2 * Number(row.shipping_cost || 0);
    }

    return rev - cogs - Number(row.shipping_cost || 0) - fee - Number(bundle.default_promo_cost || 0);
}

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}

const summary = computed(() => {
    let totalRevenue = 0;
    let totalCogs = 0;
    let totalShipping = 0;
    let totalCodFee = 0;
    let totalProfit = 0;
    let validCount = 0;

    for (const r of rows.value) {
        if (r.customer_name.trim() || r.customer_phone.trim()) {
            validCount++;
            const bundle = getBundle(r.product_bundle_id);
            if (bundle) {
                if (r.shipping_status !== 'return') {
                    totalRevenue += Number(bundle.selling_price || 0);
                    totalCogs += getRowCogsInfo(r).cogs;
                    totalShipping += Number(r.shipping_cost || 0);
                }
                totalCodFee += calculateRowCodFee(r);
                totalProfit += calculateRowProfit(r);
            }
        }
    }

    return {
        validCount,
        totalRevenue,
        totalCogs,
        totalShipping,
        totalCodFee,
        totalProfit,
    };
});

function submitBatch() {
    errorMessage.value = '';
    
    // Filter only rows that have at least name or phone entered
    const validRows = rows.value.filter(r => r.customer_name.trim() && r.customer_phone.trim());

    if (validRows.length === 0) {
        errorMessage.value = 'Silakan isi minimal 1 baris order dengan Nama Pelanggan dan No HP yang lengkap.';
        return;
    }

    // Verify all valid rows have required fields
    for (let i = 0; i < validRows.length; i++) {
        const r = validRows[i];
        if (!r.team_id || !r.order_date || !r.cs_user_id || !r.product_bundle_id || !r.courier_id || !r.payment_method_id) {
            errorMessage.value = `Baris ke-${i + 1} (${r.customer_name}) belum lengkap: pastikan Tim, Tanggal, CS, Paket, Kurir, dan Pembayaran terisi.`;
            return;
        }
    }

    submitting.value = true;

    router.post(route('orders.batch-store'), {
        orders: validRows,
    }, {
        onError: (err) => {
            submitting.value = false;
            errorMessage.value = 'Gagal menyimpan batch order: ' + Object.values(err).join(', ');
        },
        onFinish: () => {
            submitting.value = false;
        },
    });
}
</script>

<template>
    <Head title="Input Batch Orderan & Paket" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Input Banyak Order
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Isi beberapa order sekaligus langsung di tabel; baris kosong tanpa Nama &amp; No HP otomatis dilewati.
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

                <div class="flex items-center gap-2">
                    <Link
                        :href="route('orders.index')"
                        class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 bg-white border border-slate-200 rounded-xl transition shadow-xs flex items-center gap-1.5"
                    >
                        <ArrowLeft class="w-3.5 h-3.5" />
                        <span>Daftar Order</span>
                    </Link>
                    <button
                        @click="submitBatch"
                        :disabled="submitting || summary.validCount === 0 || !canInputOrder"
                        class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                        <Save v-else class="w-4 h-4" />
                        <span>Simpan &bull; {{ summary.validCount }} Order</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-4">
            <!-- Alert Error -->
            <div v-if="errorMessage" class="p-4 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-700 font-medium flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <AlertTriangle class="w-4 h-4 shrink-0 text-rose-600" />
                    <span>{{ errorMessage }}</span>
                </div>
                <button @click="errorMessage = ''" class="p-1 rounded-lg hover:bg-rose-100 text-rose-500 transition">
                    <X class="w-4 h-4" />
                </button>
            </div>

            <!-- Compact Collapsible Preset Toolbar -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-bold text-slate-800">Default Baris Baru:</span>
                        <span class="text-slate-500">
                            {{ teams.find(t => t.id === Number(preset.team_id))?.name || 'Tim' }} &bull;
                            {{ preset.order_date }} &bull;
                            {{ couriers.find(c => c.id === Number(preset.courier_id))?.name || 'Kurir' }} &bull;
                            {{ paymentMethods.find(p => p.id === Number(preset.payment_method_id))?.name || 'Bayar' }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            @click="showDefaultBar = !showDefaultBar"
                            type="button"
                            class="text-[11px] font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 px-2.5 py-1 rounded-lg transition flex items-center gap-1 cursor-pointer"
                        >
                            <SlidersHorizontal class="w-3 h-3" />
                            <span>{{ showDefaultBar ? 'Tutup Default' : 'Atur Default' }}</span>
                        </button>
                        <button
                            @click="applyPresetToAll"
                            type="button"
                            class="text-[11px] font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 px-2.5 py-1 rounded-lg transition flex items-center gap-1 cursor-pointer"
                        >
                            <Check class="w-3 h-3" aria-hidden="true" />
                            <span>Terapkan ke Semua</span>
                        </button>
                    </div>
                </div>

                <div v-if="showDefaultBar" class="p-4 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-4 md:grid-cols-8 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tim</label>
                        <select v-model="preset.team_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                            <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tanggal</label>
                        <input type="date" v-model="preset.order_date" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2" />
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Advertiser • Iklan</label>
                        <select v-model="preset.advertiser_user_id" @change="onPresetAdvertiserChange" :disabled="lockAdvToSelf" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 disabled:bg-slate-100">
                            <option v-if="!lockAdvToSelf" value="">Umum</option>
                            <option v-for="adv in advertiserUsers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">CS Closing</label>
                        <select v-model="preset.cs_user_id" :disabled="lockCsToSelf" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 disabled:bg-slate-100">
                            <option v-for="cs in availableCsUsers" :key="cs.id" :value="cs.id">{{ cs.name }} • {{ cs.cs_code || 'CS' }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tipe Closing</label>
                        <select v-model="preset.closing_type" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                            <option value="O">O: Order Baru</option>
                            <option value="F">F: Follow Up</option>
                            <option value="R">R: Repeat</option>
                            <option value="F_DB">F-DB: FU Database</option>
                            <option value="R_DB">R-DB: Repeat Database</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Kurir Default</label>
                        <select v-model="preset.courier_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                            <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Pembayaran</label>
                        <select v-model="preset.payment_method_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                            <option v-for="p in paymentMethods" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Status Pengiriman</label>
                        <select v-model="preset.shipping_status" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                            <option value="dalam_proses">Dalam Proses</option>
                            <option value="terkirim">Terkirim</option>
                            <option value="proses_cair">Proses Cair</option>
                            <option value="return">Return</option>
                            <option value="bermasalah">Bermasalah</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Spreadsheet Grid -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="p-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/50">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="text-xs font-bold text-slate-800">Tabel Baris Order ({{ rows.length }} Baris)</span>
                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-600 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                v-model="showPerRowAssign"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span>Beda Tim &amp; CS per baris</span>
                        </label>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            @click="addRows(1)"
                            type="button"
                            class="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg shadow-xs transition flex items-center gap-1 cursor-pointer"
                        >
                            <Plus class="w-3 h-3 text-slate-500" />
                            <span>1 Baris</span>
                        </button>
                        <button
                            @click="addRows(5)"
                            type="button"
                            class="px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 rounded-lg transition flex items-center gap-1 cursor-pointer"
                        >
                            <Plus class="w-3 h-3 text-indigo-600" />
                            <span>5 Baris</span>
                        </button>
                        <button
                            @click="addRows(10)"
                            type="button"
                            class="px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 rounded-lg transition flex items-center gap-1 cursor-pointer"
                        >
                            <Plus class="w-3 h-3 text-indigo-600" />
                            <span>10 Baris</span>
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-600 border-collapse">
                        <thead class="bg-slate-100 text-[11px] font-semibold uppercase text-slate-600 border-b border-slate-200">
                            <tr>
                                <th class="p-2.5 text-center w-8">#</th>
                                <th v-if="showPerRowAssign" class="p-2.5 min-w-[140px]">Tim &amp; Tanggal</th>
                                <th v-if="showPerRowAssign" class="p-2.5 min-w-[155px]">Advertiser &amp; CS</th>
                                <th class="p-2.5 min-w-[230px]">Pelanggan</th>
                                <th class="p-2.5 min-w-[190px]">Paket</th>
                                <th class="p-2.5 min-w-[165px]">Kurir &amp; Resi</th>
                                <th class="p-2.5 min-w-[155px]">Bayar &amp; Ongkir</th>
                                <th class="p-2.5 min-w-[125px]">Status</th>
                                <th class="p-2.5 min-w-[115px] text-right">Est. Profit</th>
                                <th class="p-2.5 text-center w-16">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="(row, idx) in rows"
                                :key="idx"
                                class="hover:bg-slate-50/80 transition"
                                :class="{'bg-emerald-50/30': row.customer_name.trim() && row.customer_phone.trim()}"
                            >
                                <td class="p-2 text-center text-slate-400 font-mono">{{ idx + 1 }}</td>

                                <!-- Tim & Tanggal (opsional per baris) -->
                                <td v-if="showPerRowAssign" class="p-2 space-y-1">
                                    <select v-model="row.team_id" class="w-full text-xs rounded-md border-slate-300 py-1 px-1.5">
                                        <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                                    </select>
                                    <input type="date" v-model="row.order_date" class="w-full text-xs rounded-md border-slate-300 py-1 px-1.5" />
                                </td>

                                <!-- Advertiser, CS & Tipe (opsional per baris) -->
                                <td v-if="showPerRowAssign" class="p-2 space-y-1">
                                    <select v-model="row.advertiser_user_id" @change="onRowAdvertiserChange(row)" :disabled="lockAdvToSelf" class="w-full text-xs rounded-md border-indigo-200 bg-indigo-50/40 py-1 px-1.5 font-medium text-indigo-900 disabled:bg-slate-100 disabled:text-slate-700">
                                        <option v-if="!lockAdvToSelf" value="">Tanpa Advertiser</option>
                                        <option v-for="adv in advertiserUsers" :key="adv.id" :value="adv.id">
                                            {{ adv.name }} ({{ adv.pivot?.team_role === 'leader' ? 'Ketua Tim' : (adv.pivot?.is_junior_dealer ? 'JD' : 'Adv') }})
                                        </option>
                                    </select>
                                    <select v-model="row.cs_user_id" :disabled="lockCsToSelf" class="w-full text-xs rounded-md border-slate-300 py-1 px-1.5 disabled:bg-slate-100 disabled:text-slate-700">
                                        <option v-for="cs in availableCsUsers" :key="cs.id" :value="cs.id">{{ cs.name }}</option>
                                    </select>
                                    <select v-model="row.closing_type" class="w-full text-xs rounded-md border-slate-300 py-1 px-1.5">
                                        <option value="O">Order Baru (O)</option>
                                        <option value="F">Follow Up (F)</option>
                                        <option value="R">Repeat (R)</option>
                                        <option value="F_DB">FU Database</option>
                                        <option value="R_DB">Repeat Database</option>
                                    </select>
                                </td>

                                <!-- Pelanggan -->
                                <td class="p-2 space-y-1.5">
                                    <input
                                        type="text"
                                        v-model="row.customer_name"
                                        placeholder="Nama pelanggan *"
                                        class="w-full text-xs rounded-md border-slate-300 py-1.5 px-2 font-medium"
                                    />
                                    <input
                                        type="text"
                                        v-model="row.customer_phone"
                                        placeholder="No WhatsApp (08xxx) *"
                                        class="w-full text-xs rounded-md border-slate-300 py-1 px-2 font-mono"
                                    />
                                    <input
                                        type="text"
                                        v-model="row.customer_address"
                                        placeholder="Alamat lengkap (opsional)"
                                        class="w-full text-[11px] rounded-md border-slate-300 py-1 px-2 text-slate-600"
                                    />
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <input
                                            type="text"
                                            list="batch-province-options"
                                            v-model="row.customer_province"
                                            placeholder="Provinsi"
                                            class="w-full text-[11px] rounded-md border-slate-300 py-1 px-1.5 text-slate-600"
                                        />
                                        <input
                                            type="text"
                                            v-model="row.customer_city"
                                            placeholder="Kota atau Kab"
                                            class="w-full text-[11px] rounded-md border-slate-300 py-1 px-1.5 text-slate-600"
                                        />
                                    </div>
                                </td>

                                <!-- Paket Bundling -->
                                <td class="p-2 space-y-1">
                                    <select v-model="row.product_bundle_id" class="w-full text-[11px] rounded-md border-slate-300 py-1 px-1.5 font-semibold text-slate-800">
                                        <option v-for="b in bundles" :key="b.id" :value="b.id">
                                            {{ b.name }} ({{ formatCurrency(b.selling_price) }})
                                        </option>
                                    </select>
                                    <div class="text-[10px] text-slate-500 flex items-center justify-between gap-1 px-1">
                                        <span class="flex items-center gap-1">
                                            <ProductBrandBadges :label="getBundle(row.product_bundle_id)?.name" :code="getBundle(row.product_bundle_id)?.code" size="xs" />
                                            <span>Box: <b>{{ getBundle(row.product_bundle_id)?.total_box || 1 }}</b></span>
                                        </span>
                                        <span class="flex items-center gap-1">
                                            <span>Tagihan: <b>{{ formatCurrency(getRowCogsInfo(row).cogs) }}</b></span>
                                            <span
                                                class="px-1 rounded text-[9px] font-bold"
                                                :class="getRowCogsInfo(row).tier === 'entry_dealer' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800'"
                                            >
                                                {{ getRowCogsInfo(row).tier === 'entry_dealer' ? 'Entry' : 'JD' }}
                                            </span>
                                        </span>
                                    </div>
                                </td>

                                <!-- Kurir & Resi -->
                                <td class="p-2 space-y-1">
                                    <select v-model="row.courier_id" class="w-full text-[11px] rounded-md border-slate-300 py-1 px-1.5">
                                        <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.name }}</option>
                                    </select>
                                    <input
                                        type="text"
                                        v-model="row.tracking_number"
                                        placeholder="No Resi Ekspedisi..."
                                        class="w-full text-[11px] rounded-md border-slate-300 py-0.5 px-2 font-mono"
                                    />
                                </td>

                                <!-- Pembayaran & Ongkir -->
                                <td class="p-2 space-y-1">
                                    <select
                                        v-model="row.payment_method_id"
                                        class="w-full text-[11px] rounded-md border-0 py-1 px-1.5 font-bold ring-1 ring-inset cursor-pointer"
                                        :class="paymentMethodMeta(getPayment(row.payment_method_id)?.code).selectClass"
                                    >
                                        <option v-for="p in paymentMethods" :key="p.id" :value="p.id">{{ p.name }}</option>
                                    </select>
                                    <div
                                        v-if="String(getPayment(row.payment_method_id)?.code || '').toUpperCase() === 'COD'"
                                        class="text-[10px] font-semibold px-1.5 py-0.5 rounded border flex items-center justify-between gap-1"
                                        :class="paymentMethodMeta('COD').hintClass"
                                    >
                                        <span>COD 3,33%:</span>
                                        <span class="font-mono">{{ formatCurrency(calculateRowCodFee(row)) }}</span>
                                    </div>
                                    <div
                                        v-else-if="String(getPayment(row.payment_method_id)?.code || '').toUpperCase() === 'TRANSFER'"
                                        class="text-[10px] font-semibold px-1.5 py-0.5 rounded border"
                                        :class="paymentMethodMeta('TRANSFER').hintClass"
                                    >
                                        Transfer (TF): Rp 0
                                    </div>
                                    <div
                                        v-else
                                        class="text-[10px] font-semibold px-1.5 py-0.5 rounded border"
                                        :class="paymentMethodMeta(getPayment(row.payment_method_id)?.code).hintClass"
                                    >
                                        {{ paymentMethodMeta(getPayment(row.payment_method_id)?.code).label }}
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <span class="text-[10px] text-slate-400">Ongkir:</span>
                                        <input
                                            type="number"
                                            v-model.number="row.shipping_cost"
                                            step="1000"
                                            min="0"
                                            placeholder="0"
                                            class="w-full text-[11px] text-right rounded-md border-slate-300 py-0.5 px-1.5 font-mono"
                                        />
                                    </div>
                                </td>

                                <!-- Status -->
                                <td class="p-2">
                                    <select v-model="row.shipping_status" class="w-full text-[11px] rounded-md border-slate-300 py-1 px-1.5 font-bold"
                                        :class="{
                                            'text-amber-700 bg-amber-50': row.shipping_status === 'dalam_proses',
                                            'text-emerald-700 bg-emerald-50': row.shipping_status === 'terkirim',
                                            'text-indigo-700 bg-indigo-50': row.shipping_status === 'proses_cair',
                                            'text-rose-700 bg-rose-50': row.shipping_status === 'return',
                                            'text-orange-700 bg-orange-50': row.shipping_status === 'bermasalah',
                                        }"
                                    >
                                        <option value="dalam_proses">Dalam Proses</option>
                                        <option value="terkirim">Terkirim</option>
                                        <option value="proses_cair">Proses Cair</option>
                                        <option value="return">Return</option>
                                        <option value="bermasalah">Bermasalah</option>
                                    </select>
                                </td>

                                <!-- Est. Gross Profit -->
                                <td class="p-2 text-right font-mono font-bold" :class="calculateRowProfit(row) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                    {{ formatCurrency(calculateRowProfit(row)) }}
                                </td>

                                <!-- Actions -->
                                <td class="p-2 text-center">
                                    <div class="flex items-center justify-center gap-1">
                                        <button
                                            @click="duplicateRow(idx)"
                                            type="button"
                                            title="Duplikasi baris"
                                            class="p-1 rounded text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 transition inline-flex items-center justify-center cursor-pointer"
                                        >
                                            <Copy class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            @click="removeRow(idx)"
                                            type="button"
                                            title="Hapus baris"
                                            class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition inline-flex items-center justify-center cursor-pointer"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer Summary Bar -->
                <div class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Order Valid Terisi:</span>
                            <span class="font-bold text-slate-900">{{ summary.validCount }} dari {{ rows.length }} Baris</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Estimasi Omset:</span>
                            <span class="font-bold text-slate-900 font-mono">{{ formatCurrency(summary.totalRevenue) }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Tagihan Produk:</span>
                            <span class="font-bold text-slate-700 font-mono">{{ formatCurrency(summary.totalCogs) }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Ongkir:</span>
                            <span class="font-bold text-slate-700 font-mono">{{ formatCurrency(summary.totalShipping) }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Tagihan COD 3,33%:</span>
                            <span class="font-bold text-amber-700 font-mono">{{ formatCurrency(summary.totalCodFee) }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Est. Gross Profit:</span>
                            <span class="font-bold text-emerald-700 font-mono">{{ formatCurrency(summary.totalProfit) }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 self-end sm:self-auto">
                        <Link
                            :href="route('orders.index')"
                            class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200 rounded-xl transition"
                        >
                            Batal
                        </Link>
                        <button
                            type="button"
                            @click="submitBatch"
                            :disabled="submitting || summary.validCount === 0 || !canInputOrder"
                            class="px-6 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-2 cursor-pointer"
                        >
                            <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                            <Save v-else class="w-4 h-4" />
                            <span>Simpan Semua ({{ summary.validCount }} Order)</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <datalist id="batch-province-options">
            <option v-for="prov in INDONESIA_PROVINCES" :key="prov" :value="prov" />
        </datalist>
    </AuthenticatedLayout>
</template>

