<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Crown, ExternalLink, ShoppingBag, TrendingUp, Users, X } from 'lucide-vue-next';
import { calcAvgPerOrder, calcRatioPercent, formatBox } from '@/utils/number';
import { formatFullCurrency } from '@/utils/chart';
import { roasBadgeClass } from '@/utils/performance';
import { useEscapeKey } from '@/composables/useEscapeKey';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';

const props = defineProps<{
    team: any | null;
    startDate: string;
    endDate: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

useEscapeKey(() => {
    if (props.team) {
        emit('close');
    }
});
</script>

<template>
    <div
        v-if="team"
        @click.self="emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 backdrop-blur-xs p-3 sm:p-5"
    >
        <div class="bg-white w-full max-w-3xl max-h-[90vh] flex flex-col rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
            <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-start justify-between gap-4 shrink-0">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="h-11 w-11 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-100 flex items-center justify-center font-black text-base shrink-0">
                        {{ (team.team_name || 'T').charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base sm:text-lg font-extrabold text-white tracking-tight">
                                {{ team.team_name }}
                            </h3>
                            <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-slate-100 text-[10px] font-mono font-bold">
                                {{ team.team_code }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-200 ring-1 ring-amber-400/30 text-[10px] font-extrabold">
                                <Crown class="w-3 h-3" />
                                <span>Dealer: {{ team.leader_name }}</span>
                            </span>
                        </div>
                        <p class="text-xs text-slate-300 mt-1.5">
                            Periode <span class="font-semibold text-white">{{ startDate }}</span> s/d <span class="font-semibold text-white">{{ endDate }}</span>
                            &bull; Ringkasan agregat performa tim operasional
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
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omset Tim</span>
                            <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                                <ShoppingBag class="w-4 h-4" />
                            </div>
                        </div>
                        <div class="text-xl font-black font-mono text-slate-900">{{ formatFullCurrency(team.gross_revenue) }}</div>
                        <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                            <span class="font-bold text-slate-700">{{ team.total_orders }} Order ({{ formatBox(team.total_box) }} Box)</span>
                            <span class="font-mono text-slate-500">{{ formatFullCurrency(calcAvgPerOrder(team.gross_revenue, team.total_orders)) }}/ord</span>
                        </div>
                        <BoxStatusPills
                            :delivered="team.delivered_box"
                            :in-process="team.in_process_box"
                            :returned="team.return_box"
                            compact
                        />
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Spend Iklan &amp; ROAS</span>
                            <span
                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                :class="roasBadgeClass(team.roas)"
                            >
                                ROAS {{ team.roas }}x
                            </span>
                        </div>
                        <div class="text-xl font-black font-mono text-amber-700">{{ formatFullCurrency(team.ad_spend_total) }}</div>
                        <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                            <span class="text-slate-500">Avg CPL</span>
                            <span class="font-mono font-bold text-slate-800">{{ formatFullCurrency(team.cpl || 0) }}</span>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl border p-4 shadow-2xs space-y-2.5"
                        :class="team.is_profitable
                            ? 'border-emerald-200 bg-gradient-to-br from-white to-emerald-50/60'
                            : 'border-rose-200 bg-gradient-to-br from-white to-rose-50/60'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Net Untung / Buntung</span>
                            <div class="p-2 rounded-xl" :class="team.is_profitable ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'">
                                <TrendingUp class="w-4 h-4" />
                            </div>
                        </div>
                        <div class="text-xl font-black font-mono" :class="team.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                            {{ formatFullCurrency(team.net_profit_after_ads) }}
                        </div>
                        <div class="pt-2 border-t flex items-center justify-between text-xs" :class="team.is_profitable ? 'border-emerald-100' : 'border-rose-100'">
                            <span class="text-slate-600">GP: <strong class="font-mono">{{ formatFullCurrency(team.gross_profit) }}</strong></span>
                            <span class="font-bold" :class="team.return_rate > 5 ? 'text-rose-600' : 'text-slate-600'">
                                Retur {{ team.return_rate }}%
                            </span>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-slate-800">Rasio Efisiensi &amp; Kesehatan Tim</span>
                        <div class="flex flex-wrap items-center gap-4 text-[11px] font-semibold">
                            <span class="text-amber-700">
                                Porsi Spend: {{ calcRatioPercent(team.ad_spend_total, team.gross_revenue) }}%
                            </span>
                            <span :class="team.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                Net Margin: {{ calcRatioPercent(team.net_profit_after_ads, team.gross_revenue) }}%
                            </span>
                            <span :class="team.return_rate > 5 ? 'text-rose-600' : 'text-emerald-700'">
                                Status Retur: {{ team.return_rate > 5 ? 'Perlu Evaluasi (> 5%)' : 'Sehat (<= 5%)' }}
                            </span>
                        </div>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden flex">
                        <div
                            class="h-full bg-amber-500 transition-all duration-300"
                            :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(team.ad_spend_total, team.gross_revenue))) + '%' }"
                        ></div>
                        <div
                            v-if="team.net_profit_after_ads > 0"
                            class="h-full bg-emerald-500 transition-all duration-300"
                            :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(team.net_profit_after_ads, team.gross_revenue))) + '%' }"
                        ></div>
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 bg-white border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0">
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('performance.members', { team_id: team.team_id, start_date: startDate, end_date: endDate })"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition shadow-xs"
                    >
                        <ExternalLink class="w-3.5 h-3.5" />
                        <span>Scorecard CS Tim Ini</span>
                    </Link>
                    <Link
                        :href="route('teams.show', team.team_id)"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-50 border border-slate-200 hover:bg-slate-100 transition"
                    >
                        <Users class="w-3.5 h-3.5" />
                        <span>Kelola Anggota Tim</span>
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

