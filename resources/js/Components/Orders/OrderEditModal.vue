<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatFullCurrency } from '@/utils/chart';
import { INDONESIA_PROVINCES } from '@/utils/regions';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    show: boolean;
    order: any;
    csList: any[];
    advertiserList?: any[];
    bundles?: any[];
    couriers: any[];
    paymentMethods: any[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const form = useForm({
    order_date: '',
    customer_name: '',
    customer_phone: '',
    customer_address: '',
    customer_province: '',
    customer_city: '',
    customer_subdistrict: '',
    cs_user_id: '' as string | number,
    advertiser_user_id: '' as string | number,
    closing_type: 'O',
    lead_source_code: '',
    product_bundle_id: '' as string | number,
    courier_id: '' as string | number,
    tracking_number: '',
    payment_method_id: '' as string | number,
    shipping_cost: 0,
    promo_other_cost: 0,
    shipping_status: 'dalam_proses',
    shipping_notes: '',
});

watch(
    () => [props.show, props.order] as const,
    ([isOpen, order]) => {
        if (!isOpen || !order) return;
        form.clearErrors();
        form.order_date = typeof order.order_date === 'string' ? order.order_date.split('T')[0] : '';
        form.customer_name = order.customer?.name || '';
        form.customer_phone = order.customer?.phone_normalized || '';
        form.customer_address = order.customer?.address_detail || '';
        form.customer_province = order.customer?.province || '';
        form.customer_city = order.customer?.city || '';
        form.customer_subdistrict = order.customer?.subdistrict || '';
        form.cs_user_id = order.cs_user_id || '';
        form.advertiser_user_id = order.advertiser_user_id || '';
        form.closing_type = order.closing_type || 'O';
        form.lead_source_code = order.lead_source_code || '';
        form.product_bundle_id = order.product_bundle_id || order.items?.[0]?.product_bundle_id || props.bundles?.[0]?.id || '';
        form.courier_id = order.courier_id || props.couriers?.[0]?.id || '';
        form.tracking_number = order.tracking_number || '';
        form.payment_method_id = order.payment_method_id || props.paymentMethods?.[0]?.id || '';
        form.shipping_cost = Number(order.shipping_cost || 0);
        form.promo_other_cost = Number(order.promo_other_cost || 0);
        form.shipping_status = order.shipping_status || 'dalam_proses';
        form.shipping_notes = order.shipping_notes || '';
    }
);

useEscapeKey(() => {
    if (props.show && !form.processing) {
        emit('close');
    }
});

function submit() {
    if (!props.order || form.processing) return;
    form.patch(route('orders.update', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
        },
    });
}
</script>

<template>
    <div
        v-if="show && order"
        @click.self="!form.processing && emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">
                        Ubah Detail Order • {{ order.customer?.name }} (<span class="capitalize">{{ formatDayName(order.order_date) }}</span>, {{ formatDate(order.order_date) }})
                    </h3>
                    <p class="text-[11px] text-slate-500">Omset, tagihan HPP, biaya COD &amp; gross profit akan dihitung ulang otomatis.</p>
                </div>
                <button type="button" @click="emit('close')" :disabled="form.processing" class="p-1 text-slate-400 hover:text-slate-700 rounded-lg">
                    <X class="w-4 h-4" />
                </button>
            </div>

            <form @submit.prevent="submit" class="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
                <div
                    v-if="form.shipping_status === 'return'"
                    class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-[11px] text-rose-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1"
                >
                    <span>
                        <strong>Mode Return:</strong> Biaya return COD otomatis dihitung <strong>2× ongkir ({{ formatFullCurrency(Number(form.shipping_cost || 0) * 2) }})</strong> tanpa biaya COD, HPP, atau biaya lainnya.
                    </span>
                    <span class="font-mono font-extrabold text-rose-700 shrink-0">-{{ formatFullCurrency(Number(form.shipping_cost || 0) * 2) }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tanggal Order *</label>
                        <input type="date" v-model="form.order_date" class="w-full text-xs rounded-xl border-slate-300 py-2" required />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Status Pengiriman *</label>
                        <select v-model="form.shipping_status" class="w-full text-xs rounded-xl border-slate-300 py-2">
                            <option value="dalam_proses">Dalam Proses</option>
                            <option value="terkirim">Terkirim</option>
                            <option value="proses_cair">Proses Cair</option>
                            <option value="return">Return</option>
                            <option value="bermasalah">Bermasalah</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Customer *</label>
                        <input type="text" v-model="form.customer_name" class="w-full text-xs rounded-xl border-slate-300 py-2" required />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp *</label>
                        <input type="text" v-model="form.customer_phone" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" required />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Advertiser / Pengiklan</label>
                        <select v-model="form.advertiser_user_id" class="w-full text-xs rounded-xl border-slate-300 py-2">
                            <option value="">Umum / Tanpa Advertiser</option>
                            <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">CS Closing *</label>
                        <select v-model="form.cs_user_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                            <option v-for="cs in csList" :key="cs.id" :value="cs.id">{{ cs.name }} ({{ cs.cs_code }})</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Paket Produk *</label>
                        <select v-model="form.product_bundle_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                            <option v-for="b in (bundles || [])" :key="b.id" :value="b.id">
                                {{ b.name }} — {{ formatFullCurrency(b.selling_price) }} ({{ b.total_box }} Box)
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Ekspedisi *</label>
                        <select v-model="form.courier_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                            <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.name }} ({{ c.code }})</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Pembayaran *</label>
                        <select v-model="form.payment_method_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                            <option v-for="pm in paymentMethods" :key="pm.id" :value="pm.id">{{ pm.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Ongkir (Rp) *</label>
                        <input type="number" min="0" v-model.number="form.shipping_cost" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" required />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">
                            Promo / Biaya Lain (Rp)
                            <span v-if="form.shipping_status === 'return'" class="text-[10px] font-semibold text-rose-600 ml-1">(Rp 0 saat Return)</span>
                        </label>
                        <input
                            type="number"
                            min="0"
                            v-model.number="form.promo_other_cost"
                            :disabled="form.shipping_status === 'return'"
                            class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono disabled:bg-slate-100 disabled:text-slate-400"
                        />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">No. Resi / AWB</label>
                        <input type="text" v-model="form.tracking_number" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tipe Closing *</label>
                        <select v-model="form.closing_type" class="w-full text-xs rounded-xl border-slate-300 py-2">
                            <option value="O">O — Order Baru</option>
                            <option value="F">F — Follow Up</option>
                            <option value="R">R — Repeat Order</option>
                            <option value="F_DB">F-DB — FU Database</option>
                            <option value="R_DB">R-DB — Repeat Database</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Provinsi</label>
                        <input type="text" list="edit-order-province-options" v-model="form.customer_province" placeholder="Cth: Jawa Barat" class="w-full text-xs rounded-xl border-slate-300 py-2" />
                        <datalist id="edit-order-province-options">
                            <option v-for="prov in INDONESIA_PROVINCES" :key="prov" :value="prov" />
                        </datalist>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Kota / Kabupaten</label>
                        <input type="text" v-model="form.customer_city" placeholder="Cth: Bandung" class="w-full text-xs rounded-xl border-slate-300 py-2" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Kecamatan</label>
                        <input type="text" v-model="form.customer_subdistrict" placeholder="Cth: Coblong" class="w-full text-xs rounded-xl border-slate-300 py-2" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Alamat Lengkap</label>
                        <textarea v-model="form.customer_address" rows="2" class="w-full text-xs rounded-xl border-slate-300 py-2"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="emit('close')" :disabled="form.processing" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

