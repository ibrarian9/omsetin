#!/usr/bin/env node
/**
 * Patches @whiskeysockets/baileys@7.0.0 with upstream PR #2765 (Fixes #2737):
 *   1. Rotate `creds.advSecretKey` and re-render the active pairing QR when
 *      WhatsApp sends `<notification type="companion_reg_refresh">`.
 *   2. Allow `sendMessageAck` to acknowledge pre-pairing notifications before
 *      `creds.me` is populated.
 *
 * Without this patch, WhatsApp Mobile hangs and fails linking on QR scan
 * whenever the server retires the initial `advSecretKey`.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const projectRoot = path.resolve(__dirname, '..');
const baileysLibDir = path.join(projectRoot, 'node_modules', '@whiskeysockets', 'baileys', 'lib');
const quiet = process.argv.includes('--quiet');

function log(message) {
    if (!quiet) {
        console.log(`[patch-baileys] ${message}`);
    }
}

function replaceOnce(source, target, replacement, label) {
    const idx = source.indexOf(target);
    if (idx === -1) {
        throw new Error(`Target snippet not found for ${label}`);
    }
    return source.slice(0, idx) + replacement + source.slice(idx + target.length);
}

function applyFilePatch({ relativePath, marker, transform }) {
    const filePath = path.join(baileysLibDir, relativePath);
    if (!fs.existsSync(filePath)) {
        throw new Error(`Missing target file: ${filePath}`);
    }

    const original = fs.readFileSync(filePath, 'utf8');
    if (original.includes(marker)) {
        return false;
    }

    const updated = transform(original);
    if (!updated.includes(marker)) {
        throw new Error(`Patch transform failed verification for ${relativePath}`);
    }

    fs.writeFileSync(filePath, updated, 'utf8');
    log(`Patched ${relativePath}`);
    return true;
}

function patchCompanionRegClientUtils() {
    const addition = `
/**
 * Holds the ref currently on screen so it can be re-rendered without consuming another ref.
 */
export const makePairingQRRenderer = (refs, render) => {
    let index = 0;
    let current;
    return {
        next() {
            const ref = refs[index];
            if (ref === undefined) {
                return false;
            }
            index += 1;
            current = ref;
            render(ref);
            return true;
        },
        refresh() {
            if (current === undefined) {
                return false;
            }
            render(current);
            return true;
        }
    };
};

const COMPANION_REG_REFRESH_CHILDREN = ['companion_reg_refresh', 'pair-device-rotate-qr'];

/**
 * Rotates advSecretKey when WhatsApp retires unpaired companion registration material.
 */
export const handleCompanionRegRefresh = (node, { creds, emitCredsUpdate, refreshQR, logger }) => {
    if (!COMPANION_REG_REFRESH_CHILDREN.some(tag => getBinaryNodeChild(node, tag))) {
        logger.warn({ node }, 'companion_reg_refresh carries neither expected child; ignoring');
        return 'ignored_malformed';
    }
    if (creds.me) {
        logger.debug({ id: node.attrs.id }, 'companion_reg_refresh on a registered session; keeping the adv secret');
        return 'ignored_registered';
    }
    creds.advSecretKey = randomBytes(32).toString('base64');
    emitCredsUpdate({ advSecretKey: creds.advSecretKey });
    logger.info({ id: node.attrs.id }, 'rotated the adv secret the server asked to retire; re-rendering the pairing QR');
    refreshQR();
    return 'rotated';
};
`;

    return applyFilePatch({
        relativePath: path.join('Utils', 'companion-reg-client-utils.js'),
        marker: 'export const handleCompanionRegRefresh',
        transform(source) {
            let content = source;
            if (!content.includes("from 'crypto'")) {
                content = `import { randomBytes } from 'crypto';\nimport { getBinaryNodeChild } from '../WABinary/index.js';\n` + content;
            }
            const sourceMapMarker = '//# sourceMappingURL=';
            const mapIdx = content.lastIndexOf(sourceMapMarker);
            if (mapIdx !== -1) {
                return content.slice(0, mapIdx) + addition + '\n' + content.slice(mapIdx);
            }
            return content.trimEnd() + '\n' + addition;
        },
    });
}

function patchSocketJs() {
    return applyFilePatch({
        relativePath: path.join('Socket', 'socket.js'),
        marker: 'handleCompanionRegRefresh',
        transform(source) {
            let content = replaceOnce(
                source,
                "getNextPreKeysNode, makeEventBuffer, makeNoiseHandler,",
                "getNextPreKeysNode, handleCompanionRegRefresh, makeEventBuffer, makeNoiseHandler, makePairingQRRenderer,",
                'socket.js imports'
            );

            content = replaceOnce(
                content,
                "    // QR gen\n    ws.on('CB:iq,type:set,pair-device', async (stanza) => {",
                "    let refreshPairingQR;\n    // QR gen\n    ws.on('CB:iq,type:set,pair-device', async (stanza) => {",
                'socket.js refreshPairingQR declaration'
            );

            content = replaceOnce(
                content,
                `        const advB64 = creds.advSecretKey;
        let qrMs = qrTimeout || 60000; // time to let a QR live
        const genPairQR = () => {
            if (!ws.isOpen) {
                return;
            }
            const refNode = refNodes.shift();
            if (!refNode) {
                void end(new Boom('QR refs attempts ended', { statusCode: DisconnectReason.timedOut }));
                return;
            }
            const ref = refNode.content.toString('utf-8');
            const qr = buildPairingQRData(ref, noiseKeyB64, identityKeyB64, advB64, browser);
            ev.emit('connection.update', { qr });
            qrTimer = setTimeout(genPairQR, qrMs);
            qrMs = qrTimeout || 20000; // shorter subsequent qrs
        };
        genPairQR();
    });`,
                `        const renderer = makePairingQRRenderer(
            refNodes.map(refNode => refNode.content.toString('utf-8')),
            ref => ev.emit('connection.update', {
                qr: buildPairingQRData(ref, noiseKeyB64, identityKeyB64, creds.advSecretKey, browser)
            })
        );
        refreshPairingQR = () => void renderer.refresh();
        let qrMs = qrTimeout || 60000; // time to let a QR live
        const genPairQR = () => {
            if (!ws.isOpen) {
                return;
            }
            if (!renderer.next()) {
                void end(new Boom('QR refs attempts ended', { statusCode: DisconnectReason.timedOut }));
                return;
            }
            qrTimer = setTimeout(genPairQR, qrMs);
            qrMs = qrTimeout || 20000; // shorter subsequent qrs
        };
        genPairQR();
    });
    ws.on('CB:notification,type:companion_reg_refresh', (node) => {
        handleCompanionRegRefresh(node, {
            creds,
            emitCredsUpdate: update => ev.emit('creds.update', update),
            refreshQR: () => refreshPairingQR?.(),
            logger
        });
    });`,
                'socket.js pair-device QR renderer and companion_reg_refresh listener'
            );

            return content;
        },
    });
}

function patchMessagesRecvJs() {
    return applyFilePatch({
        relativePath: path.join('Socket', 'messages-recv.js'),
        marker: 'cannot ack a message before creds.me is set',
        transform(source) {
            return replaceOnce(
                source,
                `    const sendMessageAck = async (node, errorCode) => {
        const stanza = buildAckStanza(node, errorCode, authState.creds.me.id);
        logger.debug({ recv: { tag: node.tag, attrs: node.attrs }, sent: stanza.attrs }, 'sent ack');
        await sendNode(stanza);
    };`,
                `    const sendMessageAck = async (node, errorCode) => {
        const meId = authState.creds.me?.id;
        if (node.tag === 'message' && !meId) {
            throw new Boom('cannot ack a message before creds.me is set');
        }
        const stanza = buildAckStanza(node, errorCode, meId);
        logger.debug({ recv: { tag: node.tag, attrs: node.attrs }, sent: stanza.attrs }, 'sent ack');
        await sendNode(stanza);
    };`,
                'messages-recv.js sendMessageAck unpaired ack guard'
            );
        },
    });
}

function main() {
    if (!fs.existsSync(baileysLibDir)) {
        log('Baileys not installed yet; skipping patch.');
        return;
    }

    const changed = [
        patchCompanionRegClientUtils(),
        patchSocketJs(),
        patchMessagesRecvJs(),
    ].some(Boolean);

    if (!changed) {
        log('Baileys companion_reg_refresh patch already applied.');
    }
}

main();

