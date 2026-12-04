import fs from 'node:fs';
import fsp from 'node:fs/promises';
import path from 'node:path';
import QRCode from 'qrcode';
import { Boom } from '@hapi/boom';
import makeWASocket, {
    DisconnectReason,
    fetchLatestBaileysVersion,
    fetchLatestWaWebVersion,
    jidNormalizedUser,
    makeCacheableSignalKeyStore,
    proto,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import {
    BRIDGE_VERSION,
    MESSAGES_ROOT,
    RETENTION_DAYS,
    SESSIONS_ROOT,
    SYNC_FULL_HISTORY,
    bridgeLog,
    inspectPrePairingFrame,
    logger,
    resolveBrowserProfile,
} from './config.mjs';
import {
    collectEmbeddedChatMessages,
    dateFormatter,
    extractTextOnly,
    formatDateTz,
    formatIsoTz,
    formatTimeTz,
    isIgnoredChatJid,
    isValidSessionKey,
    normalizePhone,
    phoneFromJid,
    resolveDateRange,
    todayDateTz,
    unwrapTimestampSeconds,
    zonedMidnightEpoch,
} from './message-utils.mjs';
import {
    absorbStagingDbIntoPhoneDb,
    closePhoneDb,
    insertMessagesToDb,
    loadPhoneDbState,
    migrateLegacyJsonlIfMatchingPhone,
    openPhoneDb,
    pruneAllPhoneDbs,
    purgePhoneDb,
    queryAvailableDates,
    queryDateStats,
    queryLatestActivityByChat,
    queryMessagesInRange,
    queryRangeMessageCount,
    queryRangeStats,
    readBoundIdentityFromAuthDir,
    resolvePhoneDbTarget,
    saveMetaToDb,
    upsertContactsToDb,
    upsertOldestChatsToDb,
    writeBoundIdentityToAuthDir,
} from './phone-db.mjs';

export class SessionManager {
    constructor() {
        this.sessions = new Map();
        this.cachedWaVersion = null;
        this.cachedWaVersionAt = 0;
    }

    getOrCreateState(sessionKey) {
        if (!this.sessions.has(sessionKey)) {
            const authDir = path.join(SESSIONS_ROOT, sessionKey);
            const legacyMsgDir = path.join(MESSAGES_ROOT, sessionKey);
            fs.mkdirSync(authDir, { recursive: true });

            const state = {
                sessionKey,
                authDir,
                legacyMsgDir,
                sock: null,
                status: 'disconnected',
                qrText: null,
                qrDataUrl: null,
                csPhone: '',
                csName: '',
                db: null,
                dbFile: null,
                dbPath: null,
                lastConnectedAt: null,
                lastSyncedAt: null,
                lastHistorySyncAt: null,
                expectingHistorySyncUntilMs: 0,
                lastCheckedAt: null,
                lastError: null,
                reconnectAttempts: 0,
                qrAutoRetries: 0,
                qrGenerationCount: 0,
                pairingBlocker: null,
                pairingSeenSuccess: false,
                manualDisconnect: false,
                connectToken: 0,
                reconnectTimer: null,
                connectPromise: null,
                contacts: new Map(),
                oldestByChat: new Map(),
                latestActivityByChat: new Map(),
                recentMessages: new Map(),
                recentMessageTimestamps: new Map(),
                lastIngestAtMs: 0,
                writeQueue: Promise.resolve(),
                contactsBuffer: new Map(),
                oldestBuffer: new Map(),
                contactsSaveTimer: null,
                oldestSaveTimer: null,
            };

            const identity = readBoundIdentityFromAuthDir(authDir);
            if (identity.csPhone) {
                this.bindStateDatabase(state, identity.csPhone, identity.csName);
            }

            this.sessions.set(sessionKey, state);
        }
        return this.sessions.get(sessionKey);
    }

    /**
     * Bind (or switch) a session state to the isolated SQLite database belonging strictly to `csPhone`.
     */
    bindStateDatabase(state, csPhone, csName = '', allowStaging = false) {
        const normalized = normalizePhone(csPhone, { assumeInternational: true });
        if (!normalized && !allowStaging) {
            return null;
        }

        const target = resolvePhoneDbTarget(normalized, state.sessionKey);
        const stagingTarget = resolvePhoneDbTarget('', state.sessionKey);

        if (state.dbPath === target.filePath && state.db) {
            if (normalized) {
                state.csPhone = normalized;
                if (csName) state.csName = csName;
                writeBoundIdentityToAuthDir(state.authDir, normalized, state.csName);
                saveMetaToDb(state.db, {
                    csPhone: normalized,
                    csName: state.csName,
                    sessionKey: state.sessionKey,
                });
            }
            return state.db;
        }

        this.flushPendingBuffers(state);
        const entry = openPhoneDb(normalized, state.sessionKey);

        state.db = entry.db;
        state.dbFile = entry.filename;
        state.dbPath = entry.filePath;

        if (normalized) {
            state.csPhone = normalized;
            if (csName) state.csName = csName;
            writeBoundIdentityToAuthDir(state.authDir, normalized, state.csName);

            if (fs.existsSync(stagingTarget.filePath) && stagingTarget.filePath !== target.filePath) {
                absorbStagingDbIntoPhoneDb(stagingTarget.filePath, state.db);
            }

            migrateLegacyJsonlIfMatchingPhone(state.db, state.legacyMsgDir, normalized, state.sessionKey);
            saveMetaToDb(state.db, {
                csPhone: normalized,
                csName: state.csName,
                sessionKey: state.sessionKey,
            });
        }

        loadPhoneDbState(state);
        return state.db;
    }

    ensureActiveDb(state) {
        if (state.db) return state.db;
        return this.bindStateDatabase(state, state.csPhone, state.csName, true);
    }

    flushPendingBuffers(state) {
        if (!state.db) return;
        if (state.contactsSaveTimer) {
            clearTimeout(state.contactsSaveTimer);
            state.contactsSaveTimer = null;
        }
        if (state.oldestSaveTimer) {
            clearTimeout(state.oldestSaveTimer);
            state.oldestSaveTimer = null;
        }
        if (state.contactsBuffer.size > 0) {
            const batch = Array.from(state.contactsBuffer.entries()).map(([jid, info]) => ({ jid, ...info }));
            state.contactsBuffer.clear();
            upsertContactsToDb(state.db, batch);
        }
        if (state.oldestBuffer.size > 0) {
            const batch = Array.from(state.oldestBuffer.entries()).map(([jid, info]) => ({ jid, ...info }));
            state.oldestBuffer.clear();
            upsertOldestChatsToDb(state.db, batch);
        }
    }

    persistMeta(state) {
        if (!state.db) return;
        saveMetaToDb(state.db, {
            csPhone: state.csPhone || '',
            csName: state.csName || '',
            sessionKey: state.sessionKey,
            lastConnectedAt: state.lastConnectedAt || '',
            lastSyncedAt: state.lastSyncedAt || '',
        });
    }

    scheduleSaveContacts(state) {
        if (!state.db || state.contactsBuffer.size === 0) return;
        if (state.contactsSaveTimer) return;
        state.contactsSaveTimer = setTimeout(() => {
            state.contactsSaveTimer = null;
            if (!state.db || state.contactsBuffer.size === 0) return;
            const batch = Array.from(state.contactsBuffer.entries()).map(([jid, info]) => ({ jid, ...info }));
            state.contactsBuffer.clear();
            upsertContactsToDb(state.db, batch);
        }, 1200);
    }

    scheduleSaveOldestIndex(state) {
        if (!state.db || state.oldestBuffer.size === 0) return;
        if (state.oldestSaveTimer) return;
        state.oldestSaveTimer = setTimeout(() => {
            state.oldestSaveTimer = null;
            if (!state.db || state.oldestBuffer.size === 0) return;
            const batch = Array.from(state.oldestBuffer.entries()).map(([jid, info]) => ({ jid, ...info }));
            state.oldestBuffer.clear();
            upsertOldestChatsToDb(state.db, batch);
        }, 1500);
    }

    trackOldestChatMessage(state, jid, msgKey, ts) {
        if (!jid || !msgKey?.id || !ts) return;
        const current = state.oldestByChat.get(jid);
        if (!current || ts < current.ts) {
            const record = {
                key: {
                    remoteJid: msgKey.remoteJid || jid,
                    fromMe: Boolean(msgKey.fromMe),
                    id: msgKey.id,
                    ...(msgKey.participant ? { participant: msgKey.participant } : {}),
                },
                ts,
            };
            state.oldestByChat.set(jid, record);
            state.oldestBuffer.set(jid, record);
            this.scheduleSaveOldestIndex(state);
        }
    }

    async appendTextMessages(state, items) {
        if (!items.length) return 0;
        let added = 0;

        state.writeQueue = state.writeQueue.then(async () => {
            const db = this.ensureActiveDb(state);
            added = insertMessagesToDb(db, items);
        }).catch((err) => {
            bridgeLog(state.sessionKey, 'db write error', { msg: err?.message || String(err) });
        });

        await state.writeQueue;
        return added;
    }

    hasSavedPairedCreds(authDir) {
        const credsFile = path.join(authDir, 'creds.json');
        if (!fs.existsSync(credsFile)) return false;
        try {
            const creds = JSON.parse(fs.readFileSync(credsFile, 'utf8'));
            return Boolean(creds?.me?.id);
        } catch {
            return false;
        }
    }

    isSocketHealthy(state) {
        return Boolean(state?.status === 'connected' && state?.sock?.ws?.isOpen);
    }

    rememberRawMessage(state, msg) {
        const rawJid = msg?.key?.remoteJid;
        const msgId = msg?.key?.id;
        if (!rawJid || !msgId) return;
        const jid = jidNormalizedUser(rawJid) || rawJid;
        const cacheKey = `${jid}|${msgId}`;
        if (msg?.messageTimestamp) {
            const ts = unwrapTimestampSeconds(msg.messageTimestamp);
            if (ts > 0) {
                if (state.recentMessageTimestamps.size >= 1000) {
                    const oldestTsKey = state.recentMessageTimestamps.keys().next().value;
                    if (oldestTsKey) state.recentMessageTimestamps.delete(oldestTsKey);
                }
                state.recentMessageTimestamps.set(cacheKey, ts);
            }
        }
        if (!msg?.message) return;
        if (state.recentMessages.size >= 400) {
            const oldestKey = state.recentMessages.keys().next().value;
            if (oldestKey) state.recentMessages.delete(oldestKey);
        }
        state.recentMessages.set(cacheKey, msg.message);
    }

    upsertContactInfo(state, contact) {
        if (!contact?.id) return;
        const jid = jidNormalizedUser(contact.id) || contact.id;
        if (isIgnoredChatJid(jid)) return;
        const prev = state.contacts.get(jid) || { name: '', phoneNumber: '', lid: '' };
        const nextName = contact.name || contact.notify || contact.verifiedName || prev.name || '';
        const nextPhone = normalizePhone(contact.phoneNumber, { assumeInternational: true }) || phoneFromJid(jid) || prev.phoneNumber || '';
        const nextLid = contact.lid || (jid.endsWith('@lid') ? jid : prev.lid) || '';
        const entry = {
            name: nextName,
            phoneNumber: nextPhone,
            lid: nextLid,
        };
        state.contacts.set(jid, entry);
        state.contactsBuffer.set(jid, entry);
        if (nextLid && nextPhone && nextLid !== jid) {
            const prevLid = state.contacts.get(nextLid) || { name: '', phoneNumber: '', lid: nextLid };
            const lidEntry = {
                name: nextName || prevLid.name,
                phoneNumber: nextPhone,
                lid: nextLid,
            };
            state.contacts.set(nextLid, lidEntry);
            state.contactsBuffer.set(nextLid, lidEntry);
        }
        this.scheduleSaveContacts(state);
    }

    async resolvePhoneForMessage(state, msg, jid) {
        const directPhone = phoneFromJid(jid);
        if (directPhone) return directPhone;

        const altJid = msg?.key?.remoteJidAlt || msg?.key?.participantAlt || '';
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

        this.ensureActiveDb(state);
        const cutoffEpoch = Math.floor(Date.now() / 1000) - RETENTION_DAYS * 86400;
        const parsedBatch = [];

        for (const msg of rawMessages) {
            try {
                if (!msg?.key?.remoteJid || !msg?.message) continue;
                this.rememberRawMessage(state, msg);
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
                const msgId = msg.key.id || `${ts}-${Math.random().toString(36).slice(2, 8)}`;
                parsedBatch.push({
                    id: msgId,
                    dedup_key: `${jid}|${msgId}`,
                    jid,
                    phone,
                    name: contact?.name || (!msg.key.fromMe ? msg.pushName || '' : ''),
                    fromMe: Boolean(msg.key.fromMe),
                    ts,
                    time: formatTimeTz(ts),
                    date: formatDateTz(ts),
                    text,
                });
            } catch {
                // skip malformed individual message
            }
        }

        if (parsedBatch.length > 0) {
            for (const item of parsedBatch) {
                const prevTs = state.latestActivityByChat.get(item.jid) || 0;
                if (item.ts > prevTs) {
                    state.latestActivityByChat.set(item.jid, item.ts);
                }
            }
            const added = await this.appendTextMessages(state, parsedBatch);
            if (added > 0) {
                state.lastIngestAtMs = Date.now();
            }
            if (updateTimestamp) {
                state.lastSyncedAt = formatIsoTz();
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
            state.manualDisconnect = false;
        }

        if (state.connectPromise && !forceQr) {
            return state.connectPromise;
        }
        if (this.isSocketHealthy(state) && !forceQr) {
            return this.refreshSession(sessionKey);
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
            // fallback to Baileys bundled check below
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
            // keep cached or Baileys built-in version
        }
        return this.cachedWaVersion;
    }

    _detachSessionIdentity(state) {
        this.flushPendingBuffers(state);
        state.db = null;
        state.dbFile = null;
        state.dbPath = null;
        state.csPhone = '';
        state.csName = '';
        state.lastConnectedAt = null;
        state.lastSyncedAt = null;
        state.lastHistorySyncAt = null;
        state.expectingHistorySyncUntilMs = 0;
        state.contacts.clear();
        state.oldestByChat.clear();
        state.latestActivityByChat.clear();
        state.recentMessages.clear();
        state.recentMessageTimestamps.clear();
        state.contactsBuffer.clear();
        state.oldestBuffer.clear();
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
                if (forceQr && state.status === 'connected') {
                    await Promise.race([
                        state.sock.logout().catch(() => {}),
                        new Promise((r) => setTimeout(r, 1500)),
                    ]);
                }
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
            this._detachSessionIdentity(state);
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
            getMessage: async (key) => {
                if (!key?.remoteJid || !key?.id) return undefined;
                const jid = jidNormalizedUser(key.remoteJid) || key.remoteJid;
                return state.recentMessages.get(`${jid}|${key.id}`);
            },
        });

        state.sock = sock;
        if (sock?.ws && typeof sock.ws.on === 'function') {
            sock.ws.on('frame', (frame) => inspectPrePairingFrame(state, authState, frame));
        }

        this._bindSocketEvents(state, sock, authState, saveCreds);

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

    _bindSocketEvents(state, sock, authState, saveCreds) {
        sock.ev.process(async (events) => {
            if (events['creds.update']) {
                await saveCreds().catch(() => {});
            }
            if (state.sock !== sock) return;

            if (events['connection.update']) {
                await this._handleConnectionUpdate(state, sock, authState, saveCreds, events['connection.update']);
            }

            for (const contactEvent of ['contacts.upsert', 'contacts.update']) {
                if (events[contactEvent]) {
                    for (const c of events[contactEvent]) {
                        this.upsertContactInfo(state, c);
                    }
                }
            }

            for (const chatEvent of ['chats.upsert', 'chats.update']) {
                if (events[chatEvent]) {
                    for (const chat of events[chatEvent]) {
                        const jid = chat?.id ? (jidNormalizedUser(chat.id) || chat.id) : '';
                        const convTs = unwrapTimestampSeconds(chat?.conversationTimestamp);
                        if (jid && convTs > (state.latestActivityByChat.get(jid) || 0)) {
                            state.latestActivityByChat.set(jid, convTs);
                        }
                    }
                    const extraMessages = collectEmbeddedChatMessages(events[chatEvent], (c) =>
                        this.upsertContactInfo(state, c)
                    );
                    if (extraMessages.length > 0) {
                        await this.ingestMessages(state, extraMessages, true);
                    }
                }
            }

            if (events['messaging-history.set']) {
                const hist = events['messaging-history.set'];
                state.lastHistorySyncAt = formatIsoTz();
                if (hist.progress === 100) {
                    state.expectingHistorySyncUntilMs = 0;
                } else {
                    state.expectingHistorySyncUntilMs = Math.max(
                        state.expectingHistorySyncUntilMs || 0,
                        Date.now() + 15000
                    );
                }
                if (Array.isArray(hist.chats)) {
                    for (const chat of hist.chats) {
                        const jid = chat?.id ? (jidNormalizedUser(chat.id) || chat.id) : '';
                        const convTs = unwrapTimestampSeconds(chat?.conversationTimestamp);
                        if (jid && convTs > (state.latestActivityByChat.get(jid) || 0)) {
                            state.latestActivityByChat.set(jid, convTs);
                        }
                    }
                }
                if (Array.isArray(hist.contacts)) {
                    for (const c of hist.contacts) {
                        this.upsertContactInfo(state, c);
                    }
                }
                const extraChatMessages = collectEmbeddedChatMessages(hist.chats, (c) =>
                    this.upsertContactInfo(state, c)
                );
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
                    for (const rawMsg of upsert.messages) {
                        this.rememberRawMessage(state, rawMsg);
                    }
                    bridgeLog(state.sessionKey, 'messages upsert', {
                        type: upsert.type || 'notify',
                        count: upsert.messages.length,
                    });
                    await this.ingestMessages(state, upsert.messages, true);
                }
            }

            if (events['messages.update']) {
                const decrypted = [];
                for (const entry of events['messages.update']) {
                    if (entry?.key && entry?.update?.message) {
                        const jid = jidNormalizedUser(entry.key.remoteJid || '') || entry.key.remoteJid || '';
                        const cachedTs = (jid && entry.key.id)
                            ? state.recentMessageTimestamps.get(`${jid}|${entry.key.id}`)
                            : null;
                        decrypted.push({
                            key: entry.key,
                            message: entry.update.message,
                            messageTimestamp: entry.update.messageTimestamp || cachedTs || Math.floor(Date.now() / 1000),
                            pushName: entry.update.pushName,
                        });
                    }
                }
                if (decrypted.length > 0) {
                    bridgeLog(state.sessionKey, 'messages update decrypted', { count: decrypted.length });
                    await this.ingestMessages(state, decrypted, true);
                }
            }
        });
    }

    async _handleConnectionUpdate(state, sock, authState, saveCreds, update) {
        const { connection, lastDisconnect, qr, isNewLogin } = update;

        if (isNewLogin) {
            state.status = 'connecting';
            state.qrText = null;
            state.qrDataUrl = null;
            state.lastError = null;
            state.reconnectAttempts = 0;
            state.qrAutoRetries = 0;
            state.expectingHistorySyncUntilMs = Date.now() + 45000;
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

            const me = sock.user || authState.creds?.me;
            const resolvedCsPhone =
                normalizePhone(me?.phoneNumber, { assumeInternational: true }) ||
                phoneFromJid(me?.id) ||
                normalizePhone(String(me?.id || '').split(':')[0]?.split('@')[0], { assumeInternational: true }) ||
                state.csPhone;
            const resolvedCsName = me?.name || state.csName || '';

            this.bindStateDatabase(state, resolvedCsPhone, resolvedCsName, true);
            state.lastConnectedAt = formatIsoTz();
            if (!state.lastSyncedAt) {
                state.lastSyncedAt = state.lastConnectedAt;
            }
            if (!state.expectingHistorySyncUntilMs && !authState.creds?.accountSyncCounter) {
                state.expectingHistorySyncUntilMs = Date.now() + 30000;
            }

            await saveCreds().catch(() => {});
            this.persistMeta(state);
            bridgeLog(state.sessionKey, 'connected', { phone: state.csPhone || 'unknown', db: state.dbFile });
        }

        if (connection === 'close') {
            await this._handleConnectionClose(state, authState, saveCreds, lastDisconnect);
        }
    }

    async _handleConnectionClose(state, authState, saveCreds, lastDisconnect) {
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
            this._detachSessionIdentity(state);
            return;
        }

        if (isLoggedOut || isReplaced) {
            state.status = 'disconnected';
            state.lastError = isLoggedOut
                ? 'WA keluar dari perangkat tertaut di HP. Scan QR ulang.'
                : 'Sesi WA dipakai di perangkat lain. Hubungkan ulang bila perlu.';
            if (isLoggedOut) {
                await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
                fs.mkdirSync(state.authDir, { recursive: true });
                this._detachSessionIdentity(state);
            }
            return;
        }

        if (isRestartRequired) {
            await saveCreds().catch(() => {});
            state.reconnectAttempts = 0;
            state.qrAutoRetries = 0;
            this._scheduleReconnect(state, 250);
            return;
        }

        if (isQrTimedOut) {
            if (state.qrAutoRetries < 1) {
                state.qrAutoRetries += 1;
                this._scheduleReconnect(state, 400);
            } else {
                state.status = 'disconnected';
                state.lastError = 'QR kedaluwarsa karena belum di-scan. Klik Hubungkan WA Business lagi.';
            }
            return;
        }

        if (state.manualDisconnect) {
            state.status = 'disconnected';
            return;
        }

        if (state.reconnectAttempts < 5) {
            state.reconnectAttempts += 1;
            this._scheduleReconnect(state, Math.min(12000, 1000 * state.reconnectAttempts));
            return;
        }

        state.status = 'error';
        state.lastError = 'Koneksi ke WhatsApp terputus. Sedang mencoba menyambung ulang otomatis (atau cek internet HP).';

        if (authState.creds?.me || this.hasSavedPairedCreds(state.authDir)) {
            state.reconnectAttempts += 1;
            this._scheduleReconnect(state, 45000, 'error');
        }
    }

    _scheduleReconnect(state, delayMs, visibleStatus = 'connecting') {
        if (state.manualDisconnect) return;
        if (state.reconnectTimer) {
            clearTimeout(state.reconnectTimer);
        }
        state.status = visibleStatus;
        if (visibleStatus === 'connecting') {
            state.lastError = null;
        }
        state.reconnectTimer = setTimeout(() => {
            state.reconnectTimer = null;
            state.connectPromise = null;
            if (!state.manualDisconnect) {
                this.connect(state.sessionKey, { isAutoRetry: true }).catch(() => {});
            }
        }, delayMs);
    }

    async disconnect(sessionKey, logout = true) {
        const state = this.getOrCreateState(sessionKey);
        state.connectToken = (state.connectToken || 0) + 1;
        state.connectPromise = null;
        state.manualDisconnect = true;
        if (state.reconnectTimer) {
            clearTimeout(state.reconnectTimer);
            state.reconnectTimer = null;
        }
        state.reconnectAttempts = 0;

        if (state.sock) {
            try {
                if (logout && state.status === 'connected') {
                    await Promise.race([
                        state.sock.logout().catch(() => {}),
                        new Promise((r) => setTimeout(r, 2000)),
                    ]);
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
            this.flushPendingBuffers(state);
            const prevDbPath = state.dbPath;
            await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
            fs.mkdirSync(state.authDir, { recursive: true });
            this._detachSessionIdentity(state);
            // Keep existing phone SQLite file safely on disk; only close pooled handle if staging
            if (prevDbPath && path.basename(prevDbPath).startsWith('staging-')) {
                closePhoneDb(prevDbPath);
                fs.rmSync(prevDbPath, { force: true });
            }
        }

        return this.buildStatusPayload(state);
    }

    getDateStats(state, dateStr) {
        return queryDateStats(state.db, dateStr);
    }

    countMessagesForDate(state, dateStr) {
        return queryDateStats(state.db, dateStr).messageCount;
    }

    getAvailableDates(state, limit = 90) {
        return queryAvailableDates(state.db, limit);
    }

    async pingLiveSocket(state, timeoutMs = 5000) {
        if (!state?.sock?.ws?.isOpen || typeof state.sock.query !== 'function') {
            return false;
        }
        try {
            await state.sock.query(
                {
                    tag: 'iq',
                    attrs: {
                        to: 's.whatsapp.net',
                        type: 'get',
                        xmlns: 'w:p',
                    },
                    content: [{ tag: 'ping', attrs: {} }],
                },
                timeoutMs
            );
            state.lastCheckedAt = formatIsoTz();
            return true;
        } catch (err) {
            bridgeLog(state.sessionKey, 'live ping failed', { msg: err?.message || String(err) });
            return false;
        }
    }

    async refreshSession(sessionKey) {
        const state = this.getOrCreateState(sessionKey);
        state.lastCheckedAt = formatIsoTz();

        if (!state.manualDisconnect && this.hasSavedPairedCreds(state.authDir)) {
            if (!this.isSocketHealthy(state)) {
                bridgeLog(sessionKey, 'refresh triggering reconnect (socket not open)', { status: state.status });
                state.reconnectAttempts = 0;
                await this.connect(sessionKey, { isAutoRetry: true }).catch(() => {});
                await new Promise((r) => setTimeout(r, 800));
            } else {
                const alive = await this.pingLiveSocket(state, 5000);
                if (!alive) {
                    bridgeLog(sessionKey, 'refresh detected dead/zombie socket, reconnecting');
                    try {
                        state.sock?.ev?.removeAllListeners();
                        state.sock?.end(new Error('zombie_socket_refresh'));
                    } catch {
                        // ignore close error
                    }
                    state.sock = null;
                    state.status = 'connecting';
                    state.reconnectAttempts = 0;
                    await this.connect(sessionKey, { isAutoRetry: true }).catch(() => {});
                    await new Promise((r) => setTimeout(r, 1200));
                }
            }
        }

        await state.writeQueue;
        return this.buildStatusPayload(state);
    }

    async verifyLiveSessions() {
        for (const state of this.sessions.values()) {
            if (state.manualDisconnect || state.connectPromise || state.reconnectTimer) {
                continue;
            }
            if (!this.hasSavedPairedCreds(state.authDir)) {
                continue;
            }

            if (!this.isSocketHealthy(state)) {
                bridgeLog(state.sessionKey, 'watchdog reconnecting stale session', { status: state.status });
                state.reconnectAttempts = 0;
                this.connect(state.sessionKey, { isAutoRetry: true }).catch(() => {});
                continue;
            }

            const lastActivityMs = Math.max(
                Date.parse(state.lastSyncedAt || '') || 0,
                Date.parse(state.lastCheckedAt || '') || 0,
                Date.parse(state.lastConnectedAt || '') || 0
            );
            if (Date.now() - lastActivityMs > 90 * 1000) {
                const alive = await this.pingLiveSocket(state, 5000);
                if (!alive) {
                    bridgeLog(state.sessionKey, 'watchdog detected zombie socket, reconnecting');
                    try {
                        state.sock?.ev?.removeAllListeners();
                        state.sock?.end(new Error('watchdog_ping_timeout'));
                    } catch {
                        // ignore
                    }
                    state.sock = null;
                    state.status = 'connecting';
                    state.reconnectAttempts = 0;
                    this.connect(state.sessionKey, { isAutoRetry: true }).catch(() => {});
                }
            }
        }
    }

    async purgePhoneData(csPhone) {
        const normalized = normalizePhone(csPhone, { assumeInternational: true });
        if (!normalized) {
            return { ok: false, error: 'Nomor WA tidak valid.' };
        }

        for (const state of this.sessions.values()) {
            if (state.csPhone === normalized && this.isSocketHealthy(state)) {
                return {
                    ok: false,
                    in_use: true,
                    error: `Nomor ${normalized} masih terhubung aktif pada ${state.sessionKey}. Putuskan koneksi terlebih dahulu.`,
                };
            }
        }

        for (const state of this.sessions.values()) {
            if (state.csPhone === normalized && !this.isSocketHealthy(state)) {
                if (state.reconnectTimer) {
                    clearTimeout(state.reconnectTimer);
                    state.reconnectTimer = null;
                }
                state.manualDisconnect = true;
                this._detachSessionIdentity(state);
                state.status = 'disconnected';
                await fsp.rm(state.authDir, { recursive: true, force: true }).catch(() => {});
                fs.mkdirSync(state.authDir, { recursive: true });
            }
        }

        try {
            const entries = await fsp.readdir(SESSIONS_ROOT, { withFileTypes: true });
            for (const entry of entries) {
                if (!entry.isDirectory()) continue;
                const authDir = path.join(SESSIONS_ROOT, entry.name);
                const identity = readBoundIdentityFromAuthDir(authDir);
                if (identity.csPhone === normalized) {
                    await fsp.rm(authDir, { recursive: true, force: true }).catch(() => {});
                    fs.mkdirSync(authDir, { recursive: true });
                }
            }
        } catch {
            // ignore auth cleanup errors
        }

        const removedDb = purgePhoneDb(normalized);
        bridgeLog('system', 'purge phone data', { phone: normalized, removedDb });

        return {
            ok: true,
            cs_phone: normalized,
            removed_db: removedDb,
        };
    }

    buildStatusPayload(state) {
        const today = todayDateTz();
        const todayStats = this.getDateStats(state, today);
        return {
            ok: true,
            bridge_version: BRIDGE_VERSION,
            session_key: state.sessionKey,
            status: state.status,
            socket_open: this.isSocketHealthy(state),
            qr_data_url: state.qrDataUrl,
            cs_phone: state.csPhone || null,
            cs_name: state.csName || null,
            database_file: state.dbFile || null,
            last_connected_at: state.lastConnectedAt,
            last_synced_at: state.lastSyncedAt,
            last_history_sync_at: state.lastHistorySyncAt,
            syncing_history: Boolean(this.isSocketHealthy(state) && state.expectingHistorySyncUntilMs > Date.now()),
            last_checked_at: state.lastCheckedAt,
            last_error: state.lastError,
            message_count_today: todayStats.messageCount,
            last_message_time_today: todayStats.lastTime,
            last_message_at: todayStats.lastTs ? formatIsoTz(todayStats.lastTs * 1000) : null,
            available_dates: this.getAvailableDates(state),
            tracked_chats_count: state.oldestByChat.size,
        };
    }

    countMessagesForRange(state, startDate, endDate) {
        return queryRangeMessageCount(state.db, startDate, endDate);
    }

    async fetchHistoryForDate(sessionKey, targetDate, limit = 150, startDateInput = null) {
        await this.refreshSession(sessionKey);
        const state = this.getOrCreateState(sessionKey);
        const { startDate, endDate } = resolveDateRange(startDateInput || targetDate, targetDate);

        if (state.status !== 'connected' || !state.sock) {
            return {
                ok: false,
                error: 'Sesi WA Business belum terhubung. Klik Hubungkan WA Business / scan QR terlebih dahulu.',
                ...this.buildStatusPayload(state),
            };
        }

        const rangeStartEpoch = zonedMidnightEpoch(startDate);
        const maxCandidates = Math.min(250, Math.max(1, Number(limit) || 150));
        const dbActivity = queryLatestActivityByChat(state.db);
        const allTracked = Array.from(state.oldestByChat.entries())
            .filter(([, info]) => info?.key?.id && Number.isFinite(info?.ts))
            .map(([jid, info]) => {
                const latestTs = Math.max(
                    info.ts,
                    state.latestActivityByChat.get(jid) || 0,
                    dbActivity.get(jid) || 0
                );
                return { jid, info, latestTs };
            });

        // Prioritize chats with recent/in-range activity (DESC) so active repeat customers are never skipped
        const prioritized = allTracked
            .filter((entry) => entry.latestTs >= rangeStartEpoch)
            .sort((a, b) => b.latestTs - a.latestTs);

        const remaining = allTracked
            .filter((entry) => entry.latestTs < rangeStartEpoch)
            .sort((a, b) => b.latestTs - a.latestTs);

        const candidates = prioritized.concat(remaining).slice(0, maxCandidates);

        let requestedChats = 0;
        const ingestMarkerBefore = state.lastIngestAtMs || 0;
        for (const entry of candidates) {
            try {
                // Baileys sends oldestMsgTimestampMs (milliseconds); stored chat index timestamps are seconds
                const anchorTsMs = entry.info.ts > 1e12 ? Math.trunc(entry.info.ts) : Math.trunc(entry.info.ts) * 1000;
                await state.sock.fetchMessageHistory(50, entry.info.key, anchorTsMs);
                requestedChats += 1;
                await new Promise((r) => setTimeout(r, 35));
            } catch {
                // continue remaining chats if single history query fails
            }
        }

        if (requestedChats > 0) {
            // Wait adaptively up to 4.5s until incoming history-sync writes settle
            const waitDeadline = Date.now() + 4500;
            while (Date.now() < waitDeadline) {
                await new Promise((r) => setTimeout(r, 300));
                const sinceLastWrite = Date.now() - (state.lastIngestAtMs || ingestMarkerBefore);
                if ((state.lastIngestAtMs || 0) > ingestMarkerBefore && sinceLastWrite >= 900) {
                    break;
                }
            }
            await state.writeQueue;
        }

        const rangeStats = queryRangeStats(state.db, startDate, endDate, state.csPhone);
        bridgeLog(state.sessionKey, 'fetch history', {
            phone: state.csPhone || 'unknown',
            db: state.dbFile,
            startDate,
            endDate,
            tracked: allTracked.length,
            requestedChats,
            messagesInRange: rangeStats.messageCount,
            chatsInRange: rangeStats.chatCount,
        });

        return {
            ...this.buildStatusPayload(state),
            start_date: startDate,
            end_date: endDate,
            target_date: endDate,
            requested_chats: requestedChats,
            messages_on_target_date: rangeStats.messageCount,
            messages_in_range: rangeStats.messageCount,
            chats_in_range: rangeStats.chatCount,
        };
    }

    async exportTextOnlyForDate(sessionKey, startInput, csNameOverride = '', endInput = null) {
        const state = this.getOrCreateState(sessionKey);
        await state.writeQueue;

        const { startDate, endDate } = resolveDateRange(startInput, endInput || startInput);
        const rows = queryMessagesInRange(state.db, startDate, endDate);

        const grouped = new Map();
        for (const row of rows) {
            let resolvedPhone = normalizePhone(row.phone, { assumeInternational: true });
            if (!resolvedPhone && row.jid) {
                resolvedPhone = await this.resolvePhoneForMessage(state, null, row.jid);
            }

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
            if (!thread.contact_name && row.name) thread.contact_name = row.name;
            if (!thread.customer_phone && resolvedPhone) thread.customer_phone = resolvedPhone;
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
            database_file: state.dbFile || null,
            chat_count: chats.length,
            message_count: rows.length,
            available_dates: this.getAvailableDates(state),
            txt_content: headerLines.concat(bodyBlocks).join('\n'),
        };
    }

    async pruneOldMessageFiles() {
        const cutoff = new Date(Date.now() - RETENTION_DAYS * 86400 * 1000);
        const cutoffStr = dateFormatter.format(cutoff);
        pruneAllPhoneDbs(cutoffStr);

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
                const entryAuthDir = path.join(SESSIONS_ROOT, entry.name);
                if (this.hasSavedPairedCreds(entryAuthDir)) {
                    this.connect(entry.name).catch(() => {});
                }
            }
        } catch {
            // ignore startup restore errors
        }
    }
}
