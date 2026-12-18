<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox } from '@/utils/number';
import { formatFullCurrency } from '@/utils/chart';
import { formatWhatsAppUrl } from '@/utils/regions';
import { shippingStatusMeta } from '@/utils/badges';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import {
    ArrowLeft,
    ExternalLink,
    MapPin,
    Package,
    Wallet,
    CheckCircle2,
} from 'lucide-vue-next';

const props = defineProps<{
    order: any;
}>();
</script>

<template>
    <Head :title="`Detail Order • ${formatDate(order.order_date)}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Detail Order • {{ order.customer?.name || 'Pelanggan' }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        <span class="capitalize">{{ formatDayName(order.order_date) }}</span>, {{ formatDate(order.order_date) }} • Tim {{ order.team?.name }}
                    </p>
                </div>
                <Link
                    :href="route('orders.index')"
                    class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-700"
                >
                    <ArrowLeft class="w-3.5 h-3.5" />
                    <span>Kembali ke Daftar Order</span>
                </Link>
            </div>
        </template>

        <div class="max-w-5xl mx-auto grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left: Customer, Full Address & Items -->
            <div class="lg:col-span-2 space-y-6">
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-sky-500">
                        <div class="flex items-center gap-2">
                            <MapPin class="w-4 h-4 text-sky-600" />
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Data Pembeli &amp; Alamat Lengkap Pengiriman
                            </h3>
                        </div>
                        <a
                            v-if="formatWhatsAppUrl(order.customer?.phone_normalized)"
                            :href="formatWhatsAppUrl(order.customer?.phone_normalized)!"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <span>Chat WA</span>
                            <ExternalLink class="w-3 h-3" />
                        </a>
                    </div>

                    <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div>
                            <div class="text-[11px] font-bold uppercase text-slate-400">Nama Pelanggan</div>
                            <div class="font-bold text-slate-900 mt-0.5 text-sm">{{ order.customer?.name || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase text-slate-400">No. HP / WhatsApp</div>
                            <div class="font-mono font-bold text-slate-800 mt-0.5 text-sm">{{ order.customer?.phone_normalized || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase text-slate-400">Provinsi</div>
                            <div class="font-semibold text-slate-800 mt-0.5">{{ order.customer?.province || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase text-slate-400">Kota / Kabupaten</div>
                            <div class="font-semibold text-slate-800 mt-0.5">{{ order.customer?.city || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase text-slate-400">Kecamatan</div>
                            <div class="font-semibold text-slate-800 mt-0.5">{{ order.customer?.subdistrict || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase text-slate-400">Kode Pos &amp; Usia</div>
                            <div class="font-semibold text-slate-800 mt-0.5">
                                {{ order.customer?.postal_code || '-' }}
                                <span v-if="order.customer?.age"> • {{ order.customer.age }} tahun</span>
                            </div>
                        </div>
                        <div class="sm:col-span-2 bg-slate-50 rounded-xl p-3.5 border border-slate-200">
                            <div class="text-[11px] font-bold uppercase text-slate-500">Alamat Lengkap</div>
                            <div class="text-slate-900 mt-1 leading-relaxed">{{ order.customer?.address_detail || 'Belum dilengkapi.' }}</div>
                        </div>
                        <div v-if="order.shipping_notes" class="sm:col-span-2 bg-amber-50 rounded-xl p-3.5 border border-amber-200 text-amber-900">
                            <div class="text-[11px] font-bold uppercase text-amber-700">Catatan Pengiriman</div>
                            <div class="mt-0.5">{{ order.shipping_notes }}</div>
                        </div>
                    </div>
                </div>

                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-indigo-600">
                        <div class="flex items-center gap-2">
                            <Package class="w-4 h-4 text-indigo-600" />
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Rincian Paket &amp; Ekspedisi
                            </h3>
                        </div>
                    </div>

                    <div class="p-5 space-y-4 text-xs">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="text-[10px] font-bold uppercase text-slate-400">CS &amp; Pengiklan</div>
                                <div class="font-bold text-slate-900 mt-1">CS: {{ order.cs?.name || '-' }}</div>
                                <div class="text-indigo-700 font-semibold mt-0.5">
                                    {{ order.advertiser_is_jd ? 'JD: ' : 'Adv: ' }}{{ order.advertiser?.name || 'Umum' }}
                                </div>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="text-[10px] font-bold uppercase text-slate-400">Ekspedisi, Bayar &amp; Resi</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center uppercase font-bold text-[11px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/90">
                                        {{ order.courier?.name || order.courier?.code || '-' }}
                                    </span>
                                    <PaymentMethodBadge
                                        :code="order.payment_method?.code"
                                        :name="order.payment_method?.name"
                                        size="xs"
                                    />
                                </div>
                                <a v-if="order.tracking_number" :href="order.tracking_url" target="_blank" class="inline-flex items-center gap-1 font-mono text-indigo-600 hover:underline mt-1">
                                    <span>{{ order.tracking_number }}</span>
                                    <ExternalLink class="w-3 h-3" />
                                </a>
                                <span v-else class="text-slate-400 italic block mt-1">Belum ada resi</span>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="text-[10px] font-bold uppercase text-slate-400">Status &amp; Closing</div>
                                <div class="mt-1">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                        :class="shippingStatusMeta(order.shipping_status).badgeClass"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(order.shipping_status).dotClass"></span>
                                        <span>{{ shippingStatusMeta(order.shipping_status).label }}</span>
                                    </span>
                                </div>
                                <div class="text-slate-600 font-mono mt-1">Tipe: {{ order.closing_type }} • Lead: {{ order.lead_source_code || '-' }}</div>
                            </div>
                        </div>

                        <div v-if="order.items?.length" class="border border-slate-200 rounded-xl overflow-hidden">
                            <table class="om-table">
                                <thead>
                                    <tr>
                                        <th class="px-4 py-2.5">Paket / SKU</th>
                                        <th class="px-4 py-2.5 text-center">Box</th>
                                        <th class="px-4 py-2.5 text-right">Omset</th>
                                        <th class="px-4 py-2.5 text-right">Tagihan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in order.items" :key="item.id">
                                        <td class="px-4 py-2.5">
                                            <ProductBrandBadges :label="item.item_label" display="full" size="xs" />
                                        </td>
                                        <td class="px-4 py-2.5 text-center font-mono">{{ formatBox(item.box_qty) }} Box</td>
                                        <td class="px-4 py-2.5 text-right font-mono">{{ formatFullCurrency(item.subtotal_revenue) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono text-slate-600">{{ formatFullCurrency(item.subtotal_cogs) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Financials & Follow Up Checklist -->
            <div class="space-y-6">
                <div class="bg-slate-900 text-white rounded-2xl p-5 shadow-lg space-y-3 text-xs">
                    <div class="flex items-center gap-2 text-indigo-300 font-extrabold uppercase tracking-wider">
                        <Wallet class="w-4 h-4" />
                        <span>Ringkasan Keuangan Order</span>
                    </div>
                    <div class="space-y-2 border-y border-white/10 py-3">
                        <template v-if="order.shipping_status === 'return'">
                            <div class="flex justify-between">
                                <span class="text-slate-400">Harga Jual / Omset (Return)</span>
                                <span class="font-mono text-slate-500 line-through">{{ formatFullCurrency(order.gross_revenue) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Tagihan HPP (Barang Kembali)</span>
                                <span class="font-mono text-emerald-300">Rp 0</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-rose-300 font-semibold">Biaya Return (2&times; Ongkir)</span>
                                <span class="font-mono font-bold text-rose-300">- {{ formatFullCurrency(Math.abs(Number(order.gross_profit || 0))) }}</span>
                            </div>
                            <div class="flex justify-between text-[11px]">
                                <span class="text-slate-400">Dasar Ongkir Paket</span>
                                <span class="font-mono text-slate-400">2 &times; {{ formatFullCurrency(order.shipping_cost) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Biaya {{ order.payment_method?.code || 'COD' }}</span>
                                <span class="font-mono text-emerald-300">Rp 0 (Tidak dikenakan)</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Promo / Biaya Lain</span>
                                <span class="font-mono text-emerald-300">Rp 0 (Tidak dikenakan)</span>
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Harga Jual / Omset</span>
                                <span class="font-mono font-bold">{{ formatFullCurrency(order.gross_revenue) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Tagihan HPP ({{ order.cogs_tier === 'entry_dealer' ? 'Entry Dealer (Upline)' : 'Tagihan JD' }})</span>
                                <span class="font-mono text-slate-300">- {{ formatFullCurrency(order.cogs_total) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Ongkir</span>
                                <span class="font-mono text-slate-300">- {{ formatFullCurrency(order.shipping_cost) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Biaya {{ order.payment_method?.code }}</span>
                                <span class="font-mono text-slate-300">- {{ formatFullCurrency(order.payment_fee_amount) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Promo / Biaya Lain</span>
                                <span class="font-mono text-slate-300">- {{ formatFullCurrency(order.promo_other_cost) }}</span>
                            </div>
                        </template>
                    </div>
                    <div>
                        <div class="text-slate-400">{{ order.shipping_status === 'return' ? 'Kerugian Return (2× Ongkir)' : 'Gross Profit Paket' }}</div>
                        <div class="text-2xl font-black font-mono mt-0.5" :class="order.gross_profit >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                            {{ formatFullCurrency(order.gross_profit) }}
                        </div>
                    </div>
                </div>

                <div class="om-panel p-5 space-y-3 text-xs">
                    <div class="font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-1.5">
                        <CheckCircle2 class="w-4 h-4 text-emerald-600" />
                        <span>Checklist CRM Order</span>
                    </div>
                    <div class="grid grid-cols-4 gap-1.5 font-mono text-center">
                        <div class="p-2 rounded-xl border" :class="order.checklist?.crm_order_at ? 'bg-blue-600 text-white border-blue-600 font-bold' : 'bg-slate-50 text-slate-400 border-slate-200'">
                            O
                        </div>
                        <div class="p-2 rounded-xl border" :class="order.checklist?.crm_repeat_at ? 'bg-emerald-600 text-white border-emerald-600 font-bold' : 'bg-slate-50 text-slate-400 border-slate-200'">
                            R
                        </div>
                        <div class="p-2 rounded-xl border" :class="order.checklist?.crm_fu_at ? 'bg-amber-500 text-white border-amber-500 font-bold' : 'bg-slate-50 text-slate-400 border-slate-200'">
                            F
                        </div>
                        <div class="p-2 rounded-xl border" :class="order.checklist?.crm_fu_db_at ? 'bg-purple-600 text-white border-purple-600 font-bold' : 'bg-slate-50 text-slate-400 border-slate-200'">
                            F-DB
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
