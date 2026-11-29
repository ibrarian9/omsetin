<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, Deferred, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { TrendingUp, TrendingDown, ExternalLink } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox } from '@/utils/number';
import {
    formatShortChartDate,
    formatFullCurrency,
    chartLegendOptions,
    chartTooltipOptions,
    currencyYAxisOptions,
    categoryXAxisOptions,
    baseChartLayoutPadding,
} from '@/utils/chart';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import SortableTh from '@/Components/SortableTh.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import AsyncInteractiveChart from '@/Components/AsyncInteractiveChart.vue';
import { useServerTableSort } from '@/composables/useServerTableSort';

const props = defineProps<{
    summary: any;
    dailyTrend?: any[];
    recentOrders: any;
    filters: {
        start_date: string;
        end_date: string;
        team_id: string;
        per_page?: number;
        sort_by?: string;
        sort_dir?: 'asc' | 'desc';
    };
    activeTeam: any;
}>();

const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const perPage = ref<number>(Number(props.filters.per_page || 20));

const { sortBy, sortDir, handleSort, syncFromFilters } = useServerTableSort(
    props.filters.sort_by || 'order_date',
    props.filters.sort_dir === 'asc' ? 'asc' : 'desc',
    ['shipping_status'],
    () => applyTableReload()
);

watch(
    () => props.filters,
    (f) => {
        if (!f) return;
        startDate.value = f.start_date;
        endDate.value = f.end_date;
        perPage.value = Number(f.per_page || 20);
        syncFromFilters(f.sort_by, f.sort_dir);
    },
    { deep: true }
);

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

function buildQueryParams() {
    return {
        start_date: startDate.value,
        end_date: endDate.value,
        per_page: perPage.value,
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
    };
}

function applyFilter() {
    router.get(route('dashboard'), buildQueryParams(), {
        only: ['summary', 'dailyTrend', 'recentOrders', 'filters'],
        preserveState: true,
        preserveScroll: true,
    });
}

function applyTableReload() {
    router.get(route('dashboard'), buildQueryParams(), {
        only: ['recentOrders', 'filters'],
        preserveState: true,
        preserveScroll: true,
    });
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyTableReload();
}

const trendChartConfig = computed(() => {
    const labels = (props.dailyTrend || []).map(d => formatShortChartDate(d.date));
    const profitData = (props.dailyTrend || []).map(d => Number(d.gross_profit || 0));
    const spendData = (props.dailyTrend || []).map(d => Number(d.ad_spend || 0));
    const netData = (props.dailyTrend || []).map(d => Number(d.net_profit || 0));

    return {
        data: {
            labels,
            datasets: [
                {
                    label: 'Gross Profit',
                    data: profitData,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 2,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                    tension: 0.3,
                    fill: false,
                },
                {
                    label: 'Spend Iklan + PPN',
                    data: spendData,
                    borderColor: '#f43f5e',
                    backgroundColor: 'rgba(244, 63, 94, 0.1)',
                    borderWidth: 2,
                    borderDash: [5, 4],
                    pointRadius: 3,
                    pointHoverRadius: 6,
                    tension: 0.3,
                    fill: false,
                },
                {
                    label: 'Net Untung/Buntung',
                    data: netData,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.14)',
                    borderWidth: 3,
                    pointRadius: 4,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#4f46e5',
                    tension: 0.3,
                    fill: true,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: baseChartLayoutPadding(),
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: chartLegendOptions('top'),
                tooltip: chartTooltipOptions(),
            },
            scales: {
                y: currencyYAxisOptions('left'),
                x: categoryXAxisOptions(),
            },
        },
    };
});
</script>

<template>
    <Head title="Dashboard Keuangan & Spend Iklan" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Dashboard Eksekutif {{ activeTeam ? `- ${activeTeam.name}` : '• Konsolidasi Seluruh Tim' }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Monitoring Laba-Rugi, Pacing Spend Iklan Harian, dan Performa Closing Real-Time
                    </p>
                </div>

                <!-- Date Range Filter (Meta Dashboard Style) -->
                <div class="flex items-center">
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        align="right"
                        @apply="applyFilter"
                    />
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- 1. Untung vs Buntung Headline Alert -->
            <div
                :class="summary.is_profitable_after_ads ? 'bg-gradient-to-r from-emerald-600 to-teal-700 text-white' : 'bg-gradient-to-r from-rose-600 to-red-700 text-white'"
                class="rounded-2xl p-6 shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-4"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-white/20 backdrop-blur-md ring-1 ring-inset ring-white/30 shadow-xs hover:bg-white/25 transition-all cursor-default select-none"
                        >
                            <span class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75" :class="summary.is_profitable_after_ads ? 'bg-emerald-300' : 'bg-rose-300'"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2" :class="summary.is_profitable_after_ads ? 'bg-emerald-200' : 'bg-rose-200'"></span>
                            </span>
                            <TrendingUp v-if="summary.is_profitable_after_ads" class="w-4 h-4 shrink-0" />
                            <TrendingDown v-else class="w-4 h-4 shrink-0" />
                            <span>{{ summary.is_profitable_after_ads ? 'Performa Untung' : 'Performa Buntung' }}</span>
                        </span>
                        <span class="text-xs opacity-90">Periode: {{ summary.period.start_date }} s/d {{ summary.period.end_date }}</span>
                    </div>
                    <div class="mt-2 text-3xl font-black tracking-tight">
                        {{ formatCurrency(summary.net_profit_after_ads) }}
                    </div>
                    <p class="text-sm opacity-90 mt-1">
                        Laba bersih setelah dipotong biaya HPP, Ongkir, Biaya COD, Promo, dan Biaya Iklan (+PPN).
                    </p>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-white/10 backdrop-blur-md p-4 rounded-xl text-center">
                    <div>
                        <div class="text-xs opacity-80">Gross Profit</div>
                        <div class="text-sm font-bold">{{ formatCurrency(summary.gross_profit) }}</div>
                    </div>
                    <div>
                        <div class="text-xs opacity-80">Spend Iklan + PPN</div>
                        <div class="text-sm font-bold">{{ formatCurrency(summary.ad_spend_total) }}</div>
                    </div>
                    <div>
                        <div class="text-xs opacity-80">ROAS Iklan</div>
                        <div class="text-sm font-bold">{{ summary.roas }}x</div>
                    </div>
                </div>
            </div>

            <!-- 2. KPI Cards Grid -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="om-kpi-card border-t-indigo-500">
                    <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total Omset</div>
                    <div class="text-2xl font-extrabold font-mono text-slate-900 mt-2">{{ formatCurrency(summary.gross_revenue) }}</div>
                    <div class="text-xs text-slate-500 mt-2 pt-2 border-t border-slate-100">HPP: <span class="font-mono font-semibold text-slate-700">{{ formatCurrency(summary.cogs_total) }}</span></div>
                </div>

                <div class="om-kpi-card border-t-amber-500">
                    <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total Spend Iklan + PPN</div>
                    <div class="text-2xl font-extrabold font-mono text-amber-700 mt-2">{{ formatCurrency(summary.ad_spend_total) }}</div>
                    <div class="text-xs text-slate-500 mt-2 pt-2 border-t border-slate-100">
                        Harian: {{ formatCurrency(summary.ad_spend_before_tax || 0) }} • +PPN {{ formatCurrency(summary.ad_tax_total || 0) }}
                    </div>
                </div>

                <div class="om-kpi-card border-t-violet-500">
                    <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total Box Terjual</div>
                    <div class="text-2xl font-extrabold text-indigo-600 mt-2">{{ formatBox(summary.total_box) }} Box</div>
                    <div class="text-xs text-slate-500 mt-2 pt-2 border-t border-slate-100">{{ summary.total_orders }} Transaksi / <strong class="text-emerald-700">{{ summary.delivered_orders }} Terkirim</strong></div>
                </div>

                <div class="om-kpi-card border-t-sky-500">
                    <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">Leads &amp; Biaya / Chat • CPL</div>
                    <div class="text-2xl font-extrabold font-mono text-slate-900 mt-2">{{ formatCurrency(summary.cpl) }}</div>
                    <div class="text-xs text-slate-500 mt-2 pt-2 border-t border-slate-100">{{ summary.total_chats }} Total Chat • CR: <strong>{{ summary.closing_rate }}%</strong></div>
                </div>
            </div>

            <!-- Secondary Metrics Row -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="om-card-tile bg-white shadow-2xs border-slate-300/80">
                    <div class="text-xs font-semibold text-slate-500">Biaya Ongkir Total</div>
                    <div class="text-lg font-extrabold font-mono text-slate-800 mt-1">{{ formatCurrency(summary.shipping_total) }}</div>
                </div>
                <div class="om-card-tile bg-white shadow-2xs border-slate-300/80">
                    <div class="text-xs font-semibold text-slate-500">Biaya COD &amp; CC 3,33%</div>
                    <div class="text-lg font-extrabold font-mono text-slate-800 mt-1">{{ formatCurrency(summary.cod_cc_fee_total) }}</div>
                </div>
                <div class="om-card-tile bg-white shadow-2xs border-slate-300/80">
                    <div class="text-xs font-semibold text-slate-500">Rasio Return &amp; Kerugian</div>
                    <div class="text-lg font-extrabold font-mono text-rose-600 mt-1">
                        {{ summary.return_rate }}% ({{ formatCurrency(summary.return_loss_total) }})
                    </div>
                </div>
                <div class="om-card-tile bg-white shadow-2xs border-slate-300/80">
                    <div class="text-xs font-semibold text-slate-500">Piutang COD Tertahan</div>
                    <div class="text-lg font-extrabold font-mono text-amber-600 mt-1">{{ formatCurrency(summary.pending_payout_total) }}</div>
                </div>
            </div>

            <!-- 3. Chart: Trend Untung/Buntung Harian -->
            <div class="om-panel p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4 pb-3 border-b border-slate-200">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Grafik Laba Kotor vs Spend Iklan Harian</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Arahkan kursor pada titik tanggal untuk melihat rincian nominal Rupiah per hari</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-slate-600 bg-slate-100 border border-slate-200 px-3 py-1 rounded-full w-fit">
                            {{ formatDate(summary.period.start_date) }} - {{ formatDate(summary.period.end_date) }}
                        </span>
                        <ChartModeToggle />
                    </div>
                </div>
                <div class="h-80 w-full">
                    <Deferred data="dailyTrend">
                        <template #fallback>
                            <div class="h-full w-full rounded-xl bg-slate-50 border border-slate-200/80 animate-pulse flex items-center justify-center text-xs text-slate-400">
                                Memuat tren laba-rugi harian...
                            </div>
                        </template>
                        <AsyncInteractiveChart
                            v-if="dailyTrend && dailyTrend.length > 0"
                            type="line"
                            :data="trendChartConfig.data"
                            :options="trendChartConfig.options"
                        />
                        <div v-else class="flex items-center justify-center h-full text-slate-400 text-xs">
                            Belum ada data tren harian pada rentang tanggal ini.
                        </div>
                    </Deferred>
                </div>
            </div>

            <!-- 4. Transaksi Terbaru -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Daftar Transaksi Terbaru</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Order yang masuk ke sistem (tampil {{ perPage }} data/halaman)</p>
                    </div>
                    <Link
                        :href="route('orders.index')"
                        class="text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 px-3 py-1.5 rounded-xl transition w-fit"
                    >
                        Buka Menu Daftar Order Lengkap &rarr;
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <SortableTh label="Hari & Tanggal" column="order_date" :sort-by="sortBy" :sort-dir="sortDir" @sort="handleSort" />
                                <th class="px-4 py-3.5">Resi Ekspedisi</th>
                                <th class="px-4 py-3.5">CS &amp; Tim</th>
                                <th class="px-4 py-3.5">Pelanggan</th>
                                <th class="px-4 py-3.5">Kurir &amp; Bayar</th>
                                <SortableTh label="Omset" column="gross_revenue" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <SortableTh label="Gross Profit" column="gross_profit" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <SortableTh label="Status" column="shipping_status" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="order in (recentOrders.data || [])" :key="order.id">
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 capitalize">{{ formatDayName(order.order_date) }}</div>
                                    <div class="text-xs text-slate-500">{{ formatDate(order.order_date) }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <a
                                        v-if="order.tracking_number"
                                        :href="order.tracking_url"
                                        target="_blank"
                                        class="text-xs text-indigo-600 hover:text-indigo-800 flex items-center gap-1 font-mono transition"
                                    >
                                        <span>{{ order.tracking_number }}</span>
                                        <ExternalLink class="w-3 h-3 shrink-0" />
                                    </a>
                                    <span v-else class="text-xs text-slate-400 italic">Belum ada resi</span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-semibold text-slate-900">{{ order.cs?.name }}</div>
                                    <div class="text-xs text-slate-500">{{ order.team?.name }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-medium text-slate-900">{{ order.customer?.name }}</div>
                                    <div class="text-xs text-slate-400 font-mono">{{ order.customer?.phone_normalized }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="uppercase text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200">
                                            {{ order.courier?.code }}
                                        </span>
                                        <span class="uppercase text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-200">
                                            {{ order.payment_method?.code }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-semibold text-slate-900 font-mono whitespace-nowrap">
                                    {{ formatCurrency(order.gross_revenue) }}
                                </td>
                                <td class="px-4 py-3.5 text-right font-bold font-mono whitespace-nowrap" :class="order.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                    {{ formatCurrency(order.gross_profit) }}
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        :class="{
                                            'bg-emerald-50 text-emerald-800 ring-emerald-600/30': order.shipping_status === 'terkirim',
                                            'bg-amber-50 text-amber-800 ring-amber-600/30': order.shipping_status === 'dalam_proses',
                                            'bg-sky-50 text-sky-800 ring-sky-600/30': order.shipping_status === 'proses_cair',
                                            'bg-rose-50 text-rose-800 ring-rose-600/30': order.shipping_status === 'return',
                                            'bg-orange-50 text-orange-800 ring-orange-600/30': order.shipping_status === 'bermasalah',
                                        }"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-bold rounded-full capitalize ring-1 ring-inset"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full"
                                            :class="{
                                                'bg-emerald-500': order.shipping_status === 'terkirim',
                                                'bg-amber-500 animate-pulse': order.shipping_status === 'dalam_proses',
                                                'bg-sky-500': order.shipping_status === 'proses_cair',
                                                'bg-rose-500': order.shipping_status === 'return',
                                                'bg-orange-500': order.shipping_status === 'bermasalah',
                                            }"
                                        ></span>
                                        <span>{{ order.shipping_status.replace('_', ' ') }}</span>
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!recentOrders?.data || recentOrders.data.length === 0">
                                <td colspan="8" class="text-center py-10 text-slate-400">
                                    Belum ada data transaksi untuk filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="server"
                    :from="recentOrders?.from"
                    :to="recentOrders?.to"
                    :total="recentOrders?.total || 0"
                    :per-page="perPage"
                    :links="recentOrders?.links || []"
                    item-label="transaksi"
                    @update:per-page="handlePerPageChange"
                />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
