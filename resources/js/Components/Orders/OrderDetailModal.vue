<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ExternalLink, Eye, MapPin, Package, Phone, X } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox } from '@/utils/number';
import { formatWhatsAppUrl } from '@/utils/regions';
import { formatFullCurrency } from '@/utils/chart';
import { shippingStatusMeta } from '@/utils/badges';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    show: boolean;
    order: any;
    canManageOrders: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'edit', order: any): void;
}>();

useEscapeKey(() => {
    if (props.show) {
        emit('close');
    }
});
</script>

<template>
    <div
        v-if="show && order"
        @click.self="emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden my-6">
            <div class="px-5 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="p-2 rounded-xl bg-indigo-100 text-indigo-700 shrink-0">
                        <Eye class="w-4 h-4" />
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Detail Order • {{ order.customer?.name }}</h3>
                        <p class="text-[11px] text-slate-500 mt-1 flex flex-wrap items-center gap-1.5">
                            <span>{{ formatDate(order.order_date) }} (<span class="capitalize">{{ formatDayName(order.order_date) }}</span>)</span>
                            <span
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold ring-1 ring-inset"
                                :class="shippingStatusMeta(order.shipping_status).badgeClass"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(order.shipping_status).dotClass"></span>
                                <span>{{ shippingStatusMeta(order.shipping_status).label }}</span>
                            </span>
                            <PaymentMethodBadge
                                :code="order.payment_method?.code"
                                :name="order.payment_method?.name"
                                size="xs"
                            />
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        :href="route('orders.show', order.id)"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-indigo-600 hover:bg-indigo-50 transition"
                    >
                        <span>Halaman Penuh</span>
                        <ExternalLink class="w-3 h-3" />
                    </Link>
                    <button type="button" @click="emit('close')" class="p-1 text-slate-400 hover:text-slate-700 cursor-pointer">
                        <X class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <div class="p-5 space-y-4 text-xs max-h-[75vh] overflow-y-auto">
                <div class="rounded-xl border border-sky-200 bg-sky-50/50 p-4 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 font-extrabold text-sky-900">
                            <MapPin class="w-4 h-4 text-sky-600 shrink-0" />
                            <span>Data Pelanggan &amp; Alamat Lengkap Pengiriman</span>
                        </div>
                        <a
                            v-if="formatWhatsAppUrl(order.customer?.phone_normalized)"
                            :href="formatWhatsAppUrl(order.customer?.phone_normalized) || '#'"
                            target="_blank"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition"
                        >
                            <Phone class="w-3 h-3" />
                            <span>Chat WA ({{ order.customer?.phone_normalized }})</span>
                        </a>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <div class="text-[11px] text-slate-500">Nama Pelanggan</div>
                            <div class="font-bold text-slate-900">{{ order.customer?.name || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-500">No. HP / WhatsApp</div>
                            <div class="font-mono font-semibold text-slate-800">{{ order.customer?.phone_normalized || '-' }}</div>
                        </div>
                    </div>

                    <div class="pt-1 border-t border-sky-200/70">
                        <div class="text-[11px] text-slate-500">Alamat Lengkap</div>
                        <div class="font-medium text-slate-900 mt-0.5 leading-relaxed">
                            {{ order.customer?.address_detail || 'Belum ada detail jalan/rumah.' }}
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-1">
                        <div>
                            <div class="text-[10px] uppercase text-slate-500">Kecamatan</div>
                            <div class="font-semibold text-slate-800">{{ order.customer?.subdistrict || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] uppercase text-slate-500">Kota / Kab</div>
                            <div class="font-semibold text-slate-800">{{ order.customer?.city || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] uppercase text-slate-500">Provinsi</div>
                            <div class="font-semibold text-slate-800">{{ order.customer?.province || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] uppercase text-slate-500">Kode Pos</div>
                            <div class="font-mono font-semibold text-slate-800">{{ order.customer?.postal_code || '-' }}</div>
                        </div>
                    </div>

                    <div v-if="order.shipping_notes" class="pt-1.5 border-t border-sky-200/70">
                        <div class="text-[11px] text-slate-500">Catatan Pengiriman</div>
                        <div class="text-slate-700 italic">{{ order.shipping_notes }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="rounded-xl border border-slate-200 p-3.5 space-y-2">
                        <div class="flex items-center gap-1.5 font-bold text-slate-900">
                            <Package class="w-4 h-4 text-indigo-600 shrink-0" />
                            <span>Produk &amp; Ekspedisi</span>
                        </div>
                        <div v-if="order.items && order.items.length > 0" class="space-y-1.5">
                            <div v-for="item in order.items" :key="item.id" class="flex items-center justify-between gap-2 text-slate-700">
                                <span class="flex items-center gap-1.5 min-w-0">
                                    <ProductBrandBadges :label="item.bundle?.name || item.item_label || 'Paket Order'" display="full" size="xs" />
                                    <span class="text-[11px] font-bold text-slate-500 shrink-0">({{ formatBox(item.quantity_box) }} Box)</span>
                                </span>
                                <span class="font-mono font-semibold shrink-0">{{ formatFullCurrency(item.subtotal_revenue) }}</span>
                            </div>
                        </div>
                        <div v-else class="text-slate-600">Total Qty: <strong>{{ formatBox(order.total_box) }} Box</strong></div>

                        <div class="pt-2 border-t border-slate-100 space-y-1.5 text-[11px]">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-500">Ekspedisi &amp; Bayar:</span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="inline-flex items-center uppercase font-bold text-[10px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/90">
                                        {{ order.courier?.code || '-' }}
                                    </span>
                                    <PaymentMethodBadge
                                        :code="order.payment_method?.code"
                                        :name="order.payment_method?.name"
                                        size="xs"
                                    />
                                </span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Nomor Resi:</span>
                                <a
                                    v-if="order.tracking_number"
                                    :href="order.tracking_url"
                                    target="_blank"
                                    class="font-mono font-semibold text-indigo-600 hover:underline inline-flex items-center gap-1"
                                >
                                    <span>{{ order.tracking_number }}</span>
                                    <ExternalLink class="w-3 h-3" />
                                </a>
                                <span v-else class="text-slate-400 italic">Belum ada resi</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">CS &amp; Pengiklan:</span>
                                <span class="font-semibold text-slate-800">
                                    {{ order.cs?.name || '-' }}
                                    <template v-if="order.advertiser">
                                        / {{ order.advertiser_is_jd ? 'JD' : 'Adv' }}: {{ order.advertiser.name }}
                                    </template>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 p-3.5 space-y-1.5">
                        <div class="font-bold text-slate-900 mb-1">Rincian Keuangan</div>
                        <template v-if="order.shipping_status === 'return'">
                            <div class="flex justify-between">
                                <span class="text-slate-500">Omset Bruto (Return):</span>
                                <span class="font-mono text-slate-400 line-through">{{ formatFullCurrency(order.gross_revenue) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Tagihan Dealer (COGS):</span>
                                <span class="font-mono text-emerald-700 font-semibold">Rp 0 (Barang kembali)</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-rose-700 font-semibold">Biaya Return (2&times; Ongkir):</span>
                                <span class="font-mono font-bold text-rose-700">- {{ formatFullCurrency(Math.abs(Number(order.gross_profit || 0))) }}</span>
                            </div>
                            <div class="flex justify-between text-[11px]">
                                <span class="text-slate-400">Dasar Ongkir:</span>
                                <span class="font-mono text-slate-500">2 &times; {{ formatFullCurrency(order.shipping_cost) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Fee Pembayaran ({{ order.payment_method?.code || 'COD' }}):</span>
                                <span class="font-mono text-emerald-700">Rp 0</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Biaya Promo / Lain:</span>
                                <span class="font-mono text-emerald-700">Rp 0</span>
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Omset Bruto:</span>
                                <span class="font-mono font-bold text-slate-900">{{ formatFullCurrency(order.gross_revenue) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Tagihan Dealer (COGS):</span>
                                <span class="font-mono text-slate-700">{{ formatFullCurrency(order.cogs_total) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Ongkos Kirim:</span>
                                <span class="font-mono text-slate-700">{{ formatFullCurrency(order.shipping_cost) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Fee Pembayaran (COD 3,33%):</span>
                                <span class="font-mono text-amber-700">{{ formatFullCurrency(order.payment_fee_amount) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Biaya Promo / Lain:</span>
                                <span class="font-mono text-slate-700">{{ formatFullCurrency(order.promo_other_cost) }}</span>
                            </div>
                        </template>
                        <div class="pt-2 border-t border-slate-100 flex justify-between font-extrabold text-sm">
                            <span class="text-slate-900">{{ order.shipping_status === 'return' ? 'Rugi Return:' : 'Gross Profit:' }}</span>
                            <span class="font-mono" :class="order.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                {{ formatFullCurrency(order.gross_profit) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-bold text-slate-700 mr-1">Checklist CRM:</span>
                        <span class="px-2 py-0.5 rounded font-bold" :class="order.checklist?.crm_order_at ? 'bg-blue-600 text-white' : 'bg-white text-slate-400 border border-slate-200'">O</span>
                        <span class="px-2 py-0.5 rounded font-bold" :class="order.checklist?.crm_repeat_at ? 'bg-emerald-600 text-white' : 'bg-white text-slate-400 border border-slate-200'">R</span>
                        <span class="px-2 py-0.5 rounded font-bold" :class="order.checklist?.crm_fu_at ? 'bg-amber-500 text-white' : 'bg-white text-slate-400 border border-slate-200'">F</span>
                        <span class="px-2 py-0.5 rounded font-bold" :class="order.checklist?.crm_fu_db_at ? 'bg-purple-600 text-white' : 'bg-white text-slate-400 border border-slate-200'">F-DB</span>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button
                    v-if="canManageOrders"
                    type="button"
                    @click="emit('edit', order)"
                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer"
                >
                    Ubah Order
                </button>
                <button
                    type="button"
                    @click="emit('close')"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
    </div>
</template>

