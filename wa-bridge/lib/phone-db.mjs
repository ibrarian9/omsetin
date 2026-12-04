import fs from 'node:fs';
import path from 'node:path';
import { DatabaseSync } from 'node:sqlite';
import { DATABASES_ROOT, formatIsoTz } from './config.mjs';
import { normalizePhone, phoneFromJid } from './message-utils.mjs';

const DB_POOL = new Map();

/**
 * Resolve the isolated SQLite filename and path for a CS WhatsApp phone number (or unbound staging session).
 */
export function resolvePhoneDbTarget(csPhone, sessionKey) {
    const normalized = normalizePhone(csPhone, { assumeInternational: true });
    const filename = normalized ? `phone-${normalized}.sqlite` : `staging-${sessionKey}.sqlite`;
    return {
        normalizedPhone: normalized,
        filename,
        filePath: path.join(DATABASES_ROOT, filename),
    };
}

function initSchema(db) {
    db.exec(`
        PRAGMA journal_mode = WAL;
        PRAGMA synchronous = NORMAL;
        PRAGMA busy_timeout = 5000;

        CREATE TABLE IF NOT EXISTS meta (
            key TEXT PRIMARY KEY,
            value TEXT
        );

        CREATE TABLE IF NOT EXISTS contacts (
            jid TEXT PRIMARY KEY,
            name TEXT NOT NULL DEFAULT '',
            phone_number TEXT NOT NULL DEFAULT '',
            lid TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT ''
        );

        CREATE TABLE IF NOT EXISTS oldest_chats (
            jid TEXT PRIMARY KEY,
            key_json TEXT NOT NULL,
            ts INTEGER NOT NULL
        );

        CREATE TABLE IF NOT EXISTS messages (
            dedup_key TEXT PRIMARY KEY,
            jid TEXT NOT NULL,
            phone TEXT NOT NULL DEFAULT '',
            name TEXT NOT NULL DEFAULT '',
            from_me INTEGER NOT NULL DEFAULT 0,
            ts INTEGER NOT NULL DEFAULT 0,
            time_str TEXT NOT NULL DEFAULT '',
            date_str TEXT NOT NULL,
            text TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_messages_date_ts ON messages (date_str, ts);
    `);
}

/**
 * Open (or reuse pooled) per-CS-phone SQLite database handle.
 */
export function openPhoneDb(csPhone, sessionKey) {
    const target = resolvePhoneDbTarget(csPhone, sessionKey);
    fs.mkdirSync(path.dirname(target.filePath), { recursive: true });

    let entry = DB_POOL.get(target.filePath);
    if (!entry) {
        const db = new DatabaseSync(target.filePath);
        initSchema(db);
        entry = {
            db,
            filePath: target.filePath,
            filename: target.filename,
        };
        DB_POOL.set(target.filePath, entry);
    }

    return entry;
}

export function closePhoneDb(filePath) {
    const entry = DB_POOL.get(filePath);
    if (!entry) return;
    try {
        entry.db.close();
    } catch {
        // ignore close error
    }
    DB_POOL.delete(filePath);
}

/**
 * Read saved csPhone / csName from session auth binding or Baileys creds.json so restarts reconnect to the exact phone DB.
 */
export function readBoundIdentityFromAuthDir(authDir) {
    const bindingFile = path.join(authDir, 'phone-binding.json');
    if (fs.existsSync(bindingFile)) {
        try {
            const parsed = JSON.parse(fs.readFileSync(bindingFile, 'utf8'));
            const phone = normalizePhone(parsed?.csPhone, { assumeInternational: true });
            if (phone) {
                return { csPhone: phone, csName: String(parsed?.csName || '') };
            }
        } catch {
            // ignore malformed binding
        }
    }

    const credsFile = path.join(authDir, 'creds.json');
    if (fs.existsSync(credsFile)) {
        try {
            const creds = JSON.parse(fs.readFileSync(credsFile, 'utf8'));
            const me = creds?.me;
            const phone =
                normalizePhone(me?.phoneNumber, { assumeInternational: true }) ||
                phoneFromJid(me?.id) ||
                normalizePhone(String(me?.id || '').split(':')[0]?.split('@')[0], { assumeInternational: true });
            if (phone) {
                return { csPhone: phone, csName: String(me?.name || '') };
            }
        } catch {
            // ignore malformed creds
        }
    }

    return { csPhone: '', csName: '' };
}

export function writeBoundIdentityToAuthDir(authDir, csPhone, csName = '') {
    const normalized = normalizePhone(csPhone, { assumeInternational: true });
    if (!normalized) return;
    fs.mkdirSync(authDir, { recursive: true });
    const bindingFile = path.join(authDir, 'phone-binding.json');
    try {
        fs.writeFileSync(
            bindingFile,
            JSON.stringify({ csPhone: normalized, csName: String(csName || '') }, null, 2),
            'utf8'
        );
    } catch {
        // ignore write failure
    }
}

export function loadPhoneDbState(state) {
    if (!state?.db) return;
    const db = state.db;

    const metaRows = db.prepare('SELECT key, value FROM meta').all();
    const meta = new Map(metaRows.map((r) => [r.key, r.value]));
    if (!state.csPhone && meta.get('csPhone')) state.csPhone = meta.get('csPhone');
    if (!state.csName && meta.get('csName')) state.csName = meta.get('csName');
    state.lastConnectedAt = meta.get('lastConnectedAt') || state.lastConnectedAt || null;
    state.lastSyncedAt = meta.get('lastSyncedAt') || state.lastSyncedAt || null;

    state.contacts.clear();
    for (const c of db.prepare('SELECT jid, name, phone_number, lid FROM contacts').all()) {
        state.contacts.set(c.jid, {
            name: c.name || '',
            phoneNumber: c.phone_number || '',
            lid: c.lid || '',
        });
    }

    state.oldestByChat.clear();
    for (const row of db.prepare('SELECT jid, key_json, ts FROM oldest_chats').all()) {
        try {
            const parsedKey = JSON.parse(row.key_json);
            if (parsedKey && Number.isFinite(row.ts)) {
                state.oldestByChat.set(row.jid, { key: parsedKey, ts: row.ts });
            }
        } catch {
            // skip malformed key
        }
    }
}

export function saveMetaToDb(db, fields) {
    if (!db) return;
    const stmt = db.prepare(`
        INSERT INTO meta (key, value) VALUES (?, ?)
        ON CONFLICT(key) DO UPDATE SET value = excluded.value
    `);
    for (const [k, v] of Object.entries(fields)) {
        if (v === undefined) continue;
        stmt.run(k, v === null ? '' : String(v));
    }
}

export function upsertContactsToDb(db, entries) {
    if (!db || !entries.length) return;
    const stmt = db.prepare(`
        INSERT INTO contacts (jid, name, phone_number, lid, updated_at)
        VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(jid) DO UPDATE SET
            name = COALESCE(NULLIF(excluded.name, ''), contacts.name),
            phone_number = COALESCE(NULLIF(excluded.phone_number, ''), contacts.phone_number),
            lid = COALESCE(NULLIF(excluded.lid, ''), contacts.lid),
            updated_at = excluded.updated_at
    `);
    const now = formatIsoTz();
    db.exec('BEGIN');
    try {
        for (const item of entries) {
            if (!item?.jid) continue;
            stmt.run(item.jid, item.name || '', item.phoneNumber || '', item.lid || '', now);
        }
        db.exec('COMMIT');
    } catch (err) {
        db.exec('ROLLBACK');
        throw err;
    }
}

export function upsertOldestChatsToDb(db, entries) {
    if (!db || !entries.length) return;
    const stmt = db.prepare(`
        INSERT INTO oldest_chats (jid, key_json, ts)
        VALUES (?, ?, ?)
        ON CONFLICT(jid) DO UPDATE SET
            key_json = CASE WHEN excluded.ts < oldest_chats.ts THEN excluded.key_json ELSE oldest_chats.key_json END,
            ts = MIN(oldest_chats.ts, excluded.ts)
    `);
    db.exec('BEGIN');
    try {
        for (const item of entries) {
            if (!item?.jid || !item?.key || !Number.isFinite(item?.ts)) continue;
            stmt.run(item.jid, JSON.stringify(item.key), Math.trunc(item.ts));
        }
        db.exec('COMMIT');
    } catch (err) {
        db.exec('ROLLBACK');
        throw err;
    }
}

export function insertMessagesToDb(db, items) {
    if (!db || !items.length) return 0;
    const stmt = db.prepare(`
        INSERT OR IGNORE INTO messages (dedup_key, jid, phone, name, from_me, ts, time_str, date_str, text)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    `);
    let added = 0;
    db.exec('BEGIN');
    try {
        for (const item of items) {
            const dedupKey = item.dedup_key || `${item.jid}|${item.id}`;
            const res = stmt.run(
                dedupKey,
                item.jid || '',
                item.phone || '',
                item.name || '',
                item.fromMe ? 1 : 0,
                Math.trunc(item.ts || 0),
                item.time || '',
                item.date || '',
                String(item.text || '')
            );
            added += Number(res?.changes || 0);
        }
        db.exec('COMMIT');
        return added;
    } catch (err) {
        db.exec('ROLLBACK');
        throw err;
    }
}

/**
 * Migrate legacy JSONL/JSON directory for `sessionKey` once when `meta.json` matches the connected phone.
 */
export function migrateLegacyJsonlIfMatchingPhone(db, msgDir, csPhone, sessionKey) {
    const normalized = normalizePhone(csPhone, { assumeInternational: true });
    if (!db || !normalized || !fs.existsSync(msgDir)) return;

    const flagKey = `migrated_legacy_${sessionKey}`;
    const already = db.prepare('SELECT value FROM meta WHERE key = ?').get(flagKey);
    if (already?.value === '1') return;

    const metaFile = path.join(msgDir, 'meta.json');
    if (!fs.existsSync(metaFile)) {
        saveMetaToDb(db, { [flagKey]: '1' });
        return;
    }

    try {
        const legacyMeta = JSON.parse(fs.readFileSync(metaFile, 'utf8'));
        const legacyPhone = normalizePhone(legacyMeta?.csPhone, { assumeInternational: true });
        if (!legacyPhone || legacyPhone !== normalized) {
            // Do NOT leak messages belonging to a different phone number
            saveMetaToDb(db, { [flagKey]: '1' });
            return;
        }

        const contactsFile = path.join(msgDir, 'contacts.json');
        if (fs.existsSync(contactsFile)) {
            const contacts = JSON.parse(fs.readFileSync(contactsFile, 'utf8'));
            if (Array.isArray(contacts)) {
                upsertContactsToDb(db, contacts);
            }
        }

        const chatsIndexFile = path.join(msgDir, 'chats-index.json');
        if (fs.existsSync(chatsIndexFile)) {
            const oldest = JSON.parse(fs.readFileSync(chatsIndexFile, 'utf8'));
            if (Array.isArray(oldest)) {
                upsertOldestChatsToDb(db, oldest);
            }
        }

        const files = fs.readdirSync(msgDir).filter((f) => /^\d{4}-\d{2}-\d{2}\.jsonl$/.test(f)).sort();
        for (const file of files) {
            const dateStr = file.slice(0, 10);
            const raw = fs.readFileSync(path.join(msgDir, file), 'utf8');
            const batch = [];
            for (const line of raw.split('\n')) {
                if (!line.trim()) continue;
                try {
                    const row = JSON.parse(line);
                    if (!row?.text || !row?.jid) continue;
                    batch.push({
                        dedup_key: row.id || `${row.jid}|${row.ts}|${Math.random().toString(36).slice(2, 8)}`,
                        jid: row.jid,
                        phone: row.phone || '',
                        name: row.name || '',
                        fromMe: Boolean(row.fromMe),
                        ts: row.ts || 0,
                        time: row.time || '',
                        date: row.date || dateStr,
                        text: row.text,
                    });
                } catch {
                    // skip broken jsonl line
                }
            }
            if (batch.length > 0) {
                insertMessagesToDb(db, batch);
            }
        }

        saveMetaToDb(db, {
            csPhone: normalized,
            csName: legacyMeta?.csName || '',
            lastConnectedAt: legacyMeta?.lastConnectedAt || '',
            lastSyncedAt: legacyMeta?.lastSyncedAt || '',
            [flagKey]: '1',
        });
    } catch {
        // leave unflagged only on unexpected failure
    }
}

/**
 * Merge any pre-pairing staging DB rows into the newly paired phone SQLite DB.
 */
export function absorbStagingDbIntoPhoneDb(stagingFilePath, targetDb) {
    if (!targetDb || !fs.existsSync(stagingFilePath)) return;
    try {
        const staging = openPhoneDb('', path.basename(stagingFilePath).replace(/^staging-|\.sqlite$/g, ''));
        const contacts = staging.db.prepare('SELECT jid, name, phone_number AS phoneNumber, lid FROM contacts').all();
        if (contacts.length) upsertContactsToDb(targetDb, contacts);

        const oldest = staging.db.prepare('SELECT jid, key_json, ts FROM oldest_chats').all();
        if (oldest.length) {
            upsertOldestChatsToDb(
                targetDb,
                oldest.map((r) => ({ jid: r.jid, key: JSON.parse(r.key_json), ts: r.ts }))
            );
        }

        const msgs = staging.db.prepare('SELECT dedup_key, jid, phone, name, from_me, ts, time_str, date_str, text FROM messages').all();
        if (msgs.length) {
            insertMessagesToDb(
                targetDb,
                msgs.map((m) => ({
                    dedup_key: m.dedup_key,
                    jid: m.jid,
                    phone: m.phone,
                    name: m.name,
                    fromMe: Boolean(m.from_me),
                    ts: m.ts,
                    time: m.time_str,
                    date: m.date_str,
                    text: m.text,
                }))
            );
        }

        closePhoneDb(stagingFilePath);
        fs.rmSync(stagingFilePath, { force: true });
        fs.rmSync(`${stagingFilePath}-wal`, { force: true });
        fs.rmSync(`${stagingFilePath}-shm`, { force: true });
    } catch {
        // ignore merge error
    }
}

export function queryAvailableDates(db, limit = 90) {
    if (!db) return [];
    const rows = db.prepare(`
        SELECT
            date_str AS date,
            COUNT(DISTINCT COALESCE(NULLIF(phone, ''), jid)) AS chat_count,
            COUNT(*) AS message_count
        FROM messages
        GROUP BY date_str
        ORDER BY date_str DESC
        LIMIT ?
    `).all(Math.max(1, limit));

    return rows.map((r) => ({
        date: r.date,
        chat_count: Number(r.chat_count || 0),
        message_count: Number(r.message_count || 0),
    }));
}

export function queryDateStats(db, dateStr) {
    if (!db) return { messageCount: 0, chatCount: 0, lastTime: null, lastTs: null };
    const row = db.prepare(`
        SELECT
            COUNT(DISTINCT COALESCE(NULLIF(phone, ''), jid)) AS chat_count,
            COUNT(*) AS message_count,
            MAX(ts) AS last_ts
        FROM messages
        WHERE date_str = ?
    `).get(dateStr);

    const latest = row?.last_ts
        ? db.prepare(`
            SELECT time_str, ts
            FROM messages
            WHERE date_str = ?
            ORDER BY ts DESC, rowid DESC
            LIMIT 1
        `).get(dateStr)
        : null;

    return {
        messageCount: Number(row?.message_count || 0),
        chatCount: Number(row?.chat_count || 0),
        lastTime: latest?.time_str || null,
        lastTs: latest?.ts ? Number(latest.ts) : null,
    };
}

/**
 * Close and delete an isolated phone SQLite DB file (plus WAL/SHM sidecars).
 */
export function purgePhoneDb(csPhone) {
    const target = resolvePhoneDbTarget(csPhone, '');
    if (!target.normalizedPhone) return false;
    closePhoneDb(target.filePath);

    let removed = false;
    for (const suffix of ['', '-wal', '-shm']) {
        const sidecar = `${target.filePath}${suffix}`;
        if (fs.existsSync(sidecar)) {
            fs.rmSync(sidecar, { force: true });
            if (suffix === '') removed = true;
        }
    }

    return removed;
}

export function queryRangeMessageCount(db, startDate, endDate) {
    if (!db) return 0;
    const row = db.prepare(`
        SELECT COUNT(*) AS cnt FROM messages WHERE date_str BETWEEN ? AND ?
    `).get(startDate, endDate);
    return Number(row?.cnt || 0);
}

export function queryRangeStats(db, startDate, endDate, csPhone = '') {
    if (!db) return { messageCount: 0, chatCount: 0 };
    const normalizedCs = normalizePhone(csPhone, { assumeInternational: true });
    const row = db.prepare(`
        SELECT
            COUNT(*) AS message_count,
            COUNT(DISTINCT CASE
                WHEN ? != '' AND phone = ? THEN NULL
                ELSE COALESCE(NULLIF(phone, ''), jid)
            END) AS chat_count
        FROM messages
        WHERE date_str BETWEEN ? AND ?
    `).get(normalizedCs, normalizedCs, startDate, endDate);

    return {
        messageCount: Number(row?.message_count || 0),
        chatCount: Number(row?.chat_count || 0),
    };
}

export function queryLatestActivityByChat(db) {
    const map = new Map();
    if (!db) return map;
    for (const row of db.prepare('SELECT jid, MAX(ts) AS last_ts FROM messages GROUP BY jid').all()) {
        if (row?.jid && Number.isFinite(row?.last_ts)) {
            map.set(row.jid, Number(row.last_ts));
        }
    }
    return map;
}

export function queryMessagesInRange(db, startDate, endDate) {
    if (!db) return [];
    return db.prepare(`
        SELECT jid, phone, name, from_me, ts, time_str AS time, date_str AS date, text
        FROM messages
        WHERE date_str BETWEEN ? AND ?
        ORDER BY ts ASC
    `).all(startDate, endDate).map((r) => ({
        jid: r.jid,
        phone: r.phone,
        name: r.name,
        fromMe: Boolean(r.from_me),
        ts: Number(r.ts || 0),
        time: r.time || '',
        date: r.date,
        text: r.text,
    }));
}

export function pruneAllPhoneDbs(cutoffDateStr) {
    try {
        const files = fs.readdirSync(DATABASES_ROOT).filter((f) => f.endsWith('.sqlite'));
        for (const file of files) {
            const fullPath = path.join(DATABASES_ROOT, file);
            try {
                const entry = DB_POOL.get(fullPath) || { db: new DatabaseSync(fullPath), closeAfter: true };
                entry.db.prepare('DELETE FROM messages WHERE date_str < ?').run(cutoffDateStr);
                if (entry.closeAfter) {
                    entry.db.close();
                }
            } catch {
                // skip busy or malformed db
            }
        }
    } catch {
        // ignore prune failure
    }
}

