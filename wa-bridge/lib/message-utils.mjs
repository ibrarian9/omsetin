import { extractMessageContent, jidDecode } from '@whiskeysockets/baileys';
import { TIMEZONE, formatIsoTz, tzOffsetSuffix } from './config.mjs';

export const dateFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

const timeFormatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: TIMEZONE,
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

export { formatIsoTz };

export function formatDateTz(unixSec) {
    return dateFormatter.format(new Date(unixSec * 1000));
}

export function formatTimeTz(unixSec) {
    return timeFormatter.format(new Date(unixSec * 1000));
}

export function todayDateTz() {
    return dateFormatter.format(new Date());
}

export function zonedMidnightEpoch(dateStr) {
    const offset = tzOffsetSuffix();
    const ms = Date.parse(`${dateStr}T00:00:00${offset}`);
    return Number.isFinite(ms) ? Math.floor(ms / 1000) : Math.floor(Date.now() / 1000);
}

export function isValidSessionKey(key) {
    return typeof key === 'string' && /^[a-zA-Z0-9_-]{2,64}$/.test(key);
}

export function isValidDateString(str) {
    return typeof str === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(str);
}

export function resolveDateRange(startInput, endInput) {
    const fallback = todayDateTz();
    let start = isValidDateString(startInput) ? startInput : (isValidDateString(endInput) ? endInput : fallback);
    let end = isValidDateString(endInput) ? endInput : start;
    if (start > end) {
        [start, end] = [end, start];
    }
    return { startDate: start, endDate: end };
}

export function normalizePhone(raw, { assumeInternational = false } = {}) {
    const trimmed = String(raw || '').trim();
    if (!trimmed) return '';
    const hasPlus = trimmed.startsWith('+');
    const digits = trimmed.replace(/[^0-9]/g, '');
    if (!digits) return '';

    let normalized = digits;
    if (!hasPlus && normalized.startsWith('00') && normalized.length >= 9) {
        normalized = normalized.slice(2);
    } else if (normalized.startsWith('0')) {
        normalized = '62' + normalized.slice(1);
    } else if (
        !hasPlus &&
        !assumeInternational &&
        !normalized.startsWith('62') &&
        /^8[1235789][0-9]{6,10}$/.test(normalized) &&
        !/^(?:852\d{8}|853\d{8}|855\d{8,9}|856\d{8,10}|886\d{8,9}|880\d{10})$/.test(normalized)
    ) {
        normalized = '62' + normalized;
    }

    if (normalized.length < 8 || normalized.length > 16) return '';
    return normalized;
}

export function phoneFromJid(jid) {
    if (!jid) return '';
    const dec = jidDecode(jid);
    if (!dec || !dec.user) return '';
    if (dec.server === 's.whatsapp.net' || dec.server === 'c.us' || dec.server === 'hosted') {
        return normalizePhone(dec.user, { assumeInternational: true });
    }
    return '';
}

export function isIgnoredChatJid(jid) {
    if (!jid || typeof jid !== 'string') return true;
    const lower = jid.toLowerCase();
    return (
        lower === 'status@broadcast' ||
        lower.endsWith('@g.us') ||
        lower.endsWith('@broadcast') ||
        lower.endsWith('@newsletter')
    );
}

export function unwrapTimestampSeconds(rawTs) {
    if (!rawTs) return Math.floor(Date.now() / 1000);
    let sec = 0;
    if (typeof rawTs === 'number') {
        sec = rawTs;
    } else if (typeof rawTs === 'bigint') {
        sec = Number(rawTs);
    } else if (typeof rawTs === 'object' && typeof rawTs.toNumber === 'function') {
        sec = rawTs.toNumber();
    } else if (typeof rawTs === 'object' && typeof rawTs.low === 'number') {
        sec = rawTs.low;
    } else {
        sec = Number(rawTs);
    }
    if (!Number.isFinite(sec) || sec <= 0) {
        return Math.floor(Date.now() / 1000);
    }
    return sec > 1e12 ? Math.floor(sec / 1000) : Math.trunc(sec);
}

export function unwrapTextPayload(rawMessage) {
    if (!rawMessage || typeof rawMessage !== 'object') return null;
    const wrappers = [
        rawMessage.deviceSentMessage?.message,
        rawMessage.ephemeralMessage?.message,
        rawMessage.viewOnceMessage?.message,
        rawMessage.viewOnceMessageV2?.message,
        rawMessage.documentWithCaptionMessage?.message,
        rawMessage.editedMessage?.message,
        rawMessage.protocolMessage?.editedMessage,
    ];
    for (const inner of wrappers) {
        if (inner) return unwrapTextPayload(inner);
    }
    return extractMessageContent(rawMessage) || rawMessage;
}

function appendAdTitleIfAny(text, contextInfo) {
    const clean = String(text || '').trim();
    if (!clean) return null;
    const adTitle = contextInfo?.externalAdReply?.title?.trim();
    return adTitle ? `[Ad: ${adTitle}] ${clean}` : clean;
}

/**
 * Extract pure text (conversations, CTWA replies, media captions, interactive buttons/lists) skipping raw media blobs.
 */
export function extractTextOnly(rawMessage, depth = 0) {
    if (!rawMessage || depth > 5) return null;
    const content = unwrapTextPayload(rawMessage);
    if (!content) return null;

    if (content.editedMessage?.message) {
        return extractTextOnly(content.editedMessage.message, depth + 1);
    }
    if (typeof content.conversation === 'string' && content.conversation.trim() !== '') {
        return content.conversation.trim();
    }

    const adAwareFields = [
        [content.extendedTextMessage?.text, content.extendedTextMessage?.contextInfo],
        [content.imageMessage?.caption, content.imageMessage?.contextInfo],
        [content.videoMessage?.caption, content.videoMessage?.contextInfo],
        [content.documentMessage?.caption, content.documentMessage?.contextInfo],
    ];
    for (const [candidate, ctx] of adAwareFields) {
        if (typeof candidate === 'string' && candidate.trim() !== '') {
            return appendAdTitleIfAny(candidate, ctx);
        }
    }

    const replyText =
        content.buttonsResponseMessage?.selectedDisplayText ||
        content.templateButtonReplyMessage?.selectedDisplayText ||
        content.interactiveResponseMessage?.body?.text;
    if (typeof replyText === 'string' && replyText.trim() !== '') {
        return replyText.trim();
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

    return null;
}

/**
 * Collect messages embedded inside chats.upsert / messaging-history.set chat records while capturing contact names.
 */
export function collectEmbeddedChatMessages(chats, onContact) {
    const messages = [];
    if (!Array.isArray(chats)) return messages;

    for (const chat of chats) {
        if (chat?.id && chat?.name && typeof onContact === 'function') {
            onContact({ id: chat.id, name: chat.name });
        }
        if (!Array.isArray(chat?.messages)) continue;
        for (const entry of chat.messages) {
            if (entry?.message?.key && entry?.message?.message) {
                messages.push(entry.message);
            }
        }
    }
    return messages;
}

