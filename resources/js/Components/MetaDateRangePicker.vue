<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { CalendarDays, ChevronDown, ChevronLeft, ChevronRight, X } from 'lucide-vue-next';

interface PresetOption {
    id: string;
    label: string;
    start: string;
    end: string;
}

interface DateStatsInput {
    date: string;
    chat_count?: number | null;
    chats?: number | null;
    message_count?: number | null;
    messages?: number | null;
}

interface NormalizedDateStat {
    date: string;
    chatCount: number | null;
    messageCount: number;
    displayCount: number;
    unit: 'chat' | 'pesan';
    tooltip: string;
}

const props = withDefaults(defineProps<{
    startDate?: string;
    endDate?: string;
    allowClear?: boolean;
    emptyLabel?: string;
    align?: 'left' | 'right';
    dateStats?: DateStatsInput[];
    showDateStatsBadge?: boolean;
}>(), {
    startDate: '',
    endDate: '',
    allowClear: false,
    emptyLabel: 'Semua Tanggal',
    align: 'right',
    dateStats: undefined,
    showDateStatsBadge: false,
});

const emit = defineEmits<{
    (e: 'update:startDate', value: string): void;
    (e: 'update:endDate', value: string): void;
    (e: 'apply', payload: { startDate: string; endDate: string }): void;
}>();

const containerRef = ref<HTMLElement | null>(null);
const popoverRef = ref<HTMLElement | null>(null);
const popoverPosition = ref<{ top: number; left: number }>({ top: 0, left: 12 });
const isOpen = ref(false);

const draftStart = ref(props.startDate || '');
const draftEnd = ref(props.endDate || '');
const hoverYmd = ref('');
const pickingPhase = ref<'start' | 'end'>('start');

// Left calendar month (Right calendar renders viewMonth + 1)
const todayDate = new Date();
const leftYear = ref(todayDate.getFullYear());
const leftMonth = ref(todayDate.getMonth() === 0 ? 11 : todayDate.getMonth() - 1);

if (todayDate.getMonth() === 0) {
    leftYear.value = todayDate.getFullYear() - 1;
}

function toYmd(d: Date): string {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function parseYmd(val: string): Date | null {
    if (!val) return null;
    const clean = val.split('T')[0];
    const parts = clean.split('-');
    if (parts.length !== 3) return null;
    const y = Number(parts[0]);
    const m = Number(parts[1]) - 1;
    const d = Number(parts[2]);
    if (isNaN(y) || isNaN(m) || isNaN(d)) return null;
    return new Date(y, m, d);
}

function addDays(base: Date, days: number): Date {
    return new Date(base.getFullYear(), base.getMonth(), base.getDate() + days);
}

function startOfMonth(base: Date): Date {
    return new Date(base.getFullYear(), base.getMonth(), 1);
}

function endOfMonth(base: Date): Date {
    return new Date(base.getFullYear(), base.getMonth() + 1, 0);
}

const presets = computed<PresetOption[]>(() => {
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const dayOfWeek = today.getDay();
    const mondayOffset = dayOfWeek === 0 ? -6 : 1 - dayOfWeek;
    const thisWeekStart = addDays(today, mondayOffset);
    const prevMonthAnchor = new Date(today.getFullYear(), today.getMonth() - 1, 1);

    const list: PresetOption[] = [];

    if (props.allowClear) {
        list.push({ id: 'all', label: props.emptyLabel, start: '', end: '' });
    }

    list.push(
        { id: 'today', label: 'Hari ini', start: toYmd(today), end: toYmd(today) },
        { id: 'yesterday', label: 'Kemarin', start: toYmd(addDays(today, -1)), end: toYmd(addDays(today, -1)) },
        { id: 'last_7', label: '7 hari terakhir', start: toYmd(addDays(today, -6)), end: toYmd(today) },
        { id: 'last_14', label: '14 hari terakhir', start: toYmd(addDays(today, -13)), end: toYmd(today) },
        { id: 'last_30', label: '30 hari terakhir', start: toYmd(addDays(today, -29)), end: toYmd(today) },
        { id: 'this_week', label: 'Minggu ini', start: toYmd(thisWeekStart), end: toYmd(today) },
        { id: 'this_month', label: 'Bulan ini', start: toYmd(startOfMonth(today)), end: toYmd(endOfMonth(today)) },
        { id: 'last_month', label: 'Bulan lalu', start: toYmd(startOfMonth(prevMonthAnchor)), end: toYmd(endOfMonth(prevMonthAnchor)) },
    );

    return list;
});

function findPresetId(s: string, e: string): string {
    const found = presets.value.find(p => p.start === (s || '') && p.end === (e || ''));
    return found ? found.id : 'custom';
}

const activeAppliedPresetLabel = computed(() => {
    const id = findPresetId(props.startDate || '', props.endDate || '');
    if (id === 'custom') return 'Kustom';
    return presets.value.find(p => p.id === id)?.label || 'Kustom';
});

const draftPresetId = computed(() => findPresetId(draftStart.value, draftEnd.value));

function formatShortDateId(ymd: string): string {
    const d = parseYmd(ymd);
    if (!d) return ymd;
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(d);
}

function formatRangeHuman(s: string, e: string): string {
    if (!s && !e) return '';
    if (!s) return formatShortDateId(e);
    if (!e || s === e) return formatShortDateId(s);

    const ds = parseYmd(s);
    const de = parseYmd(e);
    if (!ds || !de) return `${s} – ${e}`;

    if (ds.getFullYear() === de.getFullYear()) {
        const startNoYear = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' }).format(ds);
        const endFull = formatShortDateId(e);
        return `${startNoYear} – ${endFull}`;
    }

    return `${formatShortDateId(s)} – ${formatShortDateId(e)}`;
}

const triggerRangeText = computed(() => formatRangeHuman(props.startDate || '', props.endDate || ''));
const draftRangeText = computed(() => formatRangeHuman(draftStart.value, draftEnd.value) || props.emptyLabel);

const normalizedDateStats = computed<NormalizedDateStat[]>(() => {
    const rawList = Array.isArray(props.dateStats) ? props.dateStats : [];
    const byDate = new Map<string, NormalizedDateStat>();

    for (const raw of rawList) {
        if (!raw?.date) continue;
        const rawChat = raw.chat_count ?? raw.chats;
        const chatCount = rawChat !== undefined && rawChat !== null ? Math.max(0, Number(rawChat) || 0) : null;
        const messageCount = Math.max(0, Number(raw.message_count ?? raw.messages ?? 0) || 0);
        const displayCount = chatCount !== null && chatCount > 0 ? chatCount : messageCount;
        const unit: 'chat' | 'pesan' = chatCount !== null && chatCount > 0 ? 'chat' : 'pesan';
        if (displayCount <= 0) continue;

        const tooltipParts: string[] = [formatShortDateId(raw.date)];
        if (chatCount !== null && chatCount > 0) {
            tooltipParts.push(`${chatCount} chat`);
        }
        if (messageCount > 0 && messageCount !== chatCount) {
            tooltipParts.push(`${messageCount} pesan`);
        } else if (chatCount === null) {
            tooltipParts.push(`${messageCount} pesan`);
        }

        byDate.set(raw.date, {
            date: raw.date,
            chatCount,
            messageCount,
            displayCount,
            unit,
            tooltip: tooltipParts.join(' • '),
        });
    }

    return Array.from(byDate.values()).sort((a, b) => b.date.localeCompare(a.date));
});

const dateStatsMap = computed<Record<string, NormalizedDateStat>>(() => {
    const map: Record<string, NormalizedDateStat> = {};
    for (const item of normalizedDateStats.value) {
        map[item.date] = item;
    }
    return map;
});

const hasDateStatsMode = computed(() => props.showDateStatsBadge || normalizedDateStats.value.length > 0);

function summarizeStatsForRange(start: string, end: string) {
    let totalDisplay = 0;
    let totalChats = 0;
    let totalMessages = 0;
    let hasChatBreakdown = false;

    const s = start || end;
    const e = end || start;
    if (!s || !e) {
        return { totalDisplay: 0, totalChats: 0, totalMessages: 0, label: '0 chat' };
    }
    const [boundStart, boundEnd] = s <= e ? [s, e] : [e, s];

    for (const item of normalizedDateStats.value) {
        if (item.date >= boundStart && item.date <= boundEnd) {
            totalDisplay += item.displayCount;
            totalMessages += item.messageCount;
            if (item.chatCount !== null && item.chatCount > 0) {
                totalChats += item.chatCount;
                hasChatBreakdown = true;
            }
        }
    }

    const primaryCount = hasChatBreakdown ? totalChats : totalMessages;
    const primaryUnit = hasChatBreakdown ? 'chat' : 'pesan';
    const label = primaryCount > 0 ? `${primaryCount.toLocaleString('id-ID')} ${primaryUnit}` : '0 chat';

    return {
        totalDisplay,
        totalChats,
        totalMessages,
        label,
    };
}

const appliedRangeStats = computed(() => summarizeStatsForRange(props.startDate || '', props.endDate || ''));
const draftRangeStats = computed(() => summarizeStatsForRange(previewBounds.value.start, previewBounds.value.end));

function selectAvailableDate(ymd: string) {
    draftStart.value = ymd;
    draftEnd.value = ymd;
    pickingPhase.value = 'start';
    hoverYmd.value = '';
    focusMonthsForDate(ymd);
}

const monthFormatter = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' });
const weekdayLabels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

function buildMonthGrid(year: number, monthIndex: number) {
    const first = new Date(year, monthIndex, 1);
    const title = monthFormatter.format(first);
    // Convert Sunday (0) .. Saturday (6) into Monday-first (0..6)
    const startOffset = first.getDay() === 0 ? 6 : first.getDay() - 1;
    const gridStart = addDays(first, -startOffset);
    const todayYmd = toYmd(new Date());

    const cells = [];
    for (let i = 0; i < 42; i++) {
        const cellDate = addDays(gridStart, i);
        const ymd = toYmd(cellDate);
        cells.push({
            ymd,
            day: cellDate.getDate(),
            isCurrentMonth: cellDate.getMonth() === monthIndex,
            isToday: ymd === todayYmd,
        });
    }

    return { year, monthIndex, title, cells };
}

const leftCalendar = computed(() => buildMonthGrid(leftYear.value, leftMonth.value));
const rightCalendar = computed(() => {
    const nextMonth = leftMonth.value === 11 ? 0 : leftMonth.value + 1;
    const nextYear = leftMonth.value === 11 ? leftYear.value + 1 : leftYear.value;
    return buildMonthGrid(nextYear, nextMonth);
});

const calendars = computed(() => [leftCalendar.value, rightCalendar.value]);

const previewBounds = computed(() => {
    if (pickingPhase.value === 'end' && draftStart.value && hoverYmd.value) {
        return draftStart.value <= hoverYmd.value
            ? { start: draftStart.value, end: hoverYmd.value }
            : { start: hoverYmd.value, end: draftStart.value };
    }
    if (!draftStart.value || !draftEnd.value) {
        return { start: draftStart.value || '', end: draftEnd.value || '' };
    }
    return draftStart.value <= draftEnd.value
        ? { start: draftStart.value, end: draftEnd.value }
        : { start: draftEnd.value, end: draftStart.value };
});

function focusMonthsForDate(ymd: string) {
    const d = parseYmd(ymd) || new Date();
    // Place selected end month on the right panel unless right panel would be past today's month
    const m = d.getMonth();
    const y = d.getFullYear();
    if (m === 0) {
        leftMonth.value = 11;
        leftYear.value = y - 1;
    } else {
        leftMonth.value = m - 1;
        leftYear.value = y;
    }
}

function shiftMonths(delta: number) {
    const next = new Date(leftYear.value, leftMonth.value + delta, 1);
    leftYear.value = next.getFullYear();
    leftMonth.value = next.getMonth();
}

function selectPreset(preset: PresetOption) {
    draftStart.value = preset.start;
    draftEnd.value = preset.end;
    pickingPhase.value = 'start';
    hoverYmd.value = '';
    if (preset.end) {
        focusMonthsForDate(preset.end);
    }
}

function onDayClick(ymd: string) {
    if (pickingPhase.value === 'start' || !draftStart.value) {
        draftStart.value = ymd;
        draftEnd.value = ymd;
        pickingPhase.value = 'end';
        hoverYmd.value = ymd;
    } else {
        if (ymd < draftStart.value) {
            draftEnd.value = draftStart.value;
            draftStart.value = ymd;
        } else {
            draftEnd.value = ymd;
        }
        pickingPhase.value = 'start';
        hoverYmd.value = '';
    }
}

function onDayMouseEnter(ymd: string) {
    if (pickingPhase.value === 'end') {
        hoverYmd.value = ymd;
    }
}

function isRangeStart(ymd: string): boolean {
    return !!previewBounds.value.start && ymd === previewBounds.value.start;
}

function isRangeEnd(ymd: string): boolean {
    return !!previewBounds.value.end && ymd === previewBounds.value.end;
}

function isInRange(ymd: string): boolean {
    const { start, end } = previewBounds.value;
    if (!start || !end) return false;
    return ymd > start && ymd < end;
}

async function openPicker() {
    draftStart.value = props.startDate || '';
    draftEnd.value = props.endDate || '';
    pickingPhase.value = 'start';
    hoverYmd.value = '';
    if (draftEnd.value || draftStart.value) {
        focusMonthsForDate(draftEnd.value || draftStart.value);
    } else {
        focusMonthsForDate(toYmd(new Date()));
    }
    updatePopoverPosition();
    isOpen.value = true;
    await nextTick();
    updatePopoverPosition();
}

function updatePopoverPosition() {
    const el = containerRef.value;
    if (!el) return;

    const triggerRect = el.getBoundingClientRect();
    const margin = 12;
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const width = popoverRef.value?.offsetWidth || Math.min(vw - margin * 2, 720);
    const height = popoverRef.value?.offsetHeight || 420;

    let left = props.align === 'right'
        ? triggerRect.right - width
        : triggerRect.left;

    const maxLeft = Math.max(margin, vw - width - margin);
    left = Math.min(Math.max(margin, left), maxLeft);

    const spaceBelow = vh - triggerRect.bottom - margin;
    const spaceAbove = triggerRect.top - margin;
    let top = triggerRect.bottom + 8;

    if (spaceBelow < height && spaceAbove > spaceBelow) {
        top = Math.max(margin, triggerRect.top - height - 8);
    } else if (top + height > vh - margin) {
        top = Math.max(margin, vh - height - margin);
    }

    popoverPosition.value = { top, left };
}

function handleViewportChange() {
    if (isOpen.value) {
        updatePopoverPosition();
    }
}

function toggleOpen() {
    if (isOpen.value) {
        cancelPicker();
    } else {
        openPicker();
    }
}

function cancelPicker() {
    draftStart.value = props.startDate || '';
    draftEnd.value = props.endDate || '';
    pickingPhase.value = 'start';
    hoverYmd.value = '';
    isOpen.value = false;
}

function clearAndApply() {
    draftStart.value = '';
    draftEnd.value = '';
    emit('update:startDate', '');
    emit('update:endDate', '');
    emit('apply', { startDate: '', endDate: '' });
    isOpen.value = false;
}

function applySelection() {
    let finalStart = draftStart.value;
    let finalEnd = draftEnd.value;

    if (finalStart && !finalEnd) {
        finalEnd = finalStart;
    } else if (!finalStart && finalEnd) {
        finalStart = finalEnd;
    } else if (finalStart && finalEnd && finalStart > finalEnd) {
        [finalStart, finalEnd] = [finalEnd, finalStart];
    }

    emit('update:startDate', finalStart);
    emit('update:endDate', finalEnd);
    emit('apply', { startDate: finalStart, endDate: finalEnd });
    isOpen.value = false;
}

watch(
    () => [props.startDate, props.endDate],
    ([newStart, newEnd]) => {
        if (!isOpen.value) {
            draftStart.value = newStart || '';
            draftEnd.value = newEnd || '';
        }
    }
);

watch(
    () => normalizedDateStats.value.length,
    async () => {
        if (isOpen.value) {
            await nextTick();
            updatePopoverPosition();
        }
    }
);

function handleClickOutside(event: MouseEvent) {
    if (!isOpen.value) return;
    const target = event.target as Node;
    const inTrigger = !!containerRef.value?.contains(target);
    const inPopover = !!popoverRef.value?.contains(target);
    if (!inTrigger && !inPopover) {
        cancelPicker();
    }
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && isOpen.value) {
        cancelPicker();
    }
}

onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleKeydown);
    window.addEventListener('resize', handleViewportChange);
    window.addEventListener('scroll', handleViewportChange, true);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    document.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('resize', handleViewportChange);
    window.removeEventListener('scroll', handleViewportChange, true);
});
</script>

<template>
    <div ref="containerRef" class="relative inline-block text-left">
        <!-- Meta Dashboard Style Trigger Pill -->
        <button
            type="button"
            @click="toggleOpen"
            class="min-h-[42px] sm:min-h-0 inline-flex flex-wrap items-center gap-1.5 sm:gap-2 px-3 py-1.5 rounded-xl border bg-white hover:bg-slate-50 text-xs transition shadow-2xs cursor-pointer max-w-full"
            :class="isOpen ? 'border-indigo-500 ring-2 ring-indigo-500/20 text-slate-900' : 'border-slate-300 text-slate-700'"
        >
            <CalendarDays class="w-4 h-4 text-indigo-600 shrink-0" />
            <span class="font-bold text-slate-900 whitespace-nowrap">{{ activeAppliedPresetLabel }}</span>
            <span v-if="triggerRangeText" class="text-slate-500 font-medium whitespace-nowrap">
                : {{ triggerRangeText }}
            </span>
            <span
                v-if="hasDateStatsMode"
                class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold whitespace-nowrap"
                :class="(appliedRangeStats.totalChats > 0 || appliedRangeStats.totalMessages > 0)
                    ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                    : 'bg-slate-100 text-slate-500 border border-slate-200'"
                :title="appliedRangeStats.totalMessages > 0 && appliedRangeStats.totalMessages !== appliedRangeStats.totalChats ? `${appliedRangeStats.totalChats} chat (${appliedRangeStats.totalMessages} pesan)` : appliedRangeStats.label"
            >
                {{ appliedRangeStats.label }}
            </span>
            <ChevronDown
                class="w-3.5 h-3.5 text-slate-400 shrink-0 transition-transform duration-150"
                :class="{ 'rotate-180 text-indigo-600': isOpen }"
            />
        </button>

        <!-- Meta Ads Manager Popover Panel (teleported to body so overflow-hidden cards never clip it) -->
        <Teleport to="body">
            <div
                v-if="isOpen"
                ref="popoverRef"
                :style="{ top: `${popoverPosition.top}px`, left: `${popoverPosition.left}px`, zIndex: 9999 }"
                class="fixed w-[min(calc(100vw-1.5rem),720px)] max-h-[calc(100vh-24px)] overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl"
            >
            <div class="flex flex-col md:flex-row">
                <!-- Left Presets Sidebar (Horizontal chips on mobile, Radio Sidebar on desktop) -->
                <div class="w-full md:w-48 border-b md:border-b-0 md:border-r border-slate-100 bg-slate-50/60 p-2.5 flex flex-col justify-between">
                    <div>
                        <div class="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400 hidden md:block">
                            Rentang Cepat
                        </div>
                        <div class="flex md:flex-col gap-1 md:gap-0.5 overflow-x-auto pb-1 md:pb-0">
                            <button
                                v-for="preset in presets"
                                :key="preset.id"
                                type="button"
                                @click="selectPreset(preset)"
                                class="shrink-0 md:w-full min-h-[38px] md:min-h-0 flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-medium text-left transition cursor-pointer whitespace-nowrap"
                                :class="draftPresetId === preset.id
                                    ? 'bg-indigo-600 text-white md:bg-indigo-50 md:text-indigo-700 font-bold'
                                    : 'bg-white md:bg-transparent border md:border-0 border-slate-200 text-slate-700 hover:bg-slate-100'"
                            >
                                <span
                                    class="hidden md:flex w-3.5 h-3.5 rounded-full border items-center justify-center shrink-0 transition"
                                    :class="draftPresetId === preset.id ? 'border-indigo-600' : 'border-slate-300 bg-white'"
                                >
                                    <span
                                        v-if="draftPresetId === preset.id"
                                        class="w-2 h-2 rounded-full bg-indigo-600"
                                    ></span>
                                </span>
                                <span class="truncate">{{ preset.label }}</span>
                            </button>

                            <div
                                class="hidden md:flex w-full items-center gap-2.5 px-2.5 py-1.5 rounded-lg text-xs font-medium text-left"
                                :class="draftPresetId === 'custom' ? 'bg-indigo-50 text-indigo-700 font-bold' : 'text-slate-500'"
                            >
                                <span
                                    class="w-3.5 h-3.5 rounded-full border flex items-center justify-center shrink-0"
                                    :class="draftPresetId === 'custom' ? 'border-indigo-600' : 'border-slate-300 bg-white'"
                                >
                                    <span
                                        v-if="draftPresetId === 'custom'"
                                        class="w-2 h-2 rounded-full bg-indigo-600"
                                    ></span>
                                </span>
                                <span>Kustom</span>
                            </div>
                        </div>
                    </div>

                    <!-- Available Chat Dates Inside Dropdown -->
                    <div v-if="normalizedDateStats.length > 0" class="pt-2 mt-2 border-t border-slate-200/80">
                        <div class="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                            Tanggal Ada Chat ({{ normalizedDateStats.length }})
                        </div>
                        <div class="max-h-28 md:max-h-40 overflow-y-auto space-y-0.5 pr-0.5">
                            <button
                                v-for="item in normalizedDateStats"
                                :key="item.date"
                                type="button"
                                @click="selectAvailableDate(item.date)"
                                :title="item.tooltip"
                                class="w-full flex items-center justify-between gap-2 px-2 py-1 rounded-lg text-[11px] font-medium transition cursor-pointer"
                                :class="draftStart === item.date && draftEnd === item.date
                                    ? 'bg-indigo-600 text-white font-bold shadow-2xs'
                                    : 'text-slate-700 hover:bg-indigo-50'"
                            >
                                <span class="truncate">{{ formatShortDateId(item.date) }}</span>
                                <span
                                    class="px-1.5 py-0.5 rounded text-[10px] font-bold shrink-0"
                                    :class="draftStart === item.date && draftEnd === item.date
                                        ? 'bg-white/20 text-white'
                                        : 'bg-emerald-100 text-emerald-800'"
                                >
                                    {{ item.displayCount }} {{ item.unit }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Dual Calendar Months -->
                <div class="flex-1 p-4 flex flex-col justify-between">
                    <!-- Top Month Navigation Header -->
                    <div class="flex items-center justify-between mb-3">
                        <button
                            type="button"
                            @click="shiftMonths(-1)"
                            class="min-h-[40px] min-w-[40px] sm:min-h-0 sm:min-w-0 inline-flex items-center justify-center p-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 transition cursor-pointer"
                            title="Bulan sebelumnya"
                        >
                            <ChevronLeft class="w-4 h-4" />
                        </button>

                        <div class="text-xs font-semibold text-slate-500 text-center px-2">
                            {{ pickingPhase === 'end' ? 'Pilih tanggal akhir rentang' : 'Klik tanggal awal & akhir atau preset' }}
                        </div>

                        <button
                            type="button"
                            @click="shiftMonths(1)"
                            class="min-h-[40px] min-w-[40px] sm:min-h-0 sm:min-w-0 inline-flex items-center justify-center p-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 transition cursor-pointer"
                            title="Bulan berikutnya"
                        >
                            <ChevronRight class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Two Months Side-by-Side (1 active month on <640px mobile, 2 on sm+) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div
                            v-for="(cal, calIdx) in calendars"
                            :key="calIdx"
                            class="select-none"
                            :class="calIdx === 0 ? 'hidden sm:block' : ''"
                        >
                            <div class="text-center text-xs font-bold text-slate-800 capitalize mb-2">
                                {{ cal.title }}
                            </div>

                            <div class="grid grid-cols-7 text-center text-[10px] font-bold text-slate-400 mb-1">
                                <div v-for="wd in weekdayLabels" :key="wd" class="py-1">{{ wd }}</div>
                            </div>

                            <div class="grid grid-cols-7 gap-y-0.5 text-xs">
                                <button
                                    v-for="cell in cal.cells"
                                    :key="cell.ymd"
                                    type="button"
                                    @click="onDayClick(cell.ymd)"
                                    @mouseenter="onDayMouseEnter(cell.ymd)"
                                    :title="dateStatsMap[cell.ymd]?.tooltip"
                                    class="relative w-full flex flex-col items-center justify-center text-[11px] transition cursor-pointer"
                                    :class="[
                                        hasDateStatsMode ? 'h-11 sm:h-10 leading-tight' : 'h-10 sm:h-8',
                                        !cell.isCurrentMonth ? 'text-slate-300' : 'text-slate-700',
                                        isInRange(cell.ymd) ? 'bg-indigo-50 text-indigo-900 font-semibold rounded-none' : '',
                                        isRangeStart(cell.ymd) && isRangeEnd(cell.ymd)
                                            ? 'bg-indigo-600 text-white font-bold rounded-lg shadow-xs'
                                            : isRangeStart(cell.ymd)
                                                ? 'bg-indigo-600 text-white font-bold rounded-l-lg shadow-xs'
                                                : isRangeEnd(cell.ymd)
                                                    ? 'bg-indigo-600 text-white font-bold rounded-r-lg shadow-xs'
                                                    : (!isInRange(cell.ymd) ? 'hover:bg-slate-100 rounded-lg' : 'hover:bg-indigo-100'),
                                        cell.isToday && !isRangeStart(cell.ymd) && !isRangeEnd(cell.ymd)
                                            ? 'ring-1 ring-inset ring-indigo-400 font-bold text-indigo-700'
                                            : '',
                                    ]"
                                >
                                    <span>{{ cell.day }}</span>
                                    <span
                                        v-if="hasDateStatsMode && dateStatsMap[cell.ymd]"
                                        class="text-[9px] font-bold px-1 rounded-full leading-tight"
                                        :class="(isRangeStart(cell.ymd) || isRangeEnd(cell.ymd))
                                            ? 'bg-white/25 text-white'
                                            : (cell.isCurrentMonth ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-400')"
                                    >
                                        {{ dateStatsMap[cell.ymd].displayCount }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Bottom Direct Inputs & Update Bar -->
                    <div class="mt-4 pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <input
                                type="date"
                                v-model="draftStart"
                                @change="pickingPhase = 'start'"
                                class="text-[11px] rounded-lg border-slate-300 py-1 px-2 font-medium text-slate-700"
                            />
                            <span class="text-slate-400 text-[11px]">s/d</span>
                            <input
                                type="date"
                                v-model="draftEnd"
                                @change="pickingPhase = 'start'"
                                class="text-[11px] rounded-lg border-slate-300 py-1 px-2 font-medium text-slate-700"
                            />
                        </div>

                        <div class="flex items-center justify-between sm:justify-end gap-2">
                            <span class="text-[10px] text-slate-500 font-medium hidden lg:inline">
                                {{ draftRangeText }}<template v-if="hasDateStatsMode"> &bull; <strong class="text-emerald-700">{{ draftRangeStats.label }}</strong></template>
                            </span>
                            <button
                                v-if="allowClear && (draftStart || draftEnd)"
                                type="button"
                                @click="clearAndApply"
                                class="min-h-[40px] sm:min-h-0 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-500 hover:bg-slate-100 transition inline-flex items-center gap-1 cursor-pointer"
                            >
                                <X class="w-3.5 h-3.5" />
                                <span>Reset</span>
                            </button>
                            <button
                                type="button"
                                @click="cancelPicker"
                                class="min-h-[40px] sm:min-h-0 px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-600 bg-white border border-slate-200 hover:bg-slate-50 transition cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="applySelection"
                                class="min-h-[40px] sm:min-h-0 px-4 py-1.5 rounded-lg text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs transition cursor-pointer"
                            >
                                Terapkan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </Teleport>
    </div>
</template>

