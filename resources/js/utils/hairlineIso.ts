/**
 * Hairline-inspired Isometric 3D Linear Vector Geometry & Spring Engine.
 * Based on orthographic isometric projection, static hit-testing, opaque plate
 * painter's ordering, rounded prism silhouettes, and damped spring motion.
 */

export type Vec2 = [number, number];
export type Vec3 = [number, number, number];

export interface Sample {
    u: number;
    v: number;
    nu: number;
    nv: number;
}

export type Ring = Sample[];

export interface Camera {
    az: number;
    k: number; // sin(elevation), 0.52 ≈ classic isometric
    S: number;
    ox: number;
    oy: number;
}

export type Projector = (x: number, y: number, z: number) => Vec2;

export interface PrismPaths {
    sil: string;
    crease: string;
    topLid: string;
}

export interface Spring {
    x: number;
    v: number;
    t: number;
    k: number;
    c: number;
    m: number;
    eps: number;
}

export const clamp = (v: number, a: number, b: number): number => Math.max(a, Math.min(b, v));
export const lerp = (a: number, b: number, t: number): number => a + (b - a) * t;
export const rad = (deg: number): number => (deg * Math.PI) / 180;
export const r2 = (n: number): number => Math.round(n * 100) / 100;

export const poly = (pts: readonly Vec2[]): string =>
    pts.length < 3 ? '' : 'M' + pts.map((p) => `${r2(p[0])} ${r2(p[1])}`).join('L') + 'Z';

export const open = (pts: readonly Vec2[]): string =>
    pts.length < 2 ? '' : 'M' + pts.map((p) => `${r2(p[0])} ${r2(p[1])}`).join('L');

export const seg = (a: Vec2, b: Vec2): string =>
    `M${r2(a[0])} ${r2(a[1])}L${r2(b[0])} ${r2(b[1])}`;

export function spring(x: number, opts: { k?: number; c?: number; m?: number; eps?: number } = {}): Spring {
    return {
        x,
        v: 0,
        t: x,
        k: opts.k ?? 92,
        c: opts.c ?? 15.5,
        m: opts.m ?? 1,
        eps: opts.eps ?? 0.008,
    };
}

export function stepSpring(sp: Spring, dt: number, reducedMotion = false): boolean {
    if (reducedMotion) {
        sp.x = sp.t;
        sp.v = 0;
        return false;
    }
    const n = Math.max(1, Math.ceil(dt * 240));
    const h = dt / n;
    for (let i = 0; i < n; i++) {
        const a = (-sp.k * (sp.x - sp.t) - sp.c * sp.v) / sp.m;
        sp.v += a * h;
        sp.x += sp.v * h;
    }
    if (Math.abs(sp.x - sp.t) < sp.eps && Math.abs(sp.v) < sp.eps * 10) {
        sp.x = sp.t;
        sp.v = 0;
        return false;
    }
    return true;
}

export function createCamera(azDeg: number, k: number, S: number): Camera {
    return { az: rad(azDeg), k, S, ox: 0, oy: 0 };
}

export function project(C: Camera): Projector {
    const c = Math.cos(C.az);
    const s = Math.sin(C.az);
    const zf = Math.sqrt(Math.max(0.01, 1 - C.k * C.k));
    return (x: number, y: number, z: number): Vec2 => {
        const X = x * c - y * s;
        const Y = x * s + y * c;
        return [C.ox + C.S * X, C.oy + C.S * (Y * C.k - z * zf)];
    };
}

/** Inverse projection onto horizontal ground plane z (for static rest-pose pointer picking). */
export function unproject(C: Camera, sx: number, sy: number, z = 0): Vec2 {
    const c = Math.cos(C.az);
    const s = Math.sin(C.az);
    const zf = Math.sqrt(Math.max(0.01, 1 - C.k * C.k));
    const X = (sx - C.ox) / C.S;
    const Y = ((sy - C.oy) / C.S + z * zf) / Math.max(0.12, C.k);
    return [X * c + Y * s, -X * s + Y * c];
}

/** World depth key along view plane: ascending = back to front for painter's order. */
export function depthKey(C: Camera, x: number, y: number): number {
    return x * Math.sin(C.az) + y * Math.cos(C.az);
}

/** Auto-scale and center camera `C` so world points fit inside (viewW x viewH) with margins. */
export function fitCamera(
    C: Camera,
    pts: readonly Vec3[],
    viewW: number,
    viewH: number,
    padX = 48,
    padY = 34
): Camera {
    const c = Math.cos(C.az);
    const s = Math.sin(C.az);
    const zf = Math.sqrt(Math.max(0.01, 1 - C.k * C.k));

    let minU = 1e9;
    let maxU = -1e9;
    let minV = 1e9;
    let maxV = -1e9;

    for (const [x, y, z] of pts) {
        const u = x * c - y * s;
        const v = (x * s + y * c) * C.k - z * zf;
        if (u < minU) minU = u;
        if (u > maxU) maxU = u;
        if (v < minV) minV = v;
        if (v > maxV) maxV = v;
    }

    const spanU = Math.max(1e-3, maxU - minU);
    const spanV = Math.max(1e-3, maxV - minV);
    const availW = Math.max(60, viewW - padX * 2);
    const availH = Math.max(60, viewH - padY * 2);

    const nextS = Math.min(availW / spanU, availH / spanV);
    C.S = Number.isFinite(nextS) && nextS > 0 ? nextS : 1;
    C.ox = viewW / 2 - C.S * ((minU + maxU) / 2);
    C.oy = viewH / 2 - C.S * ((minV + maxV) / 2);
    return C;
}

export function rrect(u0: number, v0: number, u1: number, v1: number, r: number, n = 4): Ring {
    const radClamped = Math.max(0, Math.min(r, (u1 - u0) / 2, (v1 - v0) / 2));
    const out: Ring = [];
    const corners: [number, number, number][] = [
        [u1 - radClamped, v1 - radClamped, 0],
        [u0 + radClamped, v1 - radClamped, 90],
        [u0 + radClamped, v0 + radClamped, 180],
        [u1 - radClamped, v0 + radClamped, 270],
    ];
    for (const [cu, cv, a0] of corners) {
        for (let k = 0; k <= n; k++) {
            const a = rad(a0 + (90 * k) / n);
            const ca = Math.cos(a);
            const sa = Math.sin(a);
            out.push({ u: cu + radClamped * ca, v: cv + radClamped * sa, nu: ca, nv: sa });
        }
    }
    return out;
}

export function rings(
    x0: number,
    y0: number,
    x1: number,
    y1: number,
    r: number,
    inset: number,
    n = 4
): [Ring, Ring] {
    return [
        rrect(x0, y0, x1, y1, r, n),
        rrect(x0 + inset, y0 + inset, x1 - inset, y1 - inset, Math.max(0.25, r - inset), n),
    ];
}

export function hull(input: readonly Vec2[]): Vec2[] {
    if (input.length <= 2) return input.slice();
    const pts = input.slice().sort((a, b) => a[0] - b[0] || a[1] - b[1]);
    const cross = (o: Vec2, a: Vec2, b: Vec2) =>
        (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]);
    const lo: Vec2[] = [];
    const up: Vec2[] = [];
    for (const p of pts) {
        while (lo.length > 1 && cross(lo[lo.length - 2], lo[lo.length - 1], p) <= 0) lo.pop();
        lo.push(p);
    }
    for (let i = pts.length - 1; i >= 0; i--) {
        const p = pts[i];
        while (up.length > 1 && cross(up[up.length - 2], up[up.length - 1], p) <= 0) up.pop();
        up.push(p);
    }
    lo.pop();
    up.pop();
    return lo.concat(up);
}

export const ringAt = (P: Projector, ring: readonly Sample[], z: number): Vec2[] =>
    ring.map((q) => P(q.u, q.v, z));

export function facingCamera(C: Camera): (q: Sample) => boolean {
    const s = Math.sin(C.az);
    const c = Math.cos(C.az);
    return (q: Sample) => q.nu * s + q.nv * c >= -1e-6;
}

export function runSamples(ring: readonly Sample[], keep: (q: Sample) => boolean): Ring {
    const n = ring.length;
    if (!n) return [];
    let start = -1;
    for (let i = 0; i < n; i++) {
        if (keep(ring[i]) && !keep(ring[(i + n - 1) % n])) {
            start = i;
            break;
        }
    }
    if (start < 0) return keep(ring[0]) ? ring.slice() : [];
    const out: Ring = [];
    for (let k = 0; k < n && keep(ring[(start + k) % n]); k++) {
        out.push(ring[(start + k) % n]);
    }
    return out;
}

export function prism(
    P: Projector,
    front: (q: Sample) => boolean,
    ring: readonly Sample[],
    inner: readonly Sample[] | null | undefined,
    z0: number,
    z1: number
): PrismPaths {
    const topZ = Math.max(z0, z1);
    const botZ = Math.min(z0, z1);
    const topPts = ringAt(P, ring, topZ);
    const botPts = ringAt(P, ring, botZ);
    return {
        sil: poly(hull(topPts.concat(botPts))),
        crease: inner ? open(ringAt(P, runSamples(inner, front), topZ)) : '',
        topLid: poly(topPts),
    };
}

/** Builds seamless annular sector wall fills, boundary strokes, and top lid for 3D Doughnut rendering. */
export function buildSectorGeometry(
    P: Projector,
    C: Camera,
    rIn: number,
    rOut: number,
    a0: number,
    a1: number,
    z0: number,
    z1: number,
    drawStartCut: boolean,
    drawEndCut: boolean
): {
    wallFills: string[];
    wallStrokes: string[];
    topLidFill: string;
    rimStrokes: string[];
    innerCrease: string;
    outerCrease: string;
} {
    const span = Math.max(0.01, a1 - a0);
    const steps = Math.max(8, Math.ceil(span / 0.12));
    const frontX = Math.sin(C.az);
    const frontY = Math.cos(C.az);

    const outerTop: Vec2[] = [];
    const outerBot: Vec2[] = [];
    const innerTop: Vec2[] = [];
    const innerBot: Vec2[] = [];
    const creaseOut: Vec2[] = [];
    const creaseIn: Vec2[] = [];

    const inset = Math.min(2.4, (rOut - rIn) * 0.14);

    for (let i = 0; i <= steps; i++) {
        const a = a0 + (span * i) / steps;
        const ca = Math.cos(a);
        const sa = Math.sin(a);
        outerTop.push(P(rOut * ca, rOut * sa, z1));
        outerBot.push(P(rOut * ca, rOut * sa, z0));
        innerTop.push(P(rIn * ca, rIn * sa, z1));
        innerBot.push(P(rIn * ca, rIn * sa, z0));
        creaseOut.push(P((rOut - inset) * ca, (rOut - inset) * sa, z1));
        creaseIn.push(P((rIn + inset) * ca, (rIn + inset) * sa, z1));
    }

    const midA = (a0 + a1) / 2;
    const midCa = Math.cos(midA);
    const midSa = Math.sin(midA);

    const wallFills: string[] = [];
    const wallStrokes: string[] = [];
    const rimStrokes: string[] = [];

    const outerFacesCam = midCa * frontX + midSa * frontY >= -0.35;
    const innerFacesCam = -midCa * frontX - midSa * frontY >= -0.35 && rIn > 0.5;

    if (outerFacesCam) {
        wallFills.push(poly(outerTop.concat(outerBot.slice().reverse())));
        if (midCa * frontX + midSa * frontY >= -0.08) {
            wallStrokes.push(open(outerBot));
        }
    }

    if (innerFacesCam) {
        wallFills.push(poly(innerTop.concat(innerBot.slice().reverse())));
        if (-midCa * frontX - midSa * frontY >= -0.08) {
            wallStrokes.push(open(innerBot));
        }
    }

    // Continuous top rims (no internal spoke seams between sub-chunks)
    rimStrokes.push(open(outerTop));
    if (rIn > 0.5) {
        rimStrokes.push(open(innerTop));
    }

    // Draw outer silhouette vertical tangent posts where normal turns orthogonal to view
    for (let i = 1; i < steps; i++) {
        const prevA = a0 + (span * (i - 1)) / steps;
        const currA = a0 + (span * i) / steps;
        const dPrev = Math.cos(prevA) * frontX + Math.sin(prevA) * frontY;
        const dCurr = Math.cos(currA) * frontX + Math.sin(currA) * frontY;
        if ((dPrev >= 0 && dCurr < 0) || (dPrev < 0 && dCurr >= 0)) {
            wallStrokes.push(seg(outerTop[i], outerBot[i]));
        }
        const inPrev = -Math.cos(prevA) * frontX - Math.sin(prevA) * frontY;
        const inCurr = -Math.cos(currA) * frontX - Math.sin(currA) * frontY;
        if (rIn > 0.5 && ((inPrev >= 0 && inCurr < 0) || (inPrev < 0 && inCurr >= 0))) {
            wallStrokes.push(seg(innerTop[i], innerBot[i]));
        }
    }

    // Radial wall & edges strictly on real slice boundaries
    if (drawStartCut) {
        const pIn0 = P(rIn * Math.cos(a0), rIn * Math.sin(a0), z0);
        const pOut0 = P(rOut * Math.cos(a0), rOut * Math.sin(a0), z0);
        const pOut1 = P(rOut * Math.cos(a0), rOut * Math.sin(a0), z1);
        const pIn1 = P(rIn * Math.cos(a0), rIn * Math.sin(a0), z1);
        const n0x = Math.sin(a0);
        const n0y = -Math.cos(a0);
        if (n0x * frontX + n0y * frontY >= -0.15) {
            wallFills.push(poly([pIn0, pOut0, pOut1, pIn1]));
            wallStrokes.push(seg(pIn0, pOut0), seg(pOut0, pOut1), seg(pIn0, pIn1));
        }
        rimStrokes.push(seg(pIn1, pOut1));
    }

    if (drawEndCut) {
        const pIn0 = P(rIn * Math.cos(a1), rIn * Math.sin(a1), z0);
        const pOut0 = P(rOut * Math.cos(a1), rOut * Math.sin(a1), z0);
        const pOut1 = P(rOut * Math.cos(a1), rOut * Math.sin(a1), z1);
        const pIn1 = P(rIn * Math.cos(a1), rIn * Math.sin(a1), z1);
        const n1x = -Math.sin(a1);
        const n1y = Math.cos(a1);
        if (n1x * frontX + n1y * frontY >= -0.15) {
            wallFills.push(poly([pIn0, pOut0, pOut1, pIn1]));
            wallStrokes.push(seg(pIn0, pOut0), seg(pOut0, pOut1), seg(pIn0, pIn1));
        }
        rimStrokes.push(seg(pIn1, pOut1));
    }

    const topLidFill = poly(outerTop.concat(innerTop.slice().reverse()));

    return {
        wallFills,
        wallStrokes,
        topLidFill,
        rimStrokes,
        outerCrease: open(creaseOut),
        innerCrease: open(creaseIn),
    };
}

