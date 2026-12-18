<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import OrderInputModeTabs from '@/Components/OrderInputModeTabs.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import {
    FileSpreadsheet,
    Upload,
    Search,
    CheckCircle2,
    AlertTriangle,
    SkipForward,
    Loader2,
    ShoppingBag,
    Megaphone,
    Package,
    ArrowRight,
    Layers,
    RefreshCw,
} from 'lucide-vue-next';
import { formatDate } from '@/utils/date';
import { formatPv } from '@/utils/number';
import {
    notifyError,
    notifyInfo,
    notifySuccess,
    notifyWarning,
    toFriendlyErrorMessage,
} from '@/utils/notifications';

interface SheetSummary {
    name: string;
    type: 'transactions' | 'products' | 'other';
    orders_count: number;
    ad_metrics_count: number;
    products_count: number;
}

const props = defineProps<{
    teams: any[];
    adPlatforms: Array<{ id: number; code: string; name: string; default_tax_percent: number }>;
    activeTeamId: string;
    permissions?: any;
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const lockAdvToSelf = computed(() => Boolean(effectivePermissions.value?.lock_advertiser_to_self));
const lockCsToSelf = computed(() => Boolean(effectivePermissions.value?.lock_cs_to_self));
const canImportAdMetrics = computed(() => Boolean(effectivePermissions.value?.can_import_ad_metrics));
const canImportProducts = computed(() => Boolean(effectivePermissions.value?.can_import_products));

const initialTeamId = props.activeTeamId && props.activeTeamId !== 'all'
    ? Number(props.activeTeamId)
    : Number(props.teams[0]?.id || 0);

const selectedTeamId = ref<number>(initialTeamId);
const selectedAdvertiserId = ref<number | string>('');
const fallbackCsUserId = ref<number | string>('');
const selectedPlatformId = ref<number>(
    props.adPlatforms.find((p) => p.code === 'meta_ads')?.id || props.adPlatforms[0]?.id || 0
);

const importOrders = ref<boolean>(true);
const importAdMetrics = ref<boolean>(canImportAdMetrics.value);
const importProducts = ref<boolean>(canImportProducts.value);

const selectedFile = ref<File | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);
const isDragging = ref<boolean>(false);

const selectedSheets = ref<string[]>([]);
const previewBusy = ref<boolean>(false);
const importBusy = ref<boolean>(false);

const previewData = ref<any | null>(null);
const executionResult = ref<any | null>(null);
const activePreviewTab = ref<'orders' | 'ad_metrics' | 'products'>('orders');
const orderStatusFilter = ref<'all' | 'new' | 'duplicate' | 'invalid'>('all');

const selectedTeam = computed(() =>
    props.teams.find((t: any) => Number(t.id) === Number(selectedTeamId.value))
);

const availableAdvertisers = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const list = members.filter(
        (m: any) => m.pivot?.is_advertiser || ['advertiser', 'leader'].includes(m.pivot?.team_role)
    );
    const resolved = list.length > 0 ? list : members;
    if (lockAdvToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
});

const availableCs = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const csList = members.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = csList.length > 0 ? csList : members;
    if (lockCsToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
});

watch(
    () => selectedTeam.value?.id,
    () => {
        if (lockAdvToSelf.value && currentUserId.value) {
            selectedAdvertiserId.value = currentUserId.value;
        } else {
            const leaderId = selectedTeam.value?.leader_user_id;
            const preferred = availableAdvertisers.value.find((a: any) => Number(a.id) === Number(leaderId))
                || availableAdvertisers.value[0];
            selectedAdvertiserId.value = preferred ? Number(preferred.id) : '';
        }

        if (lockCsToSelf.value && currentUserId.value) {
            fallbackCsUserId.value = currentUserId.value;
        } else {
            fallbackCsUserId.value = '';
        }

        previewData.value = null;
        executionResult.value = null;
    },
    { immediate: true }
);

const transactionSheets = computed<SheetSummary[]>(() =>
    (previewData.value?.sheets || []).filter((s: SheetSummary) => s.type === 'transactions')
);

const filteredPreviewOrders = computed<any[]>(() => {
    const rows = previewData.value?.preview?.orders || [];
    if (orderStatusFilter.value === 'all') return rows;
    return rows.filter((r: any) => r.status === orderStatusFilter.value);
});

const totalNewAcrossEnabled = computed<number>(() => {
    const s = previewData.value?.summary;
    if (!s) return 0;
    let total = 0;
    if (importOrders.value) total += Number(s.orders?.new || 0);
    if (importAdMetrics.value && canImportAdMetrics.value) total += Number(s.ad_metrics?.new || 0);
    if (importProducts.value && canImportProducts.value) total += Number(s.products?.new || 0);
    return total;
});

function formatRupiah(val: number | string | null | undefined): string {
    return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function handleFileSelect(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] || null;
    setChosenFile(file);
}

function handleDrop(event: DragEvent) {
    isDragging.value = false;
    const file = event.dataTransfer?.files?.[0] || null;
    setChosenFile(file);
}

function setChosenFile(file: File | null) {
    if (!file) return;
    if (!file.name.toLowerCase().endsWith('.xlsx')) {
        notifyWarning('Pilih file Excel berformat .xlsx (misalnya Report Akuntan Aziz Terbaru.xlsx).', 'Format File Tidak Sesuai');
        return;
    }
    selectedFile.value = file;
    selectedSheets.value = [];
    previewData.value = null;
    executionResult.value = null;
}

function toggleSheet(sheetName: string) {
    const idx = selectedSheets.value.indexOf(sheetName);
    if (idx >= 0) {
        if (selectedSheets.value.length === 1) {
            notifyInfo('Minimal 1 sheet bulanan harus dipilih.', 'Pilihan Sheet');
            return;
        }
        selectedSheets.value.splice(idx, 1);
    } else {
        selectedSheets.value.push(sheetName);
    }
}

function buildFormData(): FormData {
    const fd = new FormData();
    if (selectedFile.value) {
        fd.append('file', selectedFile.value);
    }
    fd.append('team_id', String(selectedTeamId.value));
    if (selectedAdvertiserId.value) {
        fd.append('advertiser_user_id', String(selectedAdvertiserId.value));
    }
    if (fallbackCsUserId.value) {
        fd.append('fallback_cs_user_id', String(fallbackCsUserId.value));
    }
    if (selectedPlatformId.value) {
        fd.append('ad_platform_id', String(selectedPlatformId.value));
    }
    fd.append('import_orders', importOrders.value ? '1' : '0');
    fd.append('import_ad_metrics', importAdMetrics.value && canImportAdMetrics.value ? '1' : '0');
    fd.append('import_products', importProducts.value && canImportProducts.value ? '1' : '0');

    selectedSheets.value.forEach((sheetName) => {
        fd.append('selected_sheets[]', sheetName);
    });

    return fd;
}

async function runPreview() {
    if (!selectedFile.value) {
        notifyWarning('Pilih file Excel (.xlsx) terlebih dahulu.', 'File Belum Dipilih');
        return;
    }
    if (!selectedTeamId.value) {
        notifyWarning('Pilih tim tujuan terlebih dahulu.', 'Tim Belum Dipilih');
        return;
    }

    previewBusy.value = true;
    executionResult.value = null;
    try {
        const { data } = await axios.post(route('orders.excel-import.preview'), buildFormData(), {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        previewData.value = data;

        const detectedTxSheets = (data.sheets || [])
            .filter((s: SheetSummary) => s.type === 'transactions')
            .map((s: SheetSummary) => s.name);
        if (selectedSheets.value.length === 0 && detectedTxSheets.length > 0) {
            selectedSheets.value = detectedTxSheets;
        }

        const newOrders = Number(data?.summary?.orders?.new || 0);
        const dupOrders = Number(data?.summary?.orders?.duplicate || 0);
        const newAds = Number(data?.summary?.ad_metrics?.new || 0);
        const newProds = Number(data?.summary?.products?.new || 0);

        if (newOrders + newAds + newProds === 0) {
            notifyInfo(
                `Semua data sudah ada di sistem (${dupOrders} order duplikat akan otomatis dilewati).`,
                'Preview Selesai'
            );
        } else {
            notifySuccess(
                `Terdeteksi ${newOrders} order baru, ${newAds} hari spend iklan baru, dan ${newProds} paket baru (${dupOrders} order lama otomatis dilewati).`,
                'Preview Excel Siap'
            );
        }
    } catch (err: any) {
        notifyError(toFriendlyErrorMessage(err, 'Gagal membaca file Excel .xlsx.'), 'Preview Gagal');
    } finally {
        previewBusy.value = false;
    }
}

async function runImport() {
    if (!selectedFile.value || !previewData.value || importBusy.value) return;
    if (totalNewAcrossEnabled.value === 0) {
        notifyInfo('Tidak ada data baru untuk diimpor karena semua baris sudah tercatat di sistem.', 'Tidak Ada Data Baru');
        return;
    }

    importBusy.value = true;
    try {
        const { data } = await axios.post(route('orders.excel-import.execute'), buildFormData(), {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        executionResult.value = data;
        previewData.value = data;

        const impOrders = Number(data?.summary?.orders?.imported || 0);
        const dupOrders = Number(data?.summary?.orders?.duplicate || 0);
        const impAds = Number(data?.summary?.ad_metrics?.imported || 0);
        const impProds = Number(data?.summary?.products?.imported || 0);

        notifySuccess(
            `Berhasil mengimpor ${impOrders} order baru, ${impAds} spend iklan, dan ${impProds} paket baru (${dupOrders} duplikat otomatis dilewati).`,
            'Impor Excel Berhasil'
        );
    } catch (err: any) {
        notifyError(toFriendlyErrorMessage(err, 'Gagal mengimpor file Excel ke sistem.'), 'Impor Gagal');
    } finally {
        importBusy.value = false;
    }
}

function statusBadgeClass(st: string): string {
    if (st === 'new') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (st === 'duplicate') return 'bg-slate-100 text-slate-600 border-slate-200';
    return 'bg-rose-50 text-rose-700 border-rose-200';
}

function statusBadgeLabel(st: string): string {
    if (st === 'new') return 'Baru (Impor)';
    if (st === 'duplicate') return 'Sama (Skip)';
    return 'Perlu Cek';
}
</script>

<template>
    <Head title="Upload Report Excel (.xlsx)" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold text-slate-900 flex items-center gap-2">
                        <FileSpreadsheet class="w-5 h-5 text-emerald-600" />
                        Upload Report Akuntan (.xlsx)
                    </h2>
                    <p class="text-xs text-slate-600 mt-1">
                        Unggah workbook Excel bulanan sekaligus. Sistem membagi otomatis ke Order, Spend Iklan, dan Paket Produk serta melewati data duplikat.
                    </p>
                </div>
                <OrderInputModeTabs />
            </div>
        </template>

        <div class="space-y-5">
            <!-- 1. Upload & Configuration Panel -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                        <Upload class="w-4 h-4 text-emerald-600" />
                        Langkah 1: Pilih File Excel &amp; Tujuan Tim
                    </h3>
                    <span class="text-xs text-slate-500 font-medium">
                        Format standar Report Akuntan (.xlsx, maks. 20 MB)
                    </span>
                </div>

                <div class="p-5 space-y-5">
                    <!-- Dropzone -->
                    <div
                        @dragover.prevent="isDragging = true"
                        @dragleave.prevent="isDragging = false"
                        @drop.prevent="handleDrop"
                        @click="fileInputRef?.click()"
                        class="rounded-2xl border-2 border-dashed p-6 text-center transition cursor-pointer"
                        :class="isDragging
                            ? 'border-emerald-500 bg-emerald-50/70'
                            : selectedFile
                                ? 'border-emerald-300 bg-emerald-50/40'
                                : 'border-slate-300 bg-slate-50/70 hover:border-indigo-400 hover:bg-indigo-50/30'"
                    >
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            class="hidden"
                            @change="handleFileSelect"
                        />

                        <div v-if="selectedFile" class="flex flex-col sm:flex-row items-center justify-center gap-3">
                            <div class="w-11 h-11 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                                <FileSpreadsheet class="w-6 h-6" />
                            </div>
                            <div class="text-left">
                                <div class="text-sm font-extrabold text-slate-900">{{ selectedFile.name }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ formatFileSize(selectedFile.size) }} &middot; Klik area ini untuk mengganti file
                                </div>
                            </div>
                        </div>

                        <div v-else class="space-y-1.5">
                            <div class="w-11 h-11 rounded-xl bg-white border border-slate-200 text-indigo-600 mx-auto flex items-center justify-center shadow-2xs">
                                <Upload class="w-5 h-5" />
                            </div>
                            <div class="text-sm font-bold text-slate-800">
                                Tarik file <span class="font-mono text-emerald-700">.xlsx</span> ke sini atau klik untuk memilih
                            </div>
                            <div class="text-xs text-slate-500">
                                Mendukung multi-sheet bulanan (mis. November2026, Desember 2026) beserta sheet Produkv2 dan Produk.
                            </div>
                        </div>
                    </div>

                    <!-- Target Team / Advertiser / Fallback CS / Platform -->
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3.5 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tim Tujuan *</label>
                            <select
                                v-model.number="selectedTeamId"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 bg-white font-semibold"
                            >
                                <option v-for="t in teams" :key="t.id" :value="Number(t.id)">
                                    {{ t.name }} ({{ t.code }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Pengiklan &amp; Tier COGS</label>
                            <select
                                v-model="selectedAdvertiserId"
                                :disabled="lockAdvToSelf"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 bg-white font-semibold disabled:bg-slate-100"
                            >
                                <option v-for="adv in availableAdvertisers" :key="adv.id" :value="Number(adv.id)">
                                    {{ adv.name }} {{ adv.pivot?.team_role === 'leader' ? '(Ketua Tim / ED)' : adv.pivot?.is_junior_dealer ? '(Junior Dealer)' : '(Adv / Tagihan JD)' }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">CS Default (Cadangan)</label>
                            <select
                                v-model="fallbackCsUserId"
                                :disabled="lockCsToSelf"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 bg-white disabled:bg-slate-100"
                            >
                                <option value="">Cocokkan persis nama CS di Excel</option>
                                <option v-for="cs in availableCs" :key="cs.id" :value="Number(cs.id)">
                                    {{ cs.name }} {{ cs.cs_code ? `(${cs.cs_code})` : '' }}
                                </option>
                            </select>
                        </div>

                        <div v-if="canImportAdMetrics">
                            <label class="block font-bold text-slate-700 mb-1">Platform Spend Iklan</label>
                            <select
                                v-model.number="selectedPlatformId"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 bg-white font-semibold"
                            >
                                <option v-for="plat in adPlatforms" :key="plat.id" :value="plat.id">
                                    {{ plat.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Portion Toggles -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                        <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">
                            <input
                                type="checkbox"
                                v-model="importOrders"
                                class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <div>
                                <div class="font-bold text-slate-900">Porsi Order &amp; Customer (Kolom A–X)</div>
                                <div class="text-slate-500 mt-0.5">Order, customer, resi, status kirim, PV, box, rekon COD, dan pencairan.</div>
                            </div>
                        </label>

                        <label
                            v-if="canImportAdMetrics"
                            class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer"
                        >
                            <input
                                type="checkbox"
                                v-model="importAdMetrics"
                                class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                            />
                            <div>
                                <div class="font-bold text-slate-900">Porsi Spend Iklan Harian (Kolom Y–AC)</div>
                                <div class="text-slate-500 mt-0.5">Spend sebelum pajak, pajak iklan, total spend, dan total chat harian.</div>
                            </div>
                        </label>

                        <label
                            v-if="canImportProducts"
                            class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer"
                        >
                            <input
                                type="checkbox"
                                v-model="importProducts"
                                class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                            />
                            <div>
                                <div class="font-bold text-slate-900">Porsi Master Paket Baru (Produkv2 &amp; Produk)</div>
                                <div class="text-slate-500 mt-0.5">Otomatis menambahkan paket produk yang belum ada di Master Produk.</div>
                            </div>
                        </label>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200">
                        <div class="text-xs text-slate-500 flex items-center gap-1.5">
                            <SkipForward class="w-4 h-4 text-emerald-600 shrink-0" />
                            <span>Data yang sudah ada di database akan <strong>otomatis dilewati (skip)</strong> tanpa membuat duplikat.</span>
                        </div>

                        <button
                            type="button"
                            @click="runPreview"
                            :disabled="!selectedFile || previewBusy"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-45 text-white text-xs font-extrabold shadow-sm transition cursor-pointer"
                        >
                            <Loader2 v-if="previewBusy" class="w-4 h-4 animate-spin" />
                            <Search v-else class="w-4 h-4" />
                            {{ previewBusy ? 'Membaca & Mengecek Duplikat...' : 'Analisis & Preview File (.xlsx)' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- 2. Execution Success Banner -->
            <div
                v-if="executionResult"
                class="rounded-2xl border border-emerald-300 bg-emerald-50 p-5 space-y-3"
            >
                <div class="flex items-start gap-3">
                    <CheckCircle2 class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                    <div class="space-y-1 flex-1">
                        <div class="text-sm font-extrabold text-emerald-950">
                            Impor Excel ke {{ executionResult.team_name }} Berhasil Disimpan
                        </div>
                        <p class="text-xs text-emerald-800">
                            Masuk <strong>{{ executionResult.summary.orders.imported }}</strong> order baru
                            ({{ executionResult.summary.orders.duplicate }} duplikat dilewati),
                            <strong>{{ executionResult.summary.ad_metrics.imported }}</strong> hari spend iklan baru
                            ({{ executionResult.summary.ad_metrics.duplicate }} dilewati),
                            dan <strong>{{ executionResult.summary.products.imported }}</strong> paket baru.
                            Snapshot keuangan harian untuk <strong>{{ executionResult.summary.rebuilt_dates_count }}</strong> tanggal telah diperbarui otomatis.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 pl-8">
                    <Link
                        :href="route('orders.index')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition"
                    >
                        Lihat Daftar Order <ArrowRight class="w-3.5 h-3.5" />
                    </Link>
                    <Link
                        v-if="canImportAdMetrics"
                        :href="route('ads.daily-analysis')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white border border-emerald-300 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition"
                    >
                        Lihat Spend Iklan <ArrowRight class="w-3.5 h-3.5" />
                    </Link>
                    <Link
                        :href="route('dashboard')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold transition"
                    >
                        Buka Dashboard <ArrowRight class="w-3.5 h-3.5" />
                    </Link>
                </div>
            </div>

            <!-- 3. Preview & Portion Breakdown -->
            <template v-if="previewData">
                <!-- Sheet Selector -->
                <div v-if="transactionSheets.length > 0" class="om-panel p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                    <div class="space-y-1.5">
                        <div class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                            <Layers class="w-4 h-4 text-indigo-600" />
                            Sheet Bulanan Terdeteksi ({{ transactionSheets.length }})
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="sh in transactionSheets"
                                :key="sh.name"
                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold cursor-pointer transition"
                                :class="selectedSheets.includes(sh.name)
                                    ? 'bg-indigo-50 border-indigo-300 text-indigo-900'
                                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                <input
                                    type="checkbox"
                                    :checked="selectedSheets.includes(sh.name)"
                                    @change="toggleSheet(sh.name)"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                <span>{{ sh.name }}</span>
                                <span class="text-[11px] font-mono text-slate-500">
                                    ({{ sh.orders_count }} order &middot; {{ sh.ad_metrics_count }} hari iklan)
                                </span>
                            </label>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="runPreview"
                        :disabled="previewBusy"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold shrink-0 cursor-pointer"
                    >
                        <RefreshCw class="w-3.5 h-3.5" :class="previewBusy ? 'animate-spin' : ''" />
                        Hitung Ulang Preview
                    </button>
                </div>

                <!-- 3 Portion KPI Cards -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <!-- Orders Portion -->
                    <div class="om-kpi-card border-t-indigo-600 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <div class="text-xs font-extrabold uppercase tracking-wide text-slate-700 flex items-center gap-1.5">
                                <ShoppingBag class="w-4 h-4 text-indigo-600" />
                                Porsi Order &amp; Customer
                            </div>
                            <span class="text-xs font-mono font-bold text-slate-500">
                                {{ previewData.summary.orders.total }} baris
                            </span>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-center text-xs">
                            <div class="rounded-lg bg-emerald-50 border border-emerald-200 py-1.5">
                                <div class="text-[11px] text-emerald-700">Baru</div>
                                <div class="text-base font-black font-mono text-emerald-800">{{ previewData.summary.orders.new }}</div>
                            </div>
                            <div class="rounded-lg bg-slate-100 border border-slate-200 py-1.5">
                                <div class="text-[11px] text-slate-600">Skip</div>
                                <div class="text-base font-black font-mono text-slate-700">{{ previewData.summary.orders.duplicate }}</div>
                            </div>
                            <div class="rounded-lg bg-rose-50 border border-rose-200 py-1.5">
                                <div class="text-[11px] text-rose-700">Cek</div>
                                <div class="text-base font-black font-mono text-rose-800">{{ previewData.summary.orders.invalid }}</div>
                            </div>
                        </div>
                        <div class="text-xs text-slate-600 flex items-center justify-between pt-1 border-t border-slate-100">
                            <span>Omset baru: <strong class="font-mono text-slate-900">{{ formatRupiah(previewData.summary.orders.new_omset) }}</strong></span>
                            <span class="font-mono font-bold text-indigo-700">{{ formatPv(previewData.summary.orders.new_pv) }}</span>
                        </div>
                    </div>

                    <!-- Ad Metrics Portion -->
                    <div class="om-kpi-card border-t-emerald-600 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <div class="text-xs font-extrabold uppercase tracking-wide text-slate-700 flex items-center gap-1.5">
                                <Megaphone class="w-4 h-4 text-emerald-600" />
                                Porsi Spend Iklan Harian
                            </div>
                            <span class="text-xs font-mono font-bold text-slate-500">
                                {{ previewData.summary.ad_metrics.total }} hari
                            </span>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-center text-xs">
                            <div class="rounded-lg bg-emerald-50 border border-emerald-200 py-1.5">
                                <div class="text-[11px] text-emerald-700">Baru</div>
                                <div class="text-base font-black font-mono text-emerald-800">{{ previewData.summary.ad_metrics.new }}</div>
                            </div>
                            <div class="rounded-lg bg-slate-100 border border-slate-200 py-1.5">
                                <div class="text-[11px] text-slate-600">Skip</div>
                                <div class="text-base font-black font-mono text-slate-700">{{ previewData.summary.ad_metrics.duplicate }}</div>
                            </div>
                            <div class="rounded-lg bg-rose-50 border border-rose-200 py-1.5">
                                <div class="text-[11px] text-rose-700">Cek</div>
                                <div class="text-base font-black font-mono text-rose-800">{{ previewData.summary.ad_metrics.invalid }}</div>
                            </div>
                        </div>
                        <div class="text-xs text-slate-600 flex items-center justify-between pt-1 border-t border-slate-100">
                            <span>Spend baru: <strong class="font-mono text-slate-900">{{ formatRupiah(previewData.summary.ad_metrics.new_spend_with_tax) }}</strong></span>
                            <span class="font-mono font-bold text-emerald-700">{{ Number(previewData.summary.ad_metrics.new_chats || 0).toLocaleString('id-ID') }} chat</span>
                        </div>
                    </div>

                    <!-- Product Catalog Portion -->
                    <div class="om-kpi-card border-t-sky-600 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <div class="text-xs font-extrabold uppercase tracking-wide text-slate-700 flex items-center gap-1.5">
                                <Package class="w-4 h-4 text-sky-600" />
                                Porsi Master Paket &amp; PV
                            </div>
                            <span class="text-xs font-mono font-bold text-slate-500">
                                {{ previewData.summary.products.total }} paket
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-center text-xs">
                            <div class="rounded-lg bg-emerald-50 border border-emerald-200 py-1.5">
                                <div class="text-[11px] text-emerald-700">Paket Baru</div>
                                <div class="text-base font-black font-mono text-emerald-800">{{ previewData.summary.products.new }}</div>
                            </div>
                            <div class="rounded-lg bg-slate-100 border border-slate-200 py-1.5">
                                <div class="text-[11px] text-slate-600">Sudah Ada (Skip)</div>
                                <div class="text-base font-black font-mono text-slate-700">{{ previewData.summary.products.duplicate }}</div>
                            </div>
                        </div>
                        <div class="text-xs text-slate-500 pt-1 border-t border-slate-100">
                            Dari sheet Produkv2 &amp; Produk di workbook.
                        </div>
                    </div>
                </div>

                <!-- Action Bar to Commit Import -->
                <div
                    class="rounded-2xl border p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                    :class="totalNewAcrossEnabled > 0 ? 'border-emerald-300 bg-emerald-50/70' : 'border-slate-200 bg-slate-50'"
                >
                    <div class="flex items-start gap-2.5 text-xs">
                        <CheckCircle2 v-if="totalNewAcrossEnabled > 0" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                        <AlertTriangle v-else class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                        <div v-if="totalNewAcrossEnabled > 0" class="text-emerald-950">
                            <strong>{{ totalNewAcrossEnabled }} data baru</strong> siap dimasukkan ke <strong>{{ previewData.team_name }}</strong>.
                            Semua data yang sama otomatis dilewati agar tidak terjadi ganda.
                        </div>
                        <div v-else class="text-slate-700">
                            <strong>Semua data pada porsi yang dipilih sudah ada di sistem</strong> (atau belum ada baris baru yang valid). Tidak ada data ganda yang akan ditambahkan.
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="runImport"
                        :disabled="importBusy || totalNewAcrossEnabled === 0"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-45 text-white text-xs font-extrabold shadow-sm transition shrink-0 cursor-pointer"
                    >
                        <Loader2 v-if="importBusy" class="w-4 h-4 animate-spin" />
                        <Upload v-else class="w-4 h-4" />
                        {{ importBusy ? 'Menyimpan Data ke Sistem...' : `Impor ${totalNewAcrossEnabled} Data Baru (Skip Duplikat)` }}
                    </button>
                </div>

                <!-- Detailed Preview Tabs -->
                <div class="om-panel overflow-hidden">
                    <div class="p-3.5 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="inline-flex flex-wrap rounded-xl bg-white p-1 gap-1 border border-slate-200">
                            <button
                                type="button"
                                @click="activePreviewTab = 'orders'"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="activePreviewTab === 'orders' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            >
                                Order ({{ previewData.summary.orders.total }})
                            </button>
                            <button
                                type="button"
                                @click="activePreviewTab = 'ad_metrics'"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="activePreviewTab === 'ad_metrics' ? 'bg-emerald-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            >
                                Spend Iklan ({{ previewData.summary.ad_metrics.total }})
                            </button>
                            <button
                                type="button"
                                @click="activePreviewTab = 'products'"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="activePreviewTab === 'products' ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            >
                                Katalog Produk ({{ previewData.summary.products.total }})
                            </button>
                        </div>

                        <div v-if="activePreviewTab === 'orders'" class="flex flex-wrap items-center gap-1.5 text-xs">
                            <button
                                v-for="opt in [
                                    { k: 'all', label: 'Semua' },
                                    { k: 'new', label: `Baru (${previewData.summary.orders.new})` },
                                    { k: 'duplicate', label: `Skip (${previewData.summary.orders.duplicate})` },
                                    { k: 'invalid', label: `Perlu Cek (${previewData.summary.orders.invalid})` },
                                ]"
                                :key="opt.k"
                                type="button"
                                @click="orderStatusFilter = opt.k as any"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                :class="orderStatusFilter === opt.k
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                            >
                                {{ opt.label }}
                            </button>
                        </div>
                    </div>

                    <!-- Tab 1: Orders Table -->
                    <div v-if="activePreviewTab === 'orders'" class="max-h-96 overflow-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-bold sticky top-0 border-b border-slate-200">
                                <tr>
                                    <th class="px-3.5 py-2.5">Sheet &amp; Tgl</th>
                                    <th class="px-3.5 py-2.5">Customer &amp; HP</th>
                                    <th class="px-3.5 py-2.5">Orderan &amp; PV</th>
                                    <th class="px-3.5 py-2.5">CS &amp; Kurir</th>
                                    <th class="px-3.5 py-2.5">Resi &amp; Status</th>
                                    <th class="px-3.5 py-2.5">Aksi Impor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="(row, idx) in filteredPreviewOrders" :key="`${row.sheet}-${row.excel_row}-${idx}`" class="hover:bg-slate-50/70">
                                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-bold text-slate-800">{{ formatDate(row.order_date) }}</div>
                                        <div class="text-[11px] text-slate-500">{{ row.sheet }} #{{ row.excel_row }}</div>
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="font-bold text-slate-900">{{ row.customer_name }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ row.customer_phone || '-' }}</div>
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="font-semibold text-slate-800">{{ row.product_name }}</div>
                                        <div class="text-[11px] font-mono text-indigo-700">
                                            {{ formatRupiah(row.estimated_omset) }} &middot; {{ formatPv(row.estimated_pv) }}
                                        </div>
                                    </td>
                                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                                        <div class="font-semibold text-slate-800">{{ row.cs_name || '-' }}</div>
                                        <div class="text-[11px] text-slate-500">{{ row.courier }} &middot; {{ row.payment }}</div>
                                    </td>
                                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                                        <div class="font-mono text-[11px] text-slate-700">{{ row.tracking_number || '(tanpa resi)' }}</div>
                                        <div class="text-[11px] text-slate-500 capitalize">{{ String(row.shipping_status).replace('_', ' ') }}</div>
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border"
                                            :class="statusBadgeClass(row.status)"
                                        >
                                            {{ statusBadgeLabel(row.status) }}
                                        </span>
                                        <div class="text-[11px] text-slate-500 mt-0.5">{{ row.reason }}</div>
                                    </td>
                                </tr>
                                <tr v-if="filteredPreviewOrders.length === 0">
                                    <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                                        Tidak ada baris order pada filter ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div v-if="previewData.preview.orders_truncated" class="px-4 py-2 bg-slate-50 border-t border-slate-200 text-[11px] text-slate-500">
                            Menampilkan 200 baris pertama untuk preview (seluruh {{ previewData.summary.orders.total }} baris tetap diproses saat impor).
                        </div>
                    </div>

                    <!-- Tab 2: Ad Metrics Table -->
                    <div v-if="activePreviewTab === 'ad_metrics'" class="max-h-96 overflow-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-bold sticky top-0 border-b border-slate-200">
                                <tr>
                                    <th class="px-3.5 py-2.5">Tanggal</th>
                                    <th class="px-3.5 py-2.5">Akun Iklan</th>
                                    <th class="px-3.5 py-2.5 text-right">Spend Awal</th>
                                    <th class="px-3.5 py-2.5 text-right">Pajak</th>
                                    <th class="px-3.5 py-2.5 text-right">Total Spend</th>
                                    <th class="px-3.5 py-2.5 text-right">Total Chat</th>
                                    <th class="px-3.5 py-2.5">Aksi Impor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="(ad, idx) in previewData.preview.ad_metrics" :key="`${ad.sheet}-${ad.metric_date}-${idx}`" class="hover:bg-slate-50/70">
                                    <td class="px-3.5 py-2 font-mono font-bold text-slate-800 whitespace-nowrap">
                                        {{ formatDate(ad.metric_date) }}
                                    </td>
                                    <td class="px-3.5 py-2 text-slate-700">{{ ad.account_label }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-slate-700">{{ formatRupiah(ad.spend_before_tax) }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-slate-500">{{ ad.tax_percent }}%</td>
                                    <td class="px-3.5 py-2 text-right font-mono font-bold text-slate-900">{{ formatRupiah(ad.total_spend_with_tax) }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-emerald-700 font-bold">{{ ad.total_chats }}</td>
                                    <td class="px-3.5 py-2">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border"
                                            :class="statusBadgeClass(ad.status)"
                                        >
                                            {{ statusBadgeLabel(ad.status) }}
                                        </span>
                                        <div class="text-[11px] text-slate-500 mt-0.5">{{ ad.reason }}</div>
                                    </td>
                                </tr>
                                <tr v-if="!previewData.preview.ad_metrics?.length">
                                    <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                        Tidak ada baris spend iklan terdeteksi di workbook ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Tab 3: Products Table -->
                    <div v-if="activePreviewTab === 'products'" class="max-h-96 overflow-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-bold sticky top-0 border-b border-slate-200">
                                <tr>
                                    <th class="px-3.5 py-2.5">Nama Paket</th>
                                    <th class="px-3.5 py-2.5 text-right">Omset</th>
                                    <th class="px-3.5 py-2.5 text-right">COGS JD</th>
                                    <th class="px-3.5 py-2.5 text-right">COGS ED</th>
                                    <th class="px-3.5 py-2.5 text-right">Box</th>
                                    <th class="px-3.5 py-2.5 text-right">PV</th>
                                    <th class="px-3.5 py-2.5">Aksi Impor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="(prod, idx) in previewData.preview.products" :key="`${prod.name}-${idx}`" class="hover:bg-slate-50/70">
                                    <td class="px-3.5 py-2 font-bold text-slate-900">{{ prod.name }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-slate-800">{{ formatRupiah(prod.selling_price) }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-slate-600">{{ formatRupiah(prod.junior_dealer_cogs) }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-slate-600">{{ formatRupiah(prod.entry_dealer_cogs) }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono text-slate-700">{{ prod.total_box }}</td>
                                    <td class="px-3.5 py-2 text-right font-mono font-bold text-indigo-700">{{ prod.pv ?? '-' }}</td>
                                    <td class="px-3.5 py-2">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border"
                                            :class="statusBadgeClass(prod.status)"
                                        >
                                            {{ statusBadgeLabel(prod.status) }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="!previewData.preview.products?.length">
                                    <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                        Tidak ada sheet Produkv2 atau Produk terdeteksi di workbook ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </AuthenticatedLayout>
</template>
