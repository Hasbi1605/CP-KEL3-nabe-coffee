const express = require('express');
const { BaileysGateway } = require('./gateway');

/**
 * @param {{isConnected: () => boolean, getPhone: () => string|null, send: (to: string, message: string) => Promise<string|null>}|null} gateway
 */
function createApp(gateway) {
    const app = express();
    app.use(express.json({ limit: '64kb' }));

    app.get('/health', (req, res) => {
        res.json({
            ok: true,
            enabled: gateway !== null,
            connected: gateway !== null && gateway.isConnected(),
        });
    });

    app.get('/status', (req, res) => {
        res.json({
            ok: true,
            enabled: gateway !== null,
            connected: gateway !== null && gateway.isConnected(),
            phone: gateway !== null ? gateway.getPhone() : null,
        });
    });

    app.post('/send', async (req, res) => {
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
    });

    return app;
}

if (require.main === module) {
    const port = Number(process.env.PORT || 3001);
    const enabled = process.env.BAILEYS_ENABLED === 'true';
    const authDir = process.env.AUTH_DIR || `${__dirname}/auth_info`;

    const gateway = enabled ? new BaileysGateway({ authDir }) : null;
    const app = createApp(gateway);

    app.listen(port, async () => {
        console.log(`nabe-whatsapp-service berjalan di port ${port} (Baileys ${enabled ? 'aktif' : 'nonaktif'})`);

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
