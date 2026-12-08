const crypto = require('node:crypto');
const express = require('express');
const { BaileysGateway } = require('./gateway');

/**
 * @param {{isConnected: () => boolean, getPhone: () => string|null, send: (to: string, message: string) => Promise<string|null>}|null} gateway
 * @param {{secret?: string|null}} [options] Secret bersama untuk endpoint terproteksi (/status, /send).
 */
function createApp(gateway, options = {}) {
    const app = express();
    app.use(express.json({ limit: '64kb' }));

    // Autentikasi endpoint sensitif (/status dan /send) dengan shared secret
    // (header X-WhatsApp-Secret). Fail-closed: bila secret tidak dikonfigurasi,
    // semua permintaan ke /status dan /send ditolak (503). /health tetap terbuka
    // tanpa data sensitif (hanya status hidup/terhubung).
    const secret = typeof options.secret === 'string' && options.secret !== ''
        ? options.secret
        : null;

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
        });
    });

    app.get('/status', requireSecret, (req, res) => {
        res.json({
            ok: true,
            enabled: gateway !== null,
            connected: gateway !== null && gateway.isConnected(),
            phone: gateway !== null ? gateway.getPhone() : null,
        });
    });

    app.post('/send', requireSecret, async (req, res, next) => {
        try {
            const { to, message } = req.body || {};

            if (typeof to !== 'string' || !/^\d{8,15}$/.test(to)
                || typeof message !== 'string' || message.trim() === '') {
                return res.status(400).json({ ok: false, error: 'invalid_request' });
            }

            if (gateway === null || !gateway.isConnected()) {
                return res.status(503).json({ ok: false, error: 'gateway_not_connected' });
            }

            try {
                const messageId = await gateway.send(to, message);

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
    const enabled = process.env.BAILEYS_ENABLED === 'true';
    const authDir = process.env.AUTH_DIR || `${__dirname}/auth_info`;

    const gateway = enabled ? new BaileysGateway({ authDir }) : null;
    const app = createApp(gateway, { secret });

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

module.exports = { createApp, BaileysGateway };
