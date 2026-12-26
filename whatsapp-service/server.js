const crypto = require('node:crypto');
const express = require('express');
const { BaileysGateway } = require('./gateway');

const GROUP_JID_PATTERN = /^[A-Za-z0-9_-]+@g\.us$/;
const PHONE_PATTERN = /^\d{8,15}$/;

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
 * Buat pemroses pesan masuk dari Baileys.
 * Hanya meneruskan perintah berawalan "/" yang berasal dari grup admin
 * terdaftar (WHATSAPP_ADMIN_GROUP_JID) dan bukan pesan milik bot sendiri.
 *
 * @param {{
 *   adminGroupJid: string|null,
 *   webhookUrl: string|null,
 *   secret: string|null,
 *   sendReply: (to: string, message: string) => Promise<unknown>,
 *   fetchImpl?: typeof fetch,
 *   logger?: {error?: (...args: any[]) => void}
 * }} config
 */
function createIncomingCommandHandler({
    adminGroupJid,
    webhookUrl,
    secret,
    sendReply,
    fetchImpl = fetch,
    logger = console,
}) {
    const allowedGroup = normalizeGroupJid(adminGroupJid);
    const targetUrl = typeof webhookUrl === 'string' && webhookUrl.trim() !== ''
        ? webhookUrl.trim()
        : null;
    const sharedSecret = typeof secret === 'string' && secret !== '' ? secret : null;

    return async (upsert) => {
        const type = upsert && upsert.type ? upsert.type : 'notify';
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
            if (!text.startsWith('/')) {
                continue;
            }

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

                    try {
                        await sendReply(
                            allowedGroup,
                            `Perintah gagal diproses server (HTTP ${response.status}). Silakan coba lagi atau cek dashboard admin.`,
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

                try {
                    await sendReply(
                        allowedGroup,
                        'Perintah gagal diproses (server tidak terjangkau atau timeout). Coba lagi sebentar.',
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
                    await sendReply(allowedGroup, data.reply);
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
 * @param {{
 *   isConnected: () => boolean,
 *   getPhone: () => string|null,
 *   send: (to: string, message: string) => Promise<string|null>,
 *   listGroups?: () => Promise<Array<{jid: string, subject: string}>>
 * }|null} gateway
 * @param {{secret?: string|null, adminGroupJid?: string|null}} [options]
 */
function createApp(gateway, options = {}) {
    const app = express();
    app.use(express.json({ limit: '64kb' }));

    // Autentikasi endpoint sensitif (/status, /groups, dan /send) dengan shared secret
    // (header X-WhatsApp-Secret). Fail-closed: bila secret tidak dikonfigurasi,
    // semua permintaan ditolak (503). /health tetap terbuka tanpa data sensitif.
    const secret = typeof options.secret === 'string' && options.secret !== ''
        ? options.secret
        : null;

    const adminGroupJid = normalizeGroupJid(options.adminGroupJid);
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

        // Bandingkan panjang byte Buffer (bukan panjang UTF-16 string) agar
        // header multi-byte UTF-8 tidak melempar RangeError di timingSafeEqual.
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
        res.json({
            ok: true,
            enabled: gateway !== null,
            connected: gateway !== null && gateway.isConnected(),
            adminGroupConfigured: adminGroupJid !== null,
        });
    });

    app.get('/status', requireSecret, (req, res) => {
        res.json({
            ok: true,
            enabled: gateway !== null,
            connected: gateway !== null && gateway.isConnected(),
            phone: gateway !== null ? gateway.getPhone() : null,
            adminGroupJid,
        });
    });

    app.get('/groups', requireSecret, async (req, res) => {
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
    // Default loopback: service hanya bisa dijangkau dari mesin yang sama
    // (Laravel). Ubah ke 0.0.0.0 hanya bila service benar-benar internal
    // dan autentikasi secret tetap aktif.
    const host = process.env.WHATSAPP_HOST || '127.0.0.1';
    const secret = process.env.WHATSAPP_SECRET || null;
    const adminGroupJid = normalizeGroupJid(process.env.WHATSAPP_ADMIN_GROUP_JID);
    const webhookUrl = process.env.WHATSAPP_COMMAND_WEBHOOK_URL || 'http://127.0.0.1:8000/whatsapp/webhook';
    const enabled = process.env.BAILEYS_ENABLED === 'true';
    const authDir = process.env.AUTH_DIR || `${__dirname}/auth_info`;

    let gateway = null;
    const handleIncoming = createIncomingCommandHandler({
        adminGroupJid,
        webhookUrl,
        secret,
        sendReply: (to, message) => gateway.send(to, message),
    });

    gateway = enabled ? new BaileysGateway({ authDir, onMessage: handleIncoming }) : null;
    const app = createApp(gateway, { secret, adminGroupJid });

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
    createIncomingCommandHandler,
    extractMessageText,
    normalizeGroupJid,
    BaileysGateway,
};
