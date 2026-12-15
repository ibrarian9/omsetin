<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Crown, ExternalLink, ShoppingBag, Users, X } from 'lucide-vue-next';
import { calcAvgPerOrder, calcRatioPercent, formatBox, formatPv } from '@/utils/number';
import { formatFullCurrency } from '@/utils/chart';
import {
    cogsTierLabel,
    formatHandlingMode,
    modalRoleLabel,
    roasBadgeClass,
} from '@/utils/performance';
import { useEscapeKey } from '@/composables/useEscapeKey';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';

const props = defineProps<{
    adv: any | null;
    startDate: string;
    endDate: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

useEscapeKey(() => {
    if (props.adv) {
        emit('close');
    }
});
</script>

<template>
    <div
        v-if="adv"
        @click.self="emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 backdrop-blur-xs p-3 sm:p-5"
    >
        <div class="bg-white w-full max-w-5xl max-h-[90vh] flex flex-col rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
            <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-start justify-between gap-4 shrink-0">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="h-11 w-11 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-100 flex items-center justify-center font-black text-base shrink-0">
                        {{ (adv.name || 'A').charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base sm:text-lg font-extrabold text-white tracking-tight">
                                {{ adv.name }}
                            </h3>
                            <span
                                v-if="adv.is_leader || adv.team_role === 'leader'"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-200 ring-1 ring-amber-400/30 text-[10px] font-extrabold uppercase"
                            >
                                <Crown class="w-3 h-3" />
                                <span>Dealer</span>
                            </span>
                            <span
                                v-else
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold"
                                :class="adv.is_junior_dealer ? 'bg-emerald-400/20 text-emerald-200 ring-1 ring-emerald-400/30' : 'bg-white/15 text-slate-100'"
                            >
                                {{ modalRoleLabel(false, adv.is_junior_dealer) }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-slate-100 text-[10px] font-bold">
                                {{ formatHandlingMode(adv.handling_mode) }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full bg-indigo-500/25 text-indigo-100 ring-1 ring-indigo-400/30 text-[10px] font-bold">
                                {{ cogsTierLabel(adv.cogs_tier) }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-300 mt-1.5">
                            Periode <span class="font-semibold text-white">{{ startDate }}</span> s/d <span class="font-semibold text-white">{{ endDate }}</span>
                            &bull; Ringkasan performa iklan &amp; kontribusi {{ adv.cs_details?.length || 0 }} CS penangan
                        </p>
                    </div>
                </div>

                <button
                    @click="emit('close')"
                    type="button"
                    title="Tutup (Esc)"
                    class="p-1.5 rounded-xl text-slate-300 hover:text-white hover:bg-white/10 transition cursor-pointer shrink-0"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-6 space-y-5 overflow-y-auto flex-1 bg-slate-50/60">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omset &amp; Volume Closing</span>
                            <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                                <ShoppingBag class="w-4 h-4" />
                            </div>
                        </div>
                        <div class="text-xl font-black font-mono text-slate-900">
                            {{ formatFullCurrency(adv.gross_revenue) }}
                        </div>
                        <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 text-xs">
                            <div>
                                <div class="text-[10px] text-slate-400 font-semibold uppercase">Total Closing</div>
                                <div class="font-bold text-slate-800 mt-0.5">
                                    {{ adv.total_orders }} Order
                                    <span class="text-indigo-600">({{ formatBox(adv.total_box) }} Box)</span>
                                </div>
                                <div class="text-[11px] font-bold font-mono text-violet-700 mt-0.5">
                                    {{ formatPv(adv.total_pv || 0) }} PV
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-[10px] text-slate-400 font-semibold uppercase">Rata-rata / Order</div>
                                <div class="font-mono font-bold text-slate-800 mt-0.5">
                                    {{ formatFullCurrency(calcAvgPerOrder(adv.gross_revenue, adv.total_orders)) }}
                                </div>
                            </div>
                        </div>
                        <BoxStatusPills
                            :delivered="adv.delivered_box"
                            :in-process="adv.in_process_box"
                            :returned="adv.return_box"
                            compact
                        />
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Efisiensi Iklan &amp; Leads</span>
                            <span
                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                :class="roasBadgeClass(adv.roas)"
                            >
                                ROAS {{ adv.roas }}x
                            </span>
                        </div>
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-xl font-black font-mono text-amber-700">
                                {{ formatFullCurrency(adv.ad_spend) }}
                            </div>
                            <span class="text-[11px] font-semibold text-sky-700">
                                {{ adv.total_chats }} Chat
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 text-xs">
                            <div>
                                <div class="text-[10px] text-slate-400 font-semibold uppercase">Dasar + PPN</div>
                                <div class="font-mono text-[11px] font-semibold text-slate-700 mt-0.5">
                                    {{ formatFullCurrency(adv.ad_spend_before_tax || 0) }} + {{ formatFullCurrency(adv.ad_tax_amount || 0) }}
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-[10px] text-slate-400 font-semibold uppercase">CPL &amp; Closing Rate</div>
                                <div class="font-mono text-[11px] font-bold text-slate-800 mt-0.5">
                                    {{ formatFullCurrency(adv.cpl) }} &bull; {{ adv.closing_rate ?? 0 }}%
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl border p-4 shadow-2xs space-y-3"
                        :class="adv.is_profitable
                            ? 'border-emerald-200 bg-gradient-to-br from-white to-emerald-50/60'
                            : 'border-rose-200 bg-gradient-to-br from-white to-rose-50/60'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Net Untung / Buntung</span>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase"
                                :class="adv.is_profitable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
                            >
                                {{ adv.is_profitable ? 'Profit Positif' : 'Defisit' }}
                            </span>
                        </div>
                        <div
                            class="text-xl font-black font-mono"
                            :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'"
                        >
                            {{ formatFullCurrency(adv.net_profit) }}
                        </div>
                        <div class="grid grid-cols-2 gap-2 pt-2 border-t text-xs" :class="adv.is_profitable ? 'border-emerald-100' : 'border-rose-100'">
                            <div>
                                <div class="text-[10px] text-slate-500 font-semibold uppercase">Gross Profit</div>
                                <div class="font-mono font-bold text-slate-800 mt-0.5">{{ formatFullCurrency(adv.gross_profit) }}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-[10px] text-slate-500 font-semibold uppercase">Margin &amp; Retur</div>
                                <div class="font-mono font-bold mt-0.5">
                                    <span :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                        {{ calcRatioPercent(adv.net_profit, adv.gross_revenue) }}%
                                    </span>
                                    <span class="text-slate-400 mx-1">&bull;</span>
                                    <span :class="(adv.return_rate || 0) > 5 ? 'text-rose-600' : 'text-slate-600'">
                                        {{ adv.return_rate || 0 }}% retur
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-slate-800">Rasio Efisiensi terhadap Omset Penjualan</span>
                        <div class="flex flex-wrap items-center gap-4 text-[11px] font-semibold">
                            <span class="inline-flex items-center gap-1.5 text-amber-700">
                                <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                Spend Iklan: {{ calcRatioPercent(adv.ad_spend, adv.gross_revenue) }}%
                            </span>
                            <span class="inline-flex items-center gap-1.5" :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                <span class="w-2.5 h-2.5 rounded-full" :class="adv.is_profitable ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                Net Profit: {{ calcRatioPercent(adv.net_profit, adv.gross_revenue) }}%
                            </span>
                            <span class="inline-flex items-center gap-1.5 text-slate-600">
                                <span class="w-2.5 h-2.5 rounded-full bg-slate-300"></span>
                                Retur: {{ adv.return_orders || 0 }} dari {{ adv.total_orders }} order
                            </span>
                        </div>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden flex">
                        <div
                            class="h-full bg-amber-500 transition-all duration-300"
                            :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(adv.ad_spend, adv.gross_revenue))) + '%' }"
                        ></div>
                        <div
                            v-if="adv.net_profit > 0"
                            class="h-full bg-emerald-500 transition-all duration-300"
                            :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(adv.net_profit, adv.gross_revenue))) + '%' }"
                        ></div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                    <div class="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <Users class="w-4 h-4 text-indigo-600" />
                            <span class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                                Rincian Kontribusi CS Penangan ({{ adv.cs_details?.length || 0 }} CS)
                            </span>
                        </div>
                        <span class="text-[11px] text-slate-500 font-medium">Porsi omset &amp; profit kotor per CS</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="om-table">
                            <thead>
                                <tr>
                                    <th class="px-4 py-3">Nama CS</th>
                                    <th class="px-4 py-3 text-center">Order &amp; Box</th>
                                    <th class="px-4 py-3 text-center">Retur</th>
                                    <th class="px-4 py-3 text-right">Omset &amp; Gross Profit</th>
                                    <th class="px-4 py-3 text-center">Margin</th>
                                    <th class="px-4 py-3 w-44">Porsi Omset</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="cs in (adv.cs_details || [])" :key="cs.cs_user_id">
                                    <td class="px-4 py-3.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-bold text-slate-900">{{ cs.name }}</span>
                                            <span class="text-[11px] font-mono text-slate-400">({{ cs.cs_code }})</span>
                                            <span v-if="cs.is_self_cs" class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 text-[10px] font-bold">
                                                Adv + CS Mandiri
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ cs.total_orders }} Order</div>
                                        <div class="text-xs font-bold text-indigo-600">{{ formatBox(cs.total_box) }} Box</div>
                                        <BoxStatusPills
                                            :delivered="cs.delivered_box"
                                            :in-process="cs.in_process_box"
                                            :returned="cs.return_box"
                                            compact
                                            align="center"
                                            class="mt-1"
                                        />
                                    </td>
                                    <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-xs font-bold"
                                            :class="cs.return_orders > 0 ? 'bg-rose-50 text-rose-700' : 'text-slate-400'"
                                        >
                                            {{ cs.return_orders }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ formatFullCurrency(cs.gross_revenue) }}</div>
                                        <div class="text-xs font-bold text-emerald-600 mt-0.5">GP {{ formatFullCurrency(cs.gross_profit) }}</div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center font-mono font-bold text-emerald-700 whitespace-nowrap">
                                        {{ cs.product_margin_percent }}%
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="flex items-center gap-2">
                                            <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                                                <div
                                                    class="h-full rounded-full bg-indigo-600 transition-all duration-300"
                                                    :style="{ width: Math.min(100, Math.max(0, cs.share_percent || 0)) + '%' }"
                                                ></div>
                                            </div>
                                            <span class="w-12 text-right font-mono text-xs font-bold text-indigo-700">
                                                {{ cs.share_percent }}%
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!adv.cs_details || adv.cs_details.length === 0">
                                    <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                                        Belum ada order closing CS untuk advertiser ini pada periode filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 bg-white border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 shrink-0">
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('orders.index', { advertiser_id: adv.user_id, start_date: startDate, end_date: endDate })"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition shadow-xs"
                    >
                        <ExternalLink class="w-3.5 h-3.5" />
                        <span>Lihat Daftar Order Pengiklan Ini</span>
                    </Link>
                    <Link
                        :href="route('performance.members', { start_date: startDate, end_date: endDate })"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-50 border border-slate-200 hover:bg-slate-100 transition"
                    >
                        <Users class="w-3.5 h-3.5" />
                        <span>Buka Scorecard CS</span>
                    </Link>
                </div>
                <button
                    @click="emit('close')"
                    type="button"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-100 transition cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
    </div>
</template>

