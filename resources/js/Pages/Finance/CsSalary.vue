<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Award,
    Banknote,
    ChevronLeft,
    ChevronRight,
    Download,
    Package,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Users,
    X,
} from 'lucide-vue-next';
import { formatBox, formatCurrency } from '@/utils/number';

interface SalaryConfigData {
    id?: number | null;
    team_id: number;
    team_name?: string;
    user_id: number | null;
    is_saved?: boolean;
    flat_salary: number;
    commission_per_box: number;
    bonus_amount: number;
    bonus_box_step: number;
    box_basis: string;
    box_basis_label?: string;
    allow_negative_box: boolean;
    custom_adjustment: number;
    notes?: string | null;
    updated_at?: string | null;
    updated_by_name?: string | null;
}

interface CsSalaryRow {
    row_key: string;
    team_id: number;
    team_code: string;
    team_name: string;
    user_id: number;
    name: string;
    email: string;
    cs_code: string;
    team_role: string;
    is_advertiser: boolean;
    is_cs: boolean;
    handling_mode: string;
    active_orders: number;
    delivered_orders: number;
    in_process_orders: number;
    current_return_orders: number;
    prev_return_orders: number;
    delivered_box: number;
    in_process_box: number;
    active_box: number;
    current_return_box: number;
    all_current_box: number;
    prev_return_box: number;
    gross_revenue: number;
    has_custom_override: boolean;
    override_config_id?: number | null;
    config: SalaryConfigData;
    raw_net_box: number;
    deducted_prev_return_box: number;
    effective_box: number;
    flat_salary: number;
    commission_per_box: number;
    commission_total: number;
    bonus_box_step: number;
    bonus_amount: number;
    bonus_step_count: number;
    bonus_total: number;
    next_bonus_box_target: number | null;
    boxes_to_next_bonus: number | null;
    custom_adjustment: number;
    gross_salary: number;
}

interface PeriodInfo {
    month: string;
    month_label: string;
    start_date: string;
    end_date: string;
    prev_month: string;
    prev_month_label: string;
    prev_start_date: string;
    prev_end_date: string;
}

interface SummaryInfo {
    cs_count: number;
    custom_override_count: number;
    total_active_box: number;
    total_delivered_box: number;
    total_in_process_box: number;
    total_current_return_box: number;
    total_prev_return_box: number;
    total_effective_box: number;
    total_flat_salary: number;
    total_commission: number;
    total_bonus: number;
    total_bonus_steps: number;
    total_custom_adjustment: number;
    total_gross_salary: number;
    avg_gross_salary: number;
}

const props = defineProps<{
    period: PeriodInfo;
    rows: CsSalaryRow[];
    summary: SummaryInfo;
    teamDefaultConfig: SalaryConfigData | null;
    teamDefaultConfigs: SalaryConfigData[];
    systemDefaults: {
        flat_salary: number;
        commission_per_box: number;
        bonus_amount: number;
        bonus_box_step: number;
        box_basis: string;
        allow_negative_box: boolean;
        custom_adjustment: number;
        notes: string | null;
    };
    boxBasisOptions: Array<{ value: string; label: string }>;
    teams: Array<{ id: number; code: string; name: string }>;
    canManage: boolean;
    isSelfOnly: boolean;
    filters: {
        month: string;
        team_id: string | number;
    };
}>();

const selectedMonth = ref<string>(props.filters.month || props.period.month);
const selectedTeamId = ref<string>(String(props.filters.team_id ?? ''));
const searchQuery = ref<string>('');

watch(
    () => props.filters,
    (next) => {
        selectedMonth.value = next.month || props.period.month;
        selectedTeamId.value = String(next.team_id ?? '');
    },
    { deep: true }
);

function applyFilters() {
    router.get(
        route('finance.cs-salary'),
        {
            month: selectedMonth.value,
            team_id: selectedTeamId.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
        }
    );
}

function shiftMonth(delta: number) {
    const parts = (selectedMonth.value || props.period.month).split('-').map(Number);
    if (parts.length !== 2 || !parts[0] || !parts[1]) return;
    const dt = new Date(parts[0], parts[1] - 1 + delta, 1);
    const yyyy = dt.getFullYear();
    const mm = String(dt.getMonth() + 1).padStart(2, '0');
    selectedMonth.value = `${yyyy}-${mm}`;
    applyFilters();
}

const exportCsvUrl = computed(() =>
    route('finance.cs-salary.export', {
        month: selectedMonth.value,
        team_id: selectedTeamId.value || undefined,
    })
);

const isAllTeamsView = computed(() => selectedTeamId.value === 'all' && props.teams.length > 1);

const activeBaselineConfig = computed(() => {
    if (props.teamDefaultConfig) return props.teamDefaultConfig;
    if (props.teamDefaultConfigs.length === 1) return props.teamDefaultConfigs[0];
    return {
        id: null,
        team_id: props.teams[0]?.id ?? 0,
        team_name: props.teams[0]?.name ?? 'Tim',
        user_id: null,
        is_saved: false,
        ...props.systemDefaults,
        box_basis_label:
            props.boxBasisOptions.find((o) => o.value === props.systemDefaults.box_basis)?.label ||
            'Proses & Terkirim bulan ini - Return bulan lalu',
    };
});

// Optional live simulation mode (does not alter DB unless user saves it)
const isSimulationOpen = ref(false);
const simConfig = ref({
    flat_salary: activeBaselineConfig.value.flat_salary,
    commission_per_box: activeBaselineConfig.value.commission_per_box,
    bonus_amount: activeBaselineConfig.value.bonus_amount,
    bonus_box_step: activeBaselineConfig.value.bonus_box_step,
    box_basis: activeBaselineConfig.value.box_basis,
    allow_negative_box: activeBaselineConfig.value.allow_negative_box,
});

function syncSimulationFromBaseline() {
    simConfig.value = {
        flat_salary: Number(activeBaselineConfig.value.flat_salary),
        commission_per_box: Number(activeBaselineConfig.value.commission_per_box),
        bonus_amount: Number(activeBaselineConfig.value.bonus_amount),
        bonus_box_step: Number(activeBaselineConfig.value.bonus_box_step),
        box_basis: String(activeBaselineConfig.value.box_basis),
        allow_negative_box: Boolean(activeBaselineConfig.value.allow_negative_box),
    };
}

function toggleSimulation() {
    if (!isSimulationOpen.value) {
        syncSimulationFromBaseline();
        isSimulationOpen.value = true;
    } else {
        isSimulationOpen.value = false;
    }
}

function round2(n: number): number {
    return Math.round((n + Number.EPSILON) * 100) / 100;
}

function computeRowWithConfig(
    row: { active_box: number; delivered_box: number; all_current_box: number; prev_return_box: number },
    cfg: {
        flat_salary: number;
        commission_per_box: number;
        bonus_amount: number;
        bonus_box_step: number;
        box_basis: string;
        allow_negative_box: boolean;
        custom_adjustment: number;
    }
) {
    let rawNet = row.active_box - row.prev_return_box;
    if (cfg.box_basis === 'active_only') {
        rawNet = row.active_box;
    } else if (cfg.box_basis === 'delivered_minus_prev_return') {
        rawNet = row.delivered_box - row.prev_return_box;
    } else if (cfg.box_basis === 'delivered_only') {
        rawNet = row.delivered_box;
    } else if (cfg.box_basis === 'all_current') {
        rawNet = row.all_current_box;
    }

    const deductedPrev =
        cfg.box_basis === 'active_minus_prev_return' || cfg.box_basis === 'delivered_minus_prev_return'
            ? round2(row.prev_return_box)
            : 0;
    const effectiveBox = cfg.allow_negative_box ? round2(rawNet) : round2(Math.max(0, rawNet));
    const flatSalary = round2(Number(cfg.flat_salary || 0));
    const commissionPerBox = round2(Number(cfg.commission_per_box || 0));
    const bonusAmount = round2(Number(cfg.bonus_amount || 0));
    const bonusBoxStep = round2(Number(cfg.bonus_box_step || 0));
    const customAdjustment = round2(Number(cfg.custom_adjustment || 0));

    const commissionTotal = round2(effectiveBox * commissionPerBox);
    const positiveForBonus = Math.max(0, effectiveBox);
    const bonusStepCount =
        bonusBoxStep > 0 && bonusAmount > 0 && positiveForBonus > 0
            ? Math.floor((positiveForBonus + 1e-9) / bonusBoxStep)
            : 0;
    const bonusTotal = round2(bonusStepCount * bonusAmount);
    const nextBonusBoxTarget =
        bonusBoxStep > 0 && bonusAmount > 0 ? round2((bonusStepCount + 1) * bonusBoxStep) : null;
    const boxesToNextBonus =
        nextBonusBoxTarget !== null ? round2(Math.max(0, nextBonusBoxTarget - positiveForBonus)) : null;
    const grossSalary = round2(flatSalary + commissionTotal + bonusTotal + customAdjustment);

    return {
        raw_net_box: round2(rawNet),
        deducted_prev_return_box: deductedPrev,
        effective_box: effectiveBox,
        flat_salary: flatSalary,
        commission_per_box: commissionPerBox,
        commission_total: commissionTotal,
        bonus_box_step: bonusBoxStep,
        bonus_amount: bonusAmount,
        bonus_step_count: bonusStepCount,
        bonus_total: bonusTotal,
        next_bonus_box_target: nextBonusBoxTarget,
        boxes_to_next_bonus: boxesToNextBonus,
        custom_adjustment: customAdjustment,
        gross_salary: grossSalary,
    };
}

const computedRows = computed<CsSalaryRow[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const base = props.rows.map((row) => {
        if (!isSimulationOpen.value) return row;
        const simCalc = computeRowWithConfig(row, {
            ...simConfig.value,
            custom_adjustment: Number(row.custom_adjustment || 0),
        });
        return {
            ...row,
            ...simCalc,
        };
    });

    if (!q) return base;
    return base.filter(
        (r) =>
            r.name.toLowerCase().includes(q) ||
            r.cs_code.toLowerCase().includes(q) ||
            r.team_name.toLowerCase().includes(q)
    );
});

const liveSummary = computed(() => {
    const rows = computedRows.value;
    const count = rows.length;
    const totalActiveBox = round2(rows.reduce((s, r) => s + Number(r.active_box || 0), 0));
    const totalDeliveredBox = round2(rows.reduce((s, r) => s + Number(r.delivered_box || 0), 0));
    const totalInProcessBox = round2(rows.reduce((s, r) => s + Number(r.in_process_box || 0), 0));
    const totalPrevReturnBox = round2(rows.reduce((s, r) => s + Number(r.prev_return_box || 0), 0));
    const totalEffectiveBox = round2(rows.reduce((s, r) => s + Number(r.effective_box || 0), 0));
    const totalFlat = round2(rows.reduce((s, r) => s + Number(r.flat_salary || 0), 0));
    const totalCommission = round2(rows.reduce((s, r) => s + Number(r.commission_total || 0), 0));
    const totalBonus = round2(rows.reduce((s, r) => s + Number(r.bonus_total || 0), 0));
    const totalBonusSteps = rows.reduce((s, r) => s + Number(r.bonus_step_count || 0), 0);
    const totalAdjustment = round2(rows.reduce((s, r) => s + Number(r.custom_adjustment || 0), 0));
    const totalGross = round2(rows.reduce((s, r) => s + Number(r.gross_salary || 0), 0));

    return {
        cs_count: count,
        custom_override_count: rows.filter((r) => r.has_custom_override).length,
        total_active_box: totalActiveBox,
        total_delivered_box: totalDeliveredBox,
        total_in_process_box: totalInProcessBox,
        total_prev_return_box: totalPrevReturnBox,
        total_effective_box: totalEffectiveBox,
        total_flat_salary: totalFlat,
        total_commission: totalCommission,
        total_bonus: totalBonus,
        total_bonus_steps: totalBonusSteps,
        total_custom_adjustment: totalAdjustment,
        total_gross_salary: totalGross,
        avg_gross_salary: count > 0 ? round2(totalGross / count) : 0,
    };
});

// Flexible Config Modal (Team Default OR Per-CS Override)
const isModalOpen = ref(false);
const modalMode = ref<'team' | 'cs'>('team');
const modalCsRow = ref<CsSalaryRow | null>(null);
const modalResetConfigId = ref<number | null>(null);
const isResetting = ref(false);

const configForm = useForm({
    team_id: 0 as number,
    user_id: null as number | null,
    flat_salary: 1500000,
    commission_per_box: 15000,
    bonus_amount: 500000,
    bonus_box_step: 50,
    box_basis: 'active_minus_prev_return',
    allow_negative_box: false,
    custom_adjustment: 0,
    notes: '',
});

function loadTeamDefaultIntoForm(teamId: number) {
    const existing =
        props.teamDefaultConfigs.find((c) => c.team_id === teamId) || activeBaselineConfig.value;
    configForm.team_id = teamId;
    configForm.user_id = null;
    configForm.flat_salary = Number(existing.flat_salary ?? props.systemDefaults.flat_salary);
    configForm.commission_per_box = Number(
        existing.commission_per_box ?? props.systemDefaults.commission_per_box
    );
    configForm.bonus_amount = Number(existing.bonus_amount ?? props.systemDefaults.bonus_amount);
    configForm.bonus_box_step = Number(existing.bonus_box_step ?? props.systemDefaults.bonus_box_step);
    configForm.box_basis = String(existing.box_basis ?? props.systemDefaults.box_basis);
    configForm.allow_negative_box = Boolean(existing.allow_negative_box ?? false);
    configForm.custom_adjustment = Number(existing.custom_adjustment ?? 0);
    configForm.notes = existing.notes ?? '';
    modalResetConfigId.value = existing.is_saved && existing.id ? existing.id : null;
}

function openTeamDefaultModal(fromSimulation = false) {
    if (!props.canManage) return;
    modalMode.value = 'team';
    modalCsRow.value = null;
    configForm.clearErrors();

    const targetTeamId =
        props.teamDefaultConfig?.team_id ||
        (Number(selectedTeamId.value) > 0 ? Number(selectedTeamId.value) : props.teams[0]?.id ?? 0);

    loadTeamDefaultIntoForm(targetTeamId);

    if (fromSimulation) {
        configForm.flat_salary = Number(simConfig.value.flat_salary);
        configForm.commission_per_box = Number(simConfig.value.commission_per_box);
        configForm.bonus_amount = Number(simConfig.value.bonus_amount);
        configForm.bonus_box_step = Number(simConfig.value.bonus_box_step);
        configForm.box_basis = String(simConfig.value.box_basis);
        configForm.allow_negative_box = Boolean(simConfig.value.allow_negative_box);
    }

    isModalOpen.value = true;
}

function openCsOverrideModal(row: CsSalaryRow) {
    if (!props.canManage) return;
    modalMode.value = 'cs';
    modalCsRow.value = row;
    configForm.clearErrors();

    configForm.team_id = row.team_id;
    configForm.user_id = row.user_id;
    configForm.flat_salary = Number(row.config.flat_salary);
    configForm.commission_per_box = Number(row.config.commission_per_box);
    configForm.bonus_amount = Number(row.config.bonus_amount);
    configForm.bonus_box_step = Number(row.config.bonus_box_step);
    configForm.box_basis = String(row.config.box_basis);
    configForm.allow_negative_box = Boolean(row.config.allow_negative_box);
    configForm.custom_adjustment = Number(row.config.custom_adjustment);
    configForm.notes = row.config.notes ?? '';
    modalResetConfigId.value = row.has_custom_override && row.override_config_id ? row.override_config_id : null;

    isModalOpen.value = true;
}

function closeModal() {
    if (configForm.processing || isResetting.value) return;
    isModalOpen.value = false;
}

function applyPreset(preset: 'standard' | 'commission_only' | 'flat_only') {
    if (preset === 'standard') {
        configForm.flat_salary = 1500000;
        configForm.commission_per_box = 15000;
        configForm.bonus_amount = 500000;
        configForm.bonus_box_step = 50;
        configForm.box_basis = 'active_minus_prev_return';
    } else if (preset === 'commission_only') {
        configForm.flat_salary = 0;
        configForm.commission_per_box = 15000;
        configForm.bonus_amount = 500000;
        configForm.bonus_box_step = 50;
    } else if (preset === 'flat_only') {
        configForm.flat_salary = 1500000;
        configForm.commission_per_box = 0;
        configForm.bonus_amount = 0;
        configForm.bonus_box_step = 50;
    }
}

const modalPreview = computed(() => {
    const sample = modalCsRow.value
        ? {
              active_box: modalCsRow.value.active_box,
              delivered_box: modalCsRow.value.delivered_box,
              all_current_box: modalCsRow.value.all_current_box,
              prev_return_box: modalCsRow.value.prev_return_box,
          }
        : {
              active_box: 65,
              delivered_box: 50,
              all_current_box: 70,
              prev_return_box: 10,
          };

    return {
        isRealCs: Boolean(modalCsRow.value),
        sample,
        calc: computeRowWithConfig(sample, {
            flat_salary: Number(configForm.flat_salary || 0),
            commission_per_box: Number(configForm.commission_per_box || 0),
            bonus_amount: Number(configForm.bonus_amount || 0),
            bonus_box_step: Number(configForm.bonus_box_step || 0),
            box_basis: String(configForm.box_basis || 'active_minus_prev_return'),
            allow_negative_box: Boolean(configForm.allow_negative_box),
            custom_adjustment: Number(configForm.custom_adjustment || 0),
        }),
    };
});

function submitConfig() {
    configForm.put(route('finance.cs-salary.config.upsert'), {
        preserveScroll: true,
        onSuccess: () => {
            isModalOpen.value = false;
            isSimulationOpen.value = false;
        },
    });
}

function submitResetConfig() {
    if (!modalResetConfigId.value || isResetting.value) return;
    isResetting.value = true;
    router.delete(route('finance.cs-salary.config.reset', modalResetConfigId.value), {
        preserveScroll: true,
        onFinish: () => {
            isResetting.value = false;
        },
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && isModalOpen.value) {
        closeModal();
    }
}

onMounted(() => {
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleKeydown);
});

function basisShortLabel(basis: string): string {
    switch (basis) {
        case 'active_only':
            return 'Proses + Terkirim';
        case 'delivered_minus_prev_return':
            return 'Terkirim - Ret. Bln Lalu';
        case 'delivered_only':
            return 'Terkirim saja';
        case 'all_current':
            return 'Semua Box';
        default:
            return 'Proses + Terkirim - Ret. Bln Lalu';
    }
}
</script>

<template>
    <Head :title="`Gaji Kotor CS - ${period.month_label}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                            Gaji Kotor CS
                        </h1>
                        <span class="px-2.5 py-0.5 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-700">
                            {{ period.month_label }}
                        </span>
                        <span
                            v-if="isSimulationOpen"
                            class="px-2.5 py-0.5 rounded-lg bg-amber-100 border border-amber-300 text-xs font-bold text-amber-900"
                        >
                            Mode Simulasi
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">
                        Hitung gaji flat, komisi per box, potongan return {{ period.prev_month_label }}, dan bonus kelipatan target secara fleksibel.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        :href="exportCsvUrl"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 shadow-2xs transition"
                    >
                        <Download class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Ekspor CSV</span>
                    </a>

                    <button
                        v-if="canManage && teams.length > 0"
                        type="button"
                        @click="openTeamDefaultModal(false)"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer"
                    >
                        <SlidersHorizontal class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Atur Skema Default</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- Filter Bar -->
            <div class="om-panel p-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                    <!-- Month Picker with Prev/Next -->
                    <div class="lg:col-span-4">
                        <label for="salary-month" class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">
                            Periode Bulan
                        </label>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="shiftMonth(-1)"
                                aria-label="Bulan sebelumnya"
                                class="min-h-[44px] min-w-[44px] sm:min-h-[38px] sm:min-w-[38px] flex items-center justify-center rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 transition cursor-pointer shrink-0"
                                title="Bulan sebelumnya"
                            >
                                <ChevronLeft class="w-4 h-4" aria-hidden="true" />
                            </button>
                            <input
                                id="salary-month"
                                v-model="selectedMonth"
                                type="month"
                                @change="applyFilters"
                                class="flex-1 min-h-[44px] sm:min-h-[38px] rounded-xl border-slate-300 text-sm font-semibold text-slate-800 focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <button
                                type="button"
                                @click="shiftMonth(1)"
                                aria-label="Bulan berikutnya"
                                class="min-h-[44px] min-w-[44px] sm:min-h-[38px] sm:min-w-[38px] flex items-center justify-center rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 transition cursor-pointer shrink-0"
                                title="Bulan berikutnya"
                            >
                                <ChevronRight class="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <!-- Team Selector -->
                    <div v-if="teams.length > 1" class="lg:col-span-3">
                        <label for="salary-team" class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">
                            Tim
                        </label>
                        <select
                            id="salary-team"
                            v-model="selectedTeamId"
                            @change="applyFilters"
                            class="w-full min-h-[44px] sm:min-h-[38px] rounded-xl border-slate-300 text-sm font-semibold text-slate-800 focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="all">Semua Tim</option>
                            <option v-for="team in teams" :key="team.id" :value="String(team.id)">
                                {{ team.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Search CS -->
                    <div :class="teams.length > 1 ? 'lg:col-span-3' : 'lg:col-span-5'">
                        <label for="salary-search" class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">
                            Cari CS
                        </label>
                        <div class="relative">
                            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                            <input
                                id="salary-search"
                                v-model="searchQuery"
                                type="search"
                                placeholder="Nama atau kode CS..."
                                class="w-full min-h-[44px] sm:min-h-[38px] pl-9 pr-3 rounded-xl border-slate-300 text-sm text-slate-800 focus:border-indigo-500 focus:ring-indigo-500"
                            />
                        </div>
                    </div>

                    <!-- Quick Simulation Toggle -->
                    <div :class="teams.length > 1 ? 'lg:col-span-2' : 'lg:col-span-3'">
                        <button
                            type="button"
                            @click="toggleSimulation"
                            class="w-full min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border text-xs font-bold transition cursor-pointer"
                            :class="isSimulationOpen
                                ? 'bg-amber-50 border-amber-400 text-amber-900'
                                : 'bg-slate-50 border-slate-300 text-slate-700 hover:bg-slate-100'"
                        >
                            <SlidersHorizontal class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ isSimulationOpen ? 'Tutup Simulasi' : 'Simulasi Tarif' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Collapsible Live Simulation Bar -->
                <div
                    v-if="isSimulationOpen"
                    class="mt-4 pt-4 border-t border-amber-200 bg-amber-50/70 -mx-4 -mb-4 px-4 pb-4 rounded-b-2xl space-y-3"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-xs font-bold text-amber-950">
                            Simulasi Cepat (mengubah angka tabel sementara tanpa mengubah database)
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="syncSimulationFromBaseline"
                                class="min-h-[36px] inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-amber-300 bg-white text-xs font-semibold text-amber-900 hover:bg-amber-100 transition cursor-pointer"
                            >
                                <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Reset</span>
                            </button>
                            <button
                                v-if="canManage && teams.length > 0"
                                type="button"
                                @click="openTeamDefaultModal(true)"
                                class="min-h-[36px] inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white transition cursor-pointer"
                            >
                                <span>Simpan sebagai Default Tim</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-amber-900 mb-1">Gaji Flat (Rp)</label>
                            <input
                                v-model.number="simConfig.flat_salary"
                                type="number"
                                min="0"
                                step="50000"
                                class="w-full min-h-[40px] rounded-xl border-amber-300 bg-white text-xs font-bold text-slate-900"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-amber-900 mb-1">Komisi / Box (Rp)</label>
                            <input
                                v-model.number="simConfig.commission_per_box"
                                type="number"
                                min="0"
                                step="1000"
                                class="w-full min-h-[40px] rounded-xl border-amber-300 bg-white text-xs font-bold text-slate-900"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-amber-900 mb-1">Bonus / Kelipatan (Rp)</label>
                            <input
                                v-model.number="simConfig.bonus_amount"
                                type="number"
                                min="0"
                                step="50000"
                                class="w-full min-h-[40px] rounded-xl border-amber-300 bg-white text-xs font-bold text-slate-900"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-amber-900 mb-1">Target Bonus (Box)</label>
                            <input
                                v-model.number="simConfig.bonus_box_step"
                                type="number"
                                min="0"
                                step="5"
                                class="w-full min-h-[40px] rounded-xl border-amber-300 bg-white text-xs font-bold text-slate-900"
                            />
                        </div>
                        <div class="col-span-2 sm:col-span-2 lg:col-span-1">
                            <label class="block text-[11px] font-bold text-amber-900 mb-1">Basis Box</label>
                            <select
                                v-model="simConfig.box_basis"
                                class="w-full min-h-[40px] rounded-xl border-amber-300 bg-white text-xs font-semibold text-slate-900"
                            >
                                <option v-for="opt in boxBasisOptions" :key="opt.value" :value="opt.value">
                                    {{ opt.label }}
                                </option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4 KPI Summary Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="om-kpi-card border-t-indigo-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Gaji Kotor</span>
                        <Banknote class="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-2 text-lg sm:text-2xl font-extrabold text-slate-900 tabular-nums truncate">
                        {{ formatCurrency(liveSummary.total_gross_salary) }}
                    </div>
                    <div class="mt-1 text-xs text-slate-600">
                        Rata-rata {{ formatCurrency(liveSummary.avg_gross_salary) }} / CS
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Box Dihitung</span>
                        <Package class="w-4 h-4 text-emerald-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-2 text-lg sm:text-2xl font-extrabold text-slate-900 tabular-nums">
                        {{ formatBox(liveSummary.total_effective_box) }} <span class="text-xs font-bold text-slate-500">box</span>
                    </div>
                    <div class="mt-1 text-xs text-slate-600">
                        Aktif {{ formatBox(liveSummary.total_active_box) }} · Ret. {{ period.prev_month_label.split(' ')[0] }} -{{ formatBox(liveSummary.total_prev_return_box) }}
                    </div>
                </div>

                <div class="om-kpi-card border-t-amber-500">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Komisi &amp; Bonus</span>
                        <Award class="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-2 text-lg sm:text-2xl font-extrabold text-slate-900 tabular-nums truncate">
                        {{ formatCurrency(liveSummary.total_commission + liveSummary.total_bonus) }}
                    </div>
                    <div class="mt-1 text-xs text-slate-600">
                        Komisi {{ formatCurrency(liveSummary.total_commission) }} · Bonus {{ formatCurrency(liveSummary.total_bonus) }} ({{ liveSummary.total_bonus_steps }}x)
                    </div>
                </div>

                <div class="om-kpi-card border-t-slate-600">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Gaji Flat &amp; Tim CS</span>
                        <Users class="w-4 h-4 text-slate-600 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="mt-2 text-lg sm:text-2xl font-extrabold text-slate-900 tabular-nums truncate">
                        {{ formatCurrency(liveSummary.total_flat_salary + liveSummary.total_custom_adjustment) }}
                    </div>
                    <div class="mt-1 text-xs text-slate-600">
                        {{ liveSummary.cs_count }} CS aktif
                        <span v-if="liveSummary.custom_override_count > 0">
                            · {{ liveSummary.custom_override_count }} skema khusus
                        </span>
                    </div>
                </div>
            </div>

            <!-- Concise Active Team Formula Banner -->
            <div class="rounded-2xl bg-white border border-slate-200 px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                <div class="text-slate-700 leading-relaxed">
                    <span class="font-bold text-slate-900">
                        {{ teamDefaultConfig ? `Skema Default ${teamDefaultConfig.team_name}:` : 'Standar Sistem:' }}
                    </span>
                    Flat <strong class="text-slate-900">{{ formatCurrency(activeBaselineConfig.flat_salary) }}</strong>
                    + Komisi <strong class="text-slate-900">{{ formatCurrency(activeBaselineConfig.commission_per_box) }}/box</strong>
                    + Bonus <strong class="text-slate-900">{{ formatCurrency(activeBaselineConfig.bonus_amount) }}</strong> /
                    <strong class="text-slate-900">{{ formatBox(activeBaselineConfig.bonus_box_step) }} box</strong>
                    <span class="text-slate-500">
                        ({{ activeBaselineConfig.box_basis_label }})
                    </span>
                </div>
                <button
                    v-if="canManage && teams.length > 0"
                    type="button"
                    @click="openTeamDefaultModal(false)"
                    class="self-start sm:self-auto text-xs font-bold text-indigo-700 hover:text-indigo-900 underline underline-offset-4 cursor-pointer shrink-0"
                >
                    Ubah Default Tim
                </button>
            </div>

            <!-- Self-Only Notice for Pure CS -->
            <div
                v-if="isSelfOnly"
                class="rounded-xl bg-sky-50 border border-sky-200 px-4 py-2.5 text-xs text-sky-900 font-medium"
            >
                Menampilkan rincian perhitungan gaji kotor khusus akun Anda.
            </div>

            <!-- Main Table & Mobile Cards Panel -->
            <div class="om-panel">
                <div class="om-panel-header">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">
                            Rincian Gaji Kotor per CS ({{ computedRows.length }})
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Order {{ period.month_label }} ({{ period.start_date }} s/d {{ period.end_date }}) dikurangi return {{ period.prev_month_label }}.
                        </p>
                    </div>
                </div>

                <!-- Empty State -->
                <div v-if="computedRows.length === 0" class="p-10 text-center space-y-2">
                    <div class="text-sm font-bold text-slate-800">Belum ada data CS pada periode ini</div>
                    <p class="text-xs text-slate-600">
                        Coba ganti bulan, pilih tim lain, atau hapus kata kunci pencarian.
                    </p>
                </div>

                <!-- Mobile Card List -->
                <div v-else class="md:hidden divide-y divide-slate-200">
                    <div
                        v-for="row in computedRows"
                        :key="row.row_key"
                        class="p-4 space-y-3 bg-white"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-extrabold text-slate-900 truncate">{{ row.name }}</span>
                                    <span
                                        v-if="row.has_custom_override && !isSimulationOpen"
                                        class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold"
                                    >
                                        Skema Khusus
                                    </span>
                                </div>
                                <div class="text-xs text-slate-600 mt-0.5">
                                    {{ row.cs_code }}
                                    <span v-if="isAllTeamsView"> · {{ row.team_name }}</span>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-[11px] font-semibold text-slate-500">Gaji Kotor</div>
                                <div class="text-base font-extrabold text-indigo-700 tabular-nums">
                                    {{ formatCurrency(row.gross_salary) }}
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                                <div class="text-[10px] font-bold uppercase text-slate-500">Bln Ini</div>
                                <div class="text-sm font-extrabold text-slate-900 tabular-nums mt-0.5">
                                    {{ formatBox(row.active_box) }}
                                </div>
                                <div class="text-[10px] text-slate-500">
                                    {{ formatBox(row.delivered_box) }}T / {{ formatBox(row.in_process_box) }}P
                                </div>
                            </div>
                            <div class="rounded-xl bg-rose-50/60 border border-rose-200/80 p-2">
                                <div class="text-[10px] font-bold uppercase text-rose-700">Ret. Lalu</div>
                                <div class="text-sm font-extrabold text-rose-700 tabular-nums mt-0.5">
                                    -{{ formatBox(row.deducted_prev_return_box) }}
                                </div>
                                <div class="text-[10px] text-rose-600">
                                    {{ row.prev_return_orders }} order
                                </div>
                            </div>
                            <div class="rounded-xl bg-emerald-50/70 border border-emerald-200 p-2">
                                <div class="text-[10px] font-bold uppercase text-emerald-700">Dihitung</div>
                                <div class="text-sm font-extrabold text-emerald-900 tabular-nums mt-0.5">
                                    {{ formatBox(row.effective_box) }}
                                </div>
                                <div v-if="row.boxes_to_next_bonus !== null" class="text-[10px] text-emerald-700">
                                    -{{ formatBox(row.boxes_to_next_bonus) }} bonus
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-xs bg-slate-50 rounded-xl p-2.5 border border-slate-200/80">
                            <div>
                                <div class="text-[10px] text-slate-500 font-semibold">Gaji Flat</div>
                                <div class="font-bold text-slate-900 tabular-nums">{{ formatCurrency(row.flat_salary) }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] text-slate-500 font-semibold">Komisi ({{ formatCurrency(row.commission_per_box) }})</div>
                                <div class="font-bold text-slate-900 tabular-nums">{{ formatCurrency(row.commission_total) }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] text-slate-500 font-semibold">Bonus ({{ row.bonus_step_count }}x)</div>
                                <div class="font-bold text-emerald-700 tabular-nums">{{ formatCurrency(row.bonus_total) }}</div>
                            </div>
                        </div>

                        <div
                            v-if="row.custom_adjustment !== 0 || row.config.notes"
                            class="text-xs text-slate-600 flex flex-wrap items-center justify-between gap-2"
                        >
                            <span v-if="row.custom_adjustment !== 0" class="font-semibold text-slate-800">
                                Penyesuaian: {{ row.custom_adjustment > 0 ? '+' : '' }}{{ formatCurrency(row.custom_adjustment) }}
                            </span>
                            <span v-if="row.config.notes" class="text-slate-500">{{ row.config.notes }}</span>
                        </div>

                        <button
                            v-if="canManage"
                            type="button"
                            @click="openCsOverrideModal(row)"
                            class="w-full min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-800 transition cursor-pointer"
                        >
                            <SlidersHorizontal class="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Atur Skema {{ row.name }}</span>
                        </button>
                    </div>
                </div>

                <!-- Desktop Data Table -->
                <div v-if="computedRows.length > 0" class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">CS</th>
                                <th class="px-3 py-3 text-right">Box Bulan Ini</th>
                                <th class="px-3 py-3 text-right">Return {{ period.prev_month_label.split(' ')[0] }}</th>
                                <th class="px-3 py-3 text-right">Box Dihitung</th>
                                <th class="px-3 py-3 text-right">Gaji Flat</th>
                                <th class="px-3 py-3 text-right">Komisi Box</th>
                                <th class="px-3 py-3 text-right">Bonus</th>
                                <th class="px-4 py-3 text-right">Gaji Kotor</th>
                                <th v-if="canManage" class="px-3 py-3 text-center">Skema</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in computedRows" :key="row.row_key">
                                <td class="px-4 py-3 align-top">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-slate-900">{{ row.name }}</span>
                                        <span
                                            v-if="row.has_custom_override && !isSimulationOpen"
                                            class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold"
                                        >
                                            Khusus
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        {{ row.cs_code }}
                                        <span v-if="isAllTeamsView"> · {{ row.team_name }}</span>
                                        <span v-if="!isSimulationOpen && row.has_custom_override">
                                            · {{ basisShortLabel(row.config.box_basis) }}
                                        </span>
                                    </div>
                                    <div v-if="row.config.notes" class="text-[11px] text-slate-500 mt-0.5">
                                        Catatan: {{ row.config.notes }}
                                    </div>
                                </td>

                                <td class="px-3 py-3 text-right align-top tabular-nums">
                                    <div class="font-bold text-slate-900">{{ formatBox(row.active_box) }} box</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        Terkirim {{ formatBox(row.delivered_box) }} · Proses {{ formatBox(row.in_process_box) }}
                                    </div>
                                </td>

                                <td class="px-3 py-3 text-right align-top tabular-nums">
                                    <div
                                        class="font-bold"
                                        :class="row.deducted_prev_return_box > 0 ? 'text-rose-700' : 'text-slate-500'"
                                    >
                                        {{ row.deducted_prev_return_box > 0 ? `-${formatBox(row.deducted_prev_return_box)}` : '0' }} box
                                    </div>
                                    <div v-if="row.prev_return_box > 0 && row.deducted_prev_return_box === 0" class="text-[11px] text-slate-500 mt-0.5">
                                        Tidak dipotong ({{ formatBox(row.prev_return_box) }})
                                    </div>
                                    <div v-else-if="row.prev_return_orders > 0" class="text-[11px] text-rose-600 mt-0.5">
                                        {{ row.prev_return_orders }} order return
                                    </div>
                                </td>

                                <td class="px-3 py-3 text-right align-top tabular-nums">
                                    <div class="font-extrabold text-emerald-800">{{ formatBox(row.effective_box) }} box</div>
                                    <div
                                        v-if="row.boxes_to_next_bonus !== null && row.boxes_to_next_bonus > 0"
                                        class="text-[11px] text-slate-500 mt-0.5"
                                    >
                                        Kurang {{ formatBox(row.boxes_to_next_bonus) }} box ke bonus berikutnya
                                    </div>
                                </td>

                                <td class="px-3 py-3 text-right align-top tabular-nums font-semibold text-slate-800">
                                    {{ formatCurrency(row.flat_salary) }}
                                </td>

                                <td class="px-3 py-3 text-right align-top tabular-nums">
                                    <div class="font-bold text-slate-900">{{ formatCurrency(row.commission_total) }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        @ {{ formatCurrency(row.commission_per_box) }}/box
                                    </div>
                                </td>

                                <td class="px-3 py-3 text-right align-top tabular-nums">
                                    <div
                                        class="font-bold"
                                        :class="row.bonus_total > 0 ? 'text-emerald-700' : 'text-slate-500'"
                                    >
                                        {{ formatCurrency(row.bonus_total) }}
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        <span v-if="row.bonus_step_count > 0">
                                            {{ row.bonus_step_count }}x @ {{ formatCurrency(row.bonus_amount) }}
                                        </span>
                                        <span v-else-if="row.bonus_box_step > 0 && row.bonus_amount > 0">
                                            Target {{ formatBox(row.bonus_box_step) }} box
                                        </span>
                                        <span v-else>Nonaktif</span>
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-right align-top tabular-nums">
                                    <div class="text-sm font-extrabold text-indigo-700">
                                        {{ formatCurrency(row.gross_salary) }}
                                    </div>
                                    <div
                                        v-if="row.custom_adjustment !== 0"
                                        class="text-[11px] font-semibold mt-0.5"
                                        :class="row.custom_adjustment > 0 ? 'text-emerald-700' : 'text-rose-700'"
                                    >
                                        {{ row.custom_adjustment > 0 ? '+' : '' }}{{ formatCurrency(row.custom_adjustment) }} penyesuaian
                                    </div>
                                </td>

                                <td v-if="canManage" class="px-3 py-3 text-center align-top">
                                    <button
                                        type="button"
                                        @click="openCsOverrideModal(row)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-bold text-slate-700 transition cursor-pointer"
                                    >
                                        <SlidersHorizontal class="w-3.5 h-3.5" aria-hidden="true" />
                                        <span>Atur</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100 border-t-2 border-slate-300 font-extrabold text-slate-900">
                                <td class="px-4 py-3">Total ({{ liveSummary.cs_count }} CS)</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ formatBox(liveSummary.total_active_box) }} box</td>
                                <td class="px-3 py-3 text-right tabular-nums text-rose-700">-{{ formatBox(liveSummary.total_prev_return_box) }} box</td>
                                <td class="px-3 py-3 text-right tabular-nums text-emerald-800">{{ formatBox(liveSummary.total_effective_box) }} box</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ formatCurrency(liveSummary.total_flat_salary) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ formatCurrency(liveSummary.total_commission) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums text-emerald-700">{{ formatCurrency(liveSummary.total_bonus) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-indigo-800">{{ formatCurrency(liveSummary.total_gross_salary) }}</td>
                                <td v-if="canManage" class="px-3 py-3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- Flexible Salary Scheme Modal (Team Default / Per-CS Override) -->
        <div
            v-if="isModalOpen"
            role="dialog"
            aria-modal="true"
            aria-labelledby="salary-config-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
            @click.self="closeModal"
        >
            <div class="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white border border-slate-200 shadow-2xl">
                <div class="sticky top-0 z-10 bg-white border-b border-slate-200 px-5 py-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 id="salary-config-modal-title" class="text-base font-extrabold text-slate-900">
                            {{ modalMode === 'cs' && modalCsRow ? `Atur Skema Gaji: ${modalCsRow.name}` : 'Atur Skema Default Tim' }}
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            {{
                                modalMode === 'cs'
                                    ? 'Pengaturan ini hanya berlaku untuk CS ini dan mengesampingkan Default Tim.'
                                    : 'Berlaku untuk seluruh CS dalam tim ini yang tidak memiliki skema khusus.'
                            }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        aria-label="Tutup modal"
                        class="min-h-[40px] min-w-[40px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-900 cursor-pointer shrink-0"
                    >
                        <X class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitConfig" class="p-5 space-y-4">
                    <!-- Team Selector when editing Team Default with multiple teams -->
                    <div v-if="modalMode === 'team' && teams.length > 1">
                        <label for="modal-team-id" class="block text-xs font-bold text-slate-700 mb-1">
                            Pilih Tim
                        </label>
                        <select
                            id="modal-team-id"
                            :value="configForm.team_id"
                            @change="loadTeamDefaultIntoForm(Number(($event.target as HTMLSelectElement).value))"
                            class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-800"
                        >
                            <option v-for="team in teams" :key="team.id" :value="team.id">
                                {{ team.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Quick Presets -->
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            Preset Cepat
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                @click="applyPreset('standard')"
                                class="min-h-[36px] px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-50 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-semibold text-slate-700 transition cursor-pointer"
                            >
                                Standar (1,5jt + 15rb + 500rb/50)
                            </button>
                            <button
                                type="button"
                                @click="applyPreset('commission_only')"
                                class="min-h-[36px] px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-50 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-semibold text-slate-700 transition cursor-pointer"
                            >
                                Komisi Murni (Flat 0)
                            </button>
                            <button
                                type="button"
                                @click="applyPreset('flat_only')"
                                class="min-h-[36px] px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-50 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 text-xs font-semibold text-slate-700 transition cursor-pointer"
                            >
                                Gaji Flat Murni
                            </button>
                        </div>
                    </div>

                    <!-- Numeric Fields -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="cfg-flat" class="block text-xs font-bold text-slate-700 mb-1">
                                Gaji Flat / Pokok (Rp)
                            </label>
                            <input
                                id="cfg-flat"
                                v-model.number="configForm.flat_salary"
                                type="number"
                                min="0"
                                step="50000"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            />
                            <p v-if="configForm.errors.flat_salary" class="text-xs text-rose-600 mt-1">
                                {{ configForm.errors.flat_salary }}
                            </p>
                        </div>

                        <div>
                            <label for="cfg-commission" class="block text-xs font-bold text-slate-700 mb-1">
                                Komisi per Box (Rp)
                            </label>
                            <input
                                id="cfg-commission"
                                v-model.number="configForm.commission_per_box"
                                type="number"
                                min="0"
                                step="1000"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            />
                            <p v-if="configForm.errors.commission_per_box" class="text-xs text-rose-600 mt-1">
                                {{ configForm.errors.commission_per_box }}
                            </p>
                        </div>

                        <div>
                            <label for="cfg-bonus-amount" class="block text-xs font-bold text-slate-700 mb-1">
                                Bonus per Kelipatan (Rp)
                            </label>
                            <input
                                id="cfg-bonus-amount"
                                v-model.number="configForm.bonus_amount"
                                type="number"
                                min="0"
                                step="50000"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            />
                            <p v-if="configForm.errors.bonus_amount" class="text-xs text-rose-600 mt-1">
                                {{ configForm.errors.bonus_amount }}
                            </p>
                        </div>

                        <div>
                            <label for="cfg-bonus-step" class="block text-xs font-bold text-slate-700 mb-1">
                                Target Kelipatan Bonus (Box)
                            </label>
                            <input
                                id="cfg-bonus-step"
                                v-model.number="configForm.bonus_box_step"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            />
                            <p class="text-[11px] text-slate-500 mt-1">
                                Isi 0 untuk menonaktifkan bonus kelipatan.
                            </p>
                        </div>
                    </div>

                    <div>
                        <label for="cfg-basis" class="block text-xs font-bold text-slate-700 mb-1">
                            Basis Perhitungan Box
                        </label>
                        <select
                            id="cfg-basis"
                            v-model="configForm.box_basis"
                            class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-semibold text-slate-800"
                        >
                            <option v-for="opt in boxBasisOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="cfg-adjustment" class="block text-xs font-bold text-slate-700 mb-1">
                                Penyesuaian Tambahan / Potongan (Rp)
                            </label>
                            <input
                                id="cfg-adjustment"
                                v-model.number="configForm.custom_adjustment"
                                type="number"
                                step="10000"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm font-bold text-slate-900"
                            />
                            <p class="text-[11px] text-slate-500 mt-1">
                                Positif (+) untuk tunjangan, negatif (-) untuk potongan.
                            </p>
                        </div>

                        <div>
                            <label for="cfg-notes" class="block text-xs font-bold text-slate-700 mb-1">
                                Catatan Skema (Opsional)
                            </label>
                            <input
                                id="cfg-notes"
                                v-model="configForm.notes"
                                type="text"
                                maxlength="255"
                                placeholder="Mis. Masa probation / CS senior"
                                class="w-full min-h-[44px] rounded-xl border-slate-300 text-sm text-slate-800"
                            />
                        </div>
                    </div>

                    <label class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 p-3 cursor-pointer">
                        <input
                            v-model="configForm.allow_negative_box"
                            type="checkbox"
                            class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <span class="text-xs text-slate-700 leading-relaxed">
                            <strong class="text-slate-900">Izinkan box bersih minus</strong> apabila return bulan lalu lebih besar dari box bulan ini (jika tidak dicentang, box minimal berhenti di 0 sehingga gaji flat tidak terpotong).
                        </span>
                    </label>

                    <!-- Live Preview -->
                    <div class="rounded-xl bg-indigo-50/70 border border-indigo-200 p-4 space-y-2 text-xs">
                        <div class="font-bold text-indigo-950">
                            {{
                                modalPreview.isRealCs
                                    ? `Pratinjau ${period.month_label} (${formatBox(modalPreview.sample.active_box)} box bulan ini, ${formatBox(modalPreview.sample.prev_return_box)} return bulan lalu)`
                                    : 'Simulasi Contoh (65 box bulan ini, 10 box return bulan lalu)'
                            }}
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 tabular-nums">
                            <div class="rounded-lg bg-white p-2 border border-indigo-100">
                                <div class="text-[10px] text-slate-500 font-semibold">Box Dihitung</div>
                                <div class="font-extrabold text-slate-900">{{ formatBox(modalPreview.calc.effective_box) }} box</div>
                            </div>
                            <div class="rounded-lg bg-white p-2 border border-indigo-100">
                                <div class="text-[10px] text-slate-500 font-semibold">Gaji Flat</div>
                                <div class="font-bold text-slate-900">{{ formatCurrency(modalPreview.calc.flat_salary) }}</div>
                            </div>
                            <div class="rounded-lg bg-white p-2 border border-indigo-100">
                                <div class="text-[10px] text-slate-500 font-semibold">Komisi + Bonus</div>
                                <div class="font-bold text-emerald-700">
                                    {{ formatCurrency(modalPreview.calc.commission_total + modalPreview.calc.bonus_total) }}
                                </div>
                            </div>
                            <div class="rounded-lg bg-indigo-600 text-white p-2">
                                <div class="text-[10px] text-indigo-100 font-semibold">Gaji Kotor</div>
                                <div class="font-extrabold">{{ formatCurrency(modalPreview.calc.gross_salary) }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Buttons -->
                    <div class="pt-2 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2">
                        <button
                            v-if="modalResetConfigId"
                            type="button"
                            @click="submitResetConfig"
                            :disabled="isResetting || configForm.processing"
                            class="min-h-[44px] sm:min-h-[38px] inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-xs font-bold text-rose-700 transition cursor-pointer disabled:opacity-50"
                        >
                            <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                            <span>{{ modalMode === 'cs' ? 'Kembalikan ke Default Tim' : 'Reset ke Standar Sistem' }}</span>
                        </button>
                        <div v-else class="hidden sm:block"></div>

                        <div class="flex items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="closeModal"
                                class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="configForm.processing || isResetting"
                                class="min-h-[44px] sm:min-h-[38px] px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                            >
                                {{ configForm.processing ? 'Menyimpan...' : 'Simpan Skema' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

