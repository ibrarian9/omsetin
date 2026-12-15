import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import pino from 'pino';
import { Browsers } from '@whiskeysockets/baileys';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

export const ROOT_DIR = path.resolve(__dirname, '..', '..');

function loadEnvOverrides() {
    const envPath = path.join(ROOT_DIR, '.env');
    if (!fs.existsSync(envPath)) return;
    const raw = fs.readFileSync(envPath, 'utf8');
    for (const line of raw.split(/\r?\n/)) {
        const trimmed = line.trim();
        if (!trimmed || trimmed.startsWith('#')) continue;
        const eqIdx = trimmed.indexOf('=');
        if (eqIdx === -1) continue;
        const key = trimmed.slice(0, eqIdx).trim();
        if (!key.startsWith('WA_BRIDGE_') && key !== 'APP_ENV') continue;
        if (process.env[key] !== undefined && process.env[key] !== '') continue;
        let val = trimmed.slice(eqIdx + 1).trim();
        if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
            val = val.slice(1, -1);
        }
        process.env[key] = val;
    }
}

loadEnvOverrides();

const INSECURE_DEFAULT_SECRET = 'omsetin-local-wa-bridge-secret';
const IS_PRODUCTION =
    String(process.env.NODE_ENV || process.env.APP_ENV || '')
        .trim()
        .toLowerCase() === 'production';

function resolveBridgeSecret() {
    const raw = String(process.env.WA_BRIDGE_SECRET || '').trim();
    if (IS_PRODUCTION) {
        if (!raw || raw === INSECURE_DEFAULT_SECRET || raw.length < 16) {
            throw new Error(
                '[wa-bridge] WA_BRIDGE_SECRET wajib disetel (minimal 16 karakter & bukan nilai default) pada environment production.'
            );
        }
        return raw;
    }
    if (!raw) {
        console.warn('[wa-bridge] WA_BRIDGE_SECRET belum disetel; memakai secret dev lokal.');
        return INSECURE_DEFAULT_SECRET;
    }
    return raw;
}

export const HOST = process.env.WA_BRIDGE_HOST || '127.0.0.1';
export const PORT = Number(process.env.WA_BRIDGE_PORT || 3100);
export const SECRET = resolveBridgeSecret();
export const TIMEZONE = process.env.WA_BRIDGE_TIMEZONE || 'Asia/Jakarta';
export const RETENTION_DAYS = Math.max(1, Number(process.env.WA_BRIDGE_RETENTION_DAYS || 365));
export const SYNC_FULL_HISTORY = process.env.WA_BRIDGE_SYNC_FULL_HISTORY !== 'false';
export const BRIDGE_VERSION = 6;

export const SESSIONS_ROOT = process.env.WA_BRIDGE_SESSIONS_DIR
    ? path.resolve(process.env.WA_BRIDGE_SESSIONS_DIR)
    : path.join(ROOT_DIR, 'storage', 'app', 'wa-sessions');
export const MESSAGES_ROOT = process.env.WA_BRIDGE_MESSAGES_DIR
    ? path.resolve(process.env.WA_BRIDGE_MESSAGES_DIR)
    : path.join(ROOT_DIR, 'storage', 'app', 'wa-messages');
export const DATABASES_ROOT = process.env.WA_BRIDGE_DATABASES_DIR
    ? path.resolve(process.env.WA_BRIDGE_DATABASES_DIR)
    : path.join(ROOT_DIR, 'storage', 'app', 'wa-databases');
export const BRIDGE_LOG_FILE = path.join(ROOT_DIR, 'storage', 'logs', 'wa-bridge.log');

fs.mkdirSync(SESSIONS_ROOT, { recursive: true });
fs.mkdirSync(MESSAGES_ROOT, { recursive: true });
fs.mkdirSync(DATABASES_ROOT, { recursive: true });
fs.mkdirSync(path.dirname(BRIDGE_LOG_FILE), { recursive: true });

const ISO_PARTS_FORMATTER = new Intl.DateTimeFormat('en-CA', {
    timeZone: TIMEZONE,
    timeZoneName: 'longOffset',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

/**
 * Format a Date/epoch into an ISO-8601 string anchored in `TIMEZONE` (e.g. +07:00 WIB).
 */
export function formatIsoTz(input = Date.now()) {
    const d = input instanceof Date ? input : new Date(input);
    const safeDate = Number.isNaN(d.getTime()) ? new Date() : d;
    const parts = Object.fromEntries(ISO_PARTS_FORMATTER.formatToParts(safeDate).map((p) => [p.type, p.value]));
    const rawOffset = String(parts.timeZoneName || 'GMT+07:00').replace(/^GMT/, '');
    const offset = /^[+-]\d{2}:\d{2}$/.test(rawOffset) ? rawOffset : '+00:00';
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}${offset}`;
}

/**
 * Resolve numeric timezone offset string (`+07:00`) for `TIMEZONE` so midnight parsing is timezone-accurate.
 */
export function tzOffsetSuffix(input = Date.now()) {
    const iso = formatIsoTz(input);
    return iso.slice(-6);
}

/**
 * Append diagnostic WA lifecycle events (no message body or secrets) to disk and stdout.
 */
export function bridgeLog(sessionKey, event, details = null) {
    const ts = formatIsoTz();
    const detailStr = details ? ` ${typeof details === 'string' ? details : JSON.stringify(details)}` : '';
    const line = `[${ts}] [${sessionKey}] ${event}${detailStr}`;
    console.log(line);
    try {
        fs.appendFileSync(BRIDGE_LOG_FILE, `${line}\n`, 'utf8');
    } catch {
        // ignore non-fatal log write failure
    }
}

const BROWSER_PROFILES = {
    'macos-chrome': () => Browsers.macOS('Chrome'),
    'ubuntu-chrome': () => Browsers.ubuntu('Chrome'),
    'windows-chrome': () => Browsers.windows('Chrome'),
    'macos-safari': () => Browsers.macOS('Safari'),
    'ubuntu-desktop': () => Browsers.ubuntu('Desktop'),
    'windows-desktop': () => Browsers.windows('Desktop'),
};

export function resolveBrowserProfile() {
    const key = String(process.env.WA_BRIDGE_BROWSER || 'macos-chrome').trim().toLowerCase();
    return (BROWSER_PROFILES[key] || BROWSER_PROFILES['macos-chrome'])();
}

function summarizeNodeChildren(node) {
    if (!Array.isArray(node?.content)) return [];
    return node.content
        .filter((child) => child && typeof child.tag === 'string')
        .map((child) => {
            const code = child.attrs?.code ? `:${child.attrs.code}` : '';
            return `${child.tag}${code}`;
        });
}

export function inspectPrePairingFrame(state, authState, frame) {
    if (!frame || typeof frame !== 'object' || frame instanceof Uint8Array || !frame.tag) {
        return;
    }

    const tag = frame.tag;
    const attrs = frame.attrs || {};
    const children = summarizeNodeChildren(frame);
    const isPaired = Boolean(authState?.creds?.me);

    if (tag === 'notification') {
        bridgeLog(state.sessionKey, 'rx notification', {
            type: attrs.type || null,
            id: attrs.id || null,
            from: attrs.from || null,
            children,
        });
        return;
    }

    if (tag === 'iq') {
        const hasPasskey = children.some((c) => c.toLowerCase().includes('passkey') || c.toLowerCase().includes('crsc'));
        if (hasPasskey) {
            state.pairingBlocker = {
                code: 'passkey',
                message: 'Akun WA Business ini meminta verifikasi Passkey saat tautan QR. Coba nonaktifkan Passkey di setelan WA HP, pakai nomor WA lain, atau gunakan Upload .txt.',
            };
            bridgeLog(state.sessionKey, 'rx passkey challenge', { id: attrs.id || null, type: attrs.type || null, xmlns: attrs.xmlns || null, children });
            return;
        }

        if (children.includes('pair-success')) {
            const pairNode = Array.isArray(frame.content)
                ? frame.content.find((c) => c?.tag === 'pair-success')
                : null;
            const pairChildren = summarizeNodeChildren(pairNode);
            state.pairingSeenSuccess = true;
            bridgeLog(state.sessionKey, 'rx pair-success', {
                hasEncryptionMeta: pairChildren.includes('encryption-metadata'),
                children: pairChildren,
            });
            return;
        }

        if (!isPaired && (children.length > 0 || attrs.type === 'error' || attrs.type === 'set')) {
            const filtered = children.filter((c) => c !== 'pair-device');
            if (filtered.length > 0 || attrs.type === 'error' || attrs.type === 'set') {
                bridgeLog(state.sessionKey, 'rx pre-pair iq', {
                    type: attrs.type || null,
                    xmlns: attrs.xmlns || null,
                    children: filtered,
                });
            }
        }
        return;
    }

    if (tag === 'stream:error' || tag === 'failure') {
        const firstChild = Array.isArray(frame.content) ? frame.content[0] : null;
        const rawCode = Number(firstChild?.attrs?.code || attrs.code || attrs.reason || 0) || null;
        bridgeLog(state.sessionKey, `rx ${tag}`, {
            code: rawCode,
            reason: firstChild?.tag || attrs.reason || null,
            location: attrs.location || null,
            children,
        });
        if (rawCode === 516) {
            state.pairingBlocker = {
                code: '516',
                message: 'WA Business di HP menolak tautan perangkat (error 516). Coba hubungkan pakai nomor WA lain atau gunakan fitur Upload .txt / Tempel Teks.',
            };
        }
        return;
    }

    if (!isPaired && tag !== 'ib') {
        bridgeLog(state.sessionKey, `rx pre-pair ${tag}`, { attrs, children });
    }
}

const pinoStream = {
    write(raw) {
        try {
            const entry = JSON.parse(raw);
            const lvl = Number(entry?.level || 30);
            const msg = String(entry?.msg || '');
            if (lvl >= 40) {
                bridgeLog('baileys', `level-${lvl}`, { msg, err: entry?.error?.message || entry?.err?.message || undefined });
            } else if (/pairing|adv secret|connection errored|connected to WA|not logged in/i.test(msg)) {
                bridgeLog('baileys', 'info', { msg, trace: entry?.trace ? String(entry.trace).split('\n')[0] : undefined });
            }
        } catch {
            // ignore non-json log lines
        }
    },
};

export const logger = pino({ level: process.env.WA_BRIDGE_LOG_LEVEL || 'info' }, pinoStream);

