<script setup lang="ts">
import { ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Head, router } from '@inertiajs/vue3';
import { formatDateTime as formatWibDateTime } from '@/utils/date';
import {
    Activity,
    ShieldCheck,
    ShoppingBag,
    Wallet,
    Search,
    Eye,
    RotateCcw,
    Monitor,
    SlidersHorizontal,
} from 'lucide-vue-next';
import { useDebouncedCallback } from '@/composables/useDebounce';

const props = defineProps<{
    logs: any;
    stats: {
        totalLogs: number;
        authCount: number;
        orderCount: number;
        financeAdsCount: number;
    };
    actors: Array<{ user_id: number; actor_name: string; actor_email?: string; actor_role?: string }>;
    filters: {
        team_id?: number | null;
        category?: string;
        user_id?: string | number;
        search?: string;
        start_date?: string;
        end_date?: string;
        per_page?: number;
    };
}>();

const category = ref(props.filters.category || '');
const userId = ref(props.filters.user_id || '');
const search = ref(props.filters.search || '');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const perPage = ref(props.filters.per_page || 20);
const selectedLog = ref<any | null>(null);
const showMobileFilters = ref(false);
const debouncedSearch = useDebouncedCallback(() => applyFilter(), 350);

watch(
    () => props.filters,
    (f) => {
        category.value = f.category || '';
        userId.value = f.user_id || '';
        search.value = f.search || '';
        startDate.value = f.start_date || '';
        endDate.value = f.end_date || '';
        perPage.value = f.per_page || 20;
    },
    { deep: true }
);

function applyFilter() {
    router.get(
        route('activity-logs.index'),
        {
            category: category.value || undefined,
            user_id: userId.value || undefined,
            search: search.value || undefined,
            start_date: startDate.value || undefined,
            end_date: endDate.value || undefined,
            per_page: perPage.value,
        },
        { preserveState: true, preserveScroll: true }
    );
}

function resetFilter() {
    category.value = '';
    userId.value = '';
    search.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = 20;
    applyFilter();
}

function onPerPageChange(val: number) {
    perPage.value = val;
    applyFilter();
}

function categoryMeta(cat: string) {
    switch (cat) {
        case 'auth':
            return { label: 'Login & Sesi', cls: 'bg-sky-50 text-sky-700 ring-sky-200' };
        case 'order':
            return { label: 'Order & Closing', cls: 'bg-indigo-50 text-indigo-700 ring-indigo-200' };
        case 'cs_report':
            return { label: 'Chat & FU CS', cls: 'bg-teal-50 text-teal-700 ring-teal-200' };
        case 'ads':
            return { label: 'Spend Iklan', cls: 'bg-amber-50 text-amber-800 ring-amber-200' };
        case 'finance':
            return { label: 'Keuangan & COD', cls: 'bg-emerald-50 text-emerald-700 ring-emerald-200' };
        case 'team':
            return { label: 'Tim & Status JD', cls: 'bg-violet-50 text-violet-700 ring-violet-200' };
        case 'profile':
            return { label: 'Profil & Password', cls: 'bg-slate-100 text-slate-700 ring-slate-300' };
        case 'ai_setting':
            return { label: 'Konfigurasi AI', cls: 'bg-purple-50 text-purple-700 ring-purple-200' };
        default:
            return { label: cat, cls: 'bg-slate-100 text-slate-700 ring-slate-200' };
    }
}

function formatDateTime(ts?: string): string {
    return formatWibDateTime(ts, true);
}
</script>

<template>
    <Head title="Log Aktivitas & Audit Tim" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Log Aktivitas &amp; Audit Jejak Tim
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Pencatatan lengkap siapa yang login, menginput order, mengubah status, mencatat spend iklan, dan transaksi keuangan per tim
                    </p>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- KPI Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="om-kpi-card border-t-indigo-600 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Aktivitas</div>
                        <div class="text-2xl font-black font-mono text-slate-900 mt-1">{{ stats.totalLogs.toLocaleString('id-ID') }}</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-indigo-50 text-indigo-600">
                        <Activity class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-sky-500 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Login &amp; Autentikasi</div>
                        <div class="text-2xl font-black font-mono text-sky-700 mt-1">{{ stats.authCount.toLocaleString('id-ID') }}</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50 text-sky-600">
                        <ShieldCheck class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-violet-500 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Input &amp; Ubah Order</div>
                        <div class="text-2xl font-black font-mono text-violet-700 mt-1">{{ stats.orderCount.toLocaleString('id-ID') }}</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-violet-50 text-violet-600">
                        <ShoppingBag class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Spend &amp; Keuangan</div>
                        <div class="text-2xl font-black font-mono text-emerald-700 mt-1">{{ stats.financeAdsCount.toLocaleString('id-ID') }}</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600">
                        <Wallet class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Filter Bar (Drawer di Mobile + 1 Baris Auto-Filter di Desktop) -->
            <div class="om-panel p-4 space-y-3">
                <div class="flex items-center gap-2 md:hidden">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                        <input
                            v-model="search"
                            @input="debouncedSearch"
                            @keyup.enter="applyFilter"
                            type="text"
                            aria-label="Cari keterangan atau subjek"
                            placeholder="Cari nama, email, order..."
                            class="w-full min-h-[44px] pl-9 pr-3 py-2 text-xs rounded-xl border-slate-300"
                        />
                    </div>
                    <button
                        type="button"
                        @click="showMobileFilters = !showMobileFilters"
                        :aria-expanded="showMobileFilters"
                        class="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer shrink-0"
                    >
                        <SlidersHorizontal class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                        <span>{{ showMobileFilters ? 'Tutup' : 'Filter' }}</span>
                    </button>
                </div>

                <div :class="showMobileFilters ? 'flex flex-wrap items-end gap-3' : 'hidden md:flex flex-wrap items-end gap-3'">
                    <div class="hidden md:block flex-1 min-w-[200px]">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 mb-1">Cari Keterangan</label>
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                            <input
                                v-model="search"
                                @input="debouncedSearch"
                                @keyup.enter="applyFilter"
                                type="text"
                                placeholder="Nama, email, no order..."
                                class="w-full pl-8 pr-3 py-2 text-xs rounded-xl border-slate-300"
                            />
                        </div>
                    </div>

                    <div class="flex-1 sm:flex-initial min-w-[160px]">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 mb-1">Kategori</label>
                        <select v-model="category" @change="applyFilter" class="w-full min-h-[44px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3">
                            <option value="">Semua Kategori</option>
                            <option value="auth">Login &amp; Sesi</option>
                            <option value="order">Order &amp; Closing</option>
                            <option value="cs_report">Chat &amp; FU CS</option>
                            <option value="ads">Spend Iklan</option>
                            <option value="finance">Keuangan &amp; COD</option>
                            <option value="team">Tim &amp; Status JD</option>
                            <option value="profile">Profil &amp; Password</option>
                            <option value="ai_setting">Konfigurasi AI</option>
                        </select>
                    </div>

                    <div class="flex-1 sm:flex-initial min-w-[170px]">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 mb-1">Pelaku</label>
                        <select v-model="userId" @change="applyFilter" class="w-full min-h-[44px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3">
                            <option value="">Semua Anggota</option>
                            <option v-for="actor in actors" :key="actor.user_id" :value="actor.user_id">
                                {{ actor.actor_name }} ({{ actor.actor_role || 'Anggota' }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-600 mb-1">Tanggal</label>
                        <MetaDateRangePicker
                            v-model:start-date="startDate"
                            v-model:end-date="endDate"
                            allow-clear
                            empty-label="Semua Tanggal"
                            align="left"
                            @apply="applyFilter"
                        />
                    </div>

                    <button
                        v-if="category || userId || search || startDate || endDate"
                        type="button"
                        @click="resetFilter"
                        class="min-h-[44px] md:min-h-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer"
                    >
                        <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- Logs Table Panel -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Riwayat Jejak Aktivitas Per Tim
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Setiap aksi mencatat identitas pelaku, peran, waktu, alamat IP, serta perbandingan sebelum &amp; sesudah perubahan
                        </p>
                    </div>
                </div>

                <!-- Kartu Mobile Log Aktivitas -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="log in logs.data"
                        :key="`m-log-${log.id}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-2 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                :class="categoryMeta(log.category).cls"
                            >
                                {{ categoryMeta(log.category).label }}
                            </span>
                            <span class="text-[11px] font-mono text-slate-600 shrink-0">{{ formatDateTime(log.created_at) }}</span>
                        </div>
                        <div class="text-xs font-medium text-slate-900 leading-snug">{{ log.description }}</div>
                        <div v-if="log.subject_label" class="text-[11px] font-mono text-indigo-700">{{ log.subject_label }}</div>
                        <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs">
                            <span class="text-slate-600 truncate pr-2">
                                <strong class="text-slate-800">{{ log.actor_name || 'Sistem' }}</strong>
                                &middot; {{ log.team?.name || 'Global' }}
                            </span>
                            <button
                                type="button"
                                @click="selectedLog = log"
                                class="min-h-[40px] inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-indigo-50 text-indigo-700 font-bold cursor-pointer shrink-0"
                            >
                                <Eye class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Detail</span>
                            </button>
                        </div>
                    </div>
                    <div v-if="!logs.data || logs.data.length === 0" class="text-center py-10 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Belum ada catatan aktivitas untuk filter ini.
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Waktu</th>
                                <th class="px-4 py-3.5">Pelaku &amp; Peran</th>
                                <th class="px-4 py-3.5">Kategori &amp; Aksi</th>
                                <th class="px-4 py-3.5">Keterangan Perubahan / Input</th>
                                <th class="px-4 py-3.5">Tim</th>
                                <th class="px-4 py-3.5 text-center">Detail</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="log in logs.data" :key="log.id">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="text-xs font-bold text-slate-900 font-mono">{{ formatDateTime(log.created_at) }}</div>
                                    <div v-if="log.ip_address" class="text-[10px] text-slate-400 font-mono mt-0.5">IP {{ log.ip_address }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-xs font-bold text-slate-900">{{ log.actor_name || 'Sistem' }}</div>
                                    <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">
                                            {{ log.actor_role || 'Anggota' }}
                                        </span>
                                        <span v-if="log.actor_email" class="text-[10px] text-slate-400 truncate max-w-[160px]">
                                            {{ log.actor_email }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                        :class="categoryMeta(log.category).cls"
                                    >
                                        {{ categoryMeta(log.category).label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-xs font-medium text-slate-800">{{ log.description }}</div>
                                    <div v-if="log.subject_label" class="text-[11px] font-mono text-indigo-600 mt-0.5">
                                        {{ log.subject_label }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-xs">
                                    <span v-if="log.team" class="font-semibold text-slate-700">{{ log.team.name }}</span>
                                    <span v-else class="text-slate-400">Global Sistem</span>
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="selectedLog = log"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-600 text-indigo-700 hover:text-white border border-indigo-200/80 text-[11px] font-bold transition cursor-pointer"
                                    >
                                        <Eye class="w-3.5 h-3.5" />
                                        <span>Detail</span>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!logs.data || logs.data.length === 0">
                                <td colspan="6" class="text-center py-12 text-xs text-slate-400">
                                    Belum ada catatan aktivitas untuk filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="server"
                    :from="logs.from || 0"
                    :to="logs.to || 0"
                    :total="logs.total || 0"
                    :per-page="perPage"
                    :links="logs.links || []"
                    item-label="log aktivitas"
                    @update:per-page="onPerPageChange"
                />
            </div>
        </div>

        <!-- Detail Diff & Device Modal -->
        <Modal :show="!!selectedLog" @close="selectedLog = null" max-width="2xl">
            <div v-if="selectedLog" class="p-6 space-y-4">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">Detail Catatan Aktivitas</h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ selectedLog.description }}</p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ring-1 ring-inset" :class="categoryMeta(selectedLog.category).cls">
                        {{ categoryMeta(selectedLog.category).label }}
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div class="om-card-tile">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Pelaku</div>
                        <div class="font-bold text-slate-900 mt-0.5">{{ selectedLog.actor_name }} • {{ selectedLog.actor_role }}</div>
                        <div class="text-[11px] text-slate-500">{{ selectedLog.actor_email || '-' }}</div>
                    </div>
                    <div class="om-card-tile">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Waktu &amp; Tim</div>
                        <div class="font-mono font-bold text-slate-900 mt-0.5">{{ formatDateTime(selectedLog.created_at) }}</div>
                        <div class="text-[11px] text-slate-500">{{ selectedLog.team?.name || 'Global Sistem' }}</div>
                    </div>
                </div>

                <div v-if="selectedLog.changes_json" class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                    <div v-if="selectedLog.changes_json.before" class="rounded-xl border border-rose-200 bg-rose-50/50 p-3.5">
                        <div class="text-[10px] font-extrabold uppercase text-rose-700 mb-2">Sebelum Perubahan</div>
                        <pre class="text-[11px] font-mono text-slate-700 whitespace-pre-wrap break-all">{{ JSON.stringify(selectedLog.changes_json.before, null, 2) }}</pre>
                    </div>
                    <div v-if="selectedLog.changes_json.after" class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-3.5">
                        <div class="text-[10px] font-extrabold uppercase text-emerald-700 mb-2">Sesudah / Data Baru</div>
                        <pre class="text-[11px] font-mono text-slate-700 whitespace-pre-wrap break-all">{{ JSON.stringify(selectedLog.changes_json.after, null, 2) }}</pre>
                    </div>
                    <div v-if="selectedLog.changes_json.meta" class="md:col-span-2 rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                        <div class="text-[10px] font-extrabold uppercase text-slate-600 mb-2">Metadata Tambahan</div>
                        <pre class="text-[11px] font-mono text-slate-700 whitespace-pre-wrap break-all">{{ JSON.stringify(selectedLog.changes_json.meta, null, 2) }}</pre>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 flex items-start gap-2.5 text-[11px] text-slate-600">
                    <Monitor class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                    <div class="min-w-0 break-all">
                        <div><strong>IP Address:</strong> <span class="font-mono">{{ selectedLog.ip_address || '-' }}</span></div>
                        <div class="mt-0.5"><strong>Perangkat:</strong> {{ selectedLog.user_agent || '-' }}</div>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <SecondaryButton @click="selectedLog = null">Tutup</SecondaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>

