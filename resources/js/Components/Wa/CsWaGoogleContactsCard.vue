<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useEscapeKey } from '@/composables/useEscapeKey';
import { formatDate } from '@/utils/date';
import {
    notifyError,
    notifySuccess,
    notifyWarning,
    notifyInfo,
    toFriendlyErrorMessage,
} from '@/utils/notifications';
import {
    UserPlus,
    RefreshCw,
    Download,
    SlidersHorizontal,
    CheckCircle2,
    AlertTriangle,
    Unlink,
    Upload,
    Wifi,
    Loader2,
    Search,
    History,
    ChevronDown,
    ChevronUp,
    Clock,
    ShieldCheck,
    Copy,
    X,
} from 'lucide-vue-next';

export interface GoogleContactAccountInfo {
    id: number;
    team_id: number;
    cs_user_id: number;
    google_email: string;
    google_name: string | null;
    google_avatar: string | null;
    has_refresh_token: boolean;
    token_expires_at: string | null;
    auto_sync_enabled: boolean;
    auto_sync_interval_minutes: number;
    only_promo_leads: boolean;
    reset_per_day: boolean;
    name_prefix: string;
    name_template?: string;
    start_counter: number;
    ignore_phones: string[];
    last_synced_at: string | null;
    last_sync_status: string | null;
    last_sync_summary: string | null;
    last_sync_saved_count: number;
    total_saved_contacts: number;
    last_error: string | null;
}

export interface NameTemplatePreset {
    key: string;
    label: string;
    template: string;
    example: string;
}

export interface GoogleContactPreferenceInfo {
    id?: number;
    team_id: number;
    cs_user_id: number;
    auto_sync_enabled: boolean;
    auto_sync_interval_minutes: number;
    only_promo_leads: boolean;
    reset_per_day: boolean;
    name_prefix: string;
    name_template?: string;
    start_counter: number;
    ignore_phones: string[];
    updated_at?: string | null;
}

export interface GoogleContactSyncItemInfo {
    id: number;
    cs_user_id: number;
    chat_date: string | null;
    customer_phone: string;
    assigned_name: string;
    original_wa_name: string | null;
    google_resource_name: string | null;
    trigger_source: string;
    status: string;
    error_message: string | null;
    synced_at: string | null;
}

const props = defineProps<{
    selectedTeamId: number;
    selectedCsUserId: number;
    selectedCsName: string;
    captureStartDate: string;
    captureEndDate: string;
    waConnected: boolean;
    bridgeReachable: boolean;
    canManageWa: boolean;
    waRouteName?: string;
    googleContactsConfig: {
        configured: boolean;
        redirect_uri?: string;
        name_presets?: NameTemplatePreset[];
        accounts: Record<string, GoogleContactAccountInfo>;
        preferences?: Record<string, GoogleContactPreferenceInfo>;
        recentItems: GoogleContactSyncItemInfo[];
    };
}>();

const DEFAULT_NAME_TEMPLATE = '{PREFIX}{NO}-{D}{MMM}{YY}';
const BULAN_ID = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const DEFAULT_PRESETS: NameTemplatePreset[] = [
    { key: 'indonesian_short', label: 'Tanggal + Bulan Indonesia', template: '{PREFIX}{NO}-{D}{MMM}{YY}', example: 'A1-12Des26' },
    { key: 'slash_short', label: 'Tanggal Garis Miring', template: '{PREFIX}{NO}-{DD}/{MM}/{YY}', example: 'K1-15/12/26' },
    { key: 'dash_short', label: 'Tanggal Strip', template: '{PREFIX}{NO}-{DD}-{MM}-{YY}', example: 'K1-15-12-26' },
    { key: 'padded_slash', label: 'Nomor 2 Digit', template: '{PREFIX}{NO2}-{DD}/{MM}/{YY}', example: 'K01-15/12/26' },
    { key: 'slash_full_year', label: 'Tahun 4 Digit', template: '{PREFIX}{NO}-{DD}/{MM}/{YYYY}', example: 'K1-15/12/2026' },
    { key: 'date_first_slash', label: 'Tanggal di Depan', template: '{DD}/{MM}/{YY}-{PREFIX}{NO}', example: '15/12/26-K1' },
    { key: 'slash_with_id', label: 'Sertakan ID Chat', template: '{PREFIX}{NO}-{DD}/{MM}/{YY} [{ID}]', example: 'K1-15/12/26 [8900]' },
];

const TEMPLATE_TOKENS: Array<{ token: string; hint: string }> = [
    { token: '{PREFIX}', hint: 'Prefix kode (A, K, dll)' },
    { token: '{NO}', hint: 'Urut 1, 2, 3' },
    { token: '{NO2}', hint: 'Urut 01, 02' },
    { token: '{D}', hint: 'Tgl 5, 15' },
    { token: '{DD}', hint: 'Tgl 05, 15' },
    { token: '{M}', hint: 'Bln 5, 12' },
    { token: '{MM}', hint: 'Bln 05, 12' },
    { token: '{MMM}', hint: 'Bulan Des, Jan' },
    { token: '{YY}', hint: 'Tahun 26' },
    { token: '{YYYY}', hint: 'Tahun 2026' },
    { token: '{ID}', hint: 'ID chat terdeteksi' },
    { token: '{WA}', hint: 'Nama WA asal' },
];

const page = usePage();
const oauthError = computed<string | null>(() => {
    const errs = (page.props as any)?.errors || {};
    return errs.google_contacts ? String(errs.google_contacts) : null;
});

const localAccounts = ref<Record<string, GoogleContactAccountInfo>>({
    ...(props.googleContactsConfig?.accounts || {}),
});
const localPreferences = ref<Record<string, GoogleContactPreferenceInfo>>({
    ...(props.googleContactsConfig?.preferences || {}),
});
const localRecentItems = ref<GoogleContactSyncItemInfo[]>([
    ...(props.googleContactsConfig?.recentItems || []),
]);

watch(
    () => props.googleContactsConfig,
    (val) => {
        if (!val) return;
        localAccounts.value = { ...(val.accounts || {}) };
        localPreferences.value = { ...(val.preferences || {}) };
        localRecentItems.value = [...(val.recentItems || [])];
    },
    { deep: true }
);

const activeAccount = computed<GoogleContactAccountInfo | null>(() => {
    const key = String(props.selectedCsUserId);
    return localAccounts.value[key] || (localAccounts.value as any)[props.selectedCsUserId] || null;
});

const activePreference = computed<GoogleContactPreferenceInfo | GoogleContactAccountInfo | null>(() => {
    const key = String(props.selectedCsUserId);
    return (
        localPreferences.value[key]
        || (localPreferences.value as any)[props.selectedCsUserId]
        || activeAccount.value
        || null
    );
});

const csRecentItems = computed<GoogleContactSyncItemInfo[]>(() =>
    localRecentItems.value.filter((item) => Number(item.cs_user_id) === Number(props.selectedCsUserId))
);

// Settings state synced with selected CS's Google Contacts account (auto-save OFF by default)
const autoSyncEnabled = ref<boolean>(false);
const autoSyncInterval = ref<number>(1440);
const onlyPromoLeads = ref<boolean>(true);
const resetPerDay = ref<boolean>(true);
const namePrefix = ref<string>('A');
const nameTemplate = ref<string>(DEFAULT_NAME_TEMPLATE);
const startCounter = ref<number>(1);
const ignorePhonesText = ref<string>('');

const showSettings = ref<boolean>(false);
const showAdvancedTemplate = ref<boolean>(false);
const showExtraTools = ref<boolean>(false);
const showHistory = ref<boolean>(false);
const showSetupGuide = ref<boolean>(false);
const inputSource = ref<'wa_bridge' | 'txt_upload'>('wa_bridge');
const uploadedTxtFile = ref<File | null>(null);

useEscapeKey(() => {
    if (showSettings.value && !savingSettings.value) {
        showSettings.value = false;
    }
});

const savingSettings = ref<boolean>(false);
const previewBusy = ref<boolean>(false);
const syncBusy = ref<boolean>(false);
const vcfBusy = ref<boolean>(false);
const disconnectBusy = ref<boolean>(false);
const showDisconnectModal = ref<boolean>(false);

const previewResult = ref<any | null>(null);
const lastSyncBanner = ref<{ ok: boolean; text: string } | null>(null);

function hydrateRuleFieldsFromSaved(source: GoogleContactPreferenceInfo | GoogleContactAccountInfo | null) {
    autoSyncEnabled.value = source ? Boolean(source.auto_sync_enabled) : false;
    autoSyncInterval.value = source ? Number(source.auto_sync_interval_minutes || 1440) : 1440;
    onlyPromoLeads.value = source ? Boolean(source.only_promo_leads) : true;
    resetPerDay.value = source ? Boolean(source.reset_per_day) : true;
    namePrefix.value = source?.name_prefix || 'A';
    nameTemplate.value = source?.name_template || DEFAULT_NAME_TEMPLATE;
    startCounter.value = source ? Number(source.start_counter || 1) : 1;
    ignorePhonesText.value = (source?.ignore_phones || []).join('\n');
}

watch(
    () => props.selectedCsUserId,
    () => {
        hydrateRuleFieldsFromSaved(activePreference.value);
        previewResult.value = null;
        lastSyncBanner.value = null;
    },
    { immediate: true }
);

watch(
    activePreference,
    (pref) => {
        if (showSettings.value) return;
        hydrateRuleFieldsFromSaved(pref);
    }
);

const availablePresets = computed<NameTemplatePreset[]>(() =>
    props.googleContactsConfig?.name_presets?.length
        ? props.googleContactsConfig.name_presets
        : DEFAULT_PRESETS
);

const resolvedRedirectUri = computed<string>(() => {
    if (props.googleContactsConfig?.redirect_uri) {
        return props.googleContactsConfig.redirect_uri;
    }
    if (typeof window !== 'undefined') {
        return `${window.location.origin}/auth/google/callback`;
    }
    return '/auth/google/callback';
});

function sanitizeClientPrefix(raw: string): string {
    const cleaned = raw.trim().replace(/[^A-Za-z0-9]/g, '');
    return cleaned ? cleaned.slice(0, 12) : 'A';
}

function normalizeClientTemplate(raw: string): string {
    const cleaned = raw
        .trim()
        .replace(/[\r\n\t]+/g, ' ')
        .replace(/[^A-Za-z0-9\s\-_/.()[\]#:|{}]/g, '')
        .replace(/\s{2,}/g, ' ')
        .replace(/\{(prefix|no|no2|no3|dd|d|mmm|mm|m|yyyy|yy|id|wa)\}/gi, (_, tok: string) => `{${tok.toUpperCase()}}`)
        .slice(0, 80);
    return cleaned || DEFAULT_NAME_TEMPLATE;
}

const templateHasCounter = computed<boolean>(() =>
    /\{NO(?:2|3)?\}/i.test(nameTemplate.value.trim())
);

function renderTemplateSample(templateStr: string, prefixStr: string, num: number, ymdDate: string, leadId = '8900', waName = 'Budi'): string {
    const tpl = normalizeClientTemplate(templateStr);
    const prefix = sanitizeClientPrefix(prefixStr);
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymdDate);
    const year = match ? Number(match[1]) : 2026;
    const month = match ? Number(match[2]) : 12;
    const day = match ? Number(match[3]) : 15;
    const dd = String(day).padStart(2, '0');
    const mm = String(month).padStart(2, '0');
    const yy = String(year).slice(-2);
    const mmm = BULAN_ID[month] || mm;

    const map: Record<string, string> = {
        '{PREFIX}': prefix,
        '{NO}': String(num),
        '{NO2}': String(num).padStart(2, '0'),
        '{NO3}': String(num).padStart(3, '0'),
        '{D}': String(day),
        '{DD}': dd,
        '{M}': String(month),
        '{MM}': mm,
        '{MMM}': mmm,
        '{YY}': yy,
        '{YYYY}': String(year),
        '{ID}': leadId,
        '{WA}': waName,
    };

    const rendered = tpl.replace(/\{(PREFIX|NO|NO2|NO3|DD|D|MMM|MM|M|YYYY|YY|ID|WA)\}/g, (token) => map[token] ?? token);
    return rendered.replace(/\[\s*\]|\(\s*\)/g, '').replace(/\s{2,}/g, ' ').trim() || `${prefix}${num}`;
}

const sampleBaseDate = computed<string>(() => props.captureEndDate || props.captureStartDate || '2026-12-15');

const liveFormatSamples = computed<string[]>(() => {
    const start = resetPerDay.value ? 1 : Math.max(1, Number(startCounter.value || 1));
    return [start, start + 1, start + 2].map((n, idx) =>
        renderTemplateSample(
            nameTemplate.value || DEFAULT_NAME_TEMPLATE,
            namePrefix.value || 'A',
            n,
            sampleBaseDate.value,
            idx === 0 ? '8900' : idx === 1 ? '4512' : '0000',
            idx === 0 ? 'Budi' : idx === 1 ? 'Siti' : 'Rina'
        )
    );
});

const activeFormatBadge = computed<string>(() => liveFormatSamples.value[0] || 'A1-15Des26');

const hasUnsavedSettings = computed<boolean>(() => {
    const saved = activePreference.value;
    const savedAuto = saved ? Boolean(saved.auto_sync_enabled) : false;
    const savedInterval = saved ? Number(saved.auto_sync_interval_minutes || 1440) : 1440;
    const savedOnlyPromo = saved ? Boolean(saved.only_promo_leads) : true;
    const savedReset = saved ? Boolean(saved.reset_per_day) : true;
    const savedPrefix = saved?.name_prefix || 'A';
    const savedTemplate = saved?.name_template || DEFAULT_NAME_TEMPLATE;
    const savedStart = saved ? Number(saved.start_counter || 1) : 1;
    const savedIgnores = (saved?.ignore_phones || []).join('\n').trim();

    return (
        savedAuto !== autoSyncEnabled.value
        || savedInterval !== Number(autoSyncInterval.value)
        || savedOnlyPromo !== onlyPromoLeads.value
        || savedReset !== resetPerDay.value
        || savedPrefix !== sanitizeClientPrefix(namePrefix.value || 'A')
        || savedTemplate !== normalizeClientTemplate(nameTemplate.value || DEFAULT_NAME_TEMPLATE)
        || savedStart !== Math.max(1, Number(startCounter.value || 1))
        || savedIgnores !== ignorePhonesText.value.trim()
    );
});

function selectPresetTemplate(template: string) {
    nameTemplate.value = template;
}

function appendToken(token: string) {
    nameTemplate.value = `${nameTemplate.value}${token}`.slice(0, 80);
}

async function copyRedirectUri() {
    try {
        await navigator.clipboard.writeText(resolvedRedirectUri.value);
        notifySuccess('Redirect URI berhasil disalin.', 'Tersalin');
    } catch {
        notifyInfo(resolvedRedirectUri.value, 'Redirect URI');
    }
}

function formatIntervalLabel(minutes: number): string {
    if (minutes === 10080) return '1 Minggu';
    if (minutes === 2880) return '48 Jam';
    if (minutes === 1440) return '24 Jam';
    if (minutes === 60) return '1 Jam';
    return `${minutes} Menit`;
}

const connectUrl = computed<string>(() =>
    route('cs-activity.wa.google-contacts.connect', {
        team_id: props.selectedTeamId,
        cs_user_id: props.selectedCsUserId,
        return_route: props.waRouteName || 'cs-activity.wa.workspace',
    })
);

const rangeLabel = computed<string>(() =>
    props.captureStartDate === props.captureEndDate
        ? formatDate(props.captureStartDate)
        : `${formatDate(props.captureStartDate)} – ${formatDate(props.captureEndDate)}`
);

function formatDateTimeWib(iso: string | null): string {
    if (!iso) return '-';
    const dt = new Date(iso);
    if (Number.isNaN(dt.getTime())) return iso;
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    }).format(dt) + ' WIB';
}

function handleTxtFileChange(event: Event) {
    const target = event.target as HTMLInputElement;
    uploadedTxtFile.value = target.files?.[0] || null;
}

function buildRequestPayload(): FormData | Record<string, any> {
    const baseFields: Record<string, any> = {
        team_id: props.selectedTeamId,
        cs_user_id: props.selectedCsUserId,
        start_date: props.captureStartDate,
        end_date: props.captureEndDate,
        only_promo_leads: onlyPromoLeads.value ? 1 : 0,
        reset_per_day: resetPerDay.value ? 1 : 0,
        name_prefix: namePrefix.value.trim() || 'A',
        name_template: normalizeClientTemplate(nameTemplate.value || DEFAULT_NAME_TEMPLATE),
        start_counter: Math.max(1, Number(startCounter.value || 1)),
        ignore_phones: ignorePhonesText.value,
    };

    if (inputSource.value === 'txt_upload' && uploadedTxtFile.value) {
        const fd = new FormData();
        Object.entries(baseFields).forEach(([k, v]) => fd.append(k, String(v)));
        fd.append('txt_file', uploadedTxtFile.value);
        return fd;
    }

    return baseFields;
}

async function saveSettings(): Promise<boolean> {
    if (savingSettings.value) return false;
    if (!templateHasCounter.value) {
        notifyWarning('Format nama kontak wajib menyertakan {NO}, {NO2}, atau {NO3}.', 'Format Belum Lengkap');
        return false;
    }
    savingSettings.value = true;
    try {
        const { data } = await axios.patch(route('cs-activity.wa.google-contacts.settings'), {
            team_id: props.selectedTeamId,
            cs_user_id: props.selectedCsUserId,
            auto_sync_enabled: autoSyncEnabled.value,
            auto_sync_interval_minutes: autoSyncInterval.value,
            only_promo_leads: onlyPromoLeads.value,
            reset_per_day: resetPerDay.value,
            name_prefix: namePrefix.value.trim() || 'A',
            name_template: normalizeClientTemplate(nameTemplate.value || DEFAULT_NAME_TEMPLATE),
            start_counter: Math.max(1, Number(startCounter.value || 1)),
            ignore_phones: ignorePhonesText.value,
        });

        if (data?.preference) {
            localPreferences.value[String(props.selectedCsUserId)] = data.preference;
        }
        if (data?.account) {
            localAccounts.value[String(props.selectedCsUserId)] = data.account;
        }
        hydrateRuleFieldsFromSaved(data?.preference || data?.account || activePreference.value);
        notifySuccess(data?.message || 'Pengaturan simpan kontak berhasil disimpan permanen.', 'Pengaturan Disimpan');
        return true;
    } catch (err: any) {
        notifyError(toFriendlyErrorMessage(err, 'Gagal menyimpan pengaturan Google Contacts.'), 'Gagal Simpan');
        return false;
    } finally {
        savingSettings.value = false;
    }
}

async function handleSaveSettingsClick() {
    const ok = await saveSettings();
    if (ok) {
        showSettings.value = false;
    }
}

async function runPreview() {
    if (previewBusy.value) return;
    if (inputSource.value === 'txt_upload' && !uploadedTxtFile.value) {
        notifyWarning('Pilih file .txt chat WA mentah terlebih dahulu.', 'File Belum Dipilih');
        return;
    }

    previewBusy.value = true;
    lastSyncBanner.value = null;
    try {
        const payload = buildRequestPayload();
        const config = payload instanceof FormData ? { headers: { 'Content-Type': 'multipart/form-data' } } : undefined;
        const { data } = await axios.post(route('cs-activity.wa.google-contacts.preview'), payload, config);
        previewResult.value = data;

        if (data.google_warning) {
            notifyWarning(data.google_warning, 'Peringatan Google Contacts');
        } else if (data.unsaved_count === 0) {
            notifyInfo('Semua kontak yang sesuai filter sudah tersimpan. Tidak ada kontak baru.', 'Preview Kontak');
        } else {
            notifySuccess(`Ditemukan ${data.unsaved_count} kontak baru siap disave ke Google Contacts.`, 'Preview Kontak Siap');
        }
    } catch (err: any) {
        notifyError(toFriendlyErrorMessage(err, 'Gagal memeriksa kontak belum disave.'), 'Preview Gagal');
    } finally {
        previewBusy.value = false;
    }
}

async function runSyncToGoogle() {
    if (!activeAccount.value || syncBusy.value) return;
    if (inputSource.value === 'txt_upload' && !uploadedTxtFile.value) {
        notifyWarning('Pilih file .txt chat WA mentah terlebih dahulu.', 'File Belum Dipilih');
        return;
    }

    syncBusy.value = true;
    lastSyncBanner.value = null;
    try {
        const payload = buildRequestPayload();
        const config = payload instanceof FormData ? { headers: { 'Content-Type': 'multipart/form-data' } } : undefined;
        const { data } = await axios.post(route('cs-activity.wa.google-contacts.sync'), payload, config);

        previewResult.value = data;
        if (data?.preference) {
            localPreferences.value[String(props.selectedCsUserId)] = data.preference;
        }
        if (data?.account) {
            localAccounts.value[String(props.selectedCsUserId)] = data.account;
        }
        if (Array.isArray(data?.recent_items)) {
            const others = localRecentItems.value.filter(
                (item) => Number(item.cs_user_id) !== Number(props.selectedCsUserId)
            );
            localRecentItems.value = [...data.recent_items, ...others];
        }

        const savedCount = Number(data?.saved_count || 0);
        const failedCount = Number(data?.failed_count || 0);
        lastSyncBanner.value = {
            ok: failedCount === 0,
            text: data?.summary_text || `Selesai menyimpan ${savedCount} kontak ke Google Contacts.`,
        };

        if (failedCount > 0) {
            notifyWarning(lastSyncBanner.value.text, 'Sinkronisasi Sebagian');
        } else if (savedCount > 0) {
            notifySuccess(lastSyncBanner.value.text, 'Kontak Tersimpan ke Google');
            showHistory.value = true;
        } else {
            notifyInfo(lastSyncBanner.value.text, 'Tidak Ada Kontak Baru');
        }
    } catch (err: any) {
        const msg = toFriendlyErrorMessage(err, 'Gagal menyimpan kontak ke Google Contacts.');
        lastSyncBanner.value = { ok: false, text: msg };
        if (err?.response?.data?.preference) {
            localPreferences.value[String(props.selectedCsUserId)] = err.response.data.preference;
        }
        if (err?.response?.data?.account) {
            localAccounts.value[String(props.selectedCsUserId)] = err.response.data.account;
        }
        notifyError(msg, 'Gagal Simpan Kontak');
    } finally {
        syncBusy.value = false;
    }
}

async function downloadVcfFallback() {
    if (vcfBusy.value) return;
    if (inputSource.value === 'txt_upload' && !uploadedTxtFile.value) {
        notifyWarning('Pilih file .txt chat WA mentah terlebih dahulu.', 'File Belum Dipilih');
        return;
    }

    vcfBusy.value = true;
    try {
        const payload = buildRequestPayload();
        const headers: Record<string, string> = payload instanceof FormData ? { 'Content-Type': 'multipart/form-data' } : {};
        const response = await axios.post(route('cs-activity.wa.google-contacts.download-vcf'), payload, {
            headers,
            responseType: 'blob',
        });

        const disposition = String(response.headers['content-disposition'] || '');
        const match = disposition.match(/filename="?([^";]+)"?/i);
        const filename = match?.[1] || `kontak-wa-belum-disave-${props.captureStartDate}.vcf`;

        const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/vcard;charset=utf-8' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.URL.revokeObjectURL(url);

        notifySuccess(`File ${filename} berhasil diunduh.`, 'Unduh VCF Berhasil');
    } catch (err: any) {
        let msg = 'Gagal membuat file .vcf.';
        if (err?.response?.data instanceof Blob) {
            try {
                const text = await err.response.data.text();
                const parsed = JSON.parse(text);
                if (parsed?.error) msg = parsed.error;
            } catch {
                // fallback to generic message
            }
        } else {
            msg = toFriendlyErrorMessage(err, msg);
        }
        notifyError(msg, 'Unduh VCF Gagal');
    } finally {
        vcfBusy.value = false;
    }
}

async function confirmDisconnect() {
    if (disconnectBusy.value) return;
    disconnectBusy.value = true;
    try {
        const { data } = await axios.post(route('cs-activity.wa.google-contacts.disconnect'), {
            team_id: props.selectedTeamId,
            cs_user_id: props.selectedCsUserId,
        });
        if (data?.preference) {
            localPreferences.value[String(props.selectedCsUserId)] = data.preference;
        }
        delete localAccounts.value[String(props.selectedCsUserId)];
        showDisconnectModal.value = false;
        previewResult.value = null;
        lastSyncBanner.value = null;
        notifySuccess(data?.message || 'Akun Google Contacts berhasil diputuskan.', 'Tautan Diputus');
        router.reload({ only: ['waGoogleContacts'] });
    } catch (err: any) {
        notifyError(toFriendlyErrorMessage(err, 'Gagal memutuskan akun Google Contacts.'), 'Gagal Putuskan');
    } finally {
        disconnectBusy.value = false;
    }
}

function formatTriggerLabel(source: string): string {
    if (source === 'auto_schedule') return 'Otomatis';
    if (source === 'txt_upload') return 'Upload .txt';
    return 'Manual';
}
</script>

<template>
    <div v-if="canManageWa" class="om-panel">
        <div class="om-panel-header border-l-4 border-l-emerald-600">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                    <UserPlus class="w-4 h-4 text-emerald-600" />
                    Langkah 3: Simpan Kontak ke Google
                </h3>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Format aktif: <strong class="font-mono text-indigo-700">{{ activeFormatBadge }}</strong>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <span
                    v-if="activeAccount && activeAccount.auto_sync_enabled"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-600/25 select-none"
                >
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    Auto-Save {{ formatIntervalLabel(activeAccount.auto_sync_interval_minutes) }}
                </span>
                <span
                    v-else-if="activeAccount"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-50 text-sky-800 ring-1 ring-inset ring-sky-600/25 select-none"
                >
                    Terhubung (Manual)
                </span>
                <span
                    v-else
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 select-none"
                >
                    Belum Terhubung
                </span>

                <button
                    type="button"
                    @click="showSettings = true"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border hover:bg-slate-50 text-xs font-bold transition cursor-pointer"
                    :class="hasUnsavedSettings ? 'border-amber-400 text-amber-800 bg-amber-50/70' : 'border-slate-300 text-slate-700'"
                >
                    <SlidersHorizontal class="w-3.5 h-3.5 text-slate-500" />
                    Pengaturan
                </button>
            </div>
        </div>

        <div class="p-4 sm:p-5 space-y-4">
            <!-- OAuth flash error -->
            <div v-if="oauthError" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 flex items-start gap-2">
                <AlertTriangle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                <span>{{ oauthError }}</span>
            </div>

            <!-- 1. Google Account Card -->
            <div
                class="rounded-xl border p-3.5 sm:p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5"
                :class="activeAccount ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-slate-50/80'"
            >
                <div v-if="activeAccount" class="flex items-start gap-3 min-w-0">
                    <img
                        v-if="activeAccount.google_avatar"
                        :src="activeAccount.google_avatar"
                        :alt="activeAccount.google_email"
                        class="w-10 h-10 rounded-full border border-emerald-200 shrink-0"
                        referrerpolicy="no-referrer"
                    />
                    <div
                        v-else
                        class="w-10 h-10 rounded-full bg-emerald-600 text-white font-black text-sm flex items-center justify-center shrink-0"
                    >
                        {{ activeAccount.google_email.charAt(0).toUpperCase() }}
                    </div>

                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-extrabold text-slate-900 truncate">{{ activeAccount.google_email }}</span>
                            <span class="px-2 py-0.5 rounded-md bg-indigo-50 border border-indigo-200 text-[10px] font-mono font-bold text-indigo-700">
                                {{ activeAccount.total_saved_contacts }} Tersimpan
                            </span>
                        </div>

                        <div class="text-xs text-slate-600 flex items-center gap-1">
                            <Clock class="w-3.5 h-3.5 text-slate-400" />
                            Sinkron terakhir: <strong>{{ formatDateTimeWib(activeAccount.last_synced_at) }}</strong>
                        </div>

                        <div v-if="!activeAccount.has_refresh_token" class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1 inline-flex items-center gap-1.5">
                            <AlertTriangle class="w-3.5 h-3.5 text-amber-600 shrink-0" />
                            <span>Refresh token hilang. Klik <strong>Ganti Akun</strong>.</span>
                        </div>

                        <div v-if="activeAccount.last_error" class="text-xs text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1">
                            <strong>Error:</strong> {{ activeAccount.last_error }}
                        </div>
                    </div>
                </div>

                <div v-else class="space-y-1 min-w-0">
                    <div class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <ShieldCheck class="w-4 h-4 text-indigo-600 shrink-0" />
                        <span>Akun Google Contacts ({{ selectedCsName }})</span>
                    </div>
                    <p class="text-xs text-slate-600">
                        Hubungkan Gmail CS agar nomor WA baru tersimpan otomatis ke HP CS tanpa impor manual.
                    </p>
                    <div v-if="!googleContactsConfig?.configured" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 space-y-2 mt-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold">Google OAuth belum aktif di server ini.</span>
                            <button
                                type="button"
                                @click="showSetupGuide = !showSetupGuide"
                                class="text-[11px] font-bold text-amber-800 underline hover:text-amber-950 cursor-pointer"
                            >
                                {{ showSetupGuide ? 'Tutup Panduan' : 'Cara Setup (1x)' }}
                            </button>
                        </div>
                        <div v-if="showSetupGuide" class="space-y-1.5 text-[11px] text-amber-900/90 pt-1 border-t border-amber-200/80">
                            <p>1. Google Cloud Console &rarr; aktifkan <strong>Google People API</strong>.</p>
                            <p>2. Tambahkan Authorized Redirect URI ini:</p>
                            <div class="flex items-center gap-1.5 bg-white border border-amber-200 rounded-lg px-2.5 py-1.5">
                                <code class="font-mono text-[11px] text-slate-800 break-all flex-1">{{ resolvedRedirectUri }}</code>
                                <button
                                    type="button"
                                    @click="copyRedirectUri"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 hover:bg-amber-200 text-amber-900 font-bold shrink-0 cursor-pointer"
                                >
                                    <Copy class="w-3 h-3" /> Salin
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        v-if="googleContactsConfig?.configured"
                        :href="connectUrl"
                        class="min-h-[44px] sm:min-h-0 inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold shadow-xs transition"
                        :class="activeAccount
                            ? 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-100'
                            : 'w-full sm:w-auto bg-emerald-600 hover:bg-emerald-700 text-white'"
                    >
                        <UserPlus class="w-3.5 h-3.5" />
                        {{ activeAccount ? 'Ganti Akun' : 'Hubungkan Google Contacts' }}
                    </a>

                    <button
                        v-if="activeAccount"
                        type="button"
                        @click="showDisconnectModal = true"
                        class="min-h-[44px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 text-xs font-bold transition cursor-pointer"
                    >
                        <Unlink class="w-3.5 h-3.5" />
                        Putuskan
                    </button>
                </div>
            </div>

            <!-- 2. Primary Action Bar (2 Clear Actions for Beginners) -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="text-xs text-slate-600">
                    Periode dicek: <strong class="text-slate-900">{{ rangeLabel }}</strong>
                    <span v-if="inputSource === 'txt_upload'" class="ml-1.5 px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">Mode File .txt</span>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <button
                        type="button"
                        @click="runPreview"
                        :disabled="previewBusy || (inputSource === 'wa_bridge' && (!bridgeReachable || !waConnected))"
                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold transition cursor-pointer"
                    >
                        <Loader2 v-if="previewBusy" class="w-4 h-4 animate-spin" />
                        <Search v-else class="w-4 h-4" />
                        {{ previewBusy ? 'Memeriksa...' : 'Cek Kontak Baru' }}
                    </button>

                    <button
                        type="button"
                        @click="runSyncToGoogle"
                        :disabled="!activeAccount || syncBusy || (inputSource === 'wa_bridge' && (!bridgeReachable || !waConnected))"
                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-xs font-extrabold shadow-xs transition cursor-pointer"
                    >
                        <Loader2 v-if="syncBusy" class="w-4 h-4 animate-spin" />
                        <RefreshCw v-else class="w-4 h-4" />
                        {{ syncBusy ? 'Menyimpan...' : 'Simpan ke Google Contacts' }}
                    </button>
                </div>
            </div>

            <!-- Collapsible Extra Tools (.txt source, .vcf export, history toggle) -->
            <div class="pt-1 border-t border-slate-100">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button
                        type="button"
                        @click="showExtraTools = !showExtraTools"
                        class="min-h-[36px] inline-flex items-center gap-1 text-xs font-semibold text-slate-500 hover:text-indigo-700 cursor-pointer"
                    >
                        <ChevronUp v-if="showExtraTools" class="w-3.5 h-3.5" />
                        <ChevronDown v-else class="w-3.5 h-3.5" />
                        <span>{{ showExtraTools ? 'Sembunyikan Opsi Lain' : 'Opsi Lain (File .txt, Unduh .vcf & Riwayat)' }}</span>
                    </button>
                </div>

                <div v-if="showExtraTools" class="mt-3 space-y-3 rounded-xl bg-slate-50 border border-slate-200 p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="inline-flex rounded-xl bg-white p-1 gap-1 border border-slate-200">
                            <button
                                type="button"
                                @click="inputSource = 'wa_bridge'"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="inputSource === 'wa_bridge' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <Wifi class="w-3.5 h-3.5" /> Dari WA Terhubung
                            </button>
                            <button
                                type="button"
                                @click="inputSource = 'txt_upload'"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="inputSource === 'txt_upload' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <Upload class="w-3.5 h-3.5" /> Upload File .txt
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="downloadVcfFallback"
                                :disabled="vcfBusy || (inputSource === 'wa_bridge' && (!bridgeReachable || !waConnected))"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold transition cursor-pointer"
                            >
                                <Loader2 v-if="vcfBusy" class="w-3.5 h-3.5 animate-spin" />
                                <Download v-else class="w-3.5 h-3.5" />
                                Unduh .vcf Manual
                            </button>

                            <button
                                v-if="csRecentItems.length > 0"
                                type="button"
                                @click="showHistory = !showHistory"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold transition cursor-pointer"
                            >
                                <History class="w-3.5 h-3.5 text-indigo-600" />
                                Riwayat ({{ csRecentItems.length }})
                            </button>
                        </div>
                    </div>

                    <div v-if="inputSource === 'txt_upload'" class="rounded-xl border border-dashed border-slate-300 bg-white p-3 space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700">Pilih File .txt Chat WA Mentah</label>
                        <input
                            type="file"
                            accept=".txt,text/plain"
                            @change="handleTxtFileChange"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 file:cursor-pointer"
                        />
                    </div>
                </div>
            </div>

            <!-- 4. Sync Status Banner -->
            <div
                v-if="lastSyncBanner"
                class="rounded-xl border px-4 py-3 text-xs font-semibold flex items-center gap-2"
                :class="lastSyncBanner.ok ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-rose-300 bg-rose-50 text-rose-800'"
            >
                <CheckCircle2 v-if="lastSyncBanner.ok" class="w-4 h-4 text-emerald-600 shrink-0" />
                <AlertTriangle v-else class="w-4 h-4 text-rose-600 shrink-0" />
                <span>{{ lastSyncBanner.text }}</span>
            </div>

            <!-- 5. Preview / Result Summary (Mobile Cards + Desktop Table) -->
            <div v-if="previewResult" class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                <div class="p-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="text-xs font-extrabold text-slate-800">
                        Kontak Belum Disave ({{ formatDate(previewResult.start_date) }}
                        <template v-if="previewResult.start_date !== previewResult.end_date">
                            &ndash; {{ formatDate(previewResult.end_date) }}
                        </template>)
                    </div>
                    <span
                        v-if="previewResult.google_checked"
                        class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold"
                    >
                        Dicek ke {{ previewResult.google_contacts_checked_count }} kontak Google
                    </span>
                    <span
                        v-else
                        class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-bold"
                    >
                        Cek Lokal (Belum Terhubung Google)
                    </span>
                </div>

                <div class="p-3.5 grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs">
                    <div class="rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-2">
                        <span class="text-[11px] text-slate-500 block">Total Chat</span>
                        <strong class="font-mono text-slate-900">{{ previewResult.total_blocks }}</strong>
                    </div>
                    <div class="rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-2">
                        <span class="text-[11px] text-slate-500 block">Nomor Unik</span>
                        <strong class="font-mono text-slate-900">{{ previewResult.unique_phones }}</strong>
                    </div>
                    <div class="rounded-lg bg-emerald-50/70 border border-emerald-200 px-2.5 py-2">
                        <span class="text-[11px] text-emerald-700 block">Sudah Disave</span>
                        <strong class="font-mono text-emerald-800">{{ previewResult.skipped_saved }}</strong>
                    </div>
                    <div class="rounded-lg bg-amber-50/70 border border-amber-200 px-2.5 py-2">
                        <span class="text-[11px] text-amber-700 block">Tanpa ID</span>
                        <strong class="font-mono text-amber-800">{{ previewResult.skipped_non_promo }}</strong>
                    </div>
                    <div class="rounded-lg bg-indigo-50/80 border border-indigo-200 px-2.5 py-2 col-span-2 sm:col-span-1">
                        <span class="text-[11px] text-indigo-700 block">Siap Disave</span>
                        <strong class="font-mono text-indigo-800">{{ previewResult.unsaved_count }}</strong>
                    </div>
                </div>

                <!-- Mobile Preview Cards -->
                <div v-if="previewResult.items?.length > 0" class="md:hidden divide-y divide-slate-100 border-t border-slate-200 max-h-80 overflow-auto">
                    <div v-for="item in previewResult.items" :key="`mp-${item.phone}-${item.assigned_name}`" class="p-3.5 space-y-1 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-indigo-700">{{ item.assigned_name }}</span>
                            <span class="font-mono text-[11px] text-slate-500">{{ formatDate(item.chat_date) }} {{ item.first_time }}</span>
                        </div>
                        <div class="font-mono font-semibold text-slate-900">
                            {{ item.phone }}
                            <span v-if="item.country_code" class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-sans font-bold text-slate-600">{{ item.country_code }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500">
                            ID: <strong class="font-mono text-slate-700">{{ item.detected_lead_id || '-' }}</strong> &bull; WA: {{ item.original_wa_name || '-' }}
                        </div>
                    </div>
                </div>

                <div v-if="previewResult.items?.length > 0" class="hidden md:block max-h-64 overflow-auto border-t border-slate-200">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 font-bold sticky top-0 border-b border-slate-200">
                            <tr>
                                <th class="px-3.5 py-2">Kode Nama</th>
                                <th class="px-3.5 py-2">Nomor HP</th>
                                <th class="px-3.5 py-2">ID Terdeteksi</th>
                                <th class="px-3.5 py-2">Nama WA</th>
                                <th class="px-3.5 py-2">Waktu</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in previewResult.items" :key="`${item.phone}-${item.assigned_name}`" class="hover:bg-slate-50">
                                <td class="px-3.5 py-2 font-mono font-bold text-indigo-700">{{ item.assigned_name }}</td>
                                <td class="px-3.5 py-2 font-mono text-slate-900">
                                    <span>{{ item.phone }}</span>
                                    <span
                                        v-if="item.country_code"
                                        class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-sans font-bold"
                                        :class="item.country_code === 'ID' ? 'bg-slate-100 text-slate-600' : 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20'"
                                        :title="item.country_name || item.country_code"
                                    >
                                        {{ item.country_code }}
                                    </span>
                                </td>
                                <td class="px-3.5 py-2 font-mono text-slate-700">{{ item.detected_lead_id || '-' }}</td>
                                <td class="px-3.5 py-2 text-slate-600">{{ item.original_wa_name || '-' }}</td>
                                <td class="px-3.5 py-2 font-mono text-slate-500">{{ formatDate(item.chat_date) }} {{ item.first_time }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="px-4 py-4 text-center text-xs text-slate-500 border-t border-slate-100">
                    Semua nomor prospek pada periode ini sudah tersimpan di Google Contacts.
                </div>
            </div>

            <!-- 6. Recent Synced Contacts History -->
            <div v-if="showHistory && csRecentItems.length > 0" class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                    <span class="text-xs font-extrabold text-slate-800">
                        Riwayat Tersimpan ({{ selectedCsName }})
                    </span>
                    <span class="text-[11px] text-slate-500">{{ csRecentItems.length }} terbaru</span>
                </div>

                <!-- Mobile History Cards -->
                <div class="md:hidden divide-y divide-slate-100 max-h-72 overflow-auto">
                    <div v-for="row in csRecentItems" :key="`mh-${row.id}`" class="p-3.5 space-y-1 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-indigo-700">{{ row.assigned_name }}</span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="row.status === 'saved' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                            >
                                {{ row.status === 'saved' ? 'Tersimpan' : 'Gagal' }}
                            </span>
                        </div>
                        <div class="font-mono text-slate-900">{{ row.customer_phone }}</div>
                        <div class="flex items-center justify-between text-[11px] text-slate-500">
                            <span>{{ formatTriggerLabel(row.trigger_source) }}</span>
                            <span class="font-mono">{{ formatDateTimeWib(row.synced_at) }}</span>
                        </div>
                    </div>
                </div>

                <div class="hidden md:block max-h-60 overflow-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50/70 text-[10px] uppercase text-slate-500 font-bold sticky top-0 border-b border-slate-200">
                            <tr>
                                <th class="px-3.5 py-2">Kode Nama</th>
                                <th class="px-3.5 py-2">Nomor HP</th>
                                <th class="px-3.5 py-2">Nama WA Lama</th>
                                <th class="px-3.5 py-2">Sumber</th>
                                <th class="px-3.5 py-2">Status</th>
                                <th class="px-3.5 py-2 text-right">Waktu Simpan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="row in csRecentItems" :key="row.id" class="hover:bg-slate-50">
                                <td class="px-3.5 py-2 font-mono font-bold text-indigo-700">{{ row.assigned_name }}</td>
                                <td class="px-3.5 py-2 font-mono text-slate-900">{{ row.customer_phone }}</td>
                                <td class="px-3.5 py-2 text-slate-600">{{ row.original_wa_name || '-' }}</td>
                                <td class="px-3.5 py-2">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                                        {{ formatTriggerLabel(row.trigger_source) }}
                                    </span>
                                </td>
                                <td class="px-3.5 py-2">
                                    <span
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        :class="row.status === 'saved' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                                        :title="row.error_message || ''"
                                    >
                                        {{ row.status === 'saved' ? 'Tersimpan' : 'Gagal' }}
                                    </span>
                                </td>
                                <td class="px-3.5 py-2 text-right font-mono text-[11px] text-slate-500">
                                    {{ formatDateTimeWib(row.synced_at) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Settings Modal (Beginner Presets + Collapsible Advanced Mode) -->
        <div
            v-if="showSettings"
            @click.self="!savingSettings && (showSettings = false)"
            role="dialog"
            aria-modal="true"
            aria-label="Pengaturan Simpan Kontak Google"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/60 backdrop-blur-xs sm:p-4"
        >
            <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3 bg-slate-50">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                            <SlidersHorizontal class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                            <span>Pengaturan Simpan Kontak</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Pilih contoh format nama kontak dan jadwalkan Auto-Save jika perlu.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showSettings = false"
                        aria-label="Tutup pengaturan"
                        class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-200/70 cursor-pointer"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div class="flex-1 overflow-auto p-5 space-y-4">
                    <!-- Format Preset Picker (Simple for beginners) -->
                    <div class="rounded-xl border border-indigo-200/80 bg-indigo-50/30 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-slate-900">1. Pilih Gaya Nama Kontak</span>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-for="(sample, idx) in liveFormatSamples.slice(0, 2)"
                                    :key="idx"
                                    class="px-2 py-0.5 rounded-md bg-white border border-indigo-200 font-mono text-[11px] font-bold text-indigo-700"
                                >
                                    {{ sample }}
                                </span>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <button
                                v-for="preset in availablePresets"
                                :key="preset.key"
                                type="button"
                                @click="selectPresetTemplate(preset.template)"
                                class="min-h-[44px] px-3 py-2 rounded-xl text-left border transition cursor-pointer"
                                :class="normalizeClientTemplate(nameTemplate) === preset.template
                                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs'
                                    : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-300'"
                            >
                                <div class="text-xs font-mono font-bold">
                                    {{ renderTemplateSample(preset.template, namePrefix || 'A', 1, sampleBaseDate) }}
                                </div>
                                <div class="text-[10px] opacity-80 truncate">{{ preset.label }}</div>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs pt-1">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Awalan Huruf (Prefix)</label>
                                <input
                                    type="text"
                                    v-model="namePrefix"
                                    maxlength="12"
                                    placeholder="A atau K"
                                    class="w-full min-h-[42px] text-xs font-mono rounded-xl border-slate-300 py-2 bg-white"
                                />
                            </div>

                            <label class="flex items-center gap-2.5 bg-white border border-slate-200 rounded-xl px-3 py-2.5 sm:mt-5 cursor-pointer min-h-[42px]">
                                <input type="checkbox" v-model="resetPerDay" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                <span class="font-bold text-slate-800">Reset nomor mulai 1 setiap hari</span>
                            </label>
                        </div>
                    </div>

                    <!-- Auto-Save Rules -->
                    <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3 text-xs">
                        <div class="font-extrabold text-slate-900">2. Jadwal &amp; Penyaringan</div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="flex items-center gap-2.5 bg-slate-50 border border-slate-200 rounded-xl p-3 cursor-pointer min-h-[44px]">
                                <input type="checkbox" v-model="autoSyncEnabled" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />
                                <span class="font-bold text-slate-900">Aktifkan Auto-Save Otomatis</span>
                            </label>

                            <select v-model.number="autoSyncInterval" :disabled="!autoSyncEnabled" class="min-h-[44px] text-xs rounded-xl border-slate-300 py-2 bg-white disabled:bg-slate-100 font-semibold">
                                <option :value="1440">Jalan tiap 24 jam (1 hari)</option>
                                <option :value="2880">Jalan tiap 48 jam (2 hari)</option>
                                <option :value="10080">Jalan tiap 1 minggu (7 hari)</option>
                                <option :value="60">Jalan tiap 1 jam</option>
                                <option :value="30">Jalan tiap 30 menit</option>
                                <option :value="15">Jalan tiap 15 menit</option>
                                <option :value="5">Jalan tiap 5 menit</option>
                            </select>
                        </div>

                        <label class="flex items-center gap-2.5 bg-slate-50 border border-slate-200 rounded-xl p-3 cursor-pointer min-h-[44px]">
                            <input type="checkbox" v-model="onlyPromoLeads" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />
                            <span class="font-bold text-slate-900">Hanya simpan chat prospek ber-ID (4 sampai 12 angka)</span>
                        </label>
                    </div>

                    <!-- Collapsible Advanced Section -->
                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <button
                            type="button"
                            @click="showAdvancedTemplate = !showAdvancedTemplate"
                            class="w-full px-4 py-3 bg-slate-50 hover:bg-slate-100 flex items-center justify-between text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            <span>Pengaturan Lanjutan (Pola Custom &amp; Nomor Diabaikan)</span>
                            <ChevronUp v-if="showAdvancedTemplate" class="w-4 h-4" />
                            <ChevronDown v-else class="w-4 h-4" />
                        </button>

                        <div v-if="showAdvancedTemplate" class="p-4 space-y-3 bg-white text-xs border-t border-slate-200">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Pola Custom</label>
                                    <input
                                        type="text"
                                        v-model="nameTemplate"
                                        maxlength="80"
                                        class="w-full text-xs font-mono rounded-xl py-2 bg-white"
                                        :class="templateHasCounter ? 'border-slate-300' : 'border-rose-400'"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Nomor Awal</label>
                                    <input
                                        type="number"
                                        min="1"
                                        v-model.number="startCounter"
                                        :disabled="resetPerDay"
                                        class="w-full text-xs font-mono rounded-xl border-slate-300 py-2 bg-white disabled:bg-slate-100"
                                    />
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-for="item in TEMPLATE_TOKENS"
                                    :key="item.token"
                                    type="button"
                                    @click="appendToken(item.token)"
                                    class="px-2 py-1 rounded-md bg-slate-100 hover:bg-indigo-100 text-slate-700 font-mono text-[11px] font-semibold border border-slate-200 cursor-pointer"
                                    :title="item.hint"
                                >
                                    + {{ item.token }}
                                </button>
                            </div>

                            <div v-if="!templateHasCounter" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 flex items-center justify-between gap-2">
                                <span>Wajib ada <code class="font-mono font-bold">{NO}</code>.</span>
                                <button type="button" @click="appendToken('{NO}')" class="px-2.5 py-1 rounded-lg bg-rose-600 text-white text-[11px] font-bold cursor-pointer">
                                    Tambah {NO}
                                </button>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Daftar Nomor Diabaikan (1 per baris)</label>
                                <textarea
                                    v-model="ignorePhonesText"
                                    rows="2"
                                    placeholder="+6285274325008"
                                    class="w-full text-xs font-mono rounded-xl border-slate-300 bg-white"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="showSettings = false"
                        class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200/70 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="handleSaveSettingsClick"
                        :disabled="savingSettings || !templateHasCounter"
                        class="min-h-[44px] sm:min-h-0 inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <Loader2 v-if="savingSettings" class="w-3.5 h-3.5 animate-spin" />
                        {{ savingSettings ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                    </button>
                </div>
            </div>
        </div>

        <ConfirmModal
            :show="showDisconnectModal"
            title="Putuskan Akun Google Contacts?"
            :message="activeAccount ? `Auto-save kontak WA untuk CS ${selectedCsName} ke akun ${activeAccount.google_email} akan dihentikan. Kontak yang sudah tersimpan di Google Contacts tidak akan dihapus.` : ''"
            confirm-label="Ya, Putuskan"
            tone="danger"
            :busy="disconnectBusy"
            @confirm="confirmDisconnect"
            @cancel="showDisconnectModal = false"
        />
    </div>
</template>

