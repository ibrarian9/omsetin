import http from 'node:http';
import crypto from 'node:crypto';
import {
    BRIDGE_VERSION,
    HOST,
    PORT,
    RETENTION_DAYS,
    SECRET,
    TIMEZONE,
} from './lib/config.mjs';
import { isValidDateString, isValidSessionKey, todayDateTz } from './lib/message-utils.mjs';
import { SessionManager } from './lib/session-manager.mjs';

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
                    database_file: s.dbFile || null,
                })),
            });
        }

        if (!verifySecret(req)) {
            return sendJson(res, 401, { ok: false, error: 'Unauthorized WA Bridge secret.' });
        }

        const phoneMatch = /^\/phones\/([^/]+)\/purge$/.exec(pathname);
        if (phoneMatch) {
            if (req.method !== 'POST') {
                return sendJson(res, 405, { ok: false, error: 'Method tidak diizinkan.' });
            }
            const phone = decodeURIComponent(phoneMatch[1]);
            return sendJson(res, 200, await manager.purgePhoneData(phone));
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
            if (url.searchParams.get('refresh') === '1') {
                return sendJson(res, 200, await manager.refreshSession(sessionKey));
            }
            const state = manager.getOrCreateState(sessionKey);
            return sendJson(res, 200, manager.buildStatusPayload(state));
        }

        if (req.method === 'POST' && action === 'connect') {
            const body = await readJsonBody(req).catch(() => ({}));
            return sendJson(res, 200, await manager.connect(sessionKey, { forceQr: Boolean(body?.force_qr) }));
        }

        if (req.method === 'POST' && action === 'disconnect') {
            const body = await readJsonBody(req).catch(() => ({}));
            return sendJson(res, 200, await manager.disconnect(sessionKey, body?.logout !== false));
        }

        if (req.method === 'GET' && action === 'export-txt') {
            const startDateParam = url.searchParams.get('start_date') || url.searchParams.get('date') || todayDateTz();
            const endDateParam = url.searchParams.get('end_date') || startDateParam;
            const csNameOverride = url.searchParams.get('cs_name') || '';
            if (!isValidDateString(startDateParam) || !isValidDateString(endDateParam)) {
                return sendJson(res, 422, { ok: false, error: 'Format tanggal harus YYYY-MM-DD.' });
            }
            return sendJson(res, 200, await manager.exportTextOnlyForDate(sessionKey, startDateParam, csNameOverride, endDateParam));
        }

        if (req.method === 'POST' && action === 'fetch-history') {
            const body = await readJsonBody(req).catch(() => ({}));
            const startDateParam = body?.start_date || body?.target_date || todayDateTz();
            const endDateParam = body?.end_date || body?.target_date || startDateParam;
            if (!isValidDateString(startDateParam) || !isValidDateString(endDateParam)) {
                return sendJson(res, 422, { ok: false, error: 'Format tanggal harus YYYY-MM-DD.' });
            }
            const limit = Number(body?.limit || 150);
            return sendJson(res, 200, await manager.fetchHistoryForDate(sessionKey, endDateParam, limit, startDateParam));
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
    setInterval(() => manager.verifyLiveSessions().catch(() => {}), 45 * 1000).unref();
    setInterval(() => manager.pruneOldMessageFiles().catch(() => {}), 3600 * 1000).unref();
});
