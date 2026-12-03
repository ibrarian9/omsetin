<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Deferred, router } from '@inertiajs/vue3';
import axios from 'axios';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import { formatDate } from '@/utils/date';
import {
    notifyError,
    notifyWarning,
    notifySuccess,
    notifyInfo,
    toFriendlyErrorMessage,
} from '@/utils/notifications';
import {
    QrCode,
    Wifi,
    WifiOff,
    RefreshCw,
    Download,
    Upload,
    Sparkles,
    Zap,
    Copy,
    Check,
    FileText,
    FileSpreadsheet,
    Trash2,
    Search,
    Loader2,
    AlertTriangle,
    CheckCircle2,
    ClipboardPaste,
    Lock,
    Send,
    BookOpen,
    ChevronDown,
    ChevronUp,
    Info,
    MousePointerClick,
    SlidersHorizontal,
} from 'lucide-vue-next';

const props = defineProps<{
    teams: any[];
    csList: any[];
    activeTeamId: string;
    filters: {
        start_date: string;
        end_date: string;
        cs_id: string;
    };
    waFilters: {
        tab: string;
        id_status: string;
        search: string;
        today_date: string;
    };
    waSessions: Record<string, any>;
    waSummary: {
        totalLeads: number;
        withIdCount: number;
        withoutIdCount: number;
        uniqueIdCount: number;
    };
    waExports?: any[];
    waLeads?: {
        data: any[];
        from: number | null;
        to: number | null;
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    aiConfig: {
        provider: string;
        default_model: string;
        has_api_key: boolean;
        curated_models: Array<{ id: string; label: string }>;
    };
    currentUserId: number;
    isManager: boolean;
    canManageWa: boolean;
    lockCsToSelf: boolean;
    canSyncReport?: boolean;
    waRouteName?: string;
}>();

const initialTeamId =
    props.activeTeamId && props.activeTeamId !== 'all' && props.activeTeamId !== 'none'
        ? Number(props.activeTeamId)
        : Number(props.teams[0]?.id || 0);

const selectedTeamId = ref<number>(initialTeamId);
const selectedCsUserId = ref<number>(
    props.lockCsToSelf
        ? props.currentUserId
        : Number(
              props.filters.cs_id !== 'all' && Number(props.filters.cs_id) > 0
                  ? props.filters.cs_id
                  : (props.csList[0]?.id || props.currentUserId)
          )
);

const selectedTeam = computed(() => props.teams.find((t: any) => Number(t.id) === Number(selectedTeamId.value)));

const csOptions = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const teamCs = members.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = teamCs.length > 0 ? teamCs : props.csList;
    if (props.lockCsToSelf) {
        return resolved.filter((m: any) => Number(m.id) === props.currentUserId);
    }
    return resolved;
});

watch(
    () => [selectedTeam.value?.id, props.lockCsToSelf],
    () => {
        if (props.lockCsToSelf && props.currentUserId) {
            selectedCsUserId.value = props.currentUserId;
        } else if (csOptions.value.length > 0 && !csOptions.value.some((m: any) => Number(m.id) === Number(selectedCsUserId.value))) {
            selectedCsUserId.value = Number(csOptions.value[0].id);
        }
    },
    { immediate: true }
);

// Live WA Session state synced from Bridge
const bridgeReachable = ref<boolean>(true);
const bridgeError = ref<string | null>(null);
const pollingBusy = ref<boolean>(false);
const connectBusy = ref<boolean>(false);
const disconnectBusy = ref<boolean>(false);
const fetchHistoryBusy = ref<boolean>(false);
const fetchHistoryNotice = ref<string | null>(null);

const dbSession = computed(() => props.waSessions?.[String(selectedCsUserId.value)] || props.waSessions?.[selectedCsUserId.value] || null);
const liveSession = ref<{
    status: string;
    cs_phone: string | null;
    cs_wa_name: string | null;
    qr_data_url: string | null;
    message_count_today: number;
    available_dates: Array<{ date: string; message_count: number }>;
    last_connected_at: string | null;
    last_synced_at: string | null;
    last_error: string | null;
}>({
    status: dbSession.value?.status || 'disconnected',
    cs_phone: dbSession.value?.cs_phone || null,
    cs_wa_name: dbSession.value?.cs_wa_name || null,
    qr_data_url: null,
    message_count_today: 0,
    available_dates: [],
    last_connected_at: dbSession.value?.last_connected_at || null,
    last_synced_at: dbSession.value?.last_synced_at || null,
    last_error: dbSession.value?.last_error || null,
});

watch(
    () => dbSession.value,
    (val) => {
        if (val) {
            if (!liveSession.value.qr_data_url) {
                liveSession.value.status = val.status || 'disconnected';
            }
            liveSession.value.cs_phone = val.cs_phone || liveSession.value.cs_phone;
            liveSession.value.cs_wa_name = val.cs_wa_name || liveSession.value.cs_wa_name;
        }
    },
    { immediate: true }
);

let pollTimer: ReturnType<typeof setInterval> | null = null;
let statusInFlight: Promise<void> | null = null;
let lastAlertedSessionError: string | null = null;

function describeStatusForNotice(status: string, csPhone: string | null): { text: string; tone: 'info' | 'success' | 'warn' } {
    switch (status) {
        case 'connected':
            return {
                text: csPhone ? `WA Business terhubung (${csPhone}).` : 'WA Business sudah terhubung.',
                tone: 'success',
            };
        case 'qr':
            return {
                text: 'Siap scan QR. Arahkan kamera WA Business HP ke kode QR.',
                tone: 'info',
            };
        case 'connecting':
            return {
                text: 'Sedang menyambungkan WA Business dengan HP...',
                tone: 'info',
            };
        case 'error':
            return {
                text: 'Koneksi perlu scan QR ulang.',
                tone: 'warn',
            };
        default:
            return {
                text: 'Belum terhubung. Klik Hubungkan WA Business.',
                tone: 'warn',
            };
    }
}

function stopPolling() {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function startPollingIfNeeded() {
    if (liveSession.value.status === 'qr' || liveSession.value.status === 'connecting') {
        if (!pollTimer) {
            pollTimer = setInterval(() => {
                refreshSessionStatus(true);
            }, 2000);
        }
    } else {
        stopPolling();
    }
}

async function refreshSessionStatus(silent = false): Promise<void> {
    if (!props.canManageWa || !selectedTeamId.value || !selectedCsUserId.value) {
        if (!silent) {
            notifyWarning('Akun CS atau tim belum siap.', 'WA Business');
        }
        return;
    }

    if (silent && statusInFlight) {
        return statusInFlight;
    }

    if (!silent) {
        pollingBusy.value = true;
    }

    const wasReachable = bridgeReachable.value;
    const prevStatus = liveSession.value.status;

    const requestPromise = (async () => {
        try {
            const { data } = await axios.get(
                route('cs-activity.wa.status'),
                {
                    params: {
                        team_id: selectedTeamId.value,
                        cs_user_id: selectedCsUserId.value,
                    },
                    silentError: silent,
                } as any
            );
            bridgeReachable.value = Boolean(data.reachable);
            const friendlyBridgeErr = !data.reachable
                ? toFriendlyErrorMessage(data.error, 'Koneksi QR otomatis sedang offline.')
                : null;
            bridgeError.value = friendlyBridgeErr;

            if (data.session) {
                const rawSessionErr = data.session.last_error || null;
                const friendlySessionErr = rawSessionErr
                    ? toFriendlyErrorMessage(rawSessionErr, 'Koneksi WhatsApp bermasalah. Coba scan ulang.')
                    : null;

                liveSession.value = {
                    status: data.session.status || 'disconnected',
                    cs_phone: data.session.cs_phone || null,
                    cs_wa_name: data.session.cs_wa_name || null,
                    qr_data_url: data.session.qr_data_url || null,
                    message_count_today: Number(data.session.message_count_today || 0),
                    available_dates: Array.isArray(data.session.available_dates) ? data.session.available_dates : [],
                    last_connected_at: data.session.last_connected_at || null,
                    last_synced_at: data.session.last_synced_at || null,
                    last_error: friendlySessionErr,
                };

                if (friendlySessionErr && friendlySessionErr !== lastAlertedSessionError) {
                    lastAlertedSessionError = friendlySessionErr;
                    notifyError(friendlySessionErr, 'Kendala WA');
                } else if (!friendlySessionErr) {
                    lastAlertedSessionError = null;
                }

                if (prevStatus !== 'connected' && liveSession.value.status === 'connected') {
                    notifySuccess(
                        liveSession.value.cs_phone
                            ? `WA Business terhubung (${liveSession.value.cs_phone}).`
                            : 'WA Business berhasil terhubung.',
                        'WA Terhubung'
                    );
                }
            }

            if (['qr', 'connecting'].includes(liveSession.value.status)) {
                startPollingIfNeeded();
            } else {
                stopPolling();
            }

            if (!bridgeReachable.value && (!silent || wasReachable)) {
                notifyWarning(friendlyBridgeErr || 'Koneksi QR otomatis sedang offline.', 'WA Offline');
            } else if (!silent) {
                const info = describeStatusForNotice(liveSession.value.status, liveSession.value.cs_phone);
                if (info.tone === 'success') notifySuccess(info.text, 'Status WA');
                else if (info.tone === 'warn') notifyWarning(info.text, 'Status WA');
                else notifyInfo(info.text, 'Status WA');
            }
        } catch (err: any) {
            const friendlyErr = toFriendlyErrorMessage(err, 'Gagal memeriksa status WA Business.');
            bridgeReachable.value = false;
            bridgeError.value = friendlyErr;
            stopPolling();
            if (!silent) {
                notifyError(friendlyErr, 'Gagal Cek Status');
            } else if (wasReachable) {
                notifyWarning(friendlyErr, 'Koneksi WA Terputus');
            }
        } finally {
            pollingBusy.value = false;
            statusInFlight = null;
        }
    })();

    statusInFlight = requestPromise;
    return requestPromise;
}

async function connectWhatsapp(forceQr = false) {
    if (!props.canManageWa || connectBusy.value) return;
    connectBusy.value = true;
    bridgeError.value = null;
    lastAlertedSessionError = null;
    try {
        const { data } = await axios.post(route('cs-activity.wa.connect'), {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
            force_qr: forceQr,
        });
        bridgeReachable.value = Boolean(data.reachable);
        const friendlyErr = data.error ? toFriendlyErrorMessage(data.error) : null;
        bridgeError.value = friendlyErr;
        if (data.session) {
            liveSession.value = {
                ...liveSession.value,
                ...data.session,
                last_error: data.session.last_error ? toFriendlyErrorMessage(data.session.last_error) : null,
                available_dates: Array.isArray(data.session.available_dates) ? data.session.available_dates : liveSession.value.available_dates,
            };
        }
        startPollingIfNeeded();
        if (!data.reachable || !data.ok) {
            const msg = friendlyErr || liveSession.value.last_error || 'Gagal menyiapkan QR WA Business.';
            notifyError(msg, 'Gagal Hubungkan WA');
        } else if (liveSession.value.status === 'connected') {
            notifySuccess(
                liveSession.value.cs_phone
                    ? `WA Business terhubung (${liveSession.value.cs_phone}).`
                    : 'WA Business terhubung.',
                'WA Terhubung'
            );
        } else if (liveSession.value.status === 'qr') {
            notifyInfo('QR Code siap. Scan lewat WA Business di HP.', 'Scan QR');
        }
    } catch (err: any) {
        const friendlyErr = toFriendlyErrorMessage(err, 'Gagal menghubungi layanan WA Business.');
        bridgeReachable.value = false;
        bridgeError.value = friendlyErr;
        notifyError(friendlyErr, 'Gagal Hubungkan WA');
    } finally {
        connectBusy.value = false;
    }
}

async function disconnectWhatsapp() {
    if (!props.canManageWa || disconnectBusy.value) return;
    disconnectBusy.value = true;
    stopPolling();
    try {
        const { data } = await axios.post(route('cs-activity.wa.disconnect'), {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
        });
        lastAlertedSessionError = null;
        liveSession.value = {
            status: data.session?.status || 'disconnected',
            cs_phone: null,
            cs_wa_name: null,
            qr_data_url: null,
            message_count_today: 0,
            available_dates: [],
            last_connected_at: null,
            last_synced_at: null,
            last_error: null,
        };
        notifySuccess('Koneksi WA Business diputuskan.', 'WA Diputuskan');
    } catch (err: any) {
        const friendlyErr = toFriendlyErrorMessage(err, 'Gagal memutuskan sesi WA Business.');
        bridgeError.value = friendlyErr;
        notifyError(friendlyErr, 'Gagal Putuskan WA');
    } finally {
        disconnectBusy.value = false;
    }
}

async function fetchOlderWaHistory() {
    if (!props.canManageWa || fetchHistoryBusy.value) return;
    fetchHistoryBusy.value = true;
    fetchHistoryNotice.value = null;
    analyzeError.value = null;
    try {
        const { data } = await axios.post(route('cs-activity.wa.fetch-history'), {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
            start_date: captureStartDate.value,
            end_date: captureEndDate.value,
            target_date: captureEndDate.value,
        });
        if (data.session) {
            liveSession.value = {
                ...liveSession.value,
                ...data.session,
                available_dates: Array.isArray(data.session.available_dates) ? data.session.available_dates : liveSession.value.available_dates,
            };
        }
        if (!data.ok && data.error) {
            const msg = toFriendlyErrorMessage(data.error, 'Gagal menarik riwayat chat WA.');
            analyzeError.value = msg;
            notifyError(msg, 'Gagal Tarik Riwayat');
        } else {
            fetchHistoryNotice.value = data.notice || 'Sinkronisasi riwayat selesai.';
            notifySuccess(fetchHistoryNotice.value || 'Riwayat chat selesai ditarik.', 'Tarik Riwayat');
        }
    } catch (err: any) {
        const msg = toFriendlyErrorMessage(err, 'Gagal menarik riwayat chat WA.');
        analyzeError.value = msg;
        notifyError(msg, 'Gagal Tarik Riwayat');
    } finally {
        fetchHistoryBusy.value = false;
    }
}

watch(
    () => [selectedTeamId.value, selectedCsUserId.value],
    () => {
        stopPolling();
        refreshSessionStatus(true);
    }
);

onMounted(() => {
    if (props.canManageWa) {
        refreshSessionStatus(true);
    }
});

onBeforeUnmount(() => {
    stopPolling();
});

// Export & AI Analysis state
const initialTodayYmd = props.waFilters.today_date || new Date().toISOString().split('T')[0];
const captureStartDate = ref<string>(initialTodayYmd);
const captureEndDate = ref<string>(initialTodayYmd);
const captureRangeLabel = computed(() => {
    if (captureStartDate.value === captureEndDate.value || !captureEndDate.value) {
        return formatDate(captureStartDate.value);
    }
    return `${formatDate(captureStartDate.value)} – ${formatDate(captureEndDate.value)}`;
});
const downloadingLiveTxt = ref<boolean>(false);
const sourceType = ref<'wa_bridge' | 'txt_upload' | 'txt_paste'>('wa_bridge');
const analysisMode = ref<'ai' | 'local'>('ai');
const selectedModel = ref<string>(props.aiConfig.default_model || 'ag/gemini-2.5-flash');
const pasteRawText = ref<string>('');
const uploadedTxtFile = ref<File | null>(null);
const analyzingBusy = ref<boolean>(false);
const analyzeError = ref<string | null>(null);
const lastAnalyzeResult = ref<{
    export_id: number;
    export_date: string;
    cs_phone: string | null;
    analysis_source: string;
    used_fallback: boolean;
    model_used: string;
    ai_error: string | null;
    total_chats_in_txt: number;
    matched_id_count: number;
    unmatched_count: number;
    clean_txt_preview: string;
    download_txt_url: string;
} | null>(null);
const showTxtPreview = ref<boolean>(false);
const showMiniGuide = ref<boolean>(false);
const showAdvancedAi = ref<boolean>(false);

const selectedCsMember = computed(() => {
    return csOptions.value.find((m: any) => Number(m.id) === Number(selectedCsUserId.value)) || null;
});

const statusHintDotClass = computed(() => {
    switch (liveSession.value.status) {
        case 'connected':
            return 'bg-emerald-500';
        case 'qr':
            return 'bg-amber-500';
        case 'connecting':
            return 'bg-sky-500 animate-pulse';
        case 'error':
            return 'bg-rose-500';
        default:
            return 'bg-slate-400';
    }
});

function handleFileSelect(event: Event) {
    const target = event.target as HTMLInputElement;
    uploadedTxtFile.value = target.files?.[0] || null;
}

async function downloadLiveTxtFromBridge() {
    if (!props.canManageWa || downloadingLiveTxt.value) return;
    downloadingLiveTxt.value = true;
    analyzeError.value = null;
    try {
        const response = await axios.get(route('cs-activity.wa.preview-txt'), {
            params: {
                team_id: selectedTeamId.value,
                cs_user_id: selectedCsUserId.value,
                start_date: captureStartDate.value,
                end_date: captureEndDate.value,
                export_date: captureEndDate.value,
                download: 1,
                mode: analysisMode.value,
                model: selectedModel.value,
            },
            responseType: 'blob',
        });

        const disposition = String(response.headers['content-disposition'] || '');
        const match = /filename="?([^"]+)"?/i.exec(disposition);
        const fallbackSlug = captureStartDate.value === captureEndDate.value
            ? captureEndDate.value
            : `${captureStartDate.value}-sd-${captureEndDate.value}`;
        const filename = match?.[1] || `wa-id-cs-${fallbackSlug}.txt`;

        const blobUrl = window.URL.createObjectURL(new Blob([response.data], { type: 'text/plain;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(blobUrl);

        const exportMode = String(response.headers['x-omsetin-export-mode'] || 'matched-ids');
        if (exportMode === 'raw-fallback') {
            notifyInfo('Belum ada ID di pesan ke-1/2; file .txt berisi teks chat WA mentah berhasil diunduh.', 'Unduh .txt');
        } else {
            notifySuccess('File .txt hasil penyaringan WA berhasil diunduh.', 'Unduh .txt');
        }
    } catch (err: any) {
        let serverError: string | null = null;
        if (err?.response?.data instanceof Blob) {
            try {
                const rawJson = await err.response.data.text();
                const parsed = JSON.parse(rawJson);
                if (parsed?.error) serverError = String(parsed.error);
            } catch {
                // ignore non-json blob
            }
        }
        const msg = serverError || toFriendlyErrorMessage(err, 'Belum ada data chat teks WA untuk periode ini.');
        analyzeError.value = msg;
        notifyWarning(msg, 'Data Chat Kosong');
    } finally {
        downloadingLiveTxt.value = false;
    }
}

async function runExportAndAnalyze() {
    if (!props.canManageWa || analyzingBusy.value) return;
    analyzingBusy.value = true;
    analyzeError.value = null;

    try {
        let response;
        if (sourceType.value === 'txt_upload') {
            if (!uploadedTxtFile.value) {
                const msg = 'Pilih file .txt chat WhatsApp terlebih dahulu.';
                analyzeError.value = msg;
                notifyWarning(msg, 'File Belum Dipilih');
                analyzingBusy.value = false;
                return;
            }
            const formData = new FormData();
            formData.append('team_id', String(selectedTeamId.value));
            formData.append('cs_user_id', String(selectedCsUserId.value));
            formData.append('export_date', captureEndDate.value);
            formData.append('start_date', captureStartDate.value);
            formData.append('end_date', captureEndDate.value);
            formData.append('source_type', 'txt_upload');
            formData.append('mode', analysisMode.value);
            formData.append('model', selectedModel.value);
            if (liveSession.value.cs_phone) {
                formData.append('cs_phone', liveSession.value.cs_phone);
            }
            formData.append('txt_file', uploadedTxtFile.value);
            response = await axios.post(route('cs-activity.wa.analyze'), formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
        } else {
            if (sourceType.value === 'txt_paste' && !pasteRawText.value.trim()) {
                const msg = 'Tempel teks chat WA yang ingin diambil ID-nya dulu.';
                analyzeError.value = msg;
                notifyWarning(msg, 'Teks Masih Kosong');
                analyzingBusy.value = false;
                return;
            }
            response = await axios.post(route('cs-activity.wa.analyze'), {
                team_id: selectedTeamId.value,
                cs_user_id: selectedCsUserId.value,
                export_date: captureEndDate.value,
                start_date: captureStartDate.value,
                end_date: captureEndDate.value,
                source_type: sourceType.value,
                cs_phone: liveSession.value.cs_phone || null,
                raw_text: sourceType.value === 'txt_paste' ? pasteRawText.value : null,
                mode: analysisMode.value,
                model: selectedModel.value,
            });
        }

        lastAnalyzeResult.value = response.data;
        if (response.data?.cs_phone && !liveSession.value.cs_phone) {
            liveSession.value.cs_phone = response.data.cs_phone;
        }
        notifySuccess(
            `Selesai menyaring chat: ${response.data?.matched_id_count || 0} ID valid ditemukan.`,
            'Analisis Chat Selesai'
        );
        router.reload({
            only: ['waLeads', 'waExports', 'waSummary', 'waSessions'],
        });
    } catch (err: any) {
        const msg = toFriendlyErrorMessage(err, 'Gagal mengambil atau menyaring chat WA.');
        analyzeError.value = msg;
        notifyError(msg, 'Gagal Ambil ID Chat');
    } finally {
        analyzingBusy.value = false;
    }
}

// Filters & search on collected IDs table
const waIdStatus = ref<string>(props.waFilters.id_status || 'all');
const waSearch = ref<string>(props.waFilters.search || '');
let searchTimeout: ReturnType<typeof setTimeout> | null = null;

function applyWaFilters() {
    const targetRoute = props.waRouteName || 'cs-activity.index';
    router.get(
        route(targetRoute),
        {
            start_date: props.filters.start_date,
            end_date: props.filters.end_date,
            cs_id: props.filters.cs_id,
            ...(targetRoute === 'cs-activity.index' ? { tab: 'whatsapp' } : {}),
            wa_id_status: waIdStatus.value,
            wa_search: waSearch.value.trim() || undefined,
        },
        {
            only: ['waLeads', 'waExports', 'waSummary', 'waFilters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
}

watch(waSearch, () => {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => applyWaFilters(), 350);
});

onBeforeUnmount(() => {
    if (searchTimeout) clearTimeout(searchTimeout);
});

const syncCountMode = ref<'matched_only' | 'all_chats'>('matched_only');
const syncingReport = ref<boolean>(false);

function syncLeadsToDailyReport() {
    if (!props.canManageWa || syncingReport.value) return;
    syncingReport.value = true;
    router.post(
        route('cs-activity.wa.sync-report'),
        {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
            report_date: captureEndDate.value,
            count_mode: syncCountMode.value,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                notifyError(toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal sinkronisasi ke Report Chat.'), 'Gagal Sinkron');
            },
            onFinish: () => {
                syncingReport.value = false;
            },
        }
    );
}

function buildSpreadsheetUrl(format: 'xlsx' | 'csv' | 'txt'): string {
    return route('cs-activity.wa.leads.export', {
        start_date: props.filters.start_date,
        end_date: props.filters.end_date,
        cs_id: props.filters.cs_id,
        wa_id_status: waIdStatus.value,
        wa_search: waSearch.value.trim() || undefined,
        format,
    });
}

const copiedKey = ref<string | null>(null);

async function copyText(val: string, key: string) {
    if (!val) return;
    try {
        await navigator.clipboard.writeText(val);
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = null;
        }, 1800);
    } catch {
        notifyWarning('Browser memblokir salin otomatis. Silakan salin teks secara manual.', 'Gagal Salin');
    }
}

async function copyAllVisibleList() {
    const rows = props.waLeads?.data || [];
    if (!rows.length) return;
    const text = rows
        .map((r: any) => `${r.lead_code || 'TANPA_ID'}\t${r.customer_phone || '-'}\t${r.cs_phone || '-'}`)
        .join('\n');
    await copyText(text, 'bulk-list');
}

const deletingLead = ref<any>(null);
const deletingBusy = ref<boolean>(false);

function confirmDeleteLead() {
    if (!deletingLead.value || deletingBusy.value) return;
    deletingBusy.value = true;
    router.delete(route('cs-activity.wa.leads.destroy', deletingLead.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deletingLead.value = null;
        },
        onError: (errors) => {
            notifyError(toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal menghapus baris ID chat.'), 'Gagal Hapus');
        },
        onFinish: () => {
            deletingBusy.value = false;
        },
    });
}

const sessionStatusMeta = computed(() => {
    switch (liveSession.value.status) {
        case 'connected':
            return { label: 'Terhubung', badgeClass: 'bg-emerald-50 text-emerald-800 border-emerald-300' };
        case 'qr':
            return { label: 'Siap Scan QR', badgeClass: 'bg-amber-50 text-amber-800 border-amber-300' };
        case 'connecting':
            return { label: 'Menghubungkan...', badgeClass: 'bg-sky-50 text-sky-800 border-sky-300' };
        case 'error':
            return { label: 'Perlu Scan Ulang', badgeClass: 'bg-rose-50 text-rose-800 border-rose-300' };
        default:
            return { label: 'Belum Terhubung', badgeClass: 'bg-slate-100 text-slate-600 border-slate-300' };
    }
});
</script>

<template>
    <div class="space-y-5">
        <!-- Mini Tutorial (Default Tertutup & Ringkas) -->
        <div class="om-panel">
            <div class="om-panel-header border-l-4 border-l-indigo-600">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                        <BookOpen class="w-4 h-4 text-indigo-600" />
                        <span>Panduan Singkat</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        3 langkah scan QR WA Business dan aturan penyaringan ID chat ke-1 &amp; ke-2.
                    </p>
                </div>

                <button
                    type="button"
                    @click="showMiniGuide = !showMiniGuide"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold shadow-xs transition cursor-pointer shrink-0"
                >
                    <ChevronUp v-if="showMiniGuide" class="w-3.5 h-3.5 text-indigo-600" />
                    <ChevronDown v-else class="w-3.5 h-3.5 text-indigo-600" />
                    {{ showMiniGuide ? 'Tutup' : 'Buka Panduan' }}
                </button>
            </div>

            <div v-if="showMiniGuide" class="p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 bg-white">
                <!-- 1. Alur 3 Langkah CS -->
                <div class="lg:col-span-5 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
                    <div class="text-xs font-extrabold text-indigo-700 uppercase tracking-wide">
                        1. Alur 3 Langkah CS
                    </div>
                    <ol class="space-y-2 text-xs text-slate-700">
                        <li class="flex items-start gap-2.5 rounded-lg bg-white border border-slate-200 p-2.5">
                            <span class="shrink-0 w-5 h-5 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">1</span>
                            <span>Klik tombol <strong class="text-slate-900">Hubungkan WA Business</strong> lalu scan QR lewat WA Business di HP.</span>
                        </li>
                        <li class="flex items-start gap-2.5 rounded-lg bg-white border border-slate-200 p-2.5">
                            <span class="shrink-0 w-5 h-5 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">2</span>
                            <span>Pilih <strong>Tanggal Chat</strong>, lalu klik tombol <strong class="text-slate-900">Ambil &amp; Analisis ID Chat</strong>.</span>
                        </li>
                        <li class="flex items-start gap-2.5 rounded-lg bg-white border border-slate-200 p-2.5">
                            <span class="shrink-0 w-5 h-5 rounded-full bg-indigo-600 text-white text-[11px] font-bold flex items-center justify-center">3</span>
                            <span>
                                Unduh hasil lewat tombol <strong class="text-slate-900">Download .txt</strong>
                                <template v-if="canSyncReport !== false">
                                    atau klik <strong class="text-slate-900">Sync ke Report Chat</strong>.
                                </template>
                                <template v-else>
                                    atau ekspor <strong class="text-slate-900">Excel / CSV</strong> di tabel bawah.
                                </template>
                            </span>
                        </li>
                    </ol>
                </div>

                <!-- 2. Cara Bedakan Tombol vs Bukan Tombol -->
                <div class="lg:col-span-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
                    <div class="text-xs font-extrabold text-indigo-700 uppercase tracking-wide flex items-center gap-1.5">
                        <MousePointerClick class="w-3.5 h-3.5" />
                        2. Mana Tombol vs Bukan Tombol?
                    </div>

                    <div class="space-y-2 text-xs">
                        <div class="rounded-lg bg-white border border-slate-200 p-2.5 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-1.5 select-none pointer-events-none" aria-hidden="true">
                                <span class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-[11px] font-bold shadow-xs">Contoh Tombol</span>
                                <span class="px-2.5 py-1 rounded-lg bg-white border-2 border-slate-300 text-slate-700 text-[11px] font-bold shadow-xs">Tombol Outlined</span>
                            </div>
                            <p class="text-[11px] text-slate-600 leading-relaxed">
                                <strong class="text-slate-900">Bisa Diklik (Tombol):</strong> Berwarna penuh atau berbingkai tebal tegas + punya bayangan halus.
                            </p>
                        </div>

                        <div class="rounded-lg bg-white border border-slate-200 p-2.5 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-1.5 select-none pointer-events-none" aria-hidden="true">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-slate-100 border border-dashed border-slate-300 text-slate-700 text-[11px] font-semibold">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Terhubung
                                </span>
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-dashed border-indigo-300 font-mono text-[11px] font-bold text-indigo-800">8900</span>
                            </div>
                            <p class="text-[11px] text-slate-600 leading-relaxed">
                                <strong class="text-slate-900">Bukan Tombol (Hanya Info):</strong> Label berbingkai putus-putus / angka biasa. Hanya penanda status &amp; kode ID.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- 3. Tips Aturan ID Chat -->
                <div class="lg:col-span-3 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2.5">
                    <div class="text-xs font-extrabold text-indigo-700 uppercase tracking-wide">
                        3. Tips Aturan ID Chat 1&ndash;2
                    </div>
                    <ul class="rounded-lg bg-white border border-slate-200 p-3 space-y-1.5 text-[11px] text-slate-600 leading-relaxed list-disc pl-6">
                        <li>ID <strong class="text-slate-900">4&ndash;10 digit</strong> (cth: <strong class="font-mono text-slate-900">8900</strong>, <strong class="font-mono text-slate-900">9900110</strong>) diambil hanya jika ada di <strong class="text-slate-900">chat ke-1 atau ke-2</strong>.</li>
                        <li>Chat tanpa ID, ID &lt;4 / &gt;10 digit, &amp; ID di chat ke-3+ otomatis <strong class="text-slate-900">diabaikan</strong>.</li>
                        <li>Angka <strong class="text-slate-900">Nomor HP</strong> (<span class="font-mono">08... / +62...</span>) tidak akan dianggap ID.</li>
                        <li>Foto/video/stiker otomatis dilewati.</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Ringkasan Status -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="rounded-2xl border border-slate-300/90 border-t-4 border-t-emerald-500 bg-white p-4 cursor-default select-none">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Status WA CS</div>
                <div class="mt-2">
                    <span
                        class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg border border-dashed text-xs font-bold"
                        :class="sessionStatusMeta.badgeClass"
                    >
                        <span class="w-2 h-2 rounded-full" :class="statusHintDotClass"></span>
                        {{ sessionStatusMeta.label }}
                    </span>
                </div>
                <div class="text-xs font-mono text-slate-600 mt-2">
                    No HP: <strong>{{ liveSession.cs_phone || '-' }}</strong>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-300/90 border-t-4 border-t-indigo-600 bg-white p-4 cursor-default select-none">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">ID Valid (Chat 1&ndash;2)</div>
                <div class="text-2xl font-black font-mono text-indigo-700 mt-1">
                    {{ (waSummary?.withIdCount || 0).toLocaleString('id-ID') }}
                </div>
                <div class="text-[11px] text-slate-500 mt-1">
                    <strong>{{ (waSummary?.uniqueIdCount || 0).toLocaleString('id-ID') }}</strong> ID unik ({{ formatDate(filters.start_date) }} &ndash; {{ formatDate(filters.end_date) }})
                </div>
            </div>

            <div class="rounded-2xl border border-slate-300/90 border-t-4 border-t-amber-500 bg-white p-4 cursor-default select-none">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Chat Diabaikan</div>
                <div class="text-2xl font-black font-mono text-amber-700 mt-1">
                    {{ (waSummary?.withoutIdCount || 0).toLocaleString('id-ID') }}
                </div>
                <div class="text-[11px] text-slate-500 mt-1">
                    Tanpa ID / Nomor HP / chat ke-3+
                </div>
            </div>
        </div>

        <!-- Langkah 1 & Langkah 2 Side-by-Side -->
        <div v-if="canManageWa" class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <!-- Langkah 1: Koneksi WA Business -->
            <div class="om-panel xl:col-span-5">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <QrCode class="w-4 h-4 text-emerald-600" />
                            Langkah 1: Hubungkan WA Business
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Scan QR dari WA Business di HP Anda.
                        </p>
                    </div>
                </div>

                <div class="p-5 space-y-4">
                    <!-- Identitas Akun CS -->
                    <div
                        v-if="lockCsToSelf"
                        class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3.5 py-2 flex items-center justify-between gap-2 text-xs text-slate-700 select-none"
                    >
                        <span class="truncate">
                            CS: <strong class="text-slate-900">{{ selectedCsMember?.name || 'CS' }}</strong>
                            <span v-if="selectedCsMember?.cs_code" class="ml-1 font-mono text-[11px] text-indigo-700">({{ selectedCsMember.cs_code }})</span>
                            <span v-if="selectedTeam" class="text-slate-500"> &bull; {{ selectedTeam.name }}</span>
                        </span>
                        <Lock class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                    </div>

                    <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div v-if="teams.length > 1">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Tim</label>
                            <select v-model="selectedTeamId" class="w-full text-xs rounded-xl border-slate-300 py-2">
                                <option v-for="t in teams" :key="t.id" :value="Number(t.id)">{{ t.name }}</option>
                            </select>
                        </div>

                        <div :class="teams.length <= 1 ? 'sm:col-span-2' : ''">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Akun CS</label>
                            <select v-model="selectedCsUserId" class="w-full text-xs rounded-xl border-slate-300 py-2">
                                <option v-for="cs in csOptions" :key="cs.id" :value="Number(cs.id)">
                                    {{ cs.name }} {{ cs.cs_code ? `(${cs.cs_code})` : '' }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Offline QR Fallback Notice (ringkas, tanpa jargon teknis) -->
                    <div v-if="!bridgeReachable" class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 flex items-center gap-2">
                        <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0" />
                        <span>Scan QR sedang offline. Pakai <strong>Upload .txt</strong> atau <strong>Tempel Teks</strong> di sebelah kanan.</span>
                    </div>

                    <!-- QR Code / Connected Area -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col items-center text-center gap-3">
                        <template v-if="liveSession.qr_data_url && liveSession.status === 'qr'">
                            <img
                                :src="liveSession.qr_data_url"
                                alt="QR Code WhatsApp Business"
                                class="w-48 h-48 rounded-xl border border-slate-300 bg-white p-2 shadow-xs"
                            />
                            <div class="text-xs text-slate-700 font-semibold max-w-xs">
                                Buka <strong>WA Business &rarr; Perangkat Tertaut &rarr; Tautkan Perangkat</strong> lalu scan QR ini.
                            </div>
                        </template>

                        <template v-else-if="liveSession.status === 'connected'">
                            <div class="p-3 rounded-full bg-emerald-100 text-emerald-700">
                                <CheckCircle2 class="w-7 h-7" />
                            </div>
                            <div class="select-none">
                                <div class="text-sm font-extrabold text-slate-900">
                                    WA Business Terhubung {{ liveSession.cs_wa_name ? `(${liveSession.cs_wa_name})` : '' }}
                                </div>
                                <div class="text-xs font-mono text-emerald-700 font-bold mt-0.5">
                                    {{ liveSession.cs_phone || '-' }}
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1">
                                    <strong>{{ liveSession.message_count_today }}</strong> pesan terekam hari ini
                                </div>
                            </div>
                        </template>

                        <template v-else-if="liveSession.status === 'connecting'">
                            <div class="p-3 rounded-full bg-sky-100 text-sky-700">
                                <Loader2 class="w-7 h-7 animate-spin" />
                            </div>
                            <div class="text-xs text-slate-700 max-w-xs font-semibold">
                                Sedang menyambungkan dengan WA Business...
                            </div>
                        </template>

                        <template v-else>
                            <div class="p-3 rounded-full bg-slate-200/70 text-slate-500">
                                <QrCode class="w-7 h-7" />
                            </div>
                            <div class="text-xs text-slate-600 max-w-xs">
                                {{ liveSession.status === 'error'
                                    ? 'Koneksi terputus. Klik Scan QR Baru untuk menyambungkan ulang.'
                                    : 'Klik Hubungkan WA Business untuk menampilkan QR Code.' }}
                            </div>
                        </template>

                        <div
                            v-if="liveSession.last_error && (liveSession.status === 'error' || liveSession.status === 'disconnected')"
                            class="text-[11px] text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-1.5 font-medium"
                        >
                            {{ liveSession.last_error }}
                        </div>

                        <!-- Tombol Aksi Koneksi WA -->
                        <div class="w-full pt-1 flex flex-wrap items-center justify-center gap-2">
                            <button
                                v-if="liveSession.status !== 'connected'"
                                type="button"
                                :disabled="connectBusy"
                                @click="connectWhatsapp(liveSession.status === 'error' || liveSession.status === 'qr')"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                <Loader2 v-if="connectBusy" class="w-3.5 h-3.5 animate-spin" />
                                <QrCode v-else class="w-3.5 h-3.5" />
                                {{ liveSession.status === 'qr' ? 'Buat QR Baru' : liveSession.status === 'error' ? 'Scan QR Baru' : liveSession.status === 'connecting' ? 'Muat Ulang Koneksi' : 'Hubungkan WA Business' }}
                            </button>

                            <button
                                v-if="liveSession.status === 'error'"
                                type="button"
                                :disabled="connectBusy"
                                @click="connectWhatsapp(false)"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-sky-50 border-2 border-sky-300 hover:bg-sky-100 text-sky-800 text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                Sambung Ulang
                            </button>

                            <button
                                type="button"
                                :disabled="pollingBusy"
                                @click="refreshSessionStatus(false)"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 disabled:opacity-60 text-slate-700 text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                <RefreshCw class="w-3.5 h-3.5" :class="pollingBusy ? 'animate-spin' : ''" />
                                {{ pollingBusy ? 'Memeriksa...' : 'Cek Status' }}
                            </button>

                            <button
                                v-if="liveSession.status !== 'disconnected'"
                                type="button"
                                :disabled="disconnectBusy"
                                @click="disconnectWhatsapp"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-rose-50 text-rose-700 border-2 border-rose-300 hover:bg-rose-100 text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                <WifiOff class="w-3.5 h-3.5" />
                                Putuskan
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Langkah 2: Ambil Chat Teks & Analisis ID -->
            <div class="om-panel xl:col-span-7">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <Sparkles class="w-4 h-4 text-indigo-600" />
                            Langkah 2: Ambil Chat &amp; Kumpulkan ID (Chat 1&ndash;2)
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Menyaring ID valid ke format <code class="font-mono">id, no_hp_customer, no_hp_cs</code>.
                        </p>
                    </div>
                </div>

                <div class="p-5 space-y-4">
                    <!-- Pilih Sumber Data & Tanggal -->
                    <div class="space-y-2">
                        <label class="block text-xs font-bold text-slate-700">Pilih Cara Pengambilan Data Chat:</label>
                        <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1 gap-1 border border-slate-200">
                            <button
                                type="button"
                                @click="sourceType = 'wa_bridge'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="sourceType === 'wa_bridge' ? 'bg-white text-indigo-700 shadow-xs border border-indigo-200' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <Wifi class="w-3.5 h-3.5" /> Dari WA Terhubung
                            </button>
                            <button
                                type="button"
                                @click="sourceType = 'txt_upload'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="sourceType === 'txt_upload' ? 'bg-white text-indigo-700 shadow-xs border border-indigo-200' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <Upload class="w-3.5 h-3.5" /> Upload File .txt
                            </button>
                            <button
                                type="button"
                                @click="sourceType = 'txt_paste'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="sourceType === 'txt_paste' ? 'bg-white text-indigo-700 shadow-xs border border-indigo-200' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <ClipboardPaste class="w-3.5 h-3.5" /> Tempel Teks Chat
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Rentang Tanggal Chat *</label>
                            <MetaDateRangePicker
                                v-model:start-date="captureStartDate"
                                v-model:end-date="captureEndDate"
                                align="left"
                            />
                        </div>

                        <div class="flex sm:justify-end">
                            <button
                                type="button"
                                @click="showAdvancedAi = !showAdvancedAi"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition cursor-pointer"
                            >
                                <SlidersHorizontal class="w-3.5 h-3.5 text-slate-500" />
                                {{ showAdvancedAi ? 'Tutup Pengaturan AI' : `Mode: ${analysisMode === 'ai' ? 'AI Otomatis' : 'Lokal Cepat'} (Ubah)` }}
                            </button>
                        </div>
                    </div>

                    <!-- Pengaturan AI Opsional (Tersembunyi agar tidak membingungkan CS) -->
                    <div v-show="showAdvancedAi" class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Mode Analisis</label>
                            <select v-model="analysisMode" class="w-full text-xs rounded-xl border-slate-300 py-2 font-semibold bg-white">
                                <option value="ai">9Router AI (Otomatis + Fallback)</option>
                                <option value="local">Parser Lokal Cepat (Tanpa AI)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Model AI (9Router)</label>
                            <select
                                v-model="selectedModel"
                                :disabled="analysisMode === 'local'"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 bg-white disabled:bg-slate-100"
                            >
                                <option v-for="m in aiConfig.curated_models" :key="m.id" :value="m.id">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Input Sumber 1: WA Terhubung -->
                    <div v-if="sourceType === 'wa_bridge'" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-xs text-slate-600 space-y-3">
                        <p>
                            Mengambil seluruh chat <strong>teks saja</strong> periode <strong>{{ captureRangeLabel }}</strong> lalu menyaring hanya chat yang memiliki ID di pesan ke-1 atau ke-2.
                        </p>

                        <!-- Cached available dates chips -->
                        <div v-if="liveSession.available_dates?.length" class="space-y-1.5">
                            <div class="text-[11px] font-bold text-slate-700">
                                Tombol Pilih Cepat Tanggal ({{ liveSession.available_dates.length }} hari tersedia):
                            </div>
                            <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                                <button
                                    v-for="item in liveSession.available_dates"
                                    :key="item.date"
                                    type="button"
                                    @click="captureStartDate = item.date; captureEndDate = item.date"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold border-2 shadow-2xs transition cursor-pointer"
                                    :class="captureStartDate === item.date && captureEndDate === item.date
                                        ? 'bg-indigo-600 text-white border-indigo-600'
                                        : 'bg-white text-slate-700 border-slate-300 hover:bg-indigo-50'"
                                >
                                    {{ formatDate(item.date) }} ({{ item.message_count }})
                                </button>
                            </div>
                        </div>

                        <div v-if="fetchHistoryNotice" class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-[11px] text-sky-900 font-medium">
                            {{ fetchHistoryNotice }}
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <button
                                type="button"
                                @click="downloadLiveTxtFromBridge"
                                :disabled="downloadingLiveTxt || !bridgeReachable || liveSession.status !== 'connected'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold shadow-2xs transition cursor-pointer"
                            >
                                <Loader2 v-if="downloadingLiveTxt" class="w-3.5 h-3.5 animate-spin" />
                                <Download v-else class="w-3.5 h-3.5" />
                                {{ downloadingLiveTxt ? 'Menyiapkan .txt...' : 'Unduh .txt Langsung' }}
                            </button>

                            <button
                                type="button"
                                @click="fetchOlderWaHistory"
                                :disabled="fetchHistoryBusy || !bridgeReachable || liveSession.status !== 'connected'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-sky-50 border-2 border-sky-200 hover:bg-sky-100 disabled:opacity-40 text-sky-800 text-xs font-bold shadow-2xs transition cursor-pointer"
                            >
                                <RefreshCw class="w-3.5 h-3.5" :class="fetchHistoryBusy ? 'animate-spin' : ''" />
                                {{ fetchHistoryBusy ? 'Menarik Chat...' : `Tarik Riwayat (${captureRangeLabel})` }}
                            </button>
                        </div>
                    </div>

                    <!-- Input Sumber 2: Upload .txt -->
                    <div v-else-if="sourceType === 'txt_upload'" class="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-4 space-y-2">
                        <label class="block text-xs font-bold text-slate-700">
                            Pilih File .txt Export Chat WhatsApp
                        </label>
                        <input
                            type="file"
                            accept=".txt,text/plain"
                            @change="handleFileSelect"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 file:cursor-pointer"
                        />
                        <p class="text-[11px] text-slate-500">
                            Foto/video/stiker (<code class="font-mono">&lt;Media omitted&gt;</code>) dilewati otomatis.
                        </p>
                    </div>

                    <!-- Input Sumber 3: Paste Teks -->
                    <div v-else class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700">
                            Tempel Teks Chat / Isi File .txt di sini
                        </label>
                        <textarea
                            v-model="pasteRawText"
                            rows="5"
                            placeholder="Contoh:&#10;=== CHAT #1 ===&#10;CUSTOMER_PHONE: 6281311112222&#10;[09:15] Customer: 8900 Halo kak mau pesan DVN"
                            class="w-full text-xs font-mono rounded-xl border-slate-300"
                        ></textarea>
                    </div>

                    <div v-if="analyzeError" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700 font-semibold">
                        {{ analyzeError }}
                    </div>

                    <!-- Tombol Utama Eksekusi -->
                    <div class="flex flex-wrap items-center justify-between gap-3 pt-1 border-t border-slate-200">
                        <div class="text-[11px] text-slate-500 select-none">
                            <template v-if="liveSession.cs_phone">
                                No HP CS: <strong class="font-mono text-slate-800">{{ liveSession.cs_phone }}</strong>
                            </template>
                        </div>
                        <button
                            type="button"
                            :disabled="analyzingBusy"
                            @click="runExportAndAnalyze"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-extrabold shadow-sm transition cursor-pointer"
                        >
                            <Loader2 v-if="analyzingBusy" class="w-4 h-4 animate-spin" />
                            <Zap v-else-if="analysisMode === 'local'" class="w-4 h-4" />
                            <Sparkles v-else class="w-4 h-4" />
                            {{ analyzingBusy ? 'Sedang Menyaring Chat...' : 'Ambil & Analisis ID Chat' }}
                        </button>
                    </div>

                    <!-- Instant Analysis Result Card -->
                    <div v-if="lastAnalyzeResult" class="rounded-xl border border-emerald-300 bg-emerald-50/70 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs font-extrabold text-emerald-900 flex items-center gap-1.5">
                                <CheckCircle2 class="w-4 h-4 text-emerald-600" />
                                Selesai Dianalisis ({{ formatDate(lastAnalyzeResult.export_date) }})
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="showTxtPreview = !showTxtPreview"
                                    class="px-3 py-1 rounded-lg bg-white border-2 border-emerald-300 text-emerald-800 text-[11px] font-bold hover:bg-emerald-100 shadow-2xs cursor-pointer"
                                >
                                    {{ showTxtPreview ? 'Tutup Preview' : 'Lihat Preview .txt' }}
                                </button>
                                <a
                                    :href="lastAnalyzeResult.download_txt_url"
                                    class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-emerald-700 text-white text-[11px] font-bold hover:bg-emerald-800 shadow-xs"
                                >
                                    <Download class="w-3 h-3" /> Download .txt
                                </a>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px] select-none">
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">Total Chat</span>
                                <strong class="font-mono text-slate-900 text-xs">{{ lastAnalyzeResult.total_chats_in_txt }}</strong>
                            </div>
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">ID Valid (1&ndash;2)</span>
                                <strong class="font-mono text-indigo-700 text-xs">{{ lastAnalyzeResult.matched_id_count }}</strong>
                            </div>
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">Diabaikan</span>
                                <strong class="font-mono text-amber-700 text-xs">{{ lastAnalyzeResult.unmatched_count }}</strong>
                            </div>
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">No HP CS</span>
                                <strong class="font-mono text-emerald-700 text-xs">{{ lastAnalyzeResult.cs_phone || '-' }}</strong>
                            </div>
                        </div>

                        <div v-if="lastAnalyzeResult.ai_error" class="text-[11px] text-amber-800 bg-amber-100/80 rounded-lg px-2.5 py-1.5">
                            Catatan AI: {{ lastAnalyzeResult.ai_error }}
                        </div>

                        <pre
                            v-if="showTxtPreview"
                            class="max-h-56 overflow-auto rounded-lg bg-slate-900 text-slate-100 p-3 text-[11px] font-mono whitespace-pre-wrap"
                        >{{ lastAnalyzeResult.clean_txt_preview || '(Kosong — tidak ada chat yang lolos aturan ID chat 1-2)' }}</pre>
                    </div>
                </div>
            </div>
        </div>

        <!-- Collected IDs Table & Recent .txt Exports (Deferred) -->
        <Deferred :data="['waLeads', 'waExports']">
            <template #fallback>
                <div class="om-panel p-8 flex items-center justify-center gap-2 text-xs text-slate-500">
                    <Loader2 class="w-4 h-4 animate-spin text-indigo-600" />
                    Memuat data ID chat WhatsApp CS &amp; riwayat export .txt...
                </div>
            </template>

            <div class="space-y-6">
                <!-- Collected ID Table -->
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-sky-600">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Hasil Koleksi ID Chat Valid ({{ waLeads?.total || 0 }} Baris)
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Hanya chat dengan ID di pesan ke-1 atau ke-2 yang tersimpan dalam format id, no_hp_customer, no_hp_cs.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="copyAllVisibleList"
                                :disabled="!(waLeads?.data?.length)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                <Check v-if="copiedKey === 'bulk-list'" class="w-3.5 h-3.5 text-emerald-600" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                {{ copiedKey === 'bulk-list' ? 'Tersalin!' : 'Salin Tabel' }}
                            </button>

                            <a
                                v-if="waLeads?.data?.length"
                                :href="buildSpreadsheetUrl('txt')"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition"
                            >
                                <FileText class="w-3.5 h-3.5" /> Download .txt
                            </a>
                            <button
                                v-else
                                type="button"
                                @click="notifyWarning('Belum ada ID chat tersimpan di periode ini. Jalankan Ambil & Analisis ID Chat terlebih dahulu.', 'Data Masih Kosong')"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600/50 text-white text-xs font-bold shadow-xs cursor-not-allowed"
                            >
                                <FileText class="w-3.5 h-3.5" /> Download .txt
                            </button>

                            <a
                                :href="buildSpreadsheetUrl('xlsx')"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-emerald-300 hover:bg-emerald-50 text-emerald-800 text-xs font-bold shadow-2xs transition"
                            >
                                <FileSpreadsheet class="w-3.5 h-3.5" /> Excel
                            </a>

                            <a
                                :href="buildSpreadsheetUrl('csv')"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold shadow-2xs transition"
                            >
                                <Download class="w-3.5 h-3.5" /> CSV
                            </a>
                        </div>
                    </div>

                    <!-- Filter & Sync Toolbar -->
                    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <div class="relative">
                                <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    v-model="waSearch"
                                    type="text"
                                    placeholder="Cari ID 8900, No HP, atau nama..."
                                    class="pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300 w-56 bg-white"
                                />
                            </div>

                            <select
                                v-model="waIdStatus"
                                @change="applyWaFilters()"
                                class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                            >
                                <option value="all">Semua Chat Ber-ID (Chat 1–2)</option>
                                <option value="with_id">Hanya Chat Ber-ID</option>
                                <option value="without_id">Arsip Tanpa ID (Legacy)</option>
                            </select>
                        </div>

                        <div v-if="canManageWa && canSyncReport !== false" class="flex flex-wrap items-center gap-2">
                            <select
                                v-model="syncCountMode"
                                class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white text-slate-700 font-semibold"
                            >
                                <option value="matched_only">Hitung ID Valid Saja</option>
                                <option value="all_chats">Hitung Semua Chat Unik</option>
                            </select>

                            <button
                                type="button"
                                :disabled="syncingReport"
                                @click="syncLeadsToDailyReport"
                                class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                <Send class="w-3.5 h-3.5" />
                                {{ syncingReport ? 'Menyinkronkan...' : `Sync ke Report Chat (${formatDate(captureEndDate)})` }}
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="om-table">
                            <thead>
                                <tr>
                                    <th class="px-4 py-3.5">Tanggal &amp; Jam</th>
                                    <th class="px-4 py-3.5 text-center">ID Chat</th>
                                    <th class="px-4 py-3.5">No HP Customer</th>
                                    <th class="px-4 py-3.5">No HP CS</th>
                                    <th class="px-4 py-3.5">CS &amp; Tim</th>
                                    <th class="px-4 py-3.5">Cuplikan Chat</th>
                                    <th class="px-4 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in (waLeads?.data || [])" :key="row.id">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ formatDate(row.export_date) }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ row.first_message_time || '-' }}</div>
                                    </td>

                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span
                                            v-if="row.has_lead_code && row.lead_code"
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-100 border border-dashed border-indigo-300 text-indigo-800 font-mono text-xs font-black select-all cursor-default"
                                            title="Label ID Chat (bukan tombol)"
                                        >
                                            {{ row.lead_code }}
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-amber-50 border border-dashed border-amber-300 text-amber-800 text-[11px] font-semibold select-none cursor-default"
                                        >
                                            Tanpa ID
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-mono font-bold text-slate-900">{{ row.customer_phone || '-' }}</span>
                                            <button
                                                v-if="row.customer_phone"
                                                type="button"
                                                @click="copyText(row.customer_phone, `cust-${row.id}`)"
                                                title="Tombol salin No HP Customer"
                                                class="p-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-600 shadow-2xs cursor-pointer"
                                            >
                                                <Check v-if="copiedKey === `cust-${row.id}`" class="w-3 h-3 text-emerald-600" />
                                                <Copy v-else class="w-3 h-3" />
                                            </button>
                                        </div>
                                        <div v-if="row.customer_name" class="text-[11px] text-slate-500 truncate max-w-[180px]">
                                            {{ row.customer_name }}
                                        </div>
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap font-mono font-semibold text-emerald-700">
                                        {{ row.cs_phone || '-' }}
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-bold text-slate-800">{{ row.cs?.name || 'CS' }}</div>
                                        <div class="text-[10px] text-slate-500">
                                            {{ row.team?.name || '-' }} &bull;
                                            <span :class="row.extraction_source === 'ai' ? 'text-indigo-600 font-bold' : 'text-slate-500'">
                                                {{ row.extraction_source === 'ai' ? 'AI' : 'Lokal' }}
                                            </span>
                                        </div>
                                    </td>

                                    <td class="px-4 py-3 max-w-xs">
                                        <div class="text-xs text-slate-600 line-clamp-2" :title="row.top_snippet || ''">
                                            {{ row.top_snippet || '-' }}
                                        </div>
                                    </td>

                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <button
                                            v-if="isManager || Number(row.cs_user_id) === currentUserId"
                                            type="button"
                                            @click="deletingLead = row"
                                            title="Tombol hapus baris ini"
                                            class="p-1.5 rounded-lg bg-white border border-rose-300 text-rose-600 hover:bg-rose-50 shadow-2xs transition cursor-pointer"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="!(waLeads?.data?.length)">
                                    <td colspan="7" class="text-center py-10 text-xs text-slate-400">
                                        Belum ada data ID chat WA valid pada periode ini. Mulai dari Langkah 1 &amp; Langkah 2 di atas.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <TablePaginationBar
                        v-if="waLeads"
                        mode="server"
                        :from="waLeads.from"
                        :to="waLeads.to"
                        :total="waLeads.total"
                        :per-page="waLeads.per_page"
                        :per-page-options="[25]"
                        :links="waLeads.links"
                        item-label="ID chat WA"
                    />
                </div>

                <!-- Recent .txt Export History -->
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-slate-600">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                                <FileText class="w-4 h-4 text-slate-700" />
                                Riwayat File Export .txt (ID, No HP Customer, No HP WA)
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Unduh kembali file .txt berisi ID, No HP Customer, dan No HP WA CS kapan saja.
                            </p>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="om-table">
                            <thead>
                                <tr>
                                    <th class="px-4 py-3">Tanggal</th>
                                    <th class="px-4 py-3">CS &amp; No HP CS</th>
                                    <th class="px-4 py-3">Sumber</th>
                                    <th class="px-4 py-3 text-center">Total / ID Valid / Diabaikan</th>
                                    <th class="px-4 py-3">Engine</th>
                                    <th class="px-4 py-3 text-center">Unduh</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="exp in (waExports || [])" :key="exp.id">
                                    <td class="px-4 py-2.5 whitespace-nowrap font-bold text-slate-900">
                                        {{ formatDate(exp.export_date) }}
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <div class="font-bold text-slate-800">{{ exp.cs_name }}</div>
                                        <div class="text-[11px] font-mono text-emerald-700">{{ exp.cs_phone || '-' }}</div>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-xs">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-50 border border-dashed border-slate-300 text-slate-700 font-semibold select-none">
                                            {{ exp.source_type === 'wa_bridge' ? 'WA Terhubung' : exp.source_type === 'txt_upload' ? 'Upload .txt' : 'Tempel Teks' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-center whitespace-nowrap font-mono text-xs">
                                        <strong>{{ exp.total_chats_in_txt }}</strong> /
                                        <span class="text-indigo-700 font-bold">{{ exp.matched_id_count }}</span> /
                                        <span class="text-amber-700 font-bold">{{ exp.unmatched_count }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-xs text-slate-600">
                                        {{ exp.ai_model_used || exp.analysis_source || '-' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-center whitespace-nowrap">
                                        <a
                                            v-if="exp.has_txt_file && exp.download_txt_url"
                                            :href="exp.download_txt_url"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border-2 border-indigo-300 text-indigo-700 hover:bg-indigo-50 text-[11px] font-bold shadow-2xs"
                                        >
                                            <Download class="w-3 h-3" /> Unduh .txt
                                        </a>
                                        <span v-else class="text-[11px] text-slate-400">-</span>
                                    </td>
                                </tr>
                                <tr v-if="!(waExports?.length)">
                                    <td colspan="6" class="text-center py-8 text-xs text-slate-400">
                                        Belum ada riwayat export .txt pada periode ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </Deferred>

        <ConfirmModal
            :show="Boolean(deletingLead)"
            title="Hapus Data ID Chat WA?"
            :message="deletingLead ? `Yakin ingin menghapus baris ${deletingLead.lead_code ? 'ID ' + deletingLead.lead_code : 'Tanpa ID'} (${deletingLead.customer_phone || '-'})?` : ''"
            confirm-label="Ya, Hapus"
            tone="danger"
            :busy="deletingBusy"
            @confirm="confirmDeleteLead"
            @cancel="deletingLead = null"
        />
    </div>
</template>

