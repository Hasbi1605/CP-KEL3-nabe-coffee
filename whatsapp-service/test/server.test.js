const assert = require('node:assert');
const { test } = require('node:test');
const { createApp } = require('../server');

/**
 * Test HTTP service Baileys TANPA nomor asli dan TANPA koneksi Baileys:
 * gateway null = service nonaktif; gateway palsu = perilaku kirim.
 * Tidak ada pesan yang benar-benar dikirim ke WhatsApp di sini.
 * POST /send dilindungi shared secret (header X-WhatsApp-Secret):
 * secret dummy 'test-secret-dummy' dipakai di semua test di bawah.
 */

const SECRET = 'test-secret-dummy';

function listen(app) {
    return new Promise((resolve) => {
        const server = app.listen(0, () => resolve(server));
    });
}

function baseUrl(server) {
    return `http://127.0.0.1:${server.address().port}`;
}

/**
 * @param {string|null} secret Nilai header; null = tanpa header.
 */
function postSend(server, body, secret = SECRET) {
    const headers = { 'content-type': 'application/json' };

    if (secret !== null) {
        headers['x-whatsapp-secret'] = secret;
    }

    return fetch(`${baseUrl(server)}/send`, {
        method: 'POST',
        headers,
        body: JSON.stringify(body),
    });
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

test('health tetap 200 tanpa secret', async () => {
    const server = await listen(createApp(null));

    try {
        const response = await fetch(`${baseUrl(server)}/health`);

        assert.strictEqual(response.status, 200);
        assert.strictEqual((await response.json()).ok, true);
    } finally {
        server.close();
    }
});

test('send menolak bila secret service tidak dikonfigurasi', async () => {
    const sent = [];
    const fakeGateway = {
        isConnected: () => true,
        getPhone: () => null,
        send: async (to, message) => {
            sent.push({ to, message });

            return 'msg-1';
        },
    };

    // Tanpa options.secret: fail-closed, /send menolak semua permintaan.
    const server = await listen(createApp(fakeGateway));

    try {
        const response = await postSend(server, { to: '6281234567890', message: 'halo' });

        assert.strictEqual(response.status, 503);
        assert.strictEqual((await response.json()).error, 'secret_not_configured');
        assert.deepStrictEqual(sent, []);
    } finally {
        server.close();
    }
});

test('send menolak secret yang hilang atau salah', async () => {
    const sent = [];
    const fakeGateway = {
        isConnected: () => true,
        getPhone: () => null,
        send: async (to, message) => {
            sent.push({ to, message });

            return 'msg-1';
        },
    };

    const server = await listen(createApp(fakeGateway, { secret: SECRET }));

    try {
        for (const secret of [null, 'secret-salah']) {
            const response = await postSend(
                server,
                { to: '6281234567890', message: 'halo' },
                secret,
            );

            assert.strictEqual(response.status, 401);
            assert.strictEqual((await response.json()).error, 'unauthorized');
        }

        assert.deepStrictEqual(sent, []);
    } finally {
        server.close();
    }
});

test('send menolak body yang tidak valid', async () => {
    const server = await listen(createApp(null, { secret: SECRET }));

    try {
        for (const body of [{}, { to: 'abc', message: 'halo' }, { to: '6281234567890' }]) {
            const response = await postSend(server, body);

            assert.strictEqual(response.status, 400);
            assert.strictEqual((await response.json()).error, 'invalid_request');
        }
    } finally {
        server.close();
    }
});

test('send mengembalikan 503 bila gateway tidak terhubung', async () => {
    const server = await listen(createApp(null, { secret: SECRET }));

    try {
        const response = await postSend(server, { to: '6281234567890', message: 'halo' });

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

    const server = await listen(createApp(fakeGateway, { secret: SECRET }));

    try {
        const unauthStatus = await fetch(`${baseUrl(server)}/status`);
        assert.strictEqual(unauthStatus.status, 401);

        const statusRes = await fetch(`${baseUrl(server)}/status`, {
            headers: { 'x-whatsapp-secret': SECRET },
        });
        assert.strictEqual(statusRes.status, 200);
        const status = await statusRes.json();

        assert.strictEqual(status.connected, true);
        assert.strictEqual(status.phone, '6281200000000@s.whatsapp.net');

        const response = await postSend(server, { to: '6281234567890', message: 'halo' });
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

    const server = await listen(createApp(failingGateway, { secret: SECRET }));

    try {
        const response = await postSend(server, { to: '6281234567890', message: 'halo' });

        assert.strictEqual(response.status, 502);
        assert.strictEqual((await response.json()).error, 'boom');
    } finally {
        server.close();
    }
});

test('header secret UTF-8 multi-byte dengan panjang karakter sama tidak membuat crash timingSafeEqual', async () => {
    const server = await listen(createApp(null, { secret: 'abcd' }));

    try {
        const response = await postSend(server, { to: '6281234567890', message: 'halo' }, 'éééé');

        assert.strictEqual(response.status, 401);
        assert.strictEqual((await response.json()).error, 'unauthorized');

        // Server harus tetap hidup melayani /health setelah request UTF-8.
        const health = await fetch(`${baseUrl(server)}/health`);
        assert.strictEqual(health.status, 200);
    } finally {
        server.close();
    }
});

test('status fail-closed 503 bila secret belum dikonfigurasi dan body JSON rusak dibalas 400', async () => {
    const serverNoSecret = await listen(createApp(null));

    try {
        const res = await fetch(`${baseUrl(serverNoSecret)}/status`);
        assert.strictEqual(res.status, 503);
        assert.strictEqual((await res.json()).error, 'secret_not_configured');
    } finally {
        serverNoSecret.close();
    }

    const server = await listen(createApp(null, { secret: SECRET }));

    try {
        const malformed = await fetch(`${baseUrl(server)}/send`, {
            method: 'POST',
            headers: {
                'content-type': 'application/json',
                'x-whatsapp-secret': SECRET,
            },
            body: '{json-rusak',
        });

        assert.strictEqual(malformed.status, 400);
        assert.strictEqual((await malformed.json()).error, 'invalid_json');

        const oversized = await fetch(`${baseUrl(server)}/send`, {
            method: 'POST',
            headers: {
                'content-type': 'application/json',
                'x-whatsapp-secret': SECRET,
            },
            body: JSON.stringify({ to: '6281234567890', message: 'a'.repeat(70000) }),
        });

        assert.strictEqual(oversized.status, 413);
        assert.strictEqual((await oversized.json()).error, 'payload_too_large');
    } finally {
        server.close();
    }
});
