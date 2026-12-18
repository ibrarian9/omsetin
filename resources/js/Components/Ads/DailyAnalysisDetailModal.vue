<script setup lang="ts">
import { computed, watch } from 'vue';
import { Package, X } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox, formatCurrency } from '@/utils/number';
import { shippingStatusMeta } from '@/utils/badges';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { useEscapeKey } from '@/composables/useEscapeKey';
import { useClientPagination } from '@/composables/useClientPagination';

const props = defineProps<{
    show: boolean;
    detailPayload: any;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const modalOrdersList = computed<any[]>(() => props.detailPayload?.sales_detail?.orders || []);
const {
    pageSize: modalOrdersPerPage,
    currentPage: modalOrdersPage,
    totalPages: modalOrdersTotalPages,
    paginatedItems: paginatedModalOrders,
    from: modalOrdersStart,
    to: modalOrdersEnd,
} = useClientPagination(() => modalOrdersList.value, 20);

watch(
    () => [props.show, props.detailPayload],
    ([isOpen]) => {
        if (isOpen) {
            modalOrdersPage.value = 1;
        }
    }
);

useEscapeKey(() => {
    if (props.show) emit('close');
});
</script>

<template>
    <div
        v-if="show && detailPayload"
        @click.self="emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
    >
        <div class="bg-white w-full max-w-5xl max-h-[92vh] flex flex-col rounded-2xl shadow-2xl overflow-hidden animate-fadeIn">
            <div class="p-5 border-b border-slate-100 flex items-start justify-between gap-4 bg-slate-50/80">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 uppercase tracking-wide">
                            <Package class="w-3 h-3" />
                            <span>Detail Penjualan &amp; Margin Produk</span>
                        </span>
                        <span class="text-xs font-bold text-slate-500">ROAS {{ detailPayload.sales_detail?.summary?.roas || 0 }}x</span>
                    </div>
                    <h3 class="text-lg font-extrabold text-slate-900 mt-1">{{ detailPayload.title }}</h3>
                    <p class="text-xs text-slate-500">{{ detailPayload.subtitle }}</p>
                </div>
                <button @click="emit('close')" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-200/70 transition cursor-pointer">
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="flex-1 overflow-auto p-5 space-y-6">
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] font-bold text-slate-400 uppercase">Omset Penjualan</div>
                        <div class="text-sm font-extrabold text-slate-900 font-mono mt-1">
                            {{ formatCurrency(detailPayload.sales_detail?.summary?.gross_revenue || 0) }}
                        </div>
                        <div class="text-[10px] text-slate-500 mt-0.5">
                            {{ detailPayload.sales_detail?.summary?.total_orders || 0 }} Order ({{ formatBox(detailPayload.sales_detail?.summary?.total_box) }} Box)
                        </div>
                        <BoxStatusPills
                            :delivered="detailPayload.sales_detail?.summary?.delivered_box"
                            :in-process="detailPayload.sales_detail?.summary?.in_process_box"
                            :returned="detailPayload.sales_detail?.summary?.return_box"
                            compact
                            class="mt-1.5"
                        />
                    </div>

                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] font-bold text-slate-400 uppercase">HPP Produk</div>
                        <div class="text-sm font-extrabold text-slate-700 font-mono mt-1">
                            {{ formatCurrency(detailPayload.sales_detail?.summary?.cogs_total || 0) }}
                        </div>
                        <div class="text-[10px] text-slate-400 mt-0.5">Modal barang terjual</div>
                    </div>

                    <div class="bg-emerald-50/70 p-3 rounded-xl border border-emerald-200">
                        <div class="text-[10px] font-bold text-emerald-700 uppercase">Margin Produk</div>
                        <div class="text-sm font-extrabold text-emerald-700 font-mono mt-1">
                            {{ detailPayload.sales_detail?.summary?.product_margin_percent || 0 }}%
                        </div>
                        <div class="text-[10px] text-emerald-600 font-mono mt-0.5">
                            {{ formatCurrency(detailPayload.sales_detail?.summary?.product_margin_rp || 0) }}
                        </div>
                    </div>

                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        <div class="text-[10px] font-bold text-slate-400 uppercase">Ongkir &amp; COD/Promo</div>
                        <div class="text-sm font-extrabold text-amber-700 font-mono mt-1">
                            {{ formatCurrency(detailPayload.sales_detail?.summary?.other_costs_total || 0) }}
                        </div>
                        <div class="text-[10px] text-slate-400 mt-0.5">
                            Retur: {{ detailPayload.sales_detail?.summary?.return_orders || 0 }} paket
                        </div>
                    </div>

                    <div class="bg-violet-50/70 p-3 rounded-xl border border-violet-200">
                        <div class="text-[10px] font-bold text-violet-700 uppercase">Total Iklan (+PPN)</div>
                        <div class="text-sm font-extrabold text-violet-800 font-mono mt-1">
                            {{ formatCurrency(detailPayload.total_spend_with_tax) }}
                        </div>
                        <div class="text-[10px] text-violet-600 mt-0.5">
                            Spend: {{ formatCurrency(detailPayload.spend_before_tax) }} &bull; PPN: {{ formatCurrency(detailPayload.tax_amount) }}
                        </div>
                        <div class="text-[10px] text-violet-600">
                            {{ detailPayload.total_chats }} Chat &bull; CPL {{ formatCurrency(detailPayload.cpl) }}
                        </div>
                    </div>

                    <div class="p-3 rounded-xl border" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'bg-emerald-50 border-emerald-300' : 'bg-rose-50 border-rose-300'">
                        <div class="text-[10px] font-bold uppercase" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'text-emerald-700' : 'text-rose-700'">Net Untung Bersih</div>
                        <div class="text-sm font-black font-mono mt-1" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                            {{ formatCurrency(detailPayload.sales_detail?.summary?.net_profit || 0) }}
                        </div>
                        <div class="text-[10px] font-semibold mt-0.5" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                            Net Margin: {{ detailPayload.sales_detail?.summary?.net_margin_percent || 0 }}%
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 overflow-hidden">
                    <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 flex items-center justify-between">
                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                            Rincian Penjualan &amp; Margin per Produk / Paket
                        </h4>
                        <span class="text-[11px] text-slate-400">Berdasarkan paket terjual (di luar retur)</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-slate-600">
                            <thead class="bg-slate-50/60 text-[10px] font-bold uppercase text-slate-500 border-b border-slate-100">
                                <tr>
                                    <th class="px-4 py-2.5">Nama Paket / Produk</th>
                                    <th class="px-4 py-2.5 text-center">Terjual</th>
                                    <th class="px-4 py-2.5 text-center">Total Box</th>
                                    <th class="px-4 py-2.5 text-right">Omset Penjualan</th>
                                    <th class="px-4 py-2.5 text-right">Total HPP</th>
                                    <th class="px-4 py-2.5 text-right">Untung Produk (Rp)</th>
                                    <th class="px-4 py-2.5 text-center">Margin Produk (%)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="prod in (detailPayload.sales_detail?.product_breakdown || [])" :key="prod.label" class="hover:bg-slate-50">
                                    <td class="px-4 py-2.5">
                                        <ProductBrandBadges :label="prod.label" display="full" size="xs" />
                                    </td>
                                    <td class="px-4 py-2.5 text-center font-semibold">{{ prod.orders_count }} Order</td>
                                    <td class="px-4 py-2.5 text-center font-bold text-indigo-600">{{ formatBox(prod.box_qty) }} Box</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-semibold text-slate-900">{{ formatCurrency(prod.revenue) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-slate-500">{{ formatCurrency(prod.cogs) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-emerald-700">{{ formatCurrency(prod.margin_rp) }}</td>
                                    <td class="px-4 py-2.5 text-center">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                            :class="prod.margin_percent >= 40 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : (prod.margin_percent >= 25 ? 'bg-sky-50 text-sky-700 ring-sky-600/20' : 'bg-amber-50 text-amber-700 ring-amber-600/20')"
                                        >
                                            {{ prod.margin_percent }}%
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="!detailPayload.sales_detail?.product_breakdown?.length">
                                    <td colspan="7" class="px-4 py-6 text-center text-slate-400">
                                        Belum ada penjualan produk tercatat untuk filter/entri ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 overflow-hidden bg-white">
                    <div class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                            Daftar Transaksi Orderan ({{ modalOrdersList.length }} Order)
                        </h4>
                        <span class="text-xs text-slate-500">Menampilkan CS penangan &amp; profit bersih per order</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-[13px] text-slate-700">
                            <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                                <tr>
                                    <th class="px-4 py-3">Hari &amp; Tanggal</th>
                                    <th class="px-4 py-3">Customer &amp; CS</th>
                                    <th class="px-4 py-3">Paket Produk</th>
                                    <th class="px-4 py-3 text-right">Omset &amp; Margin</th>
                                    <th class="px-4 py-3 text-right">HPP &amp; Ongkir/COD</th>
                                    <th class="px-4 py-3 text-right">Profit Order</th>
                                    <th class="px-4 py-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="ord in paginatedModalOrders"
                                    :key="ord.id"
                                    class="odd:bg-white even:bg-slate-50/40 hover:bg-indigo-50/30 transition-colors"
                                >
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-bold text-slate-900 capitalize">{{ formatDayName(ord.order_date) }}</div>
                                        <div class="text-[11px] text-slate-500">{{ formatDate(ord.order_date) }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-slate-800">{{ ord.customer_name }}</div>
                                        <div class="text-[11px] text-indigo-600 font-semibold">CS: {{ ord.cs_name }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <ProductBrandBadges :label="ord.item_label" display="full" size="xs" />
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                                            <span>{{ formatBox(ord.total_box) }} Box</span>
                                            <span class="inline-flex items-center uppercase text-[10px] font-bold px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/90">
                                                {{ ord.courier_code || '-' }}
                                            </span>
                                            <PaymentMethodBadge :code="ord.payment_code" size="xs" />
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <div class="font-mono text-slate-900 font-semibold">{{ formatCurrency(ord.gross_revenue) }}</div>
                                        <div class="text-[11px] font-mono font-semibold text-slate-500">Margin {{ ord.order_margin_percent }}%</div>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <template v-if="ord.shipping_status === 'return'">
                                            <div class="font-mono text-rose-700 font-bold">Return 2× Ongkir</div>
                                            <div class="text-[11px] font-mono text-rose-600">{{ formatCurrency(ord.other_costs) }}</div>
                                            <div class="text-[10px] text-slate-400">Bebas biaya COD &amp; lainnya</div>
                                        </template>
                                        <template v-else>
                                            <div class="font-mono text-slate-700">{{ formatCurrency(ord.cogs_total) }}</div>
                                            <div v-if="ord.cogs_tier" class="text-[10px] font-bold" :class="ord.cogs_tier === 'entry_dealer' ? 'text-amber-700' : 'text-indigo-600'">
                                                {{ ord.cogs_tier === 'entry_dealer' ? 'Entry Dealer (Upline)' : 'Tagihan JD' }}
                                            </div>
                                            <div class="text-[11px] font-mono text-slate-500">Biaya: {{ formatCurrency(ord.other_costs) }}</div>
                                        </template>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-bold whitespace-nowrap" :class="ord.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                        {{ formatCurrency(ord.gross_profit) }}
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                            :class="shippingStatusMeta(ord.shipping_status).badgeClass"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(ord.shipping_status).dotClass"></span>
                                            <span>{{ shippingStatusMeta(ord.shipping_status).label }}</span>
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="!modalOrdersList.length">
                                    <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                        Belum ada transaksi order dari iklan ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <TablePaginationBar
                        v-if="modalOrdersList.length > 0"
                        mode="client"
                        :from="modalOrdersStart"
                        :to="modalOrdersEnd"
                        :total="modalOrdersList.length"
                        :per-page="modalOrdersPerPage"
                        :current-page="modalOrdersPage"
                        :total-pages="modalOrdersTotalPages"
                        item-label="order"
                        @update:current-page="modalOrdersPage = $event"
                        @update:per-page="modalOrdersPerPage = $event; modalOrdersPage = 1"
                    />
                </div>
            </div>

            <div class="p-4 border-t border-slate-200 bg-slate-50 flex justify-end">
                <button @click="emit('close')" class="px-5 py-2 text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 rounded-xl transition cursor-pointer">
                    Tutup Detail
                </button>
            </div>
        </div>
    </div>
</template>

