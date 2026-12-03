import http from 'node:http';
import fs from 'node:fs';
import fsp from 'node:fs/promises';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import QRCode from 'qrcode';
import pino from 'pino';
import { Boom } from '@hapi/boom';
import makeWASocket, {
    Browsers,
    DisconnectReason,
    extractMessageContent,
    fetchLatestBaileysVersion,
    fetchLatestWaWebVersion,
    jidDecode,
    jidNormalizedUser,
    makeCacheableSignalKeyStore,
    proto,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '..');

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
        if (!key.startsWith('WA_BRIDGE_')) continue;
        if (process.env[key] !== undefined && process.env[key] !== '') continue;
        let val = trimmed.slice(eqIdx + 1).trim();
        if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
            val = val.slice(1, -1);
        }
        process.env[key] = val;
    }
}

loadEnvOverrides();

const HOST = process.env.WA_BRIDGE_HOST || '127.0.0.1';
const PORT = Number(process.env.WA_BRIDGE_PORT || 3100);
const SECRET = process.env.WA_BRIDGE_SECRET || 'omsetin-local-wa-bridge-secret';
const TIMEZONE = process.env.WA_BRIDGE_TIMEZONE || 'Asia/Jakarta';
const RETENTION_DAYS = Math.max(1, Number(process.env.WA_BRIDGE_RETENTION_DAYS || 365));
const SYNC_FULL_HISTORY = process.env.WA_BRIDGE_SYNC_FULL_HISTORY !== 'false';
const BRIDGE_VERSION = 5;

const SESSIONS_ROOT = path.join(ROOT_DIR, 'storage', 'app', 'wa-sessions');
const MESSAGES_ROOT = path.join(ROOT_DIR, 'storage', 'app', 'wa-messages');
const BRIDGE_LOG_FILE = path.join(ROOT_DIR, 'storage', 'logs', 'wa-bridge.log');

fs.mkdirSync(SESSIONS_ROOT, { recursive: true });
fs.mkdirSync(MESSAGES_ROOT, { recursive: true });
fs.mkdirSync(path.dirname(BRIDGE_LOG_FILE), { recursive: true });

/**
 * Append diagnostic WA lifecycle events (no message body/secrets) to disk + stdout.
 */
function bridgeLog(sessionKey, event, details = null) {
    const ts = new Date().toISOString();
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

function resolveBrowserProfile() {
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

function inspectPrePairingFrame(state, authState, frame) {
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

const logger = pino({ level: process.env.WA_BRIDGE_LOG_LEVEL || 'info' }, pinoStream);

const dateFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

const timeFormatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: TIMEZONE,
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
});

function formatDateTz(unixSec) {
    return dateFormatter.format(new Date(unixSec * 1000));
}

function formatTimeTz(unixSec) {
    return timeFormatter.format(new Date(unixSec * 1000));
}

function todayDateTz() {
    return dateFormatter.format(new Date());
}

function isValidSessionKey(key) {
    return typeof key === 'string' && /^[a-zA-Z0-9_-]{2,64}$/.test(key);
}

function isValidDateString(str) {
    return typeof str === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(str);
}

function normalizePhone(raw) {
    const digits = String(raw || '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    let normalized = digits;
    if (normalized.startsWith('0')) {
        normalized = '62' + normalized.slice(1);
    } else if (!normalized.startsWith('62') && normalized.length >= 8 && normalized.length <= 13 && normalized.startsWith('8')) {
        normalized = '62' + normalized;
    }
    if (normalized.length < 8 || normalized.length > 16) return '';
    return normalized;
}

function phoneFromJid(jid) {
    if (!jid) return '';
    const dec = jidDecode(jid);
    if (!dec || !dec.user) return '';
    if (dec.server === 's.whatsapp.net' || dec.server === 'c.us' || dec.server === 'hosted') {
        return normalizePhone(dec.user);
    }
    return '';
}

function isIgnoredChatJid(jid) {
    if (!jid || typeof jid !== 'string') return true;
    const lower = jid.toLowerCase();
    return (
        lower === 'status@broadcast' ||
        lower.endsWith('@g.us') ||
        lower.endsWith('@broadcast') ||
        lower.endsWith('@newsletter')
    );
}

function unwrapTimestampSeconds(rawTs) {
    if (!rawTs) return Math.floor(Date.now() / 1000);
    if (typeof rawTs === 'number') return rawTs > 1e12 ? Math.floor(rawTs / 1000) : rawTs;
    if (typeof rawTs === 'bigint') return Number(rawTs);
    if (typeof rawTs === 'object' && typeof rawTs.toNumber === 'function') {
        return rawTs.toNumber();
    }
    if (typeof rawTs === 'object' && typeof rawTs.low === 'number') {
        return rawTs.low;
    }
    const parsed = Number(rawTs);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : Math.floor(Date.now() / 1000);
}

function unwrapTextPayload(rawMessage) {
    if (!rawMessage || typeof rawMessage !== 'object') return null;
    if (rawMessage.deviceSentMessage?.message) return unwrapTextPayload(rawMessage.deviceSentMessage.message);
    if (rawMessage.ephemeralMessage?.message) return unwrapTextPayload(rawMessage.ephemeralMessage.message);
    if (rawMessage.viewOnceMessage?.message) return unwrapTextPayload(rawMessage.viewOnceMessage.message);
    if (rawMessage.viewOnceMessageV2?.message) return unwrapTextPayload(rawMessage.viewOnceMessageV2.message);
    if (rawMessage.documentWithCaptionMessage?.message) return unwrapTextPayload(rawMessage.documentWithCaptionMessage.message);
    if (rawMessage.editedMessage?.message) return unwrapTextPayload(rawMessage.editedMessage.message);
    if (rawMessage.protocolMessage?.editedMessage) return unwrapTextPayload(rawMessage.protocolMessage.editedMessage);
    return extractMessageContent(rawMessage) || rawMessage;
}

function appendAdTitleIfAny(text, contextInfo) {
    const clean = String(text || '').trim();
    if (!clean) return null;
    const adTitle = contextInfo?.externalAdReply?.title?.trim();
    return adTitle ? `[Ad: ${adTitle}] ${clean}` : clean;
}

function extractTextOnly(rawMessage, depth = 0) {
    if (!rawMessage || depth > 5) return null;
    const content = unwrapTextPayload(rawMessage);
    if (!content) return null;

    if (content.editedMessage?.message) {
        return extractTextOnly(content.editedMessage.message, depth + 1);
    }
    if (typeof content.conversation === 'string' && content.conversation.trim() !== '') {
        return content.conversation.trim();
    }
    if (typeof content.extendedTextMessage?.text === 'string' && content.extendedTextMessage.text.trim() !== '') {
        return appendAdTitleIfAny(content.extendedTextMessage.text, content.extendedTextMessage.contextInfo);
    }
    if (typeof content.imageMessage?.caption === 'string' && content.imageMessage.caption.trim() !== '') {
        return appendAdTitleIfAny(content.imageMessage.caption, content.imageMessage.contextInfo);
    }
    if (typeof content.videoMessage?.caption === 'string' && content.videoMessage.caption.trim() !== '') {
        return appendAdTitleIfAny(content.videoMessage.caption, content.videoMessage.contextInfo);
    }
    if (typeof content.documentMessage?.caption === 'string' && content.documentMessage.caption.trim() !== '') {
        return appendAdTitleIfAny(content.documentMessage.caption, content.documentMessage.contextInfo);
    }
    if (typeof content.buttonsResponseMessage?.selectedDisplayText === 'string' && content.buttonsResponseMessage.selectedDisplayText.trim() !== '') {
        return content.buttonsResponseMessage.selectedDisplayText.trim();
    }
    if (typeof content.templateButtonReplyMessage?.selectedDisplayText === 'string' && content.templateButtonReplyMessage.selectedDisplayText.trim() !== '') {
        return content.templateButtonReplyMessage.selectedDisplayText.trim();
    }
    if (typeof content.listResponseMessage?.title === 'string' && content.listResponseMessage.title.trim() !== '') {
        const desc = content.listResponseMessage.description?.trim();
        return desc ? `${content.listResponseMessage.title.trim()} — ${desc}` : content.listResponseMessage.title.trim();
    }
    if (content.interactiveMessage?.body?.text || content.interactiveMessage?.header?.title) {
        const parts = [
            content.interactiveMessage?.header?.title?.trim(),
            content.interactiveMessage?.body?.text?.trim(),
            content.interactiveMessage?.footer?.text?.trim(),
        ].filter(Boolean);
        if (parts.length > 0) return parts.join(' — ');
    }
    if (typeof content.interactiveResponseMessage?.body?.text === 'string' && content.interactiveResponseMessage.body.text.trim() !== '') {
        return content.interactiveResponseMessage.body.text.trim();
    }
    return null;
}

class SessionManager {
    constructor() {
        this.sessions = new Map();
        this.cachedWaVersion = null;
        this.cachedWaVersionAt = 0;
    }

    getOrCreateState(sessionKey) {
        if (!this.sessions.has(sessionKey)) {
            const authDir = path.join(SESSIONS_ROOT, sessionKey);
            const msgDir = path.join(MESSAGES_ROOT, sessionKey);
            fs.mkdirSync(authDir, { recursive: true });
            fs.mkdirSync(msgDir, { recursive: true });

            const state = {
                sessionKey,
                authDir,
                msgDir,
                sock: null,
                status: 'disconnected',
                qrText: null,
                qrDataUrl: null,
                csPhone: '',
                csName: '',
                lastConnectedAt: null,
                lastSyncedAt: null,
                lastError: null,
                reconnectAttempts: 0,
                qrAutoRetries: 0,
                qrGenerationCount: 0,
                pairingBlocker: null,
                pairingSeenSuccess: false,
                connectToken: 0,
                reconnectTimer: null,
                connectPromise: null,
                contacts: new Map(), // jid -> { name, phoneNumber, lid }
                oldestByChat: new Map(), // jid -> { key, ts }
                seenIdsByDate: new Map(), // YYYY-MM-DD -> Set<string>
                writeQueue: Promise.resolve(),
                contactsSaveTimer: null,
                oldestSaveTimer: null,
            };

            this.loadMetadataSync(state);
            this.sessions.set(sessionKey, state);
        }
        return this.sessions.get(sessionKey);
    }

    loadMetadataSync(state) {
        const metaFile = path.join(state.msgDir, 'meta.json');
        if (fs.existsSync(metaFile)) {
            try {
                const meta = JSON.parse(fs.readFileSync(metaFile, 'utf8'));
                state.csPhone = meta.csPhone || '';
                state.csName = meta.csName || '';
                state.lastConnectedAt = meta.lastConnectedAt || null;
                state.lastSyncedAt = meta.lastSyncedAt || null;
            } catch {
                // ignore malformed meta cache
            }
        }

        const contactsFile = path.join(state.msgDir, 'contacts.json');
        if (fs.existsSync(contactsFile)) {
            try {
                const entries = JSON.parse(fs.readFileSync(contactsFile, 'utf8'));
                if (Array.isArray(entries)) {
                    for (const item of entries) {
                        if (item?.jid) {
                            state.contacts.set(item.jid, {
                                name: item.name || '',
                                phoneNumber: item.phoneNumber || '',
                                lid: item.lid || '',
                            });
                        }
                    }
                }
            } catch {
                // ignore malformed contacts cache
            }
        }

        const chatsIndexFile = path.join(state.msgDir, 'chats-index.json');
        if (fs.existsSync(chatsIndexFile)) {
            try {
                const entries = JSON.parse(fs.readFileSync(chatsIndexFile, 'utf8'));
                if (Array.isArray(entries)) {
                    for (const item of entries) {
                        if (item?.jid && item?.key && Number.isFinite(item?.ts)) {
                            state.oldestByChat.set(item.jid, { key: item.key, ts: item.ts });
                        }
                    }
                }
            } catch {
                // ignore malformed chats index cache
            }
        }
    }

    persistMeta(state) {
        const metaFile = path.join(state.msgDir, 'meta.json');
        const payload = {
            csPhone: state.csPhone,
            csName: state.csName,
            lastConnectedAt: state.lastConnectedAt,
            lastSyncedAt: state.lastSyncedAt,
        };
        fsp.writeFile(metaFile, JSON.stringify(payload, null, 2)).catch(() => {});
    }

    scheduleSaveContacts(state) {
        if (state.contactsSaveTimer) return;
        state.contactsSaveTimer = setTimeout(() => {
            state.contactsSaveTimer = null;
            const contactsFile = path.join(state.msgDir, 'contacts.json');
            const arr = [];
            for (const [jid, info] of state.contacts.entries()) {
                arr.push({ jid, ...info });
            }
            fsp.writeFile(contactsFile, JSON.stringify(arr.slice(-20000))).catch(() => {});
        }, 1500);
    }

    scheduleSaveOldestIndex(state) {
        if (state.oldestSaveTimer) return;
        state.oldestSaveTimer = setTimeout(() => {
            state.oldestSaveTimer = null;
            const indexFile = path.join(state.msgDir, 'chats-index.json');
            const arr = [];
            for (const [jid, info] of state.oldestByChat.entries()) {
                arr.push({ jid, key: info.key, ts: info.ts });
            }
            fsp.writeFile(indexFile, JSON.stringify(arr.slice(-5000))).catch(() => {});
        }, 2000);
    }

    trackOldestChatMessage(state, jid, msgKey, ts) {
        if (!jid || !msgKey?.id || !ts) return;
        const current = state.oldestByChat.get(jid);
        if (!current || ts < current.ts) {
            state.oldestByChat.set(jid, {
                key: {
                    remoteJid: msgKey.remoteJid || jid,
                    fromMe: Boolean(msgKey.fromMe),
                    id: msgKey.id,
                    ...(msgKey.participant ? { participant: msgKey.participant } : {}),
                },
                ts,
            });
            this.scheduleSaveOldestIndex(state);
        }
    }

    getSeenSet(state, dateStr) {
        if (state.seenIdsByDate.has(dateStr)) {
            return state.seenIdsByDate.get(dateStr);
        }
        const seen = new Set();
        const filePath = path.join(state.msgDir, `${dateStr}.jsonl`);
        if (fs.existsSync(filePath)) {
            try {
                const content = fs.readFileSync(filePath, 'utf8');
                for (const line of content.split('\n')) {
                    if (!line.trim()) continue;
                    try {
                        const row = JSON.parse(line);
                        if (row?.id) seen.add(row.id);
                    } catch {
                        // ignore partial line
                    }
                }
            } catch {
                // ignore read error
            }
        }
        if (state.seenIdsByDate.size > 5) {
            const firstKey = state.seenIdsByDate.keys().next().value;
            if (firstKey) state.seenIdsByDate.delete(firstKey);
        }
        state.seenIdsByDate.set(dateStr, seen);
        return seen;
    }

    async appendTextMessages(state, items) {
        if (!items.length) return 0;
        let added = 0;

        state.writeQueue = state.writeQueue.then(async () => {
            const byDate = new Map();
            for (const item of items) {
                const seen = this.getSeenSet(state, item.date);
                const dedupKey = `${item.jid}|${item.id}`;
                if (seen.has(dedupKey)) continue;
                seen.add(dedupKey);
                if (!byDate.has(item.date)) byDate.set(item.date, []);
                byDate.get(item.date).push(JSON.stringify({ ...item, id: dedupKey }));
                added += 1;
            }

            for (const [dateStr, lines] of byDate.entries()) {
                const filePath = path.join(state.msgDir, `${dateStr}.jsonl`);
                await fsp.appendFile(filePath, lines.join('\n') + '\n', 'utf8');
            }
        }).catch(() => {});

        await state.writeQueue;
        return added;
    }

    upsertContactInfo(state, contact) {
        if (!contact?.id) return;
        const jid = jidNormalizedUser(contact.id) || contact.id;
        if (isIgnoredChatJid(jid)) return;
        const prev = state.contacts.get(jid) || { name: '', phoneNumber: '', lid: '' };
        const nextName = contact.name || contact.notify || contact.verifiedName || prev.name || '';
        const nextPhone = normalizePhone(contact.phoneNumber) || phoneFromJid(jid) || prev.phoneNumber || '';
        const nextLid = contact.lid || (jid.endsWith('@lid') ? jid : prev.lid) || '';
        state.contacts.set(jid, {
            name: nextName,
            phoneNumber: nextPhone,
            lid: nextLid,
        });
        if (nextLid && nextPhone && nextLid !== jid) {
            const prevLid = state.contacts.get(nextLid) || { name: '', phoneNumber: '', lid: nextLid };
            state.contacts.set(nextLid, {
                name: nextName || prevLid.name,
                phoneNumber: nextPhone,
                lid: nextLid,
            });
        }
        this.scheduleSaveContacts(state);
    }

    async resolvePhoneForMessage(state, msg, jid) {
        const directPhone = phoneFromJid(jid);
        if (directPhone) return directPhone;

        const altJid = msg.key?.remoteJidAlt || msg.key?.participantAlt || '';
        const altPhone = phoneFromJid(altJid);
        if (altPhone) {
            this.upsertContactInfo(state, { id: jid, phoneNumber: altPhone, lid: jid.endsWith('@lid') ? jid : '' });
            return altPhone;
        }

        const cached = state.contacts.get(jid);
        if (cached?.phoneNumber) return cached.phoneNumber;

        if (jid.endsWith('@lid') && state.sock?.signalRepository?.lidMapping?.getPNForLID) {
            try {
                const pnJid = await state.sock.signalRepository.lidMapping.getPNForLID(jid);
                const resolved = phoneFromJid(pnJid);
                if (resolved) {
                    this.upsertContactInfo(state, { id: jid, phoneNumber: resolved, lid: jid });
                    return resolved;
                }
            } catch {
                // ignore mapping lookup miss
            }
        }
        return '';
    }

    async ingestMessages(state, rawMessages, updateTimestamp = false) {
        if (!Array.isArray(rawMessages) || rawMessages.length === 0) return;

        const today = todayDateTz();
        const cutoffEpoch = Math.floor(Date.now() / 1000) - RETENTION_DAYS * 86400;
        const parsedBatch = [];

        for (const msg of rawMessages) {
            try {
                if (!msg?.key?.remoteJid || !msg?.message) continue;
                const rawJid = msg.key.remoteJid;
                if (isIgnoredChatJid(rawJid)) continue;
                const jid = jidNormalizedUser(rawJid) || rawJid;

                const ts = unwrapTimestampSeconds(msg.messageTimestamp);
                if (ts < cutoffEpoch) continue;

                this.trackOldestChatMessage(state, jid, msg.key, ts);

                const text = extractTextOnly(msg.message);
                if (!text) continue;

                const phone = await this.resolvePhoneForMessage(state, msg, jid);
                if (!msg.key.fromMe && msg.pushName) {
                    this.upsertContactInfo(state, { id: jid, name: msg.pushName, phoneNumber: phone });
                }

                const contact = state.contacts.get(jid);
                const dateStr = formatDateTz(ts);
                parsedBatch.push({
                    id: msg.key.id || `${ts}-${Math.random().toString(36).slice(2, 8)}`,
                    jid,
                    phone,
                    name: contact?.name || (!msg.key.fromMe ? msg.pushName || '' : ''),
                    fromMe: Boolean(msg.key.fromMe),
                    ts,
                    time: formatTimeTz(ts),
                    date: dateStr,
                    text,
                });
            } catch {
                // skip malformed individual message
            }
        }

        if (parsedBatch.length > 0) {
            await this.appendTextMessages(state, parsedBatch);
            if (updateTimestamp) {
                state.lastSyncedAt = new Date().toISOString();
                this.persistMeta(state);
            }
        }
    }

    async connect(sessionKey, options = {}) {
        const state = this.getOrCreateState(sessionKey);
        const forceQr = Boolean(options?.forceQr);
        const isAutoRetry = Boolean(options?.isAutoRetry);

        if (!isAutoRetry) {
            state.reconnectAttempts = 0;
            state.qrAutoRetries = 0;
        }

        if (state.connectPromise && !forceQr) {
            return state.connectPromise;
        }
        if (state.status === 'connected' && state.sock && !forceQr) {
            return this.buildStatusPayload(state);
        }

        state.connectPromise = this._connectImpl(state, { forceQr }).finally(() => {
            state.connectPromise = null;
        });
        return state.connectPromise;
    }

    async _resolveWaVersionFast() {
        const sixHoursMs = 6 * 3600 * 1000;
        if (this.cachedWaVersion && Date.now() - this.cachedWaVersionAt < sixHoursMs) {
            return this.cachedWaVersion;
        }
        try {
            // Utamakan versi live WA Web (sw.js) karena fetchLatestBaileysVersion() bisa tertinggal
            const live = await Promise.race([
                fetchLatestWaWebVersion({ signal: AbortSignal.timeout(3500) }),
                new Promise((_, reject) => setTimeout(() => reject(new Error('wa_web_version_timeout')), 4000)),
            ]);
            if (live?.isLatest && Array.isArray(live.version) && live.version.length === 3) {
                this.cachedWaVersion = live.version;
                this.cachedWaVersionAt = Date.now();
                console.log(`[wa-bridge] resolved live WA Web version=${live.version.join('.')}`);
                return this.cachedWaVersion;
            }
        } catch {
            // Lanjut ke fallback versi Baileys bila sw.js lambat/offline
        }
        try {
            const fallback = await Promise.race([
                fetchLatestBaileysVersion(),
                new Promise((_, reject) => setTimeout(() => reject(new Error('wa_version_timeout')), 2000)),
            ]);
            if (Array.isArray(fallback?.version) && fallback.version.length === 3) {
                if (!fallback?.error) {
                    this.cachedWaVersion = fallback.version;
                    this.cachedWaVersionAt = Date.now();
                }
                console.log(`[wa-bridge] using fallback WA version=${fallback.version.join('.')}`);
                return fallback.version;
            }
        } catch {
            // Gunakan versi bawaan Baileys atau cache lama bila kedua endpoint lambat/offline
        }
        return this.cachedWaVersion;
    }

    async _connectImpl(state, options = {}) {
        const forceQr = Boolean(options?.forceQr);
        const myToken = (state.connectToken = (state.connectToken || 0) + 1);

        if (state.reconnectTimer) {
            clearTimeout(state.reconnectTimer);
            state.reconnectTimer = null;
        }

        if (state.sock) {
            try {
                state.sock.ev.removeAllListeners();
                state.sock.end(undefined);
            } catch {
                // ignore
            }
            state.sock = null;
        }

        if (forceQr) {
            await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
            fs.mkdirSync(state.authDir, { recursive: true });
            state.reconnectAttempts = 0;
            state.qrAutoRetries = 0;
        }

        state.status = 'connecting';
        state.lastError = null;
        state.qrText = null;
        state.qrDataUrl = null;
        state.pairingBlocker = null;
        state.pairingSeenSuccess = false;
        state.qrGenerationCount = 0;

        const waVersion = await this._resolveWaVersionFast();
        if (state.connectToken !== myToken) {
            return this.buildStatusPayload(state);
        }

        const browserProfile = resolveBrowserProfile();
        bridgeLog(state.sessionKey, 'connect start', {
            forceQr,
            version: waVersion ? waVersion.join('.') : 'default',
            browser: browserProfile,
            syncFullHistory: SYNC_FULL_HISTORY,
        });

        const { state: authState, saveCreds } = await useMultiFileAuthState(state.authDir);

        const sock = makeWASocket({
            auth: {
                creds: authState.creds,
                keys: makeCacheableSignalKeyStore(authState.keys, logger),
            },
            ...(waVersion ? { version: waVersion } : {}),
            browser: browserProfile,
            countryCode: 'ID',
            logger,
            printQRInTerminal: false,
            syncFullHistory: SYNC_FULL_HISTORY,
            shouldSyncHistoryMessage: ({ syncType }) =>
                SYNC_FULL_HISTORY || syncType !== proto.HistorySync.HistorySyncType.FULL,
            markOnlineOnConnect: false,
            connectTimeoutMs: 20000,
            qrTimeout: 60000,
            getMessage: async () => undefined,
        });

        state.sock = sock;
        if (sock?.ws && typeof sock.ws.on === 'function') {
            sock.ws.on('frame', (frame) => inspectPrePairingFrame(state, authState, frame));
        }

        sock.ev.process(async (events) => {
            if (events['creds.update']) {
                await saveCreds().catch(() => {});
            }

            if (state.sock !== sock) {
                return;
            }

            if (events['connection.update']) {
                const { connection, lastDisconnect, qr, isNewLogin } = events['connection.update'];

                if (isNewLogin) {
                    state.status = 'connecting';
                    state.qrText = null;
                    state.qrDataUrl = null;
                    state.lastError = null;
                    state.reconnectAttempts = 0;
                    state.qrAutoRetries = 0;
                    bridgeLog(state.sessionKey, 'QR ter-scan (pairing terdeteksi)');
                }

                if (qr) {
                    state.qrText = qr;
                    state.qrGenerationCount = (state.qrGenerationCount || 0) + 1;
                    state.lastError = null;
                    try {
                        state.qrDataUrl = await QRCode.toDataURL(qr, { width: 280, margin: 2 });
                    } catch {
                        state.qrDataUrl = null;
                    }
                    state.status = 'qr';
                    bridgeLog(state.sessionKey, `QR siap #${state.qrGenerationCount}`);
                }

                if (connection === 'open') {
                    state.status = 'connected';
                    state.qrText = null;
                    state.qrDataUrl = null;
                    state.reconnectAttempts = 0;
                    state.qrAutoRetries = 0;
                    state.pairingBlocker = null;
                    state.lastError = null;
                    state.lastConnectedAt = new Date().toISOString();
                    state.lastSyncedAt = state.lastConnectedAt;

                    const me = sock.user || authState.creds?.me;
                    const resolvedCsPhone =
                        normalizePhone(me?.phoneNumber) ||
                        phoneFromJid(me?.id) ||
                        normalizePhone(me?.id?.split(':')[0]?.split('@')[0]) ||
                        state.csPhone;
                    state.csPhone = resolvedCsPhone;
                    state.csName = me?.name || state.csName || '';
                    await saveCreds().catch(() => {});
                    this.persistMeta(state);
                    bridgeLog(state.sessionKey, 'connected', { phone: state.csPhone || 'unknown' });
                }

                if (connection === 'close') {
                    const statusCode =
                        lastDisconnect?.error instanceof Boom
                            ? lastDisconnect.error.output?.statusCode
                            : lastDisconnect?.error?.output?.statusCode;

                    const errMessage = String(lastDisconnect?.error?.message || '');
                    const isLoggedOut = statusCode === DisconnectReason.loggedOut;
                    const isReplaced = statusCode === DisconnectReason.connectionReplaced;
                    const isRestartRequired = statusCode === DisconnectReason.restartRequired;
                    const isHardPairingReject =
                        Boolean(state.pairingBlocker) ||
                        statusCode === 516 ||
                        statusCode === 405 ||
                        (!authState.creds?.me && (isLoggedOut || /signature|passkey/i.test(errMessage)));
                    const isQrTimedOut =
                        statusCode === DisconnectReason.timedOut &&
                        (!authState.creds?.registered || errMessage.toLowerCase().includes('qr refs'));

                    bridgeLog(state.sessionKey, 'close', {
                        code: statusCode ?? 'unknown',
                        registered: Boolean(authState.creds?.registered),
                        hasMe: Boolean(authState.creds?.me),
                        seenSuccess: Boolean(state.pairingSeenSuccess),
                        blocker: state.pairingBlocker?.code || null,
                        msg: errMessage,
                    });

                    state.sock = null;
                    state.qrText = null;
                    state.qrDataUrl = null;

                        if (isHardPairingReject) {
                            state.status = 'error';
                            state.lastError =
                                state.pairingBlocker?.message ||
                                (statusCode === 516
                                    ? 'WA Business di HP menolak tautan perangkat (error 516). Coba hubungkan pakai nomor WA lain atau gunakan Upload .txt.'
                                    : statusCode === 405
                                        ? 'Versi sesi WA ditolak server (405). Klik Scan QR Baru beberapa saat lagi.'
                                        : 'Penautan QR ditolak oleh WhatsApp. Nonaktifkan Passkey/coba ulang atau gunakan Upload .txt.');
                            await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
                            fs.mkdirSync(state.authDir, { recursive: true });
                        } else if (isLoggedOut || isReplaced) {
                            state.status = 'disconnected';
                            state.lastError = isLoggedOut
                                ? 'WA keluar dari perangkat tertaut di HP. Scan QR ulang.'
                                : 'Sesi WA dipakai di perangkat lain. Hubungkan ulang bila perlu.';
                            if (isLoggedOut) {
                                await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
                                fs.mkdirSync(state.authDir, { recursive: true });
                            }
                        } else if (isRestartRequired) {
                            // Kode 515 wajib dari server WhatsApp setelah scan QR: pastikan creds tersimpan lalu langsung reconnect cepat
                            await saveCreds().catch(() => {});
                            state.reconnectAttempts = 0;
                            state.qrAutoRetries = 0;
                            state.status = 'connecting';
                            state.lastError = null;
                            state.reconnectTimer = setTimeout(() => {
                                state.connectPromise = null;
                                this.connect(state.sessionKey, { isAutoRetry: true }).catch(() => {});
                            }, 250);
                        } else if (isQrTimedOut) {
                            if (state.qrAutoRetries < 1) {
                                state.qrAutoRetries += 1;
                                state.status = 'connecting';
                                state.lastError = null;
                                state.reconnectTimer = setTimeout(() => {
                                    state.connectPromise = null;
                                    this.connect(state.sessionKey, { isAutoRetry: true }).catch(() => {});
                                }, 400);
                            } else {
                                state.status = 'disconnected';
                                state.lastError = 'QR kedaluwarsa karena belum di-scan. Klik Hubungkan WA Business lagi.';
                            }
                        } else if (state.reconnectAttempts < 5) {
                            state.status = 'connecting';
                            state.reconnectAttempts += 1;
                            const delayMs = Math.min(12000, 1000 * state.reconnectAttempts);
                            state.reconnectTimer = setTimeout(() => {
                                state.connectPromise = null;
                                this.connect(state.sessionKey, { isAutoRetry: true }).catch(() => {});
                            }, delayMs);
                        } else {
                            state.status = 'error';
                            state.lastError = 'Koneksi ke WhatsApp terputus. Cek internet HP lalu klik Scan QR Baru.';
                        }
                }
            }

            if (events['contacts.upsert']) {
                for (const c of events['contacts.upsert']) {
                    this.upsertContactInfo(state, c);
                }
            }

            if (events['contacts.update']) {
                for (const c of events['contacts.update']) {
                    this.upsertContactInfo(state, c);
                }
            }

            if (events['chats.upsert']) {
                const extraMessages = [];
                for (const chat of events['chats.upsert']) {
                    if (chat?.id && chat?.name) {
                        this.upsertContactInfo(state, { id: chat.id, name: chat.name });
                    }
                    if (Array.isArray(chat?.messages)) {
                        for (const entry of chat.messages) {
                            if (entry?.message?.key && entry?.message?.message) {
                                extraMessages.push(entry.message);
                            }
                        }
                    }
                }
                if (extraMessages.length > 0) {
                    await this.ingestMessages(state, extraMessages, true);
                }
            }

            if (events['messaging-history.set']) {
                const hist = events['messaging-history.set'];
                if (Array.isArray(hist.contacts)) {
                    for (const c of hist.contacts) {
                        this.upsertContactInfo(state, c);
                    }
                }
                const extraChatMessages = [];
                if (Array.isArray(hist.chats)) {
                    for (const chat of hist.chats) {
                        if (chat?.id && chat?.name) {
                            this.upsertContactInfo(state, { id: chat.id, name: chat.name });
                        }
                        if (Array.isArray(chat?.messages)) {
                            for (const entry of chat.messages) {
                                if (entry?.message?.key && entry?.message?.message) {
                                    extraChatMessages.push(entry.message);
                                }
                            }
                        }
                    }
                }
                const combinedHistMsgs = [
                    ...(Array.isArray(hist.messages) ? hist.messages : []),
                    ...extraChatMessages,
                ];
                bridgeLog(state.sessionKey, 'history sync', {
                    syncType: hist.syncType ?? null,
                    chats: Array.isArray(hist.chats) ? hist.chats.length : 0,
                    contacts: Array.isArray(hist.contacts) ? hist.contacts.length : 0,
                    messages: combinedHistMsgs.length,
                    isLatest: hist.isLatest ?? null,
                });
                if (combinedHistMsgs.length > 0) {
                    await this.ingestMessages(state, combinedHistMsgs, true);
                }
            }

            if (events['messages.upsert']) {
                const upsert = events['messages.upsert'];
                if (Array.isArray(upsert.messages) && upsert.messages.length > 0) {
                    bridgeLog(state.sessionKey, 'messages upsert', {
                        type: upsert.type || 'notify',
                        count: upsert.messages.length,
                    });
                    await this.ingestMessages(state, upsert.messages, true);
                }
            }
        });

        // Tunggu singkat (maks 2.5 detik) agar HTTP caller tidak lama nge-block worker PHP
        const deadline = Date.now() + 2500;
        while (
            Date.now() < deadline &&
            state.connectToken === myToken &&
            !state.qrDataUrl &&
            !['connected', 'error', 'disconnected'].includes(state.status)
        ) {
            await new Promise((r) => setTimeout(r, 120));
        }

        return this.buildStatusPayload(state);
    }

    async disconnect(sessionKey, logout = true) {
        const state = this.getOrCreateState(sessionKey);
        state.connectToken = (state.connectToken || 0) + 1;
        state.connectPromise = null;
        if (state.reconnectTimer) {
            clearTimeout(state.reconnectTimer);
            state.reconnectTimer = null;
        }
        state.reconnectAttempts = 999;

        if (state.sock) {
            try {
                if (logout && state.status === 'connected') {
                    await state.sock.logout().catch(() => {});
                }
                state.sock.ev.removeAllListeners();
                state.sock.end(undefined);
            } catch {
                // ignore close errors
            }
            state.sock = null;
        }

        state.status = 'disconnected';
        state.qrText = null;
        state.qrDataUrl = null;
        state.lastError = null;

        if (logout) {
            await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
            fs.mkdirSync(state.authDir, { recursive: true });
            state.csPhone = '';
            state.csName = '';
            this.persistMeta(state);
        }

        return this.buildStatusPayload(state);
    }

    getDateStats(state, dateStr) {
        const filePath = path.join(state.msgDir, `${dateStr}.jsonl`);
        if (!fs.existsSync(filePath)) return { messageCount: 0, chatCount: 0 };
        try {
            const lines = fs.readFileSync(filePath, 'utf8').trim().split('\n').filter(Boolean);
            const chatSet = new Set();
            for (const line of lines) {
                try {
                    const row = JSON.parse(line);
                    if (row?.chat_jid) chatSet.add(row.chat_jid);
                } catch {
                    // ignore malformed line
                }
            }
            return {
                messageCount: lines.length,
                chatCount: chatSet.size || (lines.length > 0 ? 1 : 0),
            };
        } catch {
            return { messageCount: 0, chatCount: 0 };
        }
    }

    countMessagesForDate(state, dateStr) {
        return this.getDateStats(state, dateStr).messageCount;
    }

    getAvailableDates(state, limit = 90) {
        try {
            const files = fs.readdirSync(state.msgDir)
                .filter((f) => /^\d{4}-\d{2}-\d{2}\.jsonl$/.test(f))
                .sort()
                .reverse()
                .slice(0, limit);
            return files.map((file) => {
                const date = file.slice(0, 10);
                const stats = this.getDateStats(state, date);
                return {
                    date,
                    chat_count: stats.chatCount,
                    message_count: stats.messageCount,
                };
            }).filter((item) => item.message_count > 0);
        } catch {
            return [];
        }
    }

    buildStatusPayload(state) {
        const today = todayDateTz();
        return {
            ok: true,
            bridge_version: BRIDGE_VERSION,
            session_key: state.sessionKey,
            status: state.status,
            qr_data_url: state.qrDataUrl,
            cs_phone: state.csPhone || null,
            cs_name: state.csName || null,
            last_connected_at: state.lastConnectedAt,
            last_synced_at: state.lastSyncedAt,
            last_error: state.lastError,
            message_count_today: this.countMessagesForDate(state, today),
            available_dates: this.getAvailableDates(state),
            tracked_chats_count: state.oldestByChat.size,
        };
    }

    resolveDateRange(startInput, endInput) {
        const fallback = todayDateTz();
        let start = isValidDateString(startInput) ? startInput : (isValidDateString(endInput) ? endInput : fallback);
        let end = isValidDateString(endInput) ? endInput : start;
        if (start > end) {
            [start, end] = [end, start];
        }
        return { startDate: start, endDate: end };
    }

    listJsonlDatesInRange(state, startDate, endDate) {
        try {
            return fs.readdirSync(state.msgDir)
                .filter((f) => /^\d{4}-\d{2}-\d{2}\.jsonl$/.test(f))
                .map((f) => f.slice(0, 10))
                .filter((dateStr) => dateStr >= startDate && dateStr <= endDate)
                .sort();
        } catch {
            return [];
        }
    }

    countMessagesForRange(state, startDate, endDate) {
        const dates = this.listJsonlDatesInRange(state, startDate, endDate);
        let total = 0;
        for (const dateStr of dates) {
            total += this.countMessagesForDate(state, dateStr);
        }
        return total;
    }

    async fetchHistoryForDate(sessionKey, targetDate, limit = 35, startDateInput = null) {
        const state = this.getOrCreateState(sessionKey);
        const { startDate, endDate } = this.resolveDateRange(startDateInput || targetDate, targetDate);

        if (state.status !== 'connected' || !state.sock) {
            return {
                ok: false,
                error: 'Sesi WA Business belum terhubung. Klik Hubungkan WA Business / scan QR terlebih dahulu.',
                ...this.buildStatusPayload(state),
            };
        }

        const rangeStartEpoch = Math.floor(Date.parse(`${startDate}T00:00:00+07:00`) / 1000);
        const allTracked = Array.from(state.oldestByChat.entries())
            .filter(([, info]) => info?.key?.id && Number.isFinite(info?.ts));

        // Chats whose oldest cached message is on/after rangeStartEpoch can still walk backward into the requested window
        let candidates = allTracked
            .filter(([, info]) => info.ts >= rangeStartEpoch)
            .sort((a, b) => a[1].ts - b[1].ts)
            .slice(0, Math.min(60, Math.max(1, limit)));

        // If nothing sits at/after rangeStartEpoch, pull recent chats anyway so WhatsApp can backfill recent activity
        if (candidates.length === 0 && allTracked.length > 0) {
            candidates = allTracked
                .sort((a, b) => b[1].ts - a[1].ts)
                .slice(0, Math.min(35, Math.max(1, limit)));
        }

        let requestedChats = 0;
        for (const [, info] of candidates) {
            try {
                await state.sock.fetchMessageHistory(50, info.key, info.ts);
                requestedChats += 1;
                await new Promise((r) => setTimeout(r, 100));
            } catch {
                // continue remaining chats if single history query fails
            }
        }

        if (requestedChats > 0) {
            await new Promise((r) => setTimeout(r, 2500));
            await state.writeQueue;
        }

        const messagesInRange = this.countMessagesForRange(state, startDate, endDate);
        bridgeLog(state.sessionKey, 'fetch history', { startDate, endDate, tracked: allTracked.length, requestedChats, messagesInRange });

        return {
            ...this.buildStatusPayload(state),
            start_date: startDate,
            end_date: endDate,
            target_date: endDate,
            requested_chats: requestedChats,
            messages_on_target_date: messagesInRange,
            messages_in_range: messagesInRange,
        };
    }

    async exportTextOnlyForDate(sessionKey, startInput, csNameOverride = '', endInput = null) {
        const state = this.getOrCreateState(sessionKey);
        await state.writeQueue;

        const { startDate, endDate } = this.resolveDateRange(startInput, endInput || startInput);
        const matchingDates = this.listJsonlDatesInRange(state, startDate, endDate);
        const rows = [];

        for (const dateStr of matchingDates) {
            const filePath = path.join(state.msgDir, `${dateStr}.jsonl`);
            if (!fs.existsSync(filePath)) continue;
            const raw = await fsp.readFile(filePath, 'utf8');
            for (const line of raw.split('\n')) {
                if (!line.trim()) continue;
                try {
                    const row = JSON.parse(line);
                    if (row?.text) {
                        rows.push({ ...row, date: row.date || dateStr });
                    }
                } catch {
                    // skip broken jsonl line
                }
            }
        }

        // Resolve any @lid entries and group cleanly per (date, customer) so top-2 chat IDs stay accurate per day
        const grouped = new Map();
        for (const row of rows) {
            let resolvedPhone = normalizePhone(row.phone);
            if (!resolvedPhone && row.jid) {
                resolvedPhone = phoneFromJid(row.jid) || state.contacts.get(row.jid)?.phoneNumber || '';
                if (!resolvedPhone && row.jid.endsWith('@lid') && state.sock?.signalRepository?.lidMapping?.getPNForLID) {
                    try {
                        const pn = await state.sock.signalRepository.lidMapping.getPNForLID(row.jid);
                        resolvedPhone = phoneFromJid(pn);
                    } catch {
                        // ignore
                    }
                }
            }

            // Skip self-chat notes
            if (resolvedPhone && state.csPhone && resolvedPhone === state.csPhone) {
                continue;
            }

            const baseChatKey = resolvedPhone || row.jid;
            const groupKey = startDate === endDate ? baseChatKey : `${row.date}|${baseChatKey}`;
            if (!grouped.has(groupKey)) {
                const contact = state.contacts.get(row.jid);
                grouped.set(groupKey, {
                    date: row.date,
                    jid: row.jid,
                    customer_phone: resolvedPhone,
                    contact_name: contact?.name || row.name || '',
                    messages: [],
                });
            }

            const thread = grouped.get(groupKey);
            if (!thread.contact_name && row.name) {
                thread.contact_name = row.name;
            }
            if (!thread.customer_phone && resolvedPhone) {
                thread.customer_phone = resolvedPhone;
            }
            thread.messages.push(row);
        }

        const chats = Array.from(grouped.values())
            .map((chat) => {
                chat.messages.sort((a, b) => (a.ts || 0) - (b.ts || 0));
                return {
                    ...chat,
                    first_ts: chat.messages[0]?.ts || 0,
                    first_time: chat.messages[0]?.time || '',
                };
            })
            .sort((a, b) => a.first_ts - b.first_ts);

        const effectiveCsName = csNameOverride || state.csName || state.sessionKey;
        const csPhone = state.csPhone || '';
        const dateHeader = startDate === endDate ? startDate : `${startDate} s/d ${endDate}`;

        const headerLines = [
            '# OMSETIN WA BUSINESS CHAT EXPORT (TEXT ONLY)',
            `# CS_NAME: ${effectiveCsName}`,
            `# CS_PHONE: ${csPhone}`,
            `# DATE: ${dateHeader}`,
            `# TOTAL_CHATS: ${chats.length}`,
            '==================================================',
            '',
        ];

        const bodyBlocks = chats.map((chat, idx) => {
            const lines = [
                `=== CHAT #${idx + 1} ===`,
                `CHAT_DATE: ${chat.date || endDate}`,
                `CUSTOMER_PHONE: ${chat.customer_phone || '-'}`,
                `CONTACT_NAME: ${chat.contact_name || '-'}`,
                `CS_PHONE: ${csPhone || '-'}`,
                'MESSAGES (TEXT ONLY):',
            ];
            for (const m of chat.messages) {
                const sender = m.fromMe ? 'CS' : 'Customer';
                const singleLineText = String(m.text).replace(/\r?\n/g, ' ↵ ');
                lines.push(`[${m.time}] ${sender}: ${singleLineText}`);
            }
            lines.push('');
            return lines.join('\n');
        });

        const txtContent = headerLines.concat(bodyBlocks).join('\n');

        return {
            ok: true,
            bridge_version: BRIDGE_VERSION,
            session_key: state.sessionKey,
            status: state.status,
            date: endDate,
            start_date: startDate,
            end_date: endDate,
            cs_phone: csPhone || null,
            cs_name: effectiveCsName,
            chat_count: chats.length,
            message_count: rows.length,
            available_dates: this.getAvailableDates(state),
            txt_content: txtContent,
        };
    }

    async pruneOldMessageFiles() {
        const cutoff = new Date(Date.now() - RETENTION_DAYS * 86400 * 1000);
        const cutoffStr = dateFormatter.format(cutoff);
        try {
            const sessionDirs = await fsp.readdir(MESSAGES_ROOT, { withFileTypes: true });
            for (const dir of sessionDirs) {
                if (!dir.isDirectory()) continue;
                const fullDir = path.join(MESSAGES_ROOT, dir.name);
                const files = await fsp.readdir(fullDir);
                for (const file of files) {
                    const match = /^(\d{4}-\d{2}-\d{2})\.jsonl$/.exec(file);
                    if (match && match[1] < cutoffStr) {
                        await fsp.rm(path.join(fullDir, file), { force: true }).catch(() => {});
                    }
                }
            }
        } catch {
            // ignore prune error
        }
    }

    async autoRestoreSavedSessions() {
        try {
            const entries = await fsp.readdir(SESSIONS_ROOT, { withFileTypes: true });
            for (const entry of entries) {
                if (!entry.isDirectory() || !isValidSessionKey(entry.name)) continue;
                const credsFile = path.join(SESSIONS_ROOT, entry.name, 'creds.json');
                if (fs.existsSync(credsFile)) {
                    this.connect(entry.name).catch(() => {});
                }
            }
        } catch {
            // ignore startup restore errors
        }
    }
}

const manager = new SessionManager();

function verifySecret(req) {
    const provided = String(req.headers['x-bridge-secret'] || '');
    if (!provided || !SECRET) return false;
    const a = Buffer.from(provided, 'utf8');
    const b = Buffer.from(SECRET, 'utf8');
    if (a.length !== b.length) return false;
    return crypto.timingSafeEqual(a, b);
}

function sendJson(res, statusCode, data) {
    const payload = JSON.stringify(data);
    res.writeHead(statusCode, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': Buffer.byteLength(payload),
    });
    res.end(payload);
}

async function readJsonBody(req) {
    const chunks = [];
    let total = 0;
    for await (const chunk of req) {
        total += chunk.length;
        if (total > 1024 * 1024) {
            throw new Error('Request body too large');
        }
        chunks.push(chunk);
    }
    const text = Buffer.concat(chunks).toString('utf8').trim();
    if (!text) return {};
    return JSON.parse(text);
}

const server = http.createServer(async (req, res) => {
    try {
        const url = new URL(req.url || '/', `http://${HOST}:${PORT}`);
        const pathname = url.pathname;

        if (req.method === 'GET' && pathname === '/health') {
            return sendJson(res, 200, {
                ok: true,
                service: 'omsetin-wa-bridge',
                version: BRIDGE_VERSION,
                retention_days: RETENTION_DAYS,
                timezone: TIMEZONE,
                sessions: Array.from(manager.sessions.values()).map((s) => ({
                    session_key: s.sessionKey,
                    status: s.status,
                    cs_phone: s.csPhone || null,
                })),
            });
        }

        if (!verifySecret(req)) {
            return sendJson(res, 401, { ok: false, error: 'Unauthorized WA Bridge secret.' });
        }

        const sessionMatch = /^\/sessions\/([^/]+)\/(status|connect|disconnect|export-txt|fetch-history)$/.exec(pathname);
        if (!sessionMatch) {
            return sendJson(res, 404, { ok: false, error: 'Endpoint WA Bridge tidak ditemukan.' });
        }

        const sessionKey = decodeURIComponent(sessionMatch[1]);
        const action = sessionMatch[2];

        if (!isValidSessionKey(sessionKey)) {
            return sendJson(res, 422, { ok: false, error: 'Format session_key tidak valid.' });
        }

        if (req.method === 'GET' && action === 'status') {
            const state = manager.getOrCreateState(sessionKey);
            return sendJson(res, 200, manager.buildStatusPayload(state));
        }

        if (req.method === 'POST' && action === 'connect') {
            const body = await readJsonBody(req).catch(() => ({}));
            const forceQr = Boolean(body?.force_qr);
            const payload = await manager.connect(sessionKey, { forceQr });
            return sendJson(res, 200, payload);
        }

        if (req.method === 'POST' && action === 'disconnect') {
            const body = await readJsonBody(req).catch(() => ({}));
            const logout = body?.logout !== false;
            const payload = await manager.disconnect(sessionKey, logout);
            return sendJson(res, 200, payload);
        }

        if (req.method === 'GET' && action === 'export-txt') {
            const startDateParam = url.searchParams.get('start_date') || url.searchParams.get('date') || todayDateTz();
            const endDateParam = url.searchParams.get('end_date') || startDateParam;
            const csNameOverride = url.searchParams.get('cs_name') || '';
            if (!isValidDateString(startDateParam) || !isValidDateString(endDateParam)) {
                return sendJson(res, 422, { ok: false, error: 'Format tanggal harus YYYY-MM-DD.' });
            }
            const payload = await manager.exportTextOnlyForDate(sessionKey, startDateParam, csNameOverride, endDateParam);
            return sendJson(res, 200, payload);
        }

        if (req.method === 'POST' && action === 'fetch-history') {
            const body = await readJsonBody(req).catch(() => ({}));
            const startDateParam = body?.start_date || body?.target_date || todayDateTz();
            const endDateParam = body?.end_date || body?.target_date || startDateParam;
            if (!isValidDateString(startDateParam) || !isValidDateString(endDateParam)) {
                return sendJson(res, 422, { ok: false, error: 'Format tanggal harus YYYY-MM-DD.' });
            }
            const limit = Number(body?.limit || 35);
            const payload = await manager.fetchHistoryForDate(sessionKey, endDateParam, limit, startDateParam);
            return sendJson(res, 200, payload);
        }

        return sendJson(res, 405, { ok: false, error: 'Method tidak diizinkan.' });
    } catch (err) {
        return sendJson(res, 500, { ok: false, error: err?.message || 'Internal WA Bridge error' });
    }
});

server.listen(PORT, HOST, () => {
    console.log(`[omsetin-wa-bridge] listening on http://${HOST}:${PORT} (tz=${TIMEZONE})`);
    manager.pruneOldMessageFiles().catch(() => {});
    manager.autoRestoreSavedSessions().catch(() => {});
    setInterval(() => manager.pruneOldMessageFiles().catch(() => {}), 3600 * 1000).unref();
});

