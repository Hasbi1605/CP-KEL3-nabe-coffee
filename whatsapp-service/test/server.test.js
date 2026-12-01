const assert = require('node:assert');
const { test } = require('node:test');
const { createApp } = require('../server');

/**
 * Test HTTP service Baileys TANPA nomor asli dan TANPA koneksi Baileys:
 * gateway null = service nonaktif; gateway palsu = perilaku kirim.
 * Tidak ada pesan yang benar-benar dikirim ke WhatsApp di sini.
 */

function listen(app) {
    return new Promise((resolve) => {
        const server = app.listen(0, () => resolve(server));
    });
}

function baseUrl(server) {
    return `http://127.0.0.1:${server.address().port}`;
}

test('health melaporkan nonaktif bila gateway null', async () => {
    const server = await listen(createApp(null));

    try {
        const response = await fetch(`${baseUrl(server)}/health`);
        const body = await response.json();

        assert.strictEqual(response.status, 200);
        assert.strictEqual(body.ok, true);
        assert.strictEqual(body.enabled, false);
        assert.strictEqual(body.connected, false);
    } finally {
        server.close();
    }
});

test('send menolak body yang tidak valid', async () => {
    const server = await listen(createApp(null));

    try {
        for (const body of [{}, { to: 'abc', message: 'halo' }, { to: '6281234567890' }]) {
            const response = await fetch(`${baseUrl(server)}/send`, {
                method: 'POST',
                headers: { 'content-type': 'application/json' },
                body: JSON.stringify(body),
            });

            assert.strictEqual(response.status, 400);
            assert.strictEqual((await response.json()).error, 'invalid_request');
        }
    } finally {
        server.close();
    }
});

test('send mengembalikan 503 bila gateway tidak terhubung', async () => {
    const server = await listen(createApp(null));

    try {
        const response = await fetch(`${baseUrl(server)}/send`, {
            method: 'POST',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({ to: '6281234567890', message: 'halo' }),
        });

        assert.strictEqual(response.status, 503);
        assert.strictEqual((await response.json()).error, 'gateway_not_connected');
    } finally {
        server.close();
    }
});

test('send berhasil lewat gateway palsu dan status melaporkan nomor', async () => {
    const sent = [];
    const fakeGateway = {
        isConnected: () => true,
        getPhone: () => '6281200000000@s.whatsapp.net',
        send: async (to, message) => {
            sent.push({ to, message });

            return 'msg-1';
        },
    };

    const server = await listen(createApp(fakeGateway));

    try {
        const status = await (await fetch(`${baseUrl(server)}/status`)).json();

        assert.strictEqual(status.connected, true);
        assert.strictEqual(status.phone, '6281200000000@s.whatsapp.net');

        const response = await fetch(`${baseUrl(server)}/send`, {
            method: 'POST',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({ to: '6281234567890', message: 'halo' }),
        });
        const body = await response.json();

        assert.strictEqual(response.status, 200);
        assert.strictEqual(body.ok, true);
        assert.strictEqual(body.messageId, 'msg-1');
        assert.deepStrictEqual(sent, [{ to: '6281234567890', message: 'halo' }]);
    } finally {
        server.close();
    }
});

test('send mengembalikan 502 bila gateway melempar error', async () => {
    const failingGateway = {
        isConnected: () => true,
        getPhone: () => null,
        send: async () => {
            throw new Error('boom');
        },
    };

    const server = await listen(createApp(failingGateway));

    try {
        const response = await fetch(`${baseUrl(server)}/send`, {
            method: 'POST',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({ to: '6281234567890', message: 'halo' }),
        });

        assert.strictEqual(response.status, 502);
        assert.strictEqual((await response.json()).error, 'boom');
    } finally {
        server.close();
    }
});
