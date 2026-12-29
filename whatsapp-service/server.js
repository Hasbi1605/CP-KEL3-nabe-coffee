const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const express = require('express');
const { BaileysGateway, maskWhatsAppPhone } = require('./gateway');

const GROUP_JID_PATTERN = /^[A-Za-z0-9_-]+@g\.us$/;
const PHONE_PATTERN = /^\d{8,15}$/;

/**
 * Resolusi secret webhook keluar (Node -> Laravel).
 * Mendukung pemisahan WHATSAPP_WEBHOOK_SECRET dari WHATSAPP_SECRET (gateway masuk),
 * sambil tetap kompatibel mundur bila WHATSAPP_WEBHOOK_SECRET belum diatur.
 *
 * @param {Record<string, string|undefined>} [env]
 * @returns {string|null}
 */
function resolveWebhookSecret(env = process.env) {
    const dedicated = typeof env.WHATSAPP_WEBHOOK_SECRET === 'string' ? env.WHATSAPP_WEBHOOK_SECRET.trim() : '';
    if (dedicated !== '') {
        return dedicated;
    }

    const fallback = typeof env.WHATSAPP_SECRET === 'string' ? env.WHATSAPP_SECRET.trim() : '';

    return fallback !== '' ? fallback : null;
}

/**
 * Normalisasi dan validasi JID grup WhatsApp (@g.us).
 *
 * @param {unknown} value
 * @returns {string|null}
 */
function normalizeGroupJid(value) {
    if (typeof value !== 'string') {
        return null;
    }

    const trimmed = value.trim();

    return GROUP_JID_PATTERN.test(trimmed) ? trimmed : null;
}

/**
 * Penyimpanan dinamis & persisten untuk WHATSAPP_ADMIN_GROUP_JID.
 * File state disimpan DI LUAR folder auth_info/ agar tidak terhapus saat reset sesi.
 *
 * @param {{initialJid?: string|null, stateFile?: string|null}} [options]
 */
function createAdminGroupStore({ initialJid = null, stateFile = null } = {}) {
    let currentJid = normalizeGroupJid(initialJid);

    if (typeof stateFile === 'string' && stateFile.trim() !== '') {
        try {
            if (fs.existsSync(stateFile)) {
                const parsed = JSON.parse(fs.readFileSync(stateFile, 'utf8'));
                if (parsed && Object.prototype.hasOwnProperty.call(parsed, 'admin_group_jid')) {
                    currentJid = normalizeGroupJid(parsed.admin_group_jid);
                }
            }
        } catch {
            // Bila file state korup/tidak terbaca, tetap pakai fallback env.
        }
    }

    return {
        get() {
            return currentJid;
        },
        set(nextValue) {
            const normalized = nextValue === null || (typeof nextValue === 'string' && nextValue.trim() === '')
                ? null
                : normalizeGroupJid(nextValue);

            if (nextValue !== null && !(typeof nextValue === 'string' && nextValue.trim() === '') && normalized === null) {
                throw new Error('invalid_group_jid');
            }

            if (typeof stateFile === 'string' && stateFile.trim() !== '') {
                const dir = path.dirname(stateFile);
                fs.mkdirSync(dir, { recursive: true });
                const tmpFile = `${stateFile}.${process.pid}.${Date.now()}.tmp`;
                try {
                    fs.writeFileSync(
                        tmpFile,
                        JSON.stringify({ admin_group_jid: normalized, updated_at: new Date().toISOString() }, null, 2),
                        { mode: 0o600 },
                    );
                    fs.renameSync(tmpFile, stateFile);
                } catch (error) {
                    try {
                        fs.rmSync(tmpFile, { force: true });
                    } catch {
                        // Abaikan kegagalan pembersihan file sementara.
                    }
                    throw error;
                }
            }

            currentJid = normalized;

            return currentJid;
        },
    };
}

/**
 * Ambil isi teks dari payload pesan Baileys.
 *
 * @param {any} msg
 * @returns {string}
 */
function extractMessageText(msg) {
    const content = msg && msg.message ? msg.message : null;
    if (!content) {
        return '';
    }

    const unwrapped = content.ephemeralMessage && content.ephemeralMessage.message
        ? content.ephemeralMessage.message
        : content;

    const raw = unwrapped.conversation
        || (unwrapped.extendedTextMessage && unwrapped.extendedTextMessage.text)
        || '';

    return typeof raw === 'string' ? raw.trim() : '';
}

/**
 * Isi pesan yang dibalas admin. Laravel membaca kode reservasi dari sini,
 * jadi admin cukup membalas "konfirmasi" tanpa mengetik kodenya.
 *
 * @param {any} msg
 * @returns {string|null}
 */
function extractQuotedText(msg) {
    const content = msg && msg.message ? msg.message : null;
    const unwrapped = content && content.ephemeralMessage && content.ephemeralMessage.message
        ? content.ephemeralMessage.message
        : content;
    const context = unwrapped && unwrapped.extendedTextMessage && unwrapped.extendedTextMessage.contextInfo;
    if (!context || !context.quotedMessage) {
        return null;
    }

    // Balasan ke foto atau stiker tetap ditandai sebagai balasan.
    return extractMessageText({ message: context.quotedMessage }) || '[media]';
}

/**
 * Kabar "gagal diproses" hanya untuk pesan yang memang perintah, supaya obrolan
 * di grup tidak dibalas error saat server sedang bermasalah.
 *
 * @param {string} text
 * @param {string|null} quoted
 * @returns {boolean}
 */
function looksLikeCommand(text, quoted) {
    if (text.startsWith('/')) {
        return true;
    }

    return text.split(/\s+/).length <= 4
        && ((quoted !== null && /\bNABE-/i.test(quoted))
            || /^(nabe-|reservasi|hari ?ini|besok|lusa|kemarin|pending|kuota|detail|konfirm|batal|check ?-?in|cek ?in|dp\b|lunas|bantuan|help|lamaran|proposal|partnership|dibahas)/i.test(text));
}

/**
 * Buat pemroses pesan masuk dari Baileys.
 * Hanya meneruskan pesan teks dari grup admin terdaftar
 * (WHATSAPP_ADMIN_GROUP_JID) dan bukan pesan milik bot sendiri. Laravel yang
 * memutuskan mana perintah dan mana obrolan biasa.
 *
 * @param {{
 *   adminGroupJid?: string|null,
 *   getAdminGroupJid?: () => string|null,
 *   webhookUrl: string|null,
 *   secret: string|null,
 *   sendReply: (to: string, message: string, quoted?: any) => Promise<unknown>,
 *   fetchImpl?: typeof fetch,
 *   logger?: {error?: (...args: any[]) => void}
 * }} config
 */
function createIncomingCommandHandler({
    adminGroupJid = null,
    getAdminGroupJid = null,
    webhookUrl,
    secret,
    sendReply,
    fetchImpl = fetch,
    logger = console,
}) {
    const resolveAllowedGroup = typeof getAdminGroupJid === 'function'
        ? () => normalizeGroupJid(getAdminGroupJid())
        : () => normalizeGroupJid(adminGroupJid);
    const targetUrl = typeof webhookUrl === 'string' && webhookUrl.trim() !== ''
        ? webhookUrl.trim()
        : null;
    const sharedSecret = typeof secret === 'string' && secret !== '' ? secret : null;

    return async (upsert) => {
        const type = upsert && upsert.type ? upsert.type : 'notify';
        const allowedGroup = resolveAllowedGroup();
        if (type !== 'notify' || allowedGroup === null || targetUrl === null || sharedSecret === null) {
            return { processed: 0 };
        }

        const messages = Array.isArray(upsert && upsert.messages) ? upsert.messages : [];
        let processed = 0;

        for (const msg of messages) {
            if (!msg || !msg.key || msg.key.fromMe === true) {
                continue;
            }

            if (msg.key.remoteJid !== allowedGroup) {
                continue;
            }

            const text = extractMessageText(msg);
            if (text === '') {
                continue;
            }

            const quotedText = extractQuotedText(msg);
            const isCommand = looksLikeCommand(text, quotedText);

            let data = null;

            try {
                const fetchOptions = {
                    method: 'POST',
                    headers: {
                        'content-type': 'application/json',
                        'x-whatsapp-secret': sharedSecret,
                    },
                    body: JSON.stringify({
                        group_jid: allowedGroup,
                        message: text,
                        message_id: msg.key.id || null,
                        quoted_text: quotedText,
                        sender: msg.key.participant || null,
                        sender_name: typeof msg.pushName === 'string' && msg.pushName.trim() !== '' ? msg.pushName.trim() : null,
                        from_me: false,
                    }),
                };

                if (typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function') {
                    fetchOptions.signal = AbortSignal.timeout(10000);
                }

                const response = await fetchImpl(targetUrl, fetchOptions);

                if (!response.ok) {
                    if (logger && typeof logger.error === 'function') {
                        logger.error(`Webhook Laravel menolak perintah (HTTP ${response.status}).`);
                    }

                    if (!isCommand) {
                        continue;
                    }

                    try {
                        await sendReply(
                            allowedGroup,
                            `Perintah gagal diproses server (HTTP ${response.status}). Silakan coba lagi atau cek dashboard admin.`,
                            msg,
                        );
                    } catch (replyError) {
                        if (logger && typeof logger.error === 'function') {
                            logger.error('Gagal mengirim balasan error ke grup:', replyError.message);
                        }
                    }

                    continue;
                }

                data = await response.json();
            } catch (error) {
                if (logger && typeof logger.error === 'function') {
                    logger.error('Gagal meneruskan perintah WA ke Laravel:', error.message);
                }

                if (!isCommand) {
                    continue;
                }

                try {
                    await sendReply(
                        allowedGroup,
                        'Server sedang sibuk atau tidak terjangkau, jadi perintahnya belum tentu jalan (timeout). Coba lagi sebentar. Kalau tadi mengubah data, cek *detail*-nya dulu.',
                        msg,
                    );
                } catch (replyError) {
                    if (logger && typeof logger.error === 'function') {
                        logger.error('Gagal mengirim balasan error ke grup:', replyError.message);
                    }
                }

                continue;
            }

            if (data && data.handled && typeof data.reply === 'string' && data.reply.trim() !== '') {
                try {
                    await sendReply(allowedGroup, data.reply, msg);
                    processed += 1;
                } catch (replyError) {
                    if (logger && typeof logger.error === 'function') {
                        logger.error('Gagal mengirim balasan perintah ke grup:', replyError.message);
                    }
                }
            }
        }

        return { processed };
    };
}

/**
 * Bangun ringkasan status terstandar dari gateway (atau null bila nonaktif).
 *
 * @param {any} gateway
 * @param {string|null} adminGroupJid
 */
function buildGatewayStatus(gateway, adminGroupJid) {
    if (gateway === null) {
        return {
            ok: true,
            enabled: false,
            connected: false,
            state: 'disabled',
            hasQr: false,
            qrUpdatedAt: null,
            phone: null,
            adminGroupJid,
            lastError: null,
        };
    }

    if (typeof gateway.getStatus === 'function') {
        const snapshot = gateway.getStatus();

        return {
            ok: true,
            enabled: true,
            connected: Boolean(snapshot.connected),
            state: snapshot.state || (snapshot.connected ? 'connected' : 'disconnected'),
            hasQr: Boolean(snapshot.hasQr),
            qrUpdatedAt: snapshot.qrUpdatedAt || null,
            phone: snapshot.phone || null,
            adminGroupJid,
            lastError: snapshot.lastError || null,
        };
    }

    const connected = Boolean(gateway.isConnected());
    const rawPhone = typeof gateway.getPhone === 'function' ? gateway.getPhone() : null;

    return {
        ok: true,
        enabled: true,
        connected,
        state: connected ? 'connected' : 'disconnected',
        hasQr: false,
        qrUpdatedAt: null,
        phone: rawPhone,
        adminGroupJid,
        lastError: null,
    };
}

/**
 * @param {{
 *   isConnected: () => boolean,
 *   getPhone: () => string|null,
 *   send: (to: string, message: string) => Promise<string|null>,
 *   listGroups?: () => Promise<Array<{jid: string, subject: string}>>,
 *   getStatus?: () => object,
 *   getQr?: () => {qr: string|null, updatedAt: string|null},
 *   reconnect?: () => Promise<{ok: boolean, error?: string, status?: object}>,
 *   resetSession?: () => Promise<{ok: boolean, error?: string, status?: object}>
 * }|null} gateway
 * @param {{secret?: string|null, adminGroupJid?: string|null, adminGroupStore?: {get: () => string|null, set: (jid: string|null) => string|null}}} [options]
 */
function createApp(gateway, options = {}) {
    const app = express();
    app.use(express.json({ limit: '64kb' }));

    // Autentikasi endpoint sensitif (/status, /qr, /groups, /reconnect, /reset-session, /admin-group, /send)
    // dengan shared secret (header X-WhatsApp-Secret). Fail-closed: tanpa secret, semua ditolak 503.
    const secret = typeof options.secret === 'string' && options.secret !== ''
        ? options.secret
        : null;

    const groupStore = options.adminGroupStore
        || createAdminGroupStore({ initialJid: options.adminGroupJid || null });

    const secretBuffer = secret !== null ? Buffer.from(secret, 'utf8') : null;

    const isAuthorized = (req) => {
        if (secretBuffer === null) {
            return false;
        }

        const provided = req.get('x-whatsapp-secret');
        if (typeof provided !== 'string' || provided === '') {
            return false;
        }

        const providedBuffer = Buffer.from(provided, 'utf8');

        // Bandingkan panjang byte Buffer agar header multi-byte UTF-8 tidak melempar RangeError.
        if (providedBuffer.length !== secretBuffer.length) {
            return false;
        }

        return crypto.timingSafeEqual(providedBuffer, secretBuffer);
    };

    const requireSecret = (req, res, next) => {
        if (secret === null) {
            return res.status(503).json({ ok: false, error: 'secret_not_configured' });
        }

        if (!isAuthorized(req)) {
            return res.status(401).json({ ok: false, error: 'unauthorized' });
        }

        return next();
    };

    app.get('/health', (req, res) => {
        const snapshot = buildGatewayStatus(gateway, groupStore.get());
        res.json({
            ok: true,
            enabled: snapshot.enabled,
            connected: snapshot.connected,
            state: snapshot.state,
            adminGroupConfigured: groupStore.get() !== null,
        });
    });

    app.get('/status', requireSecret, (req, res) => {
        res.set('Cache-Control', 'no-store');
        res.json(buildGatewayStatus(gateway, groupStore.get()));
    });

    app.get('/qr', requireSecret, (req, res) => {
        res.set('Cache-Control', 'no-store');

        if (gateway === null) {
            return res.json({ ok: true, state: 'disabled', qr: null, updatedAt: null });
        }

        const snapshot = buildGatewayStatus(gateway, groupStore.get());
        const qrData = typeof gateway.getQr === 'function'
            ? gateway.getQr()
            : { qr: null, updatedAt: null };

        return res.json({
            ok: true,
            state: snapshot.state,
            qr: qrData.qr || null,
            updatedAt: qrData.updatedAt || null,
        });
    });

    app.post('/reconnect', requireSecret, async (req, res) => {
        res.set('Cache-Control', 'no-store');

        if (gateway === null) {
            return res.status(503).json({ ok: false, error: 'gateway_disabled' });
        }

        if (typeof gateway.reconnect !== 'function') {
            return res.status(501).json({ ok: false, error: 'reconnect_not_supported' });
        }

        try {
            const result = await gateway.reconnect();
            if (!result.ok) {
                const statusCode = result.error === 'operation_in_progress' ? 409 : 502;

                return res.status(statusCode).json({ ok: false, error: result.error || 'reconnect_failed' });
            }

            return res.json({
                ...buildGatewayStatus(gateway, groupStore.get()),
                loggedOut: Boolean(result.loggedOut),
            });
        } catch (error) {
            return res.status(502).json({ ok: false, error: error.message || 'reconnect_failed' });
        }
    });

    app.post('/reset-session', requireSecret, async (req, res) => {
        res.set('Cache-Control', 'no-store');

        if (gateway === null) {
            return res.status(503).json({ ok: false, error: 'gateway_disabled' });
        }

        if (typeof gateway.resetSession !== 'function') {
            return res.status(501).json({ ok: false, error: 'reset_not_supported' });
        }

        try {
            const result = await gateway.resetSession();
            if (!result.ok) {
                const statusCode = result.error === 'operation_in_progress' ? 409 : 502;

                return res.status(statusCode).json({ ok: false, error: result.error || 'reset_failed' });
            }

            return res.json({
                ...buildGatewayStatus(gateway, groupStore.get()),
                loggedOut: Boolean(result.loggedOut),
            });
        } catch (error) {
            return res.status(502).json({ ok: false, error: error.message || 'reset_failed' });
        }
    });

    app.put('/admin-group', requireSecret, (req, res) => {
        res.set('Cache-Control', 'no-store');
        const rawJid = req.body ? req.body.admin_group_jid : undefined;

        if (rawJid === null || rawJid === '' || (typeof rawJid === 'string' && rawJid.trim() === '')) {
            try {
                const saved = groupStore.set(null);

                return res.json({ ok: true, adminGroupJid: saved });
            } catch (error) {
                return res.status(500).json({ ok: false, error: error.message || 'save_failed' });
            }
        }

        if (typeof rawJid !== 'string') {
            return res.status(400).json({ ok: false, error: 'invalid_group_jid' });
        }

        const trimmed = rawJid.trim();
        if (PHONE_PATTERN.test(trimmed)) {
            return res.status(403).json({ ok: false, error: 'personal_recipient_forbidden' });
        }

        const normalized = normalizeGroupJid(trimmed);
        if (normalized === null) {
            return res.status(400).json({ ok: false, error: 'invalid_group_jid' });
        }

        try {
            const saved = groupStore.set(normalized);

            return res.json({ ok: true, adminGroupJid: saved });
        } catch (error) {
            return res.status(500).json({ ok: false, error: error.message || 'save_failed' });
        }
    });

    app.get('/groups', requireSecret, async (req, res) => {
        res.set('Cache-Control', 'no-store');

        if (gateway === null || !gateway.isConnected()) {
            return res.status(503).json({ ok: false, error: 'gateway_not_connected' });
        }

        try {
            const groups = typeof gateway.listGroups === 'function'
                ? await gateway.listGroups()
                : [];

            return res.json({ ok: true, groups });
        } catch (error) {
            return res.status(502).json({ ok: false, error: error.message || 'list_groups_failed' });
        }
    });

    app.post('/send', requireSecret, async (req, res, next) => {
        try {
            const { to, message } = req.body || {};

            if (typeof to !== 'string' || typeof message !== 'string' || message.trim() === '') {
                return res.status(400).json({ ok: false, error: 'invalid_request' });
            }

            const target = to.trim();

            // Keputusan PM (25 Des 2026): bot WhatsApp hanya melayani 1 grup admin
            // terdaftar (@g.us) dan dilarang mengirim pesan ke nomor pribadi pelanggan.
            if (PHONE_PATTERN.test(target)) {
                return res.status(403).json({ ok: false, error: 'personal_recipient_forbidden' });
            }

            if (!GROUP_JID_PATTERN.test(target)) {
                return res.status(400).json({ ok: false, error: 'invalid_request' });
            }

            const adminGroupJid = groupStore.get();
            if (adminGroupJid === null) {
                return res.status(503).json({ ok: false, error: 'admin_group_not_configured' });
            }

            if (target !== adminGroupJid) {
                return res.status(403).json({ ok: false, error: 'recipient_not_allowed' });
            }

            if (gateway === null || !gateway.isConnected()) {
                return res.status(503).json({ ok: false, error: 'gateway_not_connected' });
            }

            try {
                const messageId = await gateway.send(adminGroupJid, message);

                return res.json({ ok: true, messageId });
            } catch (error) {
                return res.status(502).json({ ok: false, error: error.message || 'send_failed' });
            }
        } catch (error) {
            return next(error);
        }
    });

    // Middleware error Express 4: tangkap JSON rusak (SyntaxError) dan error tak terduga
    // supaya proses Node.js tidak pernah crash oleh input HTTP tidak valid.
    // eslint-disable-next-line no-unused-vars
    app.use((err, req, res, next) => {
        if (err && err.type === 'entity.parse.failed') {
            return res.status(400).json({ ok: false, error: 'invalid_json' });
        }

        if (err && err.type === 'entity.too.large') {
            return res.status(413).json({ ok: false, error: 'payload_too_large' });
        }

        return res.status(500).json({ ok: false, error: 'internal_error' });
    });

    return app;
}

if (require.main === module) {
    const port = Number(process.env.PORT || 3001);
    const host = process.env.WHATSAPP_HOST || '127.0.0.1';
    const secret = process.env.WHATSAPP_SECRET || null;
    const webhookSecret = resolveWebhookSecret(process.env);
    const webhookUrl = process.env.WHATSAPP_COMMAND_WEBHOOK_URL || 'http://127.0.0.1:8000/whatsapp/webhook';
    const enabled = process.env.BAILEYS_ENABLED === 'true';
    const printTerminalQr = process.env.WHATSAPP_PRINT_TERMINAL_QR === 'true';
    const authDir = process.env.AUTH_DIR || `${__dirname}/auth_info`;
    const stateFile = process.env.WHATSAPP_STATE_FILE || path.join(__dirname, '.runtime-state.json');

    const adminGroupStore = createAdminGroupStore({
        initialJid: process.env.WHATSAPP_ADMIN_GROUP_JID || null,
        stateFile,
    });

    let gateway = null;
    const handleIncoming = createIncomingCommandHandler({
        getAdminGroupJid: () => adminGroupStore.get(),
        webhookUrl,
        secret: webhookSecret,
        sendReply: (to, message, quoted) => gateway.send(to, message, quoted),
    });

    gateway = enabled
        ? new BaileysGateway({ authDir, onMessage: handleIncoming, printTerminalQr })
        : null;
    const app = createApp(gateway, { secret, adminGroupStore });

    app.listen(port, host, async () => {
        console.log(`nabe-whatsapp-service berjalan di ${host}:${port} (Baileys ${enabled ? 'aktif' : 'nonaktif'})`);

        if (gateway !== null) {
            try {
                await gateway.start();
            } catch (error) {
                console.error('Gagal memulai Baileys:', error.message);
            }
        }
    });
}

module.exports = {
    createApp,
    createAdminGroupStore,
    createIncomingCommandHandler,
    extractMessageText,
    normalizeGroupJid,
    maskWhatsAppPhone,
    resolveWebhookSecret,
    BaileysGateway,
};
