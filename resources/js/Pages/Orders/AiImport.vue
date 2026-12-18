<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import OrderInputModeTabs from '@/Components/OrderInputModeTabs.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import axios from 'axios';
import {
    FileText, Zap, Settings2, RefreshCw, CheckCircle2, AlertTriangle,
    Trash2, Save, ArrowLeft, Loader2, ClipboardPaste, Cpu, Server, KeyRound, X, ChevronDown, ChevronUp, HelpCircle, Lock
} from 'lucide-vue-next';
import { resolveAdvertiserCogsInfo } from '@/utils/performance';
import { paymentMethodMeta } from '@/utils/badges';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';

interface AiModelItem {
    id: string;
    label: string;
    owned_by?: string;
    is_antigravity?: boolean;
}

interface DraftOrder {
    team_id: number | string;
    order_date: string;
    advertiser_user_id: number | string;
    advertiser_hint?: string;
    cs_user_id: number | string;
    cs_hint?: string;
    closing_type: string;
    lead_source_code: string;
    customer_name: string;
    customer_age: number | null;
    customer_phone: string;
    customer_address: string;
    customer_subdistrict: string;
    customer_city: string;
    customer_province: string;
    customer_postal_code: string;
    shipping_notes: string;
    product_bundle_id: number | string;
    product_text?: string;
    courier_id: number | string;
    courier_text?: string;
    payment_method_id: number | string;
    payment_text?: string;
    shipping_cost: number;
    promo_other_cost: number;
    shipping_status: string;
    tracking_number: string;
    total_price_text?: number;
}

const props = defineProps<{
    bundles: any[];
    couriers: any[];
    paymentMethods: any[];
    teams: any[];
    csUsers: any[];
    activeTeamId: string | number | null;
    permissions?: any;
    aiConfig: {
        provider: string;
        base_url: string;
        default_model: string;
        has_api_key: boolean;
        masked_api_key: string;
        curated_models: AiModelItem[];
    };
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const lockAdvToSelf = computed(() => Boolean(effectivePermissions.value?.lock_advertiser_to_self));
const lockCsToSelf = computed(() => Boolean(effectivePermissions.value?.lock_cs_to_self));
const canInputOrder = computed(() => effectivePermissions.value?.can_input_order !== false);
const canManageAiSettings = computed(() => Boolean(effectivePermissions.value?.can_manage_ai_settings));

const SAMPLE_CHAT_TEXT = `INPUT KE ID AZIZ

✨Nama : Sengko Sasuki
✨Usia : 45 tahun
✨Alamat lengkap : Jl. Ongko Juru, RT 01

TELEPON DULU SEBELUM DI ANTAR
✨Kecamatan: Kahayan Tengah
✨Kabupaten/Kota : Kabupaten Pulang Pisau
✨Provinsi : Kalimantan Tengah
✨Kode Pos : 74861
✨No HP : 082351950042
✨Transfer bank : COD
✨Pesanan: 1 Box Coffiy ☕️

J&T EXPRESS COD FREE ONGKIR Rp57.000

Total Rp659.000

Tanya Deva
Ibra

(O) 9319
25 November 2026`;

const initialTeamId = props.activeTeamId && props.activeTeamId !== 'all'
    ? Number(props.activeTeamId)
    : (props.teams[0]?.id || '');

const selectedTeamId = ref<number | string>(initialTeamId);
const defaultCsUserId = ref<number | string>(
    lockCsToSelf.value ? currentUserId.value : (props.csUsers[0]?.id || '')
);
const rawText = ref('');

// 9Router & Antigravity IDE Config state
const showSettings = ref(false);
const configBaseUrl = ref(props.aiConfig.base_url || '');
const configModel = ref(props.aiConfig.default_model || 'ag/gemini-2.5-flash');
const configApiKeyInput = ref('');
const hasApiKey = ref(props.aiConfig.has_api_key);
const maskedApiKey = ref(props.aiConfig.masked_api_key);

const liveModels = ref<AiModelItem[]>([]);
const fetchingModels = ref(false);
const savingSettings = ref(false);
const settingsNotice = ref<{ ok: boolean; text: string } | null>(null);

// Parse & Submission states
const parsing = ref(false);
const submitting = ref(false);
const parseStatus = ref<{
    ok: boolean;
    source: string;
    used_fallback: boolean;
    model_used: string;
    ai_error: string | null;
} | null>(null);
const submitError = ref('');
const drafts = ref<DraftOrder[]>([]);
const expandedDetails = ref<Record<number, boolean>>({});

function toggleDetail(idx: number) {
    expandedDetails.value[idx] = !expandedDetails.value[idx];
}

const combinedModelOptions = computed<AiModelItem[]>(() => {
    const map = new Map<string, AiModelItem>();
    for (const m of liveModels.value) {
        map.set(m.id, m);
    }
    for (const c of (props.aiConfig.curated_models || [])) {
        if (!map.has(c.id)) {
            map.set(c.id, c);
        }
    }
    if (configModel.value && !map.has(configModel.value)) {
        map.set(configModel.value, {
            id: configModel.value,
            label: configModel.value,
            is_antigravity: /ag\/|antigravity|agy\/|gemini|claude/i.test(configModel.value),
        });
    }
    return Array.from(map.values()).sort((a, b) => Number(!!b.is_antigravity) - Number(!!a.is_antigravity));
});

const selectedTeamMembers = computed(() => {
    const team = props.teams.find(t => t.id === Number(selectedTeamId.value)) || props.teams[0];
    return team?.active_members || [];
});

const headerCsUsers = computed(() => {
    const filtered = selectedTeamMembers.value.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = filtered.length > 0 ? filtered : props.csUsers;
    if (lockCsToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
});

function getTeamMembers(teamId: number | string) {
    const team = props.teams.find(t => t.id === Number(teamId)) || props.teams[0];
    return team?.active_members || [];
}

function getAdvertisersForRow(teamId: number | string) {
    const list = getTeamMembers(teamId).filter(
        (m: any) => m.pivot?.is_advertiser || ['advertiser', 'leader'].includes(m.pivot?.team_role)
    );
    if (lockAdvToSelf.value) {
        return list.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return list;
}

function getCsForRow(teamId: number | string) {
    const filtered = getTeamMembers(teamId).filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = filtered.length > 0 ? filtered : props.csUsers;
    if (lockCsToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
}

function getBundle(bundleId: number | string) {
    return props.bundles.find(b => b.id === Number(bundleId));
}

function getPayment(paymentId: number | string) {
    return props.paymentMethods.find(p => p.id === Number(paymentId));
}

function getRowCogsInfo(row: DraftOrder) {
    const bundle = getBundle(row.product_bundle_id);
    const team = props.teams.find(t => t.id === Number(row.team_id));
    return resolveAdvertiserCogsInfo(bundle, team, row.advertiser_user_id);
}

function calculateRowCodFee(row: DraftOrder): number {
    if (row.shipping_status === 'return') return 0;
    const bundle = getBundle(row.product_bundle_id);
    if (!bundle) return 0;
    const rev = Number(bundle.selling_price || 0);
    const payment = getPayment(row.payment_method_id);
    const code = String(payment?.code || '').toUpperCase();

    if (code === 'TRANSFER') return 0;
    if (code === 'COD') {
        const feePct = Number(payment?.fee_percent || 0) > 0 ? Number(payment.fee_percent) : 0.03;
        const taxPct = Number(payment?.tax_on_fee_percent || 0) > 0 ? Number(payment.tax_on_fee_percent) : 0.11;
        const base = rev * feePct;
        return Math.round((base + base * taxPct) * 100) / 100;
    }
    const feePct = Number(payment?.fee_percent || 0);
    const taxPct = Number(payment?.tax_on_fee_percent || 0);
    if (feePct > 0) {
        const base = rev * feePct;
        return Math.round((base + base * taxPct) * 100) / 100;
    }
    if (code === 'CC') return Math.round(rev * 0.03 * 100) / 100;
    return 0;
}

function calculateRowProfit(row: DraftOrder): number {
    const bundle = getBundle(row.product_bundle_id);
    if (!bundle) return 0;
    const rev = Number(bundle.selling_price || 0);
    const cogs = getRowCogsInfo(row).cogs;
    const fee = calculateRowCodFee(row);

    if (row.shipping_status === 'return') {
        return -2 * Number(row.shipping_cost || 0);
    }

    return rev - cogs - Number(row.shipping_cost || 0) - fee - Number(row.promo_other_cost || 0);
}

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}

function loadSampleChat() {
    rawText.value = SAMPLE_CHAT_TEXT;
}

async function fetchModels() {
    fetchingModels.value = true;
    settingsNotice.value = null;
    try {
        const { data } = await axios.post(route('orders.ai-import.models'), {
            base_url: configBaseUrl.value || undefined,
            api_key: configApiKeyInput.value || undefined,
        });

        if (data.ok && Array.isArray(data.models)) {
            liveModels.value = data.models;
            settingsNotice.value = {
                ok: true,
                text: `Berhasil terhubung ke ${data.base_url}: ditemukan ${data.models.length} model (${data.models.filter((m: any) => m.is_antigravity).length} model Antigravity/Gemini/Claude).`,
            };
        } else {
            settingsNotice.value = {
                ok: false,
                text: data.error || 'Gagal mengambil daftar model dari 9Router.',
            };
        }
    } catch (err: any) {
        settingsNotice.value = {
            ok: false,
            text: err?.response?.data?.message || err?.message || 'Gagal menghubungi endpoint model 9Router.',
        };
    } finally {
        fetchingModels.value = false;
    }
}

async function saveAiSettings(clearKey = false) {
    savingSettings.value = true;
    settingsNotice.value = null;
    try {
        const { data } = await axios.post(route('orders.ai-import.settings'), {
            base_url: configBaseUrl.value,
            default_model: configModel.value,
            api_key: configApiKeyInput.value || undefined,
            clear_api_key: clearKey,
        });

        if (data.ok) {
            configBaseUrl.value = data.aiConfig.base_url;
            configModel.value = data.aiConfig.default_model;
            hasApiKey.value = data.aiConfig.has_api_key;
            maskedApiKey.value = data.aiConfig.masked_api_key;
            configApiKeyInput.value = '';
            settingsNotice.value = {
                ok: true,
                text: data.message,
            };
        }
    } catch (err: any) {
        settingsNotice.value = {
            ok: false,
            text: err?.response?.data?.message || 'Gagal menyimpan konfigurasi AI.',
        };
    } finally {
        savingSettings.value = false;
    }
}

async function runParse(mode: 'ai' | 'local') {
    if (!rawText.value.trim()) {
        submitError.value = 'Silakan tempel teks format order CS terlebih dahulu.';
        return;
    }

    parsing.value = true;
    submitError.value = '';
    parseStatus.value = null;

    try {
        const { data } = await axios.post(route('orders.ai-import.parse'), {
            raw_text: rawText.value,
            mode,
            model: configModel.value,
            team_id: selectedTeamId.value || undefined,
            default_cs_user_id: defaultCsUserId.value || undefined,
            base_url: configBaseUrl.value || undefined,
            api_key: configApiKeyInput.value || undefined,
        });

        parseStatus.value = {
            ok: Boolean(data.ok),
            source: data.source || mode,
            used_fallback: Boolean(data.used_fallback),
            model_used: data.model_used || configModel.value,
            ai_error: data.ai_error || null,
        };

        drafts.value = (data.orders || []).map((item: any) => ({
            ...item,
            team_id: item.team_id || selectedTeamId.value,
            advertiser_user_id: lockAdvToSelf.value ? currentUserId.value : (item.advertiser_user_id || ''),
            cs_user_id: lockCsToSelf.value ? currentUserId.value : (item.cs_user_id || defaultCsUserId.value || ''),
            shipping_cost: Number(item.shipping_cost || 0),
            promo_other_cost: Number(item.promo_other_cost || 0),
            customer_age: item.customer_age ? Number(item.customer_age) : null,
            shipping_status: item.shipping_status || 'dalam_proses',
            tracking_number: item.tracking_number || '',
        }));
    } catch (err: any) {
        submitError.value = err?.response?.data?.message || err?.message || 'Terjadi kesalahan saat menganalisa teks order.';
    } finally {
        parsing.value = false;
    }
}

function removeDraft(index: number) {
    drafts.value.splice(index, 1);
}

const summary = computed(() => {
    let totalRevenue = 0;
    let totalCogs = 0;
    let totalShipping = 0;
    let totalCodFee = 0;
    let totalProfit = 0;

    for (const r of drafts.value) {
        const b = getBundle(r.product_bundle_id);
        if (b) {
            if (r.shipping_status !== 'return') {
                totalRevenue += Number(b.selling_price || 0);
                totalCogs += getRowCogsInfo(r).cogs;
                totalShipping += Number(r.shipping_cost || 0);
            }
            totalCodFee += calculateRowCodFee(r);
            totalProfit += calculateRowProfit(r);
        }
    }

    return {
        count: drafts.value.length,
        totalRevenue,
        totalCogs,
        totalShipping,
        totalCodFee,
        totalProfit,
    };
});

function saveDraftOrders() {
    submitError.value = '';
    if (drafts.value.length === 0) {
        submitError.value = 'Belum ada hasil order yang siap disimpan.';
        return;
    }

    for (let i = 0; i < drafts.value.length; i++) {
        const d = drafts.value[i];
        if (!d.customer_name?.trim() || !d.customer_phone?.trim()) {
            submitError.value = `Order #${i + 1}: Nama Pelanggan dan No HP wajib diisi.`;
            return;
        }
        if (!d.team_id || !d.order_date || !d.cs_user_id || !d.product_bundle_id || !d.courier_id || !d.payment_method_id) {
            submitError.value = `Order #${i + 1} (${d.customer_name}): Pastikan Tim, Tanggal, CS Closing, Paket, Kurir, dan Metode Bayar sudah terpilih.`;
            return;
        }
    }

    submitting.value = true;
    router.post(route('orders.batch-store'), {
        orders: drafts.value,
    }, {
        onError: (err) => {
            submitting.value = false;
            submitError.value = 'Gagal menyimpan order: ' + Object.values(err).join(', ');
        },
        onFinish: () => {
            submitting.value = false;
        },
    });
}
</script>

<template>
    <Head title="Input Order • Paste Chat WA &amp; AI" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Input Order Cepat
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Tempel chat closing WhatsApp di bawah, klik ekstrak, cek data, lalu simpan ke Daftar Order.
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <OrderInputModeTabs />
                        <Link
                            :href="route('guide.tutorial')"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 transition"
                        >
                            <HelpCircle class="w-3.5 h-3.5" />
                            <span>Cara Pakai</span>
                        </Link>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <Link
                        :href="route('orders.index')"
                        class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 bg-white border border-slate-200 rounded-xl transition shadow-xs flex items-center gap-1.5"
                    >
                        <ArrowLeft class="w-3.5 h-3.5" />
                        <span>Daftar Order</span>
                    </Link>
                </div>
            </div>
        </template>

        <div class="space-y-4 max-w-6xl mx-auto">
            <!-- 1. Pengaturan AI Ringkas (terlipat secara default agar area tempel chat langsung jadi fokus) -->
            <div v-if="canManageAiSettings" class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-4 py-2 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                        <Cpu class="w-3.5 h-3.5 text-indigo-600 shrink-0" aria-hidden="true" />
                        <span class="font-semibold text-slate-700">AI:</span>
                        <span class="font-mono text-slate-800 truncate max-w-[200px]">{{ configModel }}</span>
                        <span
                            class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                            :class="hasApiKey ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800'"
                        >
                            {{ hasApiKey ? 'Siap' : 'Belum Diset' }}
                        </span>
                    </div>

                    <button
                        type="button"
                        @click="showSettings = !showSettings"
                        :aria-expanded="showSettings"
                        class="min-h-[38px] md:min-h-0 px-3 py-1.5 text-xs font-semibold rounded-lg border transition flex items-center gap-1.5 cursor-pointer"
                        :class="showSettings ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                    >
                        <Settings2 class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ showSettings ? 'Tutup Pengaturan AI' : 'Pengaturan AI' }}</span>
                    </button>
                </div>

                <!-- Expandable 9Router & API Key Settings Panel -->
                <div v-if="showSettings" class="p-5 border-t border-slate-100 bg-white space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-bold text-slate-700">Pilih Model Cepat:</span>
                            <select
                                v-model="configModel"
                                aria-label="Pilih model AI"
                                class="text-xs rounded-lg border-slate-300 py-1.5 px-2.5 bg-white font-semibold text-slate-800 max-w-[260px]"
                            >
                                <option v-for="m in combinedModelOptions" :key="m.id" :value="m.id">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>
                        <button
                            type="button"
                            @click="fetchModels"
                            :disabled="fetchingModels"
                            class="px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition flex items-center gap-1 cursor-pointer disabled:opacity-50"
                        >
                            <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': fetchingModels }" aria-hidden="true" />
                            <span>{{ fetchingModels ? 'Memuat...' : 'Muat Daftar Model' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                <Server class="w-3.5 h-3.5 text-indigo-500" />
                                <span>Base URL 9Router *</span>
                            </label>
                            <input
                                type="text"
                                v-model="configBaseUrl"
                                placeholder="https://ai-router.domainanda.com/v1"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 px-3 font-mono"
                            />
                            <p class="text-[10px] text-slate-400 mt-1">
                                Otomatis diarahkan ke endpoint OpenAI-compatible <code>/v1/chat/completions</code> &amp; <code>/v1/models</code>
                            </p>
                        </div>

                        <div>
                            <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                <Cpu class="w-3.5 h-3.5 text-indigo-500" />
                                <span>ID Model AI *</span>
                            </label>
                            <input
                                type="text"
                                v-model="configModel"
                                placeholder="cth: ag/gemini-2.5-flash"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 px-3 font-mono"
                            />
                        </div>

                        <div>
                            <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                <KeyRound class="w-3.5 h-3.5 text-indigo-500" />
                                <span>API Key 9Router (Terenkripsi)</span>
                            </label>
                            <div class="flex items-center gap-1.5">
                                <input
                                    type="password"
                                    v-model="configApiKeyInput"
                                    :placeholder="hasApiKey ? `Tersimpan (${maskedApiKey}), kosongkan jika tidak diubah` : 'Masukkan token sk-... dari dashboard 9Router'"
                                    class="w-full text-xs rounded-xl border-slate-300 py-2 px-3 font-mono"
                                />
                                <button
                                    v-if="hasApiKey"
                                    type="button"
                                    @click="saveAiSettings(true)"
                                    title="Hapus API Key"
                                    class="px-2.5 py-2 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-semibold shrink-0 cursor-pointer"
                                >
                                    <X class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[10px] font-bold text-slate-400 uppercase mr-1">Preset Antigravity:</span>
                            <button
                                v-for="preset in (aiConfig.curated_models || [])"
                                :key="preset.id"
                                type="button"
                                @click="configModel = preset.id"
                                class="px-2 py-0.5 rounded-lg text-[10px] font-mono border transition cursor-pointer"
                                :class="configModel === preset.id ? 'bg-indigo-600 text-white border-indigo-600 font-bold' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'"
                            >
                                {{ preset.id }}
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="saveAiSettings(false)"
                            :disabled="savingSettings"
                            class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="savingSettings" class="w-3.5 h-3.5 animate-spin" />
                            <Save v-else class="w-3.5 h-3.5" />
                            <span>Simpan Konfigurasi AI</span>
                        </button>
                    </div>
                </div>

                <!-- Settings Status Alert -->
                <div
                    v-if="settingsNotice"
                    class="px-5 py-2.5 text-xs font-medium border-t flex items-center justify-between"
                    :class="settingsNotice.ok ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                >
                    <span>{{ settingsNotice.text }}</span>
                    <button @click="settingsNotice = null" class="p-0.5 hover:opacity-70">
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <!-- 2. Chat Closing Input Area -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <ClipboardPaste class="w-4 h-4 text-indigo-600" />
                            <span>Langkah 1: Tempel Chat Closing WhatsApp</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Bisa 1 order atau beberapa sekaligus. Untuk mode AI disarankan 15–25 order per proses.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <select v-model="selectedTeamId" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-medium">
                            <option v-for="t in teams" :key="t.id" :value="t.id">Tim: {{ t.name }}</option>
                        </select>
                        <select
                            v-model="defaultCsUserId"
                            :disabled="lockCsToSelf"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-medium disabled:bg-slate-100 disabled:text-slate-700"
                        >
                            <option v-if="!lockCsToSelf" value="">CS Default: Otomatis</option>
                            <option v-for="cs in headerCsUsers" :key="cs.id" :value="cs.id">
                                CS: {{ cs.name }} &bull; {{ cs.cs_code || 'CS' }}
                            </option>
                        </select>
                        <button
                            type="button"
                            @click="loadSampleChat"
                            class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer"
                        >
                            Isi Contoh
                        </button>
                    </div>
                </div>

                <textarea
                    v-model="rawText"
                    rows="8"
                    placeholder="Tempel chat closing WhatsApp di sini...&#10;&#10;Klik 'Isi Contoh' di kanan atas kalau ingin melihat contoh formatnya."
                    class="w-full text-xs font-mono rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 p-3.5 bg-slate-50/40 leading-relaxed"
                ></textarea>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="text-xs text-slate-500">
                        Format rapi pakai <strong>Ekstrak Otomatis</strong>; format bebas pakai <strong>Analisa dengan AI</strong>.
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="runParse('local')"
                            :disabled="parsing || !rawText.trim()"
                            class="px-4 py-2 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <Zap class="w-3.5 h-3.5" />
                            <span>Ekstrak Otomatis</span>
                        </button>

                        <button
                            type="button"
                            @click="runParse('ai')"
                            :disabled="parsing || !rawText.trim()"
                            class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="parsing" class="w-4 h-4 animate-spin" aria-hidden="true" />
                            <FileText v-else class="w-4 h-4" aria-hidden="true" />
                            <span>{{ parsing ? 'Sedang Menganalisa...' : 'Analisa dengan AI' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Inline Loading Indicator During Extract/AI Parsing -->
                <div
                    v-if="parsing"
                    class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 flex items-center gap-3 text-xs"
                >
                    <Loader2 class="w-5 h-5 text-indigo-600 animate-spin shrink-0" />
                    <div>
                        <div class="font-bold text-indigo-950">Sedang memproses dan membaca data order...</div>
                        <div class="text-[11px] text-indigo-700">Mohon tunggu sebentar, hasil ekstrak akan langsung tampil di bawah.</div>
                    </div>
                </div>
            </div>

            <!-- Parse / Submit Feedback Alerts -->
            <div
                v-if="parseStatus"
                class="p-4 rounded-xl border text-xs font-medium flex items-center gap-2.5"
                :class="parseStatus.used_fallback
                    ? 'bg-amber-50 border-amber-200 text-amber-800'
                    : 'bg-emerald-50 border-emerald-200 text-emerald-800'"
            >
                <AlertTriangle v-if="parseStatus.used_fallback" class="w-4 h-4 text-amber-600 shrink-0" />
                <CheckCircle2 v-else class="w-4 h-4 text-emerald-600 shrink-0" />
                <div>
                    <span v-if="parseStatus.used_fallback">
                        <strong>{{ parseStatus.ai_error }}.</strong> Menampilkan {{ drafts.length }} order hasil ekstraksi <strong>Parser Lokal (cadangan)</strong> agar Anda tetap bisa memeriksa dan menyimpan data.
                    </span>
                    <span v-else>
                        Berhasil mengekstrak <strong>{{ drafts.length }} order</strong> menggunakan
                        <strong>{{ parseStatus.source === '9router_ai' ? `9Router AI (${parseStatus.model_used})` : parseStatus.model_used }}</strong>.
                        Periksa detail di bawah sebelum menyimpan.
                    </span>
                </div>
            </div>

            <div
                v-if="submitError"
                class="p-4 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-700 font-medium flex items-center justify-between"
            >
                <div class="flex items-center gap-2">
                    <AlertTriangle class="w-4 h-4 shrink-0 text-rose-600" />
                    <span>{{ submitError }}</span>
                </div>
                <button @click="submitError = ''" class="p-1 rounded-lg hover:bg-rose-100">
                    <X class="w-4 h-4" />
                </button>
            </div>

            <!-- 3. Extracted Orders Review Cards -->
            <div v-if="drafts.length > 0" class="space-y-4">
                <div
                    v-for="(row, idx) in drafts"
                    :key="idx"
                    class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden"
                >
                    <!-- Card Header -->
                    <div class="px-5 py-3 bg-slate-50 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-lg bg-slate-900 text-white text-xs font-extrabold font-mono">
                                Order #{{ idx + 1 }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20">
                                Tipe {{ row.closing_type }} • Lead {{ row.lead_source_code || '-' }}
                            </span>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                :class="getRowCogsInfo(row).tier === 'entry_dealer'
                                    ? 'bg-amber-50 text-amber-800 ring-amber-600/20'
                                    : 'bg-indigo-50 text-indigo-800 ring-indigo-600/20'"
                            >
                                Tarif Tagihan: {{ getRowCogsInfo(row).tierLabel }}
                            </span>
                        </div>

                        <button
                            type="button"
                            @click="removeDraft(idx)"
                            class="text-xs font-semibold text-rose-600 hover:bg-rose-50 px-2.5 py-1 rounded-lg transition flex items-center gap-1 cursor-pointer"
                        >
                            <Trash2 class="w-3.5 h-3.5" />
                            <span>Hapus</span>
                        </button>
                    </div>

                    <div class="p-4 space-y-3">
                        <!-- Baris 1: Identitas Order & Pembeli (Inti) -->
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tim *</label>
                                <select v-model="row.team_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                                    <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tanggal *</label>
                                <input type="date" v-model="row.order_date" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">
                                    Advertiser
                                    <span v-if="lockAdvToSelf" class="text-indigo-600 font-bold">(Akun Anda)</span>
                                    <span v-else-if="row.advertiser_hint" class="text-indigo-600 font-normal">({{ row.advertiser_hint }})</span>
                                </label>
                                <select
                                    v-model="row.advertiser_user_id"
                                    :disabled="lockAdvToSelf"
                                    class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 disabled:bg-slate-100 disabled:text-slate-700"
                                >
                                    <option v-if="!lockAdvToSelf" value="">Tanpa Advertiser</option>
                                    <option v-for="adv in getAdvertisersForRow(row.team_id)" :key="adv.id" :value="adv.id">
                                        {{ adv.name }} • {{ adv.pivot?.team_role === 'leader' ? 'Ketua Tim' : (adv.pivot?.is_junior_dealer ? 'JD' : 'Adv (JD)') }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">
                                    CS Closing *
                                    <span v-if="lockCsToSelf" class="text-indigo-600 font-bold">(Akun Anda)</span>
                                </label>
                                <select
                                    v-model="row.cs_user_id"
                                    :disabled="lockCsToSelf"
                                    class="w-full text-xs rounded-lg py-1.5 px-2 disabled:bg-slate-100 disabled:text-slate-700"
                                    :class="!row.cs_user_id ? 'border-amber-400 bg-amber-50' : 'border-slate-300'"
                                >
                                    <option v-if="!lockCsToSelf" value="" disabled>Pilih CS...</option>
                                    <option v-for="cs in getCsForRow(row.team_id)" :key="cs.id" :value="cs.id">
                                        {{ cs.name }} ({{ cs.cs_code || 'CS' }})
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Nama Customer *</label>
                                <input type="text" v-model="row.customer_name" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 font-semibold" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">No WhatsApp *</label>
                                <input type="text" v-model="row.customer_phone" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 font-mono" />
                            </div>
                        </div>

                        <!-- Baris 2: Paket, Kurir, Pembayaran, Tipe & Profit -->
                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 pt-2 border-t border-slate-100 items-start">
                            <div class="lg:col-span-4">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">
                                    Paket Produk *
                                    <span v-if="row.product_text" class="text-indigo-600 font-normal">({{ row.product_text }})</span>
                                </label>
                                <select v-model="row.product_bundle_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 font-semibold text-slate-800">
                                    <option v-for="b in bundles" :key="b.id" :value="b.id">
                                        {{ b.name }} ({{ formatCurrency(b.selling_price) }} · {{ b.total_box }} Box)
                                    </option>
                                </select>
                                <div v-if="getBundle(row.product_bundle_id)" class="mt-1 flex items-center gap-1.5">
                                    <ProductBrandBadges :label="getBundle(row.product_bundle_id)?.name" :code="getBundle(row.product_bundle_id)?.code" size="xs" />
                                </div>
                            </div>

                            <div class="lg:col-span-2">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Ekspedisi *</label>
                                <select v-model="row.courier_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                                    <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.name }} ({{ c.code }})</option>
                                </select>
                            </div>

                            <div class="lg:col-span-1">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Ongkir</label>
                                <input type="number" v-model.number="row.shipping_cost" min="0" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 font-mono text-right" />
                            </div>

                            <div class="lg:col-span-2">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Pembayaran *</label>
                                <select
                                    v-model="row.payment_method_id"
                                    class="w-full text-xs rounded-lg border-0 py-1.5 px-2 font-bold ring-1 ring-inset cursor-pointer"
                                    :class="paymentMethodMeta(getPayment(row.payment_method_id)?.code).selectClass"
                                >
                                    <option v-for="p in paymentMethods" :key="p.id" :value="p.id">{{ p.name }}</option>
                                </select>
                                <div
                                    class="text-[10px] font-semibold mt-1 px-1.5 py-0.5 rounded border inline-block"
                                    :class="paymentMethodMeta(getPayment(row.payment_method_id)?.code).hintClass"
                                >
                                    {{ String(getPayment(row.payment_method_id)?.code || '').toUpperCase() === 'COD'
                                        ? `COD 3,33%: ${formatCurrency(calculateRowCodFee(row))}`
                                        : String(getPayment(row.payment_method_id)?.code || '').toUpperCase() === 'TRANSFER'
                                            ? 'Transfer (TF): Rp 0'
                                            : `Biaya: ${formatCurrency(calculateRowCodFee(row))}` }}
                                </div>
                            </div>

                            <!-- Live Financial Card -->
                            <div class="lg:col-span-3 bg-slate-900 text-white rounded-xl p-2.5 text-xs space-y-1">
                                <div class="flex justify-between text-[11px]">
                                    <span class="text-slate-400">Omset / {{ getRowCogsInfo(row).tier === 'entry_dealer' ? 'Entry' : 'JD' }}:</span>
                                    <span class="font-mono font-semibold">{{ formatCurrency(Number(getBundle(row.product_bundle_id)?.selling_price || 0)) }} / -{{ formatCurrency(getRowCogsInfo(row).cogs) }}</span>
                                </div>
                                <div class="flex justify-between items-center pt-1 border-t border-white/10">
                                    <span class="text-[11px] font-bold text-slate-300">Est. Profit:</span>
                                    <span class="text-sm font-black font-mono" :class="calculateRowProfit(row) >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                                        {{ formatCurrency(calculateRowProfit(row)) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Collapsible Toggle for Secondary Address / Lead Fields -->
                        <div class="pt-1 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100">
                            <button
                                type="button"
                                @click="toggleDetail(idx)"
                                class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 hover:text-indigo-700 transition cursor-pointer py-0.5"
                            >
                                <ChevronUp v-if="expandedDetails[idx]" class="w-3.5 h-3.5" />
                                <ChevronDown v-else class="w-3.5 h-3.5" />
                                <span>
                                    {{ expandedDetails[idx] ? 'Sembunyikan Detail Alamat & Lead' : 'Detail Alamat, Usia, Tipe Closing & Catatan' }}
                                </span>
                                <span v-if="!expandedDetails[idx] && (row.customer_city || row.shipping_notes)" class="text-slate-400 font-normal">
                                    ({{ [row.customer_city, row.shipping_notes].filter(Boolean).join(' • ') }})
                                </span>
                            </button>
                        </div>

                        <div v-if="expandedDetails[idx]" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 pt-2 border-t border-slate-100 bg-slate-50/60 p-3 rounded-xl">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Tipe Closing *</label>
                                <select v-model="row.closing_type" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2">
                                    <option value="O">O: Order Baru</option>
                                    <option value="F">F: Follow Up</option>
                                    <option value="R">R: Repeat Order</option>
                                    <option value="F_DB">F-DB: FU Database</option>
                                    <option value="R_DB">R-DB: Repeat Database</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">ID Lead</label>
                                <input type="text" v-model="row.lead_source_code" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 font-mono" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Usia • Thn</label>
                                <input type="number" v-model.number="row.customer_age" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Kecamatan</label>
                                <input type="text" v-model="row.customer_subdistrict" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Kabupaten atau Kota</label>
                                <input type="text" v-model="row.customer_city" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Kode Pos</label>
                                <input type="text" v-model="row.customer_postal_code" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2 font-mono" />
                            </div>
                            <div class="lg:col-span-3">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Alamat Lengkap</label>
                                <input type="text" v-model="row.customer_address" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2.5" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Provinsi</label>
                                <input type="text" v-model="row.customer_province" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2.5" />
                            </div>
                            <div class="lg:col-span-2">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Catatan Pengiriman</label>
                                <input type="text" v-model="row.shipping_notes" placeholder="cth: Telepon dulu sebelum diantar" class="w-full text-xs rounded-lg border-slate-300 py-1.5 px-2.5 text-amber-800 bg-amber-50/40 font-medium" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Summary & Save Bar -->
                <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <div class="bg-slate-50 px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1.5">Order Siap Simpan:</span>
                            <span class="font-bold text-slate-900">{{ summary.count }} Order</span>
                        </div>
                        <div class="bg-slate-50 px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1.5">Total Omset:</span>
                            <span class="font-bold text-slate-900 font-mono">{{ formatCurrency(summary.totalRevenue) }}</span>
                        </div>
                        <div class="bg-slate-50 px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1.5">Total Tagihan COD 3,33%:</span>
                            <span class="font-bold text-amber-700 font-mono">{{ formatCurrency(summary.totalCodFee) }}</span>
                        </div>
                        <div class="bg-slate-50 px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1.5">Est. Gross Profit:</span>
                            <span class="font-bold text-emerald-700 font-mono">{{ formatCurrency(summary.totalProfit) }}</span>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="saveDraftOrders"
                        :disabled="submitting || drafts.length === 0 || !canInputOrder"
                        class="px-6 py-2.5 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-2 cursor-pointer self-end sm:self-auto"
                    >
                        <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                        <Save v-else class="w-4 h-4" />
                        <span>Simpan Semua ({{ drafts.length }} Order)</span>
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

