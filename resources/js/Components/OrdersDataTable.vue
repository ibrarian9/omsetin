<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { ExternalLink, CheckCircle2, Pencil, Trash2, Eye, Banknote } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox, formatPv } from '@/utils/number';
import { paymentMethodMeta, shippingStatusMeta } from '@/utils/badges';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import SortableTh from '@/Components/SortableTh.vue';

const props = withDefaults(defineProps<{
    orders: any[];
    paymentMethods: any[];
    showDate?: boolean;
    emptyText?: string;
    canManage?: boolean;
    permissions?: Record<string, any> | null;
    selectedIds?: number[];
    sortBy?: string;
    sortDir?: 'asc' | 'desc';
    clientSort?: boolean;
}>(), {
    showDate: false,
    emptyText: 'Belum ada data order pada filter ini.',
    canManage: false,
    permissions: null,
    selectedIds: () => [],
    sortBy: '',
    sortDir: 'desc',
    clientSort: false,
});

const emit = defineEmits<{
    (e: 'edit', order: any): void;
    (e: 'delete', order: any): void;
    (e: 'detail', order: any): void;
    (e: 'mark-payout', order: any): void;
    (e: 'update:selectedIds', ids: number[]): void;
    (e: 'sort', column: string): void;
}>();

const localSortBy = ref('');
const localSortDir = ref<'asc' | 'desc'>('desc');

const effectiveSortBy = computed(() => (props.clientSort ? localSortBy.value : props.sortBy));
const effectiveSortDir = computed<'asc' | 'desc'>(() => (props.clientSort ? localSortDir.value : props.sortDir));

function handleSort(column: string) {
    if (props.clientSort) {
        if (localSortBy.value === column) {
            localSortDir.value = localSortDir.value === 'asc' ? 'desc' : 'asc';
        } else {
            localSortBy.value = column;
            localSortDir.value = column === 'customer_name' || column === 'shipping_status' ? 'asc' : 'desc';
        }
        return;
    }
    emit('sort', column);
}

const displayedOrders = computed(() => {
    const rows = [...(props.orders || [])];
    if (!props.clientSort || !localSortBy.value) return rows;
    const dir = localSortDir.value === 'asc' ? 1 : -1;
    return rows.sort((a: any, b: any) => {
        switch (localSortBy.value) {
            case 'customer_name':
                return dir * String(a.customer?.name || '').localeCompare(String(b.customer?.name || ''), 'id');
            case 'gross_revenue':
                return dir * ((Number(a.gross_revenue) || 0) - (Number(b.gross_revenue) || 0));
            case 'gross_profit':
                return dir * ((Number(a.gross_profit) || 0) - (Number(b.gross_profit) || 0));
            case 'shipping_status':
                return dir * String(a.shipping_status || '').localeCompare(String(b.shipping_status || ''), 'id');
            case 'order_date':
            default:
                return dir * String(a.order_date || '').localeCompare(String(b.order_date || ''));
        }
    });
});

const page = usePage();
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const isManager = computed(() =>
    Boolean(props.canManage || effectivePermissions.value?.can_manage_all_data)
);
const canUpdateOwnStatus = computed(() =>
    Boolean(effectivePermissions.value?.can_update_own_order_status)
);
const canMarkOwnJdPayout = computed(() =>
    Boolean(effectivePermissions.value?.can_mark_own_jd_payout)
);
const canManagePayouts = computed(() =>
    Boolean(effectivePermissions.value?.can_manage_jd_payouts)
);
const showSelectionColumn = computed(() =>
    isManager.value || canUpdateOwnStatus.value || canMarkOwnJdPayout.value
);

function canUpdateRowStatus(order: any): boolean {
    if (isManager.value) return true;
    return canUpdateOwnStatus.value && Number(order?.advertiser_user_id || 0) === currentUserId.value;
}

function canMarkRowPayout(order: any): boolean {
    if (!order?.advertiser_is_jd || order?.shipping_status !== 'terkirim' || order?.jd_payout_status === 'sudah_tf') {
        return false;
    }
    if (canManagePayouts.value) return true;
    return canMarkOwnJdPayout.value && Number(order?.advertiser_user_id || 0) === currentUserId.value;
}

function canSelectRow(order: any): boolean {
    return isManager.value || canUpdateRowStatus(order) || canMarkRowPayout(order);
}

const visibleOrderIds = computed<number[]>(() =>
    (props.orders || []).filter(canSelectRow).map((o: any) => Number(o.id)).filter((id: number) => !Number.isNaN(id))
);

const allVisibleSelected = computed<boolean>(() =>
    visibleOrderIds.value.length > 0 &&
    visibleOrderIds.value.every((id) => props.selectedIds.includes(id))
);

function toggleSelectAll(checked: boolean) {
    const next = new Set(props.selectedIds);
    if (checked) {
        visibleOrderIds.value.forEach((id) => next.add(id));
    } else {
        visibleOrderIds.value.forEach((id) => next.delete(id));
    }
    emit('update:selectedIds', Array.from(next));
}

function toggleSelectRow(orderId: number, checked: boolean) {
    const next = new Set(props.selectedIds);
    if (checked) {
        next.add(orderId);
    } else {
        next.delete(orderId);
    }
    emit('update:selectedIds', Array.from(next));
}

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val || 0);
}

function updateOrderStatus(order: any, e: Event) {
    if (!canUpdateRowStatus(order)) return;
    const target = e.target as HTMLSelectElement;
    router.patch(route('orders.update-status', order.id), {
        shipping_status: target.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function updateOrderPaymentMethod(orderId: number, e: Event) {
    if (!isManager.value) return;
    const target = e.target as HTMLSelectElement;
    router.patch(route('orders.update-payment-method', orderId), {
        payment_method_id: Number(target.value),
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function toggleChecklist(orderId: number, field: 'crm_order' | 'crm_repeat' | 'crm_fu' | 'crm_fu_db', currentValue: boolean) {
    if (!isManager.value) return;
    router.patch(route('orders.update-checklist', orderId), {
        field,
        value: !currentValue,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function disbursementBadge(order: any) {
    if (order.advertiser_is_jd && order.advertiser_user_id) {
        if (order.jd_payout_status === 'sudah_tf') {
            return { label: 'Sudah Dicairkan', cls: 'bg-emerald-600 text-white shadow-2xs' };
        }
        if (order.shipping_status === 'terkirim') {
            return { label: 'Siap Cair • JD', cls: 'bg-teal-50 text-teal-800 ring-1 ring-inset ring-teal-500/30' };
        }
        if (order.shipping_status === 'return') {
            return { label: 'Return • Tdk Cair', cls: 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-500/20' };
        }
        return { label: 'Belum Sampai • JD', cls: 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300' };
    }

    if (String(order.payment_method?.code || '').toUpperCase() === 'COD' && order.reconciliation_status === 'matched') {
        return { label: 'COD Cair Kurir', cls: 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-500/30' };
    }
    if (String(order.payment_method?.code || '').toUpperCase() === 'COD' && order.reconciliation_status === 'discrepancy') {
        return { label: 'COD Selisih', cls: 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-500/20' };
    }
    return { label: null, cls: '' };
}
</script>

<template>
    <div class="bg-white rounded-xl border border-slate-300/90 shadow-sm overflow-hidden">
        <!-- Mobile Card List View (<768px) -->
        <div class="md:hidden divide-y divide-slate-200">
            <div
                v-for="order in displayedOrders"
                :key="`mord-${order.id}`"
                @click="emit('detail', order)"
                class="p-4 space-y-2.5 border-l-4 transition-colors cursor-pointer"
                :class="[
                    shippingStatusMeta(order.shipping_status).rowBorderClass,
                    showSelectionColumn && selectedIds.includes(Number(order.id)) ? 'bg-indigo-50/40' : 'bg-white',
                ]"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <input
                            v-if="showSelectionColumn"
                            type="checkbox"
                            :checked="selectedIds.includes(Number(order.id))"
                            :disabled="!canSelectRow(order)"
                            @click.stop
                            @change="toggleSelectRow(Number(order.id), ($event.target as HTMLInputElement).checked)"
                            :aria-label="`Pilih Order ${order.customer?.name || order.id}`"
                            class="mt-0.5 w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer disabled:opacity-35 shrink-0"
                        />
                        <div class="min-w-0">
                            <div class="font-extrabold text-sm text-slate-900 truncate">{{ order.customer?.name }}</div>
                            <div class="text-xs font-mono text-slate-500">{{ order.customer?.phone_normalized }}</div>
                            <div v-if="showDate" class="text-[11px] text-slate-500 mt-0.5">
                                <span class="capitalize">{{ formatDayName(order.order_date) }}</span>, {{ formatDate(order.order_date) }}
                            </div>
                        </div>
                    </div>

                    <div class="text-right shrink-0">
                        <div class="text-sm font-black font-mono" :class="order.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                            {{ formatCurrency(order.gross_profit) }}
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono">Omset {{ formatCurrency(order.gross_revenue) }}</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-xs bg-slate-50 rounded-xl px-3 py-2 border border-slate-200/80">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="uppercase font-bold text-[10px] px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700">
                            {{ order.courier?.code || '-' }}
                        </span>
                        <span class="font-semibold text-slate-700">{{ formatBox(order.total_box) }} Box</span>
                        <span v-if="order.tracking_number" class="font-mono text-[11px] text-indigo-700">{{ order.tracking_number }}</span>
                    </div>
                    <span class="text-[11px] text-slate-600">
                        CS: <strong>{{ order.cs?.name }}</strong>
                        <template v-if="order.advertiser"> &bull; {{ order.advertiser.name }}</template>
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-0.5" @click.stop>
                    <select
                        v-if="canUpdateRowStatus(order)"
                        :value="order.shipping_status"
                        @change="updateOrderStatus(order, $event)"
                        class="flex-1 min-h-[42px] text-xs rounded-xl py-1.5 pl-3 pr-7 font-bold cursor-pointer ring-1 ring-inset"
                        :class="shippingStatusMeta(order.shipping_status).selectClass"
                    >
                        <option value="dalam_proses">Dalam Proses</option>
                        <option value="terkirim">Terkirim</option>
                        <option value="proses_cair">Proses Cair</option>
                        <option value="return">Return</option>
                        <option value="bermasalah">Bermasalah</option>
                    </select>
                    <span
                        v-else
                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold ring-1 ring-inset"
                        :class="shippingStatusMeta(order.shipping_status).badgeClass"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(order.shipping_status).dotClass"></span>
                        <span>{{ shippingStatusMeta(order.shipping_status).label }}</span>
                    </span>

                    <button
                        v-if="order.advertiser_is_jd && canMarkRowPayout(order)"
                        type="button"
                        @click="emit('mark-payout', order)"
                        class="min-h-[42px] inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer"
                    >
                        <Banknote class="w-3.5 h-3.5" />
                        <span>Cair</span>
                    </button>

                    <button
                        type="button"
                        @click="emit('detail', order)"
                        class="min-h-[42px] min-w-[42px] inline-flex items-center justify-center rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer"
                        aria-label="Detail order"
                    >
                        <Eye class="w-4 h-4" />
                    </button>

                    <template v-if="isManager">
                        <button
                            type="button"
                            @click="emit('edit', order)"
                            class="min-h-[42px] min-w-[42px] inline-flex items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                            aria-label="Edit order"
                        >
                            <Pencil class="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            @click="emit('delete', order)"
                            class="min-h-[42px] min-w-[42px] inline-flex items-center justify-center rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-100 cursor-pointer"
                            aria-label="Hapus order"
                        >
                            <Trash2 class="w-4 h-4" />
                        </button>
                    </template>
                </div>
            </div>

            <div v-if="!orders || orders.length === 0" class="text-center py-10 px-4 text-xs text-slate-400">
                {{ emptyText }}
            </div>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="om-table">
            <thead>
                <tr>
                    <th v-if="showSelectionColumn" class="px-3 py-3.5 w-10 text-center">
                        <input
                            type="checkbox"
                            :checked="allVisibleSelected"
                            :disabled="visibleOrderIds.length === 0"
                            @change="toggleSelectAll(($event.target as HTMLInputElement).checked)"
                            title="Pilih semua order yang bisa dikelola di tabel ini"
                            aria-label="Pilih semua order di tabel ini"
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer disabled:opacity-40"
                        />
                    </th>
                    <SortableTh :label="showDate ? 'Hari, Tanggal & Resi' : 'Nomor Resi'" column="order_date" :sort-by="effectiveSortBy" :sort-dir="effectiveSortDir" @sort="handleSort" />
                    <SortableTh label="Pelanggan, CS & Iklan" column="customer_name" :sort-by="effectiveSortBy" :sort-dir="effectiveSortDir" @sort="handleSort" />
                    <th class="px-4 py-3.5">Ekspedisi &amp; Bayar</th>
                    <SortableTh label="Omset & Rincian Biaya" column="gross_revenue" :sort-by="effectiveSortBy" :sort-dir="effectiveSortDir" align="right" @sort="handleSort" />
                    <SortableTh label="Gross Profit" column="gross_profit" :sort-by="effectiveSortBy" :sort-dir="effectiveSortDir" align="right" @sort="handleSort" />
                    <SortableTh label="Status & Pencairan" column="shipping_status" :sort-by="effectiveSortBy" :sort-dir="effectiveSortDir" @sort="handleSort" />
                    <th class="px-4 py-3.5 text-center">Checklist CRM</th>
                    <th class="px-4 py-3.5 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="order in displayedOrders"
                    :key="order.id"
                    @click="emit('detail', order)"
                    title="Klik baris untuk melihat detail order"
                    class="border-l-4 cursor-pointer hover:bg-indigo-50/40 transition-colors"
                    :class="[
                        shippingStatusMeta(order.shipping_status).rowBorderClass,
                        { 'bg-indigo-50/40': showSelectionColumn && selectedIds.includes(Number(order.id)) },
                    ]"
                >
                    <td v-if="showSelectionColumn" @click.stop class="px-3 py-3.5 text-center align-top cursor-default">
                        <input
                            type="checkbox"
                            :checked="selectedIds.includes(Number(order.id))"
                            :disabled="!canSelectRow(order)"
                            @change="toggleSelectRow(Number(order.id), ($event.target as HTMLInputElement).checked)"
                            :title="canSelectRow(order) ? 'Pilih order ini' : 'Order milik pengiklan lain (hanya lihat)'"
                            :aria-label="`Pilih Order ${order.customer?.name || order.id}`"
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer disabled:opacity-35 mt-1"
                        />
                    </td>
                    <!-- 1. Hari, Tanggal & Resi -->
                    <td class="px-4 py-3.5 whitespace-nowrap align-top">
                        <button
                            v-if="showDate"
                            type="button"
                            @click.stop="emit('detail', order)"
                            title="Lihat Detail Order & Alamat Lengkap"
                            class="font-bold text-slate-900 hover:text-indigo-600 transition cursor-pointer text-left block"
                        >
                            <span class="capitalize">{{ formatDayName(order.order_date) }}</span>, {{ formatDate(order.order_date) }}
                        </button>
                        <a
                            v-if="order.tracking_number"
                            :href="order.tracking_url"
                            target="_blank"
                            @click.stop
                            class="text-indigo-600 hover:text-indigo-800 font-mono font-medium inline-flex items-center gap-1 text-xs transition"
                            :class="{ 'mt-0.5': showDate }"
                        >
                            <span>{{ order.tracking_number }}</span>
                            <ExternalLink class="w-3 h-3 shrink-0" />
                        </a>
                        <span v-else class="block text-slate-400 italic text-[11px]" :class="{ 'mt-0.5': showDate }">Belum ada resi</span>
                    </td>

                    <!-- 2. Customer + CS + Advertiser/JD -->
                    <td class="px-4 py-3.5 align-top">
                        <div class="font-semibold text-slate-900">{{ order.customer?.name }}</div>
                        <div class="text-xs text-slate-500 font-mono">{{ order.customer?.phone_normalized }}</div>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                            <span class="font-medium text-slate-700">CS: {{ order.cs?.name }}</span>
                            <span
                                v-if="order.advertiser"
                                class="inline-flex items-center px-2 py-0.5 rounded-md font-semibold"
                                :class="order.advertiser_is_jd ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200' : 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-200'"
                            >
                                {{ order.advertiser_is_jd ? 'JD: ' + order.advertiser.name : 'Adv: ' + order.advertiser.name }}
                            </span>
                        </div>
                    </td>

                    <!-- 3. Ekspedisi, Pembayaran, Produk & Box -->
                    <td class="px-4 py-3.5 whitespace-nowrap align-top">
                        <div class="inline-flex items-center gap-1.5">
                            <span class="inline-flex items-center justify-center min-w-[46px] uppercase font-bold text-[11px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/90">
                                {{ order.courier?.code || '-' }}
                            </span>
                            <select
                                v-if="isManager"
                                :value="order.payment_method_id"
                                @click.stop
                                @change="updateOrderPaymentMethod(order.id, $event)"
                                title="Ubah Metode Bayar (COD 3,33% / TF Rp 0)"
                                class="text-[11px] uppercase font-extrabold rounded-full py-0.5 pl-2.5 pr-6 border-0 cursor-pointer ring-1 ring-inset transition"
                                :class="paymentMethodMeta(order.payment_method?.code).selectClass"
                            >
                                <option v-for="pm in paymentMethods" :key="pm.id" :value="pm.id">
                                    {{ paymentMethodMeta(pm.code).shortLabel }}
                                </option>
                            </select>
                            <PaymentMethodBadge
                                v-else
                                :code="order.payment_method?.code"
                                :name="order.payment_method?.name"
                                size="sm"
                                class="min-w-[54px] justify-center"
                            />
                        </div>
                        <div v-if="order.items?.[0]?.item_label" class="mt-1.5 max-w-[230px]">
                            <ProductBrandBadges :label="order.items[0].item_label" display="full" size="xs" />
                        </div>
                        <div class="text-xs text-slate-500 font-medium mt-1">
                            Qty: <strong class="text-slate-800">{{ formatBox(order.total_box) }} Box</strong>
                            <span
                                v-if="Number(order.total_pv || 0) > 0"
                                class="ml-1.5 font-mono text-[11px] font-bold"
                                :class="order.shipping_status === 'return' ? 'text-slate-400 line-through' : 'text-violet-700'"
                            >
                                {{ formatPv(order.total_pv) }} PV
                            </span>
                        </div>
                    </td>

                    <!-- 4. Omset, Tagihan Dealer, Ongkir, Biaya COD 3.33% -->
                    <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap align-top">
                        <template v-if="order.shipping_status === 'return'">
                            <div class="font-bold text-slate-400 line-through">{{ formatCurrency(order.gross_revenue) }}</div>
                            <div class="text-[11px] text-rose-700 font-sans font-bold mt-0.5">
                                Biaya Return (2&times; Ongkir): <span class="font-mono">{{ formatCurrency(Math.abs(Number(order.gross_profit || 0))) }}</span>
                            </div>
                            <div class="text-[10px] text-slate-500 font-sans mt-0.5">
                                Ongkir {{ formatCurrency(order.shipping_cost) }} &bull; Bebas biaya COD &amp; lainnya
                            </div>
                        </template>
                        <template v-else>
                            <div class="font-bold text-slate-900">{{ formatCurrency(order.gross_revenue) }}</div>
                            <div class="text-[11px] text-slate-500 font-sans mt-0.5">
                                Tagihan: <span class="font-mono text-slate-700">{{ formatCurrency(order.cogs_total) }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500 font-sans mt-0.5">
                                Ongkir {{ formatCurrency(order.shipping_cost) }}
                                <template v-if="Number(order.payment_fee_amount || 0) > 0">
                                    &bull; <span class="text-amber-800 font-semibold">Fee COD: {{ formatCurrency(order.payment_fee_amount) }}</span>
                                </template>
                            </div>
                        </template>
                    </td>

                    <!-- 5. Gross Profit -->
                    <td class="px-4 py-3.5 text-right font-extrabold font-mono whitespace-nowrap align-top text-sm" :class="order.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                        {{ formatCurrency(order.gross_profit) }}
                    </td>

                    <!-- 6. Status Pengiriman + Pencairan Dana -->
                    <td class="px-4 py-3.5 align-top whitespace-nowrap">
                        <select
                            v-if="canUpdateRowStatus(order)"
                            :value="order.shipping_status"
                            @click.stop
                            @change="updateOrderStatus(order, $event)"
                            class="w-full min-w-[130px] text-xs rounded-xl py-1.5 pl-2.5 pr-7 font-bold transition-all shadow-2xs cursor-pointer ring-1 ring-inset"
                            :class="shippingStatusMeta(order.shipping_status).selectClass"
                        >
                            <option value="dalam_proses">Dalam Proses</option>
                            <option value="terkirim">Terkirim</option>
                            <option value="proses_cair">Proses Cair</option>
                            <option value="return">Return</option>
                            <option value="bermasalah">Bermasalah</option>
                        </select>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-xs font-bold ring-1 ring-inset"
                            :class="shippingStatusMeta(order.shipping_status).badgeClass"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(order.shipping_status).dotClass"></span>
                            <span>{{ shippingStatusMeta(order.shipping_status).label }}</span>
                        </span>

                        <div v-if="disbursementBadge(order).label || order.advertiser_is_jd" class="mt-1.5 flex flex-col items-start gap-1">
                            <span
                                v-if="disbursementBadge(order).label"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                :class="disbursementBadge(order).cls"
                            >
                                <CheckCircle2 v-if="(order.advertiser_is_jd && order.jd_payout_status === 'sudah_tf') || (!order.advertiser_is_jd && order.reconciliation_status === 'matched' && String(order.payment_method?.code || '').toUpperCase() === 'COD')" class="w-3 h-3 shrink-0" />
                                <span>{{ disbursementBadge(order).label }}</span>
                            </span>
                            <template v-if="order.advertiser_is_jd">
                                <div v-if="order.jd_payout_status === 'sudah_tf' && order.jd_transferred_at" class="text-[11px] text-emerald-700 font-medium">
                                    {{ formatDate(order.jd_transferred_at) }}
                                    <span v-if="order.jd_transfer_reference" class="font-mono">&bull; {{ order.jd_transfer_reference }}</span>
                                    <span v-if="order.jd_transferred_by?.name" class="text-slate-400"> ({{ order.jd_transferred_by.name }})</span>
                                </div>
                                <button
                                    v-else-if="canMarkRowPayout(order)"
                                    type="button"
                                    @click.stop="emit('mark-payout', order)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold shadow-2xs transition cursor-pointer"
                                >
                                    <Banknote class="w-3 h-3 shrink-0" />
                                    <span>Tandai Cair</span>
                                </button>
                            </template>
                        </div>
                    </td>

                    <!-- 7. Checklist CRM & Follow Up W1-W4 -->
                    <td class="px-4 py-3.5 text-center whitespace-nowrap align-top">
                        <div v-if="isManager" @click.stop class="inline-flex items-center gap-1 bg-slate-100/90 p-1 rounded-xl border border-slate-200/90">
                            <button
                                @click="toggleChecklist(order.id, 'crm_order', !!order.checklist?.crm_order_at)"
                                type="button"
                                title="O: Closing Order Baru"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold transition cursor-pointer"
                                :class="order.checklist?.crm_order_at ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-200/70'"
                            >
                                O
                            </button>
                            <button
                                @click="toggleChecklist(order.id, 'crm_repeat', !!order.checklist?.crm_repeat_at)"
                                type="button"
                                title="R: Repeat Order"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold transition cursor-pointer"
                                :class="order.checklist?.crm_repeat_at ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-200/70'"
                            >
                                R
                            </button>
                            <button
                                @click="toggleChecklist(order.id, 'crm_fu', !!order.checklist?.crm_fu_at)"
                                type="button"
                                title="F: Follow Up Prospek"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold transition cursor-pointer"
                                :class="order.checklist?.crm_fu_at ? 'bg-amber-500 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-200/70'"
                            >
                                F
                            </button>
                            <button
                                @click="toggleChecklist(order.id, 'crm_fu_db', !!order.checklist?.crm_fu_db_at)"
                                type="button"
                                title="F-DB: Follow Up Database Lama"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold transition cursor-pointer"
                                :class="order.checklist?.crm_fu_db_at ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-200/70'"
                            >
                                F-DB
                            </button>
                        </div>
                        <div v-else class="inline-flex items-center gap-1 bg-slate-100/70 p-1 rounded-xl border border-slate-200/70">
                            <span
                                title="O: Closing Order Baru"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold cursor-help"
                                :class="order.checklist?.crm_order_at ? 'bg-blue-600 text-white' : 'text-slate-400'"
                            >O</span>
                            <span
                                title="R: Repeat Order"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold cursor-help"
                                :class="order.checklist?.crm_repeat_at ? 'bg-emerald-600 text-white' : 'text-slate-400'"
                            >R</span>
                            <span
                                title="F: Follow Up Prospek"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold cursor-help"
                                :class="order.checklist?.crm_fu_at ? 'bg-amber-500 text-white' : 'text-slate-400'"
                            >F</span>
                            <span
                                title="F-DB: Follow Up Database Lama"
                                class="px-2 py-1 text-[11px] rounded-lg font-extrabold cursor-help"
                                :class="order.checklist?.crm_fu_db_at ? 'bg-purple-600 text-white' : 'text-slate-400'"
                            >F-DB</span>
                        </div>
                    </td>

                    <!-- 8. Detail / Edit / Delete Actions -->
                    <td @click.stop class="px-4 py-3.5 text-center whitespace-nowrap align-top cursor-default">
                        <div class="inline-flex items-center gap-1">
                            <button
                                type="button"
                                @click.stop="emit('detail', order)"
                                title="Lihat Detail Order & Alamat Lengkap"
                                class="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 transition cursor-pointer"
                            >
                                <Eye class="w-3.5 h-3.5" />
                            </button>
                            <template v-if="isManager">
                                <button
                                    type="button"
                                    @click.stop="emit('edit', order)"
                                    title="Ubah Detail Order"
                                    class="p-1.5 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition cursor-pointer"
                                >
                                    <Pencil class="w-3.5 h-3.5" />
                                </button>
                                <button
                                    type="button"
                                    @click.stop="emit('delete', order)"
                                    title="Hapus Order"
                                    class="p-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 transition cursor-pointer"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </template>
                        </div>
                    </td>
                </tr>
                <tr v-if="!orders || orders.length === 0">
                    <td :colspan="showSelectionColumn ? 9 : 8" class="text-center py-12 text-slate-400">
                        {{ emptyText }}
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>
</template>
