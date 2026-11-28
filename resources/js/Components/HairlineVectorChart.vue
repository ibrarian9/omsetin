<script setup lang="ts">
import { ChevronLeft, ChevronRight, Maximize2, RotateCcw, ZoomIn, ZoomOut } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { formatCompactCurrency, formatFullCurrency } from '@/utils/chart';
import {
    buildSectorGeometry,
    clamp,
    createCamera,
    depthKey,
    facingCamera,
    fitCamera,
    open,
    poly,
    prism,
    project,
    rad,
    rings,
    seg,
    spring,
    stepSpring,
    unproject,
    type Camera,
    type Spring,
    type Vec2,
    type Vec3,
} from '@/utils/hairlineIso';

export interface VectorChartDataset {
    label?: string;
    data: number[];
    type?: 'bar' | 'line' | 'doughnut';
    backgroundColor?: string | string[];
    borderColor?: string | string[];
    borderDash?: number[];
    yAxisID?: string;
    fill?: boolean;
}

const props = withDefaults(
    defineProps<{
        type: 'bar' | 'line' | 'doughnut';
        data: {
            labels: string[];
            datasets: VectorChartDataset[];
        };
        options?: Record<string, any>;
        expanded?: boolean;
    }>(),
    {
        options: () => ({}),
        expanded: false,
    }
);

const emit = defineEmits<{
    (e: 'toggle-expand'): void;
}>();

const DEFAULT_AZ = 20;
const DEFAULT_K = 0.50;
const DEFAULT_ZOOM = 1;
const H_MAX = 72;

const rootRef = ref<HTMLElement | null>(null);
const stageBoxRef = ref<HTMLElement | null>(null);
const svgRef = ref<SVGSVGElement | null>(null);
const stageW = ref(720);
const stageH = ref(260);

// Interactive state
const hiddenDatasets = ref<Record<number, boolean>>({});
const activeIndex = ref<number | null>(null);
const readoutText = ref('rest');
const pointerSvgPos = ref<Vec2 | null>(null);
const isDragging = ref(false);
const camAzDeg = ref(DEFAULT_AZ);
const camK = ref(DEFAULT_K);
const zoomPercent = ref(100);

// Spring states (smooth entrance + hover wave + interactive orbit/zoom)
const azSpring: Spring = spring(DEFAULT_AZ - 6, { k: 112, c: 17, eps: 0.05 });
azSpring.t = DEFAULT_AZ;
const kSpring: Spring = spring(0.72, { k: 112, c: 17, eps: 0.002 });
kSpring.t = DEFAULT_K;
const zoomSpring: Spring = spring(DEFAULT_ZOOM, { k: 120, c: 18, eps: 0.005 });

let colSprings: Spring[][] = []; // [datasetIdx][catIdx] -> animated height z
let sliceSprings: Spring[] = []; // [sliceIdx] -> vertical lift z
let sliceRevealSprings: Spring[] = []; // [sliceIdx] -> height unfold z

// Drag state
let dragStartX = 0;
let dragStartY = 0;
let dragBaseAz = DEFAULT_AZ;
let dragBaseK = DEFAULT_K;

// Scene render snapshot (reactive shallow refs updated cleanly by rAF engine)
interface DrawCommand {
    depth: number;
    kind: 'prism' | 'lineSeg' | 'lineNode' | 'sector' | 'guide';
    key: string;
    sil?: string;
    crease?: string;
    topLid?: string;
    wallFills?: string[];
    wallStrokes?: string[];
    rimStrokes?: string[];
    innerCrease?: string;
    outerCrease?: string;
    linePath?: string;
    curtainPath?: string;
    dropLine?: string;
    dashArray?: string;
    cx?: number;
    cy?: number;
    color: string;
    isActive: boolean;
    hasFocusTarget: boolean;
    strokeWidth: number;
    dataIndex: number;
    datasetIndex: number;
}

interface AxisTickMark {
    key: string;
    p1: Vec2;
    p2: Vec2;
    label: string;
    lx: number;
    ly: number;
    anchor: 'start' | 'end' | 'middle';
    isZero?: boolean;
}

interface FloorLabel {
    key: string;
    x: number;
    y: number;
    text: string;
    active: boolean;
}

interface RenderFrame {
    plinthSil: string;
    plinthCrease: string;
    plinthTop: string;
    floorLines: string[];
    wallLines: string[];
    zeroPlane: string;
    leftTicks: AxisTickMark[];
    rightTicks: AxisTickMark[];
    xLabels: FloorLabel[];
    commands: DrawCommand[];
    hoverGuides: string[];
    activeDot?: { cx: number; cy: number; color: string };
}

const frame = ref<RenderFrame>({
    plinthSil: '',
    plinthCrease: '',
    plinthTop: '',
    floorLines: [],
    wallLines: [],
    zeroPlane: '',
    leftTicks: [],
    rightTicks: [],
    xLabels: [],
    commands: [],
    hoverGuides: [],
});

const FALLBACK_PALETTE = ['#4f46e5', '#10b981', '#0ea5e9', '#f59e0b', '#f43f5e', '#8b5cf6'];

function parseHexOrRgb(raw: unknown, fallbackIdx = 0): string {
    const fallback = FALLBACK_PALETTE[fallbackIdx % FALLBACK_PALETTE.length];
    if (typeof raw !== 'string' || !raw.trim()) return fallback;
    const s = raw.trim();
    if (s.startsWith('#')) return s;
    const m = s.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i);
    if (m) {
        const toHex = (n: number) => Math.max(0, Math.min(255, n)).toString(16).padStart(2, '0');
        return `#${toHex(Number(m[1]))}${toHex(Number(m[2]))}${toHex(Number(m[3]))}`;
    }
    return fallback;
}

function datasetColor(ds: VectorChartDataset, dsIdx: number, pointIdx = 0): string {
    if (Array.isArray(ds.backgroundColor)) {
        return parseHexOrRgb(ds.backgroundColor[pointIdx], pointIdx);
    }
    if (ds.borderColor && !Array.isArray(ds.borderColor)) {
        return parseHexOrRgb(ds.borderColor, dsIdx);
    }
    return parseHexOrRgb(ds.backgroundColor, dsIdx);
}

const isStacked = computed(() => {
    const sx = props.options?.scales?.x?.stacked;
    const sy = props.options?.scales?.y?.stacked;
    return Boolean(sx || sy);
});

const visibleDatasets = computed(() =>
    (props.data?.datasets || [])
        .map((ds, idx) => ({ ds, idx }))
        .filter((item) => !hiddenDatasets.value[item.idx])
);

const isOrbited = computed(
    () => Math.abs(camAzDeg.value - DEFAULT_AZ) > 1.5 || Math.abs(camK.value - DEFAULT_K) > 0.02
);

const isModified = computed(
    () => isOrbited.value || Math.abs(zoomPercent.value - 100) > 2
);

function applyCameraZoom(C: Camera, zoom: number) {
    if (Math.abs(zoom - 1) < 0.001) return;
    const cx = stageW.value / 2;
    const cy = stageH.value / 2;
    C.S *= zoom;
    C.ox = cx - (cx - C.ox) * zoom;
    C.oy = cy - (cy - C.oy) * zoom;
}

interface AxisDomain {
    id: string;
    min: number;
    max: number;
    step: number;
    ticks: number[];
    hasNegative: boolean;
}

function isCountAxis(axisId: string): boolean {
    const scaleCfg = props.options?.scales?.[axisId];
    if (scaleCfg?.ticks?.precision === 0) return true;
    const low = axisId.toLowerCase();
    return low.includes('order') || low.includes('chat') || low.includes('vol');
}

function buildNiceAxis(rawMin: number, rawMax: number, countAxis: boolean): { min: number; max: number; step: number; ticks: number[] } {
    if (Math.abs(rawMax - rawMin) < 1e-6) {
        const baseMax = rawMax === 0 ? 4 : Math.abs(rawMax) * 1.2;
        const step = countAxis ? Math.max(1, Math.ceil(baseMax / 4)) : baseMax / 4;
        const max = step * 4;
        return {
            min: 0,
            max,
            step,
            ticks: [0, step, step * 2, step * 3, max].map((v) => Number(v.toFixed(6))),
        };
    }

    const span = Math.max(1e-6, rawMax - rawMin);
    const approxStep = span / 4;
    const mag = Math.pow(10, Math.floor(Math.log10(approxStep)));
    const norm = approxStep / mag;
    let niceNorm = 10;
    if (norm <= 1) niceNorm = 1;
    else if (norm <= 2) niceNorm = 2;
    else if (norm <= 2.5) niceNorm = 2.5;
    else if (norm <= 5) niceNorm = 5;

    let step = niceNorm * mag;
    if (countAxis && step < 1) step = 1;
    if (countAxis) step = Math.ceil(step);

    const niceMin = rawMin < 0 ? Math.floor(rawMin / step) * step : 0;
    const niceMax = rawMax > 0 ? Math.ceil(rawMax / step) * step : 0;

    const ticks: number[] = [];
    for (let v = niceMin; v <= niceMax + step * 0.001; v += step) {
        ticks.push(Number(v.toFixed(6)));
    }
    if (ticks.length < 2) {
        ticks.push(Number((niceMin + step).toFixed(6)));
    }

    return {
        min: niceMin,
        max: ticks[ticks.length - 1],
        step,
        ticks,
    };
}

const axisDomains = computed<Record<string, AxisDomain>>(() => {
    const out: Record<string, AxisDomain> = {};
    if (props.type === 'doughnut') return out;

    const vis = visibleDatasets.value;
    const labelsLen = props.data?.labels?.length || 0;

    if (isStacked.value && vis.length > 0) {
        const axisId = vis[0].ds.yAxisID || 'y';
        let maxPos = 0;
        let minNeg = 0;
        for (let i = 0; i < labelsLen; i++) {
            let posSum = 0;
            let negSum = 0;
            for (const { ds } of vis) {
                const v = Number(ds.data?.[i] ?? 0);
                if (v >= 0) posSum += v;
                else negSum += v;
            }
            if (posSum > maxPos) maxPos = posSum;
            if (negSum < minNeg) minNeg = negSum;
        }
        const nice = buildNiceAxis(minNeg, maxPos, isCountAxis(axisId));
        out[axisId] = {
            id: axisId,
            min: nice.min,
            max: nice.max,
            step: nice.step,
            ticks: nice.ticks,
            hasNegative: minNeg < 0,
        };
        return out;
    }

    const rawBounds: Record<string, { min: number; max: number; hasNegative: boolean }> = {};
    for (const { ds } of vis) {
        const axisId = ds.yAxisID || 'y';
        if (!rawBounds[axisId]) {
            rawBounds[axisId] = { min: 0, max: 0, hasNegative: false };
        }
        for (const raw of ds.data || []) {
            const v = Number(raw ?? 0);
            if (v < rawBounds[axisId].min) rawBounds[axisId].min = v;
            if (v > rawBounds[axisId].max) rawBounds[axisId].max = v;
            if (v < 0) rawBounds[axisId].hasNegative = true;
        }
    }

    for (const key of Object.keys(rawBounds)) {
        const rb = rawBounds[key];
        const nice = buildNiceAxis(rb.min, rb.max, isCountAxis(key));
        out[key] = {
            id: key,
            min: nice.min,
            max: nice.max,
            step: nice.step,
            ticks: nice.ticks,
            hasNegative: rb.hasNegative,
        };
    }

    return out;
});

const primaryAxisKey = computed(() => Object.keys(axisDomains.value)[0] || 'y');
const secondaryAxisKey = computed(() => {
    const keys = Object.keys(axisDomains.value);
    return keys.length > 1 ? keys[1] : null;
});

function valueToZ(val: number, axisId: string): number {
    const dom = axisDomains.value[axisId] || { min: 0, max: 10 };
    const span = Math.max(1e-6, dom.max - dom.min);
    const hasNegGlobal = Object.values(axisDomains.value).some((d) => d.hasNegative);
    if (hasNegGlobal) {
        // Normalize [-maxAbs .. +maxAbs] relative to zero datum height H_ZERO
        const zeroFrac = clamp((0 - dom.min) / span, 0.15, 0.5);
        const hZero = H_MAX * zeroFrac;
        if (val >= 0) {
            return dom.max > 0 ? hZero + (val / dom.max) * (H_MAX - hZero) : hZero;
        }
        return dom.min < 0 ? hZero - (Math.abs(val) / Math.abs(dom.min)) * (hZero - 6) : hZero;
    }
    return clamp(((val - dom.min) / span) * H_MAX, 0, H_MAX);
}

function zeroPlaneZ(): number {
    const dom = axisDomains.value[primaryAxisKey.value];
    if (!dom) return 0;
    const hasNegGlobal = Object.values(axisDomains.value).some((d) => d.hasNegative);
    if (!hasNegGlobal) return 0;
    const span = Math.max(1e-6, dom.max - dom.min);
    return H_MAX * clamp((0 - dom.min) / span, 0.15, 0.5);
}

function formatAxisTick(axisId: string, val: number): string {
    const cleanVal = isCountAxis(axisId) ? Math.round(val) : Number(val.toFixed(2));
    const custom = props.options?.scales?.[axisId]?.ticks?.callback;
    if (typeof custom === 'function') {
        try {
            return String(custom(cleanVal));
        } catch {
            // Fallback below
        }
    }
    if (Math.abs(cleanVal) >= 1000 || axisId.toLowerCase().includes('rev') || axisId.toLowerCase().includes('curr') || axisId.toLowerCase().includes('prof') || axisId === 'y') {
        const maxVal = axisDomains.value[axisId]?.max ?? 0;
        if (maxVal < 5000 && axisId !== 'yRevenue' && axisId !== 'yCurrency' && axisId !== 'yProfit') {
            return `${cleanVal}`;
        }
        return formatCompactCurrency(cleanVal);
    }
    return `${cleanVal}`;
}

// Compute active rest coordinates for static pointer hit-testing (Rule 01: never hit-test moving spring positions!)
interface HitZone {
    idx: number;
    cx: number;
    cy: number;
}
let cachedHitZones: HitZone[] = [];
let cachedCam: Camera = createCamera(DEFAULT_AZ, DEFAULT_K, 1);

function computeCartesianDimensions() {
    const N = Math.max(1, props.data?.labels?.length || 1);
    const barDatasets = visibleDatasets.value.filter(
        ({ ds }) => (ds.type || props.type) === 'bar'
    );
    const lineDatasets = visibleDatasets.value.filter(
        ({ ds }) => (ds.type || props.type) === 'line'
    );

    const seriesLanes =
        props.type === 'line'
            ? Math.max(1, lineDatasets.length)
            : isStacked.value
              ? Math.max(1, (barDatasets.length > 0 ? 1 : 0) + (lineDatasets.length > 0 ? 1 : 0))
              : Math.max(1, barDatasets.length + (lineDatasets.length > 0 ? 1 : 0));

    // Scale X width proportionally to stage aspect ratio so columns & labels have clean horizontal room
    const aspect = clamp(stageW.value / Math.max(180, stageH.value), 1.3, 4.0);
    const desiredW = Math.round(aspect * 94);
    const catStep = clamp((desiredW - 14) / N, 8, 42);
    const laneStep = N > 20 ? 13 : 17;
    const W = Math.max(110, N * catStep + 14);
    const D = Math.max(46, seriesLanes * laneStep + 16);

    return { N, barDatasets, lineDatasets, catStep, laneStep, W, D };
}

function rebuildSprings(withEntryBounce = false) {
    if (props.type === 'doughnut') {
        const sliceCount = props.data?.labels?.length || 0;
        const vals = (props.data?.datasets?.[0]?.data || []).map((v) => Math.max(0, Number(v) || 0));
        const maxSlice = Math.max(1, ...vals);
        sliceSprings = Array.from({ length: sliceCount }, () => spring(0, { k: 115, c: 15, eps: 0.03 }));
        sliceRevealSprings = Array.from({ length: sliceCount }, (_, i) => {
            const targetH = 10 + (vals[i] / maxSlice) * 14;
            const sp = spring(withEntryBounce ? 1.5 : targetH, { k: 90, c: 14, eps: 0.04 });
            sp.t = targetH;
            return sp;
        });
        return;
    }

    const datasets = props.data?.datasets || [];
    const N = props.data?.labels?.length || 0;
    const zBase = zeroPlaneZ();

    colSprings = datasets.map((ds, dsIdx) => {
        const axisId = ds.yAxisID || 'y';
        const isHidden = !!hiddenDatasets.value[dsIdx];
        return Array.from({ length: N }, (_, i) => {
            const val = Number(ds.data?.[i] ?? 0);
            const targetZ = isHidden ? zBase : valueToZ(val, axisId);
            const sp = spring(withEntryBounce ? zBase : targetZ, {
                k: 95,
                c: 15,
                eps: 0.04,
            });
            sp.t = targetZ;
            return sp;
        });
    });
}

function retargetHoverSprings() {
    const idx = activeIndex.value;

    if (props.type === 'doughnut') {
        sliceSprings.forEach((sp, i) => {
            sp.t = idx === i ? 12 : 0;
        });
        readoutText.value =
            idx !== null && props.data?.labels?.[idx]
                ? `${props.data.labels[idx]}`
                : 'rest';
        wake();
        return;
    }

    const datasets = props.data?.datasets || [];
    const N = props.data?.labels?.length || 0;
    const zBase = zeroPlaneZ();

    for (let s = 0; s < datasets.length; s++) {
        const axisId = datasets[s].yAxisID || 'y';
        const isHidden = !!hiddenDatasets.value[s];
        for (let i = 0; i < N; i++) {
            const sp = colSprings[s]?.[i];
            if (!sp) continue;
            const raw = Number(datasets[s].data?.[i] ?? 0);
            const baseZ = isHidden ? zBase : valueToZ(raw, axisId);
            let boost = 0;
            if (!isHidden && idx !== null) {
                const dist = Math.abs(i - idx);
                // Hairline Gaussian/inverse wave lift on pointer hover
                boost = raw >= 0 ? 5.5 / (1 + 0.65 * dist * dist) : 0;
            }
            sp.t = clamp(baseZ + boost, 0, H_MAX + 7);
        }
    }

    readoutText.value =
        idx !== null && props.data?.labels?.[idx]
            ? `#${idx + 1} · ${props.data.labels[idx]}`
            : 'rest';
    wake();
}

function drawScene() {
    const az = azSpring.x;
    const k = clamp(kSpring.x, 0.24, 0.92);
    const zoom = clamp(zoomSpring.x, 0.7, 1.9);
    camAzDeg.value = Math.round(az * 10) / 10;
    camK.value = Math.round(k * 100) / 100;
    zoomPercent.value = Math.round(zoom * 100);

    const C = createCamera(az, k, 1);

    if (props.type === 'doughnut') {
        drawDoughnutScene(C, zoom);
        return;
    }

    drawCartesianScene(C, zoom);
}

function drawDoughnutScene(C: Camera, zoom = 1) {
    const labels = props.data?.labels || [];
    const ds = props.data?.datasets?.[0] || { data: [] };
    const values = (ds.data || []).map((v) => Math.max(0, Number(v) || 0));
    const total = values.reduce((acc, n) => acc + n, 0);

    const R_OUT = 74;
    const R_IN = 42;
    const BASE_Z = 5;

    const bounds: Vec3[] = [
        [-R_OUT - 10, -R_OUT - 10, -BASE_Z],
        [R_OUT + 10, -R_OUT - 10, -BASE_Z],
        [-R_OUT - 10, R_OUT + 10, -BASE_Z],
        [R_OUT + 10, R_OUT + 10, -BASE_Z],
        [-R_OUT, -R_OUT, 36],
        [R_OUT, R_OUT, 36],
    ];
    const isCompact = stageW.value < 450;
    fitCamera(C, bounds, stageW.value, stageH.value, isCompact ? 18 : 28, isCompact ? 10 : 14);
    applyCameraZoom(C, zoom);
    cachedCam = { ...C };
    const P = project(C);
    const front = facingCamera(C);

    // Circular plinth tray
    const trayPtsOuter: Vec2[] = [];
    const trayPtsInner: Vec2[] = [];
    for (let i = 0; i < 64; i++) {
        const a = (i / 64) * Math.PI * 2;
        trayPtsOuter.push(P((R_OUT + 9) * Math.cos(a), (R_OUT + 9) * Math.sin(a), -0.5));
        trayPtsInner.push(P((R_OUT + 6.5) * Math.cos(a), (R_OUT + 6.5) * Math.sin(a), -0.5));
    }

    const commands: DrawCommand[] = [];
    const floorLines: string[] = [poly(trayPtsInner)];
    const hoverGuides: string[] = [];

    if (total <= 0 || labels.length === 0) {
        frame.value = {
            plinthSil: poly(trayPtsOuter),
            plinthCrease: '',
            plinthTop: poly(trayPtsOuter),
            floorLines,
            wallLines: [],
            zeroPlane: '',
            leftTicks: [],
            rightTicks: [],
            xLabels: [],
            commands: [],
            hoverGuides: [],
        };
        return;
    }

    const nonZeroSlices = values.filter((v) => v > 0).length;
    const hasMultiple = nonZeroSlices > 1;
    let curA = -Math.PI / 2;
    const subChunkMax = rad(36);
    const gap = hasMultiple ? 0.035 : 0;

    values.forEach((val, i) => {
        const frac = val / total;
        const sweep = Math.max(0, frac * Math.PI * 2 - gap);
        const startA = curA + gap / 2;
        const endA = startA + sweep;
        curA += frac * Math.PI * 2;

        if (sweep <= 0.004) return;

        const baseH = sliceRevealSprings[i]?.x ?? 15;
        const lift = sliceSprings[i]?.x ?? 0;
        const z0 = lift * 0.35;
        const z1 = baseH + lift;
        const color = datasetColor(ds, 0, i);
        const isActive = activeIndex.value === i;
        const hasFocus = activeIndex.value !== null;

        if (isActive) {
            const midA = (startA + endA) / 2;
            const gx0 = P((R_OUT + 1) * Math.cos(midA), (R_OUT + 1) * Math.sin(midA), z1);
            const gx1 = P((R_OUT + 14) * Math.cos(midA), (R_OUT + 14) * Math.sin(midA), z1 + 3);
            hoverGuides.push(seg(gx0, gx1));
        }

        const nChunks = Math.max(1, Math.ceil(sweep / subChunkMax));
        for (let cIdx = 0; cIdx < nChunks; cIdx++) {
            const a0 = startA + (sweep * cIdx) / nChunks;
            const a1 = startA + (sweep * (cIdx + 1)) / nChunks;
            const midA = (a0 + a1) / 2;
            const rMid = (R_IN + R_OUT) / 2;
            const cx = rMid * Math.cos(midA);
            const cy = rMid * Math.sin(midA);
            const geom = buildSectorGeometry(
                P,
                C,
                R_IN,
                R_OUT,
                a0,
                a1,
                z0,
                z1,
                hasMultiple && cIdx === 0,
                hasMultiple && cIdx === nChunks - 1
            );

            commands.push({
                depth: depthKey(C, cx, cy) + z0 * 0.01,
                kind: 'sector',
                key: `sec-${i}-${cIdx}`,
                wallFills: geom.wallFills,
                wallStrokes: geom.wallStrokes,
                topLid: geom.topLidFill,
                rimStrokes: geom.rimStrokes,
                innerCrease: geom.innerCrease,
                outerCrease: geom.outerCrease,
                color,
                isActive,
                hasFocusTarget: hasFocus,
                strokeWidth: isActive ? 1.85 : 1.15,
                dataIndex: i,
                datasetIndex: 0,
            });
        }
    });

    commands.sort((a, b) => a.depth - b.depth);

    const activeDot =
        activeIndex.value !== null
            ? (() => {
                  let aAcc = -Math.PI / 2;
                  for (let idx = 0; idx < values.length; idx++) {
                      const frac = values[idx] / total;
                      if (idx === activeIndex.value) {
                          const midA = aAcc + frac * Math.PI;
                          const rMid = (R_IN + R_OUT) / 2;
                          const pt = P(
                              rMid * Math.cos(midA),
                              rMid * Math.sin(midA),
                              (sliceRevealSprings[idx]?.x ?? 15) + (sliceSprings[idx]?.x ?? 0)
                          );
                          return { cx: pt[0], cy: pt[1], color: datasetColor(ds, 0, idx) };
                      }
                      aAcc += frac * Math.PI * 2;
                  }
                  return undefined;
              })()
            : undefined;

    frame.value = {
        plinthSil: poly(trayPtsOuter),
        plinthCrease: '',
        plinthTop: poly(trayPtsOuter),
        floorLines,
        wallLines: [],
        zeroPlane: '',
        leftTicks: [],
        rightTicks: [],
        xLabels: [],
        commands,
        hoverGuides,
        activeDot,
    };
    void front;
}

function drawCartesianScene(C: Camera, zoom = 1) {
    const labels = props.data?.labels || [];
    const { N, barDatasets, lineDatasets, catStep, laneStep, W, D } = computeCartesianDimensions();
    const zZero = zeroPlaneZ();

    // Back walls sit on whichever sides are furthest from camera view vector
    const wallY = Math.cos(C.az) >= 0 ? -3 : D + 3;
    const sideX = Math.sin(C.az) >= 0 ? -3 : W + 3;

    const bounds: Vec3[] = [
        [-8, -7, -5],
        [W + 8, -7, -5],
        [-8, D + 9, -5],
        [W + 8, D + 9, -5],
        [-6, wallY, H_MAX + 8],
        [W + 6, wallY, H_MAX + 8],
        [W / 2, D / 2, H_MAX + 7],
    ];
    const isCompact = stageW.value < 450;
    const padX = isCompact ? (secondaryAxisKey.value ? 52 : 38) : (secondaryAxisKey.value ? 62 : 48);
    const padY = isCompact ? 12 : 16;
    fitCamera(C, bounds, stageW.value, stageH.value, padX, padY);
    applyCameraZoom(C, zoom);
    cachedCam = { ...C };
    const P = project(C);
    const front = facingCamera(C);

    // 1. Plinth Base Prism
    const [po, pi] = rings(-4, -4, W + 4, D + 4, 6, 1.6, 4);
    const plinth = prism(P, front, po, pi, -4.2, 0);

    // 2. Floor rails & category ticks
    const floorLines: string[] = [];
    const hitZones: HitZone[] = [];

    for (let i = 0; i < N; i++) {
        const cx = 7 + (i + 0.5) * catStep;
        floorLines.push(seg(P(cx, 0, 0), P(cx, D, 0)));
        hitZones.push({ idx: i, cx, cy: D / 2 });
    }
    cachedHitZones = hitZones;

    // 3. Back Wall Hairline Grid & Nice-Step Primary/Secondary Axis Ticks
    const wallLines: string[] = [];
    const leftTicks: AxisTickMark[] = [];
    const rightTicks: AxisTickMark[] = [];

    const primKey = primaryAxisKey.value;
    const primDom = axisDomains.value[primKey] || { min: 0, max: 100, ticks: [0, 25, 50, 75, 100] };

    primDom.ticks.forEach((val, tIdx) => {
        const z = valueToZ(val, primKey);
        const pStart = P(0, wallY, z);
        const pEnd = P(W, wallY, z);
        wallLines.push(seg(pStart, pEnd));
        wallLines.push(seg(P(sideX, 0, z), P(sideX, D, z)));

        const tickOut = P(sideX - (sideX < 0 ? 5.5 : -5.5), wallY, z);
        const tickIn = P(sideX, wallY, z);
        leftTicks.push({
            key: `lt-${tIdx}`,
            p1: tickIn,
            p2: tickOut,
            label: formatAxisTick(primKey, val),
            lx: tickOut[0] + (sideX < 0 ? -4 : 4),
            ly: tickOut[1] + 3.5,
            anchor: sideX < 0 ? 'end' : 'start',
            isZero: primDom.hasNegative && Math.abs(val) < (primDom.max - primDom.min) * 0.05,
        });
    });

    if (secondaryAxisKey.value) {
        const secKey = secondaryAxisKey.value;
        const secDom = axisDomains.value[secKey];
        if (secDom) {
            const rightWallX = sideX < 0 ? W + 3 : -3;
            secDom.ticks.forEach((val, tIdx) => {
                const z = valueToZ(val, secKey);
                const tickIn = P(rightWallX, wallY, z);
                const tickOut = P(rightWallX + (rightWallX > W ? 5.5 : -5.5), wallY, z);
                rightTicks.push({
                    key: `rt-${tIdx}`,
                    p1: tickIn,
                    p2: tickOut,
                    label: formatAxisTick(secKey, val),
                    lx: tickOut[0] + (rightWallX > W ? 4 : -4),
                    ly: tickOut[1] + 3.5,
                    anchor: rightWallX > W ? 'start' : 'end',
                });
            });
        }
    }

    // Vertical frame posts on wall
    wallLines.push(seg(P(sideX, wallY, 0), P(sideX, wallY, H_MAX + 2)));
    wallLines.push(seg(P(sideX < 0 ? W : 0, wallY, 0), P(sideX < 0 ? W : 0, wallY, H_MAX + 2)));

    // Zero datum wireframe outline if chart has negative values
    let zeroPlane = '';
    if (zZero > 0.5) {
        zeroPlane = poly([P(0, 0, zZero), P(W, 0, zZero), P(W, D, zZero), P(0, D, zZero)]);
    }

    // 4. X-Axis labels along front edge of plinth
    const maxLabelsFit = stageW.value > 760 ? 9 : stageW.value > 460 ? 6 : 4;
    const labelStep = N <= maxLabelsFit ? 1 : Math.ceil(N / (maxLabelsFit - 1));
    const frontY = Math.cos(C.az) >= 0 ? D + 8.5 : -8.5;
    const xLabels: FloorLabel[] = [];
    for (let i = 0; i < N; i++) {
        const isAct = activeIndex.value === i;
        if (!isAct) {
            if (i % labelStep !== 0 && i !== N - 1) continue;
            if (N > maxLabelsFit && i !== N - 1 && N - 1 - i < labelStep * 0.55) continue;
            if (
                activeIndex.value !== null &&
                Math.abs(i - activeIndex.value) <= Math.max(1, Math.ceil(labelStep * 0.55))
            ) {
                continue;
            }
        }
        const cx = 7 + (i + 0.5) * catStep;
        const pt = P(cx, frontY, -1.5);
        const rawLbl = String(labels[i] ?? '');
        xLabels.push({
            key: `xl-${i}`,
            x: pt[0],
            y: pt[1] + 3,
            text: rawLbl.length > 13 ? rawLbl.slice(0, 12) + '…' : rawLbl,
            active: activeIndex.value === i,
        });
    }

    // 5. Build 3D Geometric Commands (Bars + Stacked Bars + Line Curtains/Segments/Nodes)
    const commands: DrawCommand[] = [];
    const hoverGuides: string[] = [];
    const hasFocus = activeIndex.value !== null;
    let activeDot: { cx: number; cy: number; color: string } | undefined;

    if (activeIndex.value !== null && activeIndex.value >= 0 && activeIndex.value < N) {
        const ax = 7 + (activeIndex.value + 0.5) * catStep;
        hoverGuides.push(seg(P(ax, 0, 0), P(ax, D, 0)));
        hoverGuides.push(seg(P(ax, wallY, 0), P(ax, wallY, H_MAX + 4)));
    }

    let curLane = 0;
    const barLaneMap = new Map<number, number>();
    if (isStacked.value && barDatasets.length > 0) {
        for (const { idx } of barDatasets) {
            barLaneMap.set(idx, 0);
        }
        curLane = 1;
    } else {
        for (const { idx } of barDatasets) {
            barLaneMap.set(idx, curLane++);
        }
    }

    const lineLaneMap = new Map<number, number>();
    if (props.type === 'line') {
        for (const { idx } of lineDatasets) {
            lineLaneMap.set(idx, curLane++);
        }
    } else {
        const sharedLineLane = Math.max(0, curLane);
        for (const { idx } of lineDatasets) {
            lineLaneMap.set(idx, sharedLineLane);
        }
    }

    const totalLanes = Math.max(1, props.type === 'line' ? lineDatasets.length : curLane + (lineDatasets.length > 0 ? 0.4 : 0));
    const barW = Math.min(catStep * 0.66, N > 20 ? 5.6 : 10);
    const barD = Math.min(laneStep * 0.68, 10);

    // Emit Stacked Bars OR Grouped Bars
    if (isStacked.value && barDatasets.length > 0) {
        const cy = 8 + (0 + 0.5) * (D - 16) * (1 / Math.max(1, totalLanes));
        for (let i = 0; i < N; i++) {
            const cx = 7 + (i + 0.5) * catStep;
            const [ro, ri] = rings(cx - barW / 2, cy - barD / 2, cx + barW / 2, cy + barD / 2, 1.4, 0.45, 3);
            let stackPosZ = zZero;
            let stackNegZ = zZero;
            const isActive = activeIndex.value === i;
            let topColor = '#4f46e5';

            barDatasets.forEach(({ ds, idx }, sOrder) => {
                const rawVal = Number(ds.data?.[i] ?? 0);
                const zSpringVal = colSprings[idx]?.[i]?.x ?? zZero;
                const absDelta = Math.abs(zSpringVal - zZero);
                if (absDelta < 0.35 && rawVal === 0) return;

                const zStart = rawVal >= 0 ? stackPosZ : stackNegZ - absDelta;
                const zEnd = rawVal >= 0 ? stackPosZ + absDelta : stackNegZ;
                if (rawVal >= 0) stackPosZ = zEnd;
                else stackNegZ = zStart;

                const c = datasetColor(ds, idx, i);
                if (rawVal >= 0) topColor = c;
                const p = prism(P, front, ro, ri, zStart, zEnd);
                commands.push({
                    depth: depthKey(C, cx, cy) + sOrder * 0.005,
                    kind: 'prism',
                    key: `sb-${i}-${idx}`,
                    sil: p.sil,
                    crease: p.crease,
                    topLid: p.topLid,
                    color: c,
                    isActive,
                    hasFocusTarget: hasFocus,
                    strokeWidth: isActive ? 1.85 : 1.05,
                    dataIndex: i,
                    datasetIndex: idx,
                });
            });

            if (isActive) {
                const topPt = P(cx, cy, stackPosZ);
                activeDot = { cx: topPt[0], cy: topPt[1], color: topColor };
            }
        }
    } else {
        for (const { ds, idx } of barDatasets) {
            const lane = barLaneMap.get(idx) ?? 0;
            const laneFraction = (lane + 0.5) / Math.max(1, curLane + (lineDatasets.length > 0 ? 1 : 0));
            const cy = 8 + laneFraction * Math.max(20, D - 16);
            const color = datasetColor(ds, idx);

            for (let i = 0; i < N; i++) {
                const cx = 7 + (i + 0.5) * catStep;
                const [ro, ri] = rings(cx - barW / 2, cy - barD / 2, cx + barW / 2, cy + barD / 2, 1.4, 0.45, 3);
                const zVal = colSprings[idx]?.[i]?.x ?? zZero;
                const p = prism(P, front, ro, ri, zZero, zVal);
                const isActive = activeIndex.value === i;

                commands.push({
                    depth: depthKey(C, cx, cy),
                    kind: 'prism',
                    key: `bar-${idx}-${i}`,
                    sil: p.sil,
                    crease: p.crease,
                    topLid: p.topLid,
                    color,
                    isActive,
                    hasFocusTarget: hasFocus,
                    strokeWidth: isActive ? 1.85 : 1.15,
                    dataIndex: i,
                    datasetIndex: idx,
                });

                if (isActive && !lineDatasets.length) {
                    const topPt = P(cx, cy, Math.max(zZero, zVal));
                    activeDot = { cx: topPt[0], cy: topPt[1], color };
                }
            }
        }
    }

    // Emit 3D Linear Vector Lines + Translucent Wire Curtains + Drop Guides + Target Nodes
    const totalCartLanes = Math.max(1, props.type === 'line' ? lineDatasets.length : curLane + (lineDatasets.length > 0 ? 1 : 0));

    lineDatasets.forEach(({ ds, idx }, lPos) => {
        const lane = lineLaneMap.get(idx) ?? 0;
        const laneFraction = (lane + 0.5) / totalCartLanes;
        const cy = 8 + laneFraction * Math.max(20, D - 16) + (props.type !== 'line' ? lPos * 2.2 : 0);
        const color = datasetColor(ds, idx);
        const dashArray = Array.isArray(ds.borderDash) && ds.borderDash.length > 0 ? ds.borderDash.join(' ') : '';

        for (let i = 0; i < N; i++) {
            const cx = 7 + (i + 0.5) * catStep;
            const z = colSprings[idx]?.[i]?.x ?? zZero;
            const pt = P(cx, cy, z);
            const ptZero = P(cx, cy, zZero);
            const isActive = activeIndex.value === i;

            if (i < N - 1) {
                const cxNext = 7 + (i + 1.5) * catStep;
                const zNext = colSprings[idx]?.[i + 1]?.x ?? zZero;
                const ptNext = P(cxNext, cy, zNext);
                const ptNextZero = P(cxNext, cy, zZero);

                commands.push({
                    depth: depthKey(C, (cx + cxNext) / 2, cy) + lPos * 0.01,
                    kind: 'lineSeg',
                    key: `lseg-${idx}-${i}`,
                    linePath: seg(pt, ptNext),
                    curtainPath:
                        ds.fill !== false
                            ? poly([ptZero, pt, ptNext, ptNextZero])
                            : '',
                    dashArray,
                    color,
                    isActive: isActive || activeIndex.value === i + 1,
                    hasFocusTarget: hasFocus,
                    strokeWidth: isActive || activeIndex.value === i + 1 ? 2.2 : 1.5,
                    dataIndex: i,
                    datasetIndex: idx,
                });
            }

            const shouldShowNode = isActive || N <= 14 || i % Math.ceil(N / 10) === 0;
            if (shouldShowNode) {
                commands.push({
                    depth: depthKey(C, cx, cy) + 0.03 + lPos * 0.01,
                    kind: 'lineNode',
                    key: `lnode-${idx}-${i}`,
                    cx: pt[0],
                    cy: pt[1],
                    dropLine: isActive || props.type === 'line' ? seg(pt, ptZero) : '',
                    color,
                    isActive,
                    hasFocusTarget: hasFocus,
                    strokeWidth: isActive ? 2.1 : 1.3,
                    dataIndex: i,
                    datasetIndex: idx,
                });
            }

            if (isActive && lPos === lineDatasets.length - 1) {
                activeDot = { cx: pt[0], cy: pt[1], color };
            }
        }
    });

    commands.sort((a, b) => a.depth - b.depth);

    frame.value = {
        plinthSil: plinth.sil,
        plinthCrease: plinth.crease,
        plinthTop: plinth.topLid,
        floorLines,
        wallLines,
        zeroPlane,
        leftTicks,
        rightTicks,
        xLabels,
        commands,
        hoverGuides,
        activeDot,
    };
}

// Single shared requestAnimationFrame loop that sleeps when idle/offscreen (Rule 07)
let rafId = 0;
let lastTs = 0;
let isVisible = true;
let observer: IntersectionObserver | null = null;
let reducedMotion = false;

function tick(now: number) {
    rafId = 0;
    if (!isVisible) return;

    const dt = lastTs ? Math.min(0.05, Math.max(0.001, (now - lastTs) / 1000)) : 0.016;
    lastTs = now;

    let moving = false;
    if (stepSpring(azSpring, dt, reducedMotion)) moving = true;
    if (stepSpring(kSpring, dt, reducedMotion)) moving = true;
    if (stepSpring(zoomSpring, dt, reducedMotion)) moving = true;

    for (const row of colSprings) {
        for (const sp of row) {
            if (stepSpring(sp, dt, reducedMotion)) moving = true;
        }
    }
    for (const sp of sliceSprings) {
        if (stepSpring(sp, dt, reducedMotion)) moving = true;
    }
    for (const sp of sliceRevealSprings) {
        if (stepSpring(sp, dt, reducedMotion)) moving = true;
    }

    drawScene();

    if (moving) {
        rafId = requestAnimationFrame(tick);
    } else {
        lastTs = 0;
    }
}

function wake() {
    if (!isVisible || rafId) return;
    lastTs = performance.now();
    rafId = requestAnimationFrame(tick);
}

// Static rest-pose pointer picking (Rule 01: unproject onto rest floor)
function clientToSvg(e: PointerEvent): Vec2 | null {
    const svg = svgRef.value;
    if (!svg) return null;
    const rect = svg.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;

    const vw = stageW.value;
    const vh = stageH.value;
    const scale = Math.min(rect.width / vw, rect.height / vh);
    const renderedW = vw * scale;
    const renderedH = vh * scale;
    const offsetX = (rect.width - renderedW) / 2;
    const offsetY = (rect.height - renderedH) / 2;

    return [
        ((e.clientX - rect.left - offsetX) / renderedW) * vw,
        ((e.clientY - rect.top - offsetY) / renderedH) * vh,
    ];
}

function handlePointerDown(e: PointerEvent) {
    if (e.button !== 0) return;
    isDragging.value = true;
    dragStartX = e.clientX;
    dragStartY = e.clientY;
    dragBaseAz = azSpring.t;
    dragBaseK = kSpring.t;
    (e.currentTarget as HTMLElement)?.setPointerCapture?.(e.pointerId);
}

function handlePointerMove(e: PointerEvent) {
    if (isDragging.value) {
        const dx = e.clientX - dragStartX;
        const dy = e.clientY - dragStartY;
        azSpring.t = clamp(dragBaseAz + dx * 0.35, -75, 135);
        kSpring.t = clamp(dragBaseK + dy * 0.0028, 0.28, 0.85);
        wake();
        return;
    }

    const pt = clientToSvg(e);
    if (!pt) return;
    pointerSvgPos.value = pt;

    if (props.type === 'doughnut') {
        const worldPt = unproject(cachedCam, pt[0], pt[1], 10);
        const r = Math.hypot(worldPt[0], worldPt[1]);
        if (r < 32 || r > 86) {
            if (activeIndex.value !== null) {
                activeIndex.value = null;
                retargetHoverSprings();
            }
            return;
        }
        let angle = Math.atan2(worldPt[1], worldPt[0]);
        // Normalize relative to slice start (-PI/2)
        if (angle < -Math.PI / 2) angle += Math.PI * 2;
        const rel = angle - -Math.PI / 2;
        const vals = (props.data?.datasets?.[0]?.data || []).map((v) => Math.max(0, Number(v) || 0));
        const total = vals.reduce((a, b) => a + b, 0);
        if (total <= 0) return;

        let acc = 0;
        let found: number | null = null;
        for (let i = 0; i < vals.length; i++) {
            const span = (vals[i] / total) * Math.PI * 2;
            if (rel >= acc && rel <= acc + span) {
                found = i;
                break;
            }
            acc += span;
        }
        if (found !== activeIndex.value) {
            activeIndex.value = found;
            retargetHoverSprings();
        }
        return;
    }

    // Cartesian rest-pose unproject picking onto ground plane z = 0
    if (cachedHitZones.length === 0) return;
    const worldFloor = unproject(cachedCam, pt[0], pt[1], 0);
    let bestIdx = 0;
    let bestDist = Infinity;
    for (const hz of cachedHitZones) {
        const d = Math.abs(worldFloor[0] - hz.cx);
        if (d < bestDist) {
            bestDist = d;
            bestIdx = hz.idx;
        }
    }

    // Check pointer stays reasonably close to stage
    const maxSnapDist = cachedHitZones.length > 1 ? Math.abs(cachedHitZones[1].cx - cachedHitZones[0].cx) * 1.4 : 40;
    const nextIdx = bestDist <= maxSnapDist ? bestIdx : null;
    if (nextIdx !== activeIndex.value) {
        activeIndex.value = nextIdx;
        retargetHoverSprings();
    }
}

function handlePointerUp(e: PointerEvent) {
    if (!isDragging.value) return;
    isDragging.value = false;
    (e.currentTarget as HTMLElement)?.releasePointerCapture?.(e.pointerId);
}

function handlePointerLeave() {
    isDragging.value = false;
    pointerSvgPos.value = null;
    if (activeIndex.value !== null) {
        activeIndex.value = null;
        retargetHoverSprings();
    }
}

function handleKeyDown(e: KeyboardEvent) {
    const N = props.data?.labels?.length || 0;
    if (N === 0) return;
    if (e.key === 'ArrowRight') {
        e.preventDefault();
        activeIndex.value = activeIndex.value === null ? 0 : (activeIndex.value + 1) % N;
        retargetHoverSprings();
    } else if (e.key === 'ArrowLeft') {
        e.preventDefault();
        activeIndex.value = activeIndex.value === null ? N - 1 : (activeIndex.value - 1 + N) % N;
        retargetHoverSprings();
    } else if (e.key === 'Escape') {
        activeIndex.value = null;
        retargetHoverSprings();
    }
}

function rotateBy(deltaDeg: number) {
    azSpring.t = clamp(Math.round(azSpring.t + deltaDeg), -70, 120);
    wake();
}

function adjustZoom(delta: number) {
    zoomSpring.t = clamp(Math.round((zoomSpring.t + delta) * 100) / 100, 0.75, 1.8);
    wake();
}

function resetCamera() {
    azSpring.t = DEFAULT_AZ;
    kSpring.t = DEFAULT_K;
    zoomSpring.t = DEFAULT_ZOOM;
    wake();
}

function toggleDataset(idx: number) {
    hiddenDatasets.value = {
        ...hiddenDatasets.value,
        [idx]: !hiddenDatasets.value[idx],
    };
    retargetHoverSprings();
}

// Live tooltip formatting reusing exact Chart.js callbacks when provided
const activeTooltipRows = computed(() => {
    const idx = activeIndex.value;
    if (idx === null) return [];
    const label = props.data?.labels?.[idx] ?? '';
    const cb = props.options?.plugins?.tooltip?.callbacks?.label;

    if (props.type === 'doughnut') {
        const ds = props.data?.datasets?.[0];
        if (!ds) return [];
        const raw = Number(ds.data?.[idx] ?? 0);
        const text =
            typeof cb === 'function'
                ? String(cb({ raw, label, dataIndex: idx, datasetIndex: 0, dataset: ds })).trim()
                : `${label}: ${formatFullCurrency(raw)}`;
        return [{ color: datasetColor(ds, 0, idx), text }];
    }

    return visibleDatasets.value.map(({ ds, idx: dsIdx }) => {
        const raw = Number(ds.data?.[idx] ?? 0);
        const text =
            typeof cb === 'function'
                ? String(cb({ raw, label, dataIndex: idx, datasetIndex: dsIdx, dataset: ds })).trim()
                : `${ds.label || 'Seri'}: ${formatFullCurrency(raw)}`;
        return { color: datasetColor(ds, dsIdx, idx), text };
    });
});

watch(
    () => [props.data, props.type],
    () => {
        activeIndex.value = null;
        readoutText.value = 'rest';
        rebuildSprings(false);
        drawScene();
        wake();
    },
    { deep: true }
);

let resizeObs: ResizeObserver | null = null;

onMounted(() => {
    if (typeof window !== 'undefined') {
        reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }
    if (rootRef.value && 'IntersectionObserver' in window) {
        observer = new IntersectionObserver(
            (entries) => {
                isVisible = entries.some((e) => e.isIntersecting);
                if (isVisible) wake();
            },
            { rootMargin: '80px' }
        );
        observer.observe(rootRef.value);
    }

    if (stageBoxRef.value) {
        const rect = stageBoxRef.value.getBoundingClientRect();
        if (rect.width >= 200 && rect.height >= 120) {
            stageW.value = Math.round(rect.width);
            stageH.value = Math.round(rect.height);
        }
        if ('ResizeObserver' in window) {
            resizeObs = new ResizeObserver((entries) => {
                const r = entries[0]?.contentRect;
                if (!r || r.width < 180 || r.height < 100) return;
                const nw = Math.round(r.width);
                const nh = Math.round(r.height);
                if (Math.abs(nw - stageW.value) > 4 || Math.abs(nh - stageH.value) > 4) {
                    stageW.value = nw;
                    stageH.value = nh;
                    drawScene();
                }
            });
            resizeObs.observe(stageBoxRef.value);
        }
    }

    rebuildSprings(true);
    drawScene();
    wake();
});

onBeforeUnmount(() => {
    if (rafId) cancelAnimationFrame(rafId);
    observer?.disconnect();
    resizeObs?.disconnect();
});
</script>

<template>
    <div
        ref="rootRef"
        tabindex="0"
        @keydown="handleKeyDown"
        class="relative h-full w-full flex flex-col select-none rounded-xl border border-slate-200/80 bg-white overflow-hidden focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
    >
        <!-- Top Legend & Camera HUD -->
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 pt-2.5 pb-1 border-b border-slate-100 bg-slate-50/40 shrink-0">
            <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                <template v-if="type !== 'doughnut'">
                    <button
                        v-for="(ds, idx) in data.datasets"
                        :key="`leg-${idx}`"
                        type="button"
                        @click="toggleDataset(idx)"
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold border transition-all cursor-pointer"
                        :class="hiddenDatasets[idx]
                            ? 'bg-white border-slate-200 text-slate-400 line-through'
                            : 'bg-white border-slate-200/90 text-slate-700 hover:border-slate-300 shadow-2xs'"
                    >
                        <span
                            class="w-2 h-2 rounded-full shrink-0"
                            :style="{ backgroundColor: hiddenDatasets[idx] ? '#cbd5e1' : datasetColor(ds, idx) }"
                        ></span>
                        <span class="truncate max-w-[160px]">{{ ds.label || `Seri ${idx + 1}` }}</span>
                    </button>
                </template>
                <template v-else>
                    <span
                        v-for="(lbl, idx) in data.labels"
                        :key="`dl-${idx}`"
                        @mouseenter="activeIndex = idx; retargetHoverSprings()"
                        @mouseleave="activeIndex = null; retargetHoverSprings()"
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white border transition-all cursor-pointer"
                        :class="activeIndex === idx ? 'border-slate-900 text-slate-900 shadow-2xs' : 'border-slate-200/90 text-slate-700'"
                    >
                        <span
                            class="w-2 h-2 rounded-full shrink-0"
                            :style="{ backgroundColor: data.datasets[0] ? datasetColor(data.datasets[0], 0, idx) : '#4f46e5' }"
                        ></span>
                        <span>{{ lbl }}</span>
                    </span>
                </template>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                <!-- Isometric Angle Stepper (< ISO 20° >) -->
                <div class="inline-flex items-center rounded-lg bg-white border border-slate-200 overflow-hidden shadow-2xs">
                    <button
                        type="button"
                        @click="rotateBy(-10)"
                        title="Putar sudut 3D ke kiri (-10°)"
                        aria-label="Putar 3D ke kiri"
                        class="p-1 text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition cursor-pointer"
                    >
                        <ChevronLeft class="w-3.5 h-3.5" />
                    </button>
                    <span class="px-1.5 text-[10px] font-mono font-semibold text-slate-700 border-x border-slate-200/80 select-none">
                        ISO {{ Math.round(camAzDeg) }}°
                    </span>
                    <button
                        type="button"
                        @click="rotateBy(10)"
                        title="Putar sudut 3D ke kanan (+10°)"
                        aria-label="Putar 3D ke kanan"
                        class="p-1 text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition cursor-pointer"
                    >
                        <ChevronRight class="w-3.5 h-3.5" />
                    </button>
                </div>

                <!-- Zoom Scale Stepper (- 100% +) -->
                <div class="inline-flex items-center rounded-lg bg-white border border-slate-200 overflow-hidden shadow-2xs">
                    <button
                        type="button"
                        @click="adjustZoom(-0.2)"
                        :disabled="zoomPercent <= 75"
                        title="Perkecil tampilan 3D (-20%)"
                        aria-label="Perkecil 3D"
                        class="p-1 text-slate-600 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-35 disabled:pointer-events-none transition cursor-pointer"
                    >
                        <ZoomOut class="w-3.5 h-3.5" />
                    </button>
                    <button
                        type="button"
                        @click="zoomSpring.t = 1; wake()"
                        title="Kembalikan skala ke 100%"
                        class="px-1.5 text-[10px] font-mono font-semibold text-slate-700 hover:bg-slate-50 border-x border-slate-200/80 cursor-pointer"
                    >
                        {{ zoomPercent }}%
                    </button>
                    <button
                        type="button"
                        @click="adjustZoom(0.2)"
                        :disabled="zoomPercent >= 180"
                        title="Perbesar tampilan 3D (+20%)"
                        aria-label="Perbesar 3D"
                        class="p-1 text-slate-600 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-35 disabled:pointer-events-none transition cursor-pointer"
                    >
                        <ZoomIn class="w-3.5 h-3.5" />
                    </button>
                </div>

                <button
                    v-if="isModified"
                    type="button"
                    @click="resetCamera"
                    title="Reset sudut ISO 20° dan skala 100%"
                    class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 px-2 py-1 rounded-lg transition cursor-pointer"
                >
                    <RotateCcw class="w-3 h-3" />
                    <span class="hidden sm:inline">Reset</span>
                </button>

                <button
                    v-if="!expanded"
                    type="button"
                    @click="emit('toggle-expand')"
                    title="Perbesar grafik ke layar penuh"
                    aria-label="Perbesar grafik"
                    class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-1 rounded-lg border bg-white text-slate-700 border-slate-200 hover:border-indigo-300 hover:text-indigo-700 shadow-2xs transition cursor-pointer"
                >
                    <Maximize2 class="w-3 h-3" />
                    <span class="hidden sm:inline">Perbesar</span>
                </button>
            </div>
        </div>

        <!-- SVG 3D Isometric Stage -->
        <div
            ref="stageBoxRef"
            style="touch-action: pan-y;"
            class="relative flex-1 min-h-0"
            :class="isDragging ? 'cursor-grabbing' : 'cursor-crosshair'"
            @pointerdown="handlePointerDown"
            @pointermove="handlePointerMove"
            @pointerup="handlePointerUp"
            @pointercancel="handlePointerUp"
            @pointerleave="handlePointerLeave"
            @dblclick="resetCamera"
        >
            <svg
                ref="svgRef"
                :viewBox="`0 0 ${stageW} ${stageH}`"
                preserveAspectRatio="xMidYMid meet"
                class="w-full h-full block"
                role="img"
                aria-label="Grafik interaktif 3D linear vektor isometrik"
            >
                <!-- Architectural Grid Backdrop -->
                <path
                    v-for="(wl, wi) in frame.wallLines"
                    :key="`wl-${wi}`"
                    :d="wl"
                    fill="none"
                    stroke="#e2e8f0"
                    stroke-width="1"
                    vector-effect="non-scaling-stroke"
                />

                <!-- Primary Axis Tick Labels -->
                <g v-for="tk in frame.leftTicks" :key="tk.key">
                    <path :d="`M${tk.p1[0]} ${tk.p1[1]}L${tk.p2[0]} ${tk.p2[1]}`" stroke="#cbd5e1" stroke-width="1" vector-effect="non-scaling-stroke" />
                    <text
                        :x="tk.lx"
                        :y="tk.ly"
                        :text-anchor="tk.anchor"
                        font-size="10.5"
                        font-family="ui-monospace, SFMono-Regular, Menlo, monospace"
                        :fill="tk.isZero ? '#0f172a' : '#64748b'"
                        font-weight="600"
                    >
                        {{ tk.label }}
                    </text>
                </g>

                <!-- Secondary Axis Tick Labels -->
                <g v-for="tk in frame.rightTicks" :key="tk.key">
                    <path :d="`M${tk.p1[0]} ${tk.p1[1]}L${tk.p2[0]} ${tk.p2[1]}`" stroke="#cbd5e1" stroke-width="1" vector-effect="non-scaling-stroke" />
                    <text
                        :x="tk.lx"
                        :y="tk.ly"
                        :text-anchor="tk.anchor"
                        font-size="10.5"
                        font-family="ui-monospace, SFMono-Regular, Menlo, monospace"
                        fill="#0284c7"
                        font-weight="600"
                    >
                        {{ tk.label }}
                    </text>
                </g>

                <!-- Plinth Solid Base (opaque white fill occludes lower ground cleanly) -->
                <g v-if="frame.plinthSil">
                    <path
                        :d="frame.plinthSil"
                        fill="#ffffff"
                        stroke="#cbd5e1"
                        stroke-width="1.15"
                        stroke-linejoin="round"
                        vector-effect="non-scaling-stroke"
                    />
                    <path
                        v-if="frame.plinthCrease"
                        :d="frame.plinthCrease"
                        fill="none"
                        stroke="#e2e8f0"
                        stroke-width="1"
                        vector-effect="non-scaling-stroke"
                    />
                </g>

                <!-- Subtle Floor Category Lines -->
                <path
                    v-for="(fl, fi) in frame.floorLines"
                    :key="`fl-${fi}`"
                    :d="fl"
                    fill="none"
                    stroke="#f1f5f9"
                    stroke-width="1"
                    vector-effect="non-scaling-stroke"
                />

                <!-- Negative Zero Datum Plane Wireframe -->
                <path
                    v-if="frame.zeroPlane"
                    :d="frame.zeroPlane"
                    fill="rgba(241, 245, 249, 0.35)"
                    stroke="#94a3b8"
                    stroke-width="1"
                    stroke-dasharray="3 3"
                    vector-effect="non-scaling-stroke"
                />

                <!-- Active Hover Dashed Scan Guides on Floor & Wall -->
                <path
                    v-for="(hg, hi) in frame.hoverGuides"
                    :key="`hg-${hi}`"
                    :d="hg"
                    fill="none"
                    stroke="#64748b"
                    stroke-width="1"
                    stroke-dasharray="3 3"
                    vector-effect="non-scaling-stroke"
                />

                <!-- Depth-Sorted Back-to-Front 3D Vector Geometry -->
                <g v-for="cmd in frame.commands" :key="cmd.key">
                    <!-- PRISM (Bar / Stacked Bar) -->
                    <template v-if="cmd.kind === 'prism'">
                        <path
                            v-if="cmd.sil"
                            :d="cmd.sil"
                            fill="#ffffff"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.hasFocusTarget && !cmd.isActive ? 0.38 : 1"
                            :stroke-width="cmd.strokeWidth"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                            vector-effect="non-scaling-stroke"
                        />
                        <path
                            v-if="cmd.topLid"
                            :d="cmd.topLid"
                            :fill="cmd.color"
                            :fill-opacity="cmd.isActive ? 0.16 : (cmd.hasFocusTarget ? 0.03 : 0.06)"
                            stroke="none"
                        />
                        <path
                            v-if="cmd.crease"
                            :d="cmd.crease"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.isActive ? 0.65 : 0.28"
                            stroke-width="0.95"
                            stroke-linecap="round"
                            vector-effect="non-scaling-stroke"
                        />
                    </template>

                    <!-- DOUGHNUT SECTOR (seamless opaque fills + continuous arc strokes + real boundary cuts only) -->
                    <template v-else-if="cmd.kind === 'sector'">
                        <path
                            v-for="(wf, wIdx) in cmd.wallFills || []"
                            :key="`${cmd.key}-wf-${wIdx}`"
                            :d="wf"
                            fill="#ffffff"
                            stroke="none"
                        />
                        <path
                            v-for="(ws, sIdx) in cmd.wallStrokes || []"
                            :key="`${cmd.key}-ws-${sIdx}`"
                            :d="ws"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.hasFocusTarget && !cmd.isActive ? 0.4 : 0.9"
                            :stroke-width="cmd.strokeWidth"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            vector-effect="non-scaling-stroke"
                        />
                        <path
                            v-if="cmd.topLid"
                            :d="cmd.topLid"
                            fill="#ffffff"
                            stroke="none"
                        />
                        <path
                            v-if="cmd.topLid"
                            :d="cmd.topLid"
                            :fill="cmd.color"
                            :fill-opacity="cmd.isActive ? 0.18 : (cmd.hasFocusTarget ? 0.03 : 0.07)"
                            stroke="none"
                        />
                        <path
                            v-for="(rs, rIdx) in cmd.rimStrokes || []"
                            :key="`${cmd.key}-rs-${rIdx}`"
                            :d="rs"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.hasFocusTarget && !cmd.isActive ? 0.45 : 1"
                            :stroke-width="cmd.strokeWidth"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            vector-effect="non-scaling-stroke"
                        />
                        <path
                            v-if="cmd.outerCrease"
                            :d="cmd.outerCrease"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.isActive ? 0.65 : 0.28"
                            stroke-width="0.9"
                            vector-effect="non-scaling-stroke"
                        />
                        <path
                            v-if="cmd.innerCrease"
                            :d="cmd.innerCrease"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.isActive ? 0.5 : 0.22"
                            stroke-width="0.85"
                            vector-effect="non-scaling-stroke"
                        />
                    </template>

                    <!-- LINE SEGMENT & CURTAIN -->
                    <template v-else-if="cmd.kind === 'lineSeg'">
                        <path
                            v-if="cmd.curtainPath"
                            :d="cmd.curtainPath"
                            :fill="cmd.color"
                            :fill-opacity="cmd.isActive ? 0.12 : 0.045"
                            stroke="none"
                        />
                        <path
                            v-if="cmd.linePath"
                            :d="cmd.linePath"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.hasFocusTarget && !cmd.isActive ? 0.55 : 1"
                            :stroke-width="cmd.strokeWidth"
                            :stroke-dasharray="cmd.dashArray || undefined"
                            stroke-linecap="round"
                            vector-effect="non-scaling-stroke"
                        />
                    </template>

                    <!-- LINE TARGET NODE + DROP GUIDE -->
                    <template v-else-if="cmd.kind === 'lineNode'">
                        <path
                            v-if="cmd.dropLine"
                            :d="cmd.dropLine"
                            fill="none"
                            :stroke="cmd.color"
                            :stroke-opacity="cmd.isActive ? 0.65 : 0.22"
                            stroke-width="1"
                            stroke-dasharray="2 3"
                            vector-effect="non-scaling-stroke"
                        />
                        <circle
                            v-if="cmd.cx !== undefined && cmd.cy !== undefined"
                            :cx="cmd.cx"
                            :cy="cmd.cy"
                            :r="cmd.isActive ? 4.4 : 2.6"
                            fill="#ffffff"
                            :stroke="cmd.color"
                            :stroke-width="cmd.isActive ? 2 : 1.3"
                        />
                    </template>
                </g>

                <!-- Hairline Single Focal Dot Indicator on Active Selection (Rule 04) -->
                <circle
                    v-if="frame.activeDot"
                    :cx="frame.activeDot.cx"
                    :cy="frame.activeDot.cy"
                    r="2.4"
                    :fill="frame.activeDot.color"
                />

                <!-- X Axis Labels along front plinth edge -->
                <text
                    v-for="xl in frame.xLabels"
                    :key="xl.key"
                    :x="xl.x"
                    :y="xl.y"
                    text-anchor="middle"
                    font-size="10.5"
                    :fill="xl.active ? '#0f172a' : '#475569'"
                    :font-weight="xl.active ? '800' : '600'"
                >
                    {{ xl.text }}
                </text>
            </svg>

            <!-- Floating Interactive Tooltip HUD -->
            <Transition
                enter-active-class="transition duration-150 ease-out"
                enter-from-class="opacity-0 translate-y-1"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-100 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="activeIndex !== null && activeTooltipRows.length > 0"
                    style="background-color: rgba(15, 23, 42, 0.96);"
                    class="pointer-events-none absolute top-2.5 right-2.5 max-w-[260px] rounded-xl text-white px-3 py-2.5 shadow-lg border border-slate-700"
                >
                    <div class="text-[11px] font-bold text-slate-200 border-b border-slate-700/80 pb-1 mb-1.5">
                        {{ data.labels?.[activeIndex] }}
                    </div>
                    <div class="space-y-1">
                        <div
                            v-for="(row, rIdx) in activeTooltipRows"
                            :key="`tt-${rIdx}`"
                            class="flex items-start gap-1.5 text-[11px] leading-snug"
                        >
                            <span
                                class="w-2 h-2 rounded-full mt-1 shrink-0"
                                :style="{ backgroundColor: row.color }"
                            ></span>
                            <span class="text-slate-100 font-medium">{{ row.text }}</span>
                        </div>
                    </div>
                </div>
            </Transition>
        </div>

        <!-- Bottom Hairline Readout & Interaction Hint Strip -->
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 border-t border-slate-100 bg-slate-50/50 text-[10.5px] shrink-0">
            <span class="inline-flex items-center gap-1.5 font-mono font-semibold text-slate-700">
                <span
                    class="w-1.5 h-1.5 rounded-full"
                    :class="activeIndex !== null ? 'bg-indigo-600' : 'bg-slate-400'"
                ></span>
                {{ readoutText }}
            </span>
            <span class="hidden sm:inline text-slate-400">
                Arahkan kursor / seret atau pakai tombol sudut &amp; zoom • Klik 2x reset
            </span>
            <span class="sm:hidden text-slate-400">
                Ketuk tombol +/- untuk zoom &amp; putar
            </span>
        </div>
    </div>
</template>
