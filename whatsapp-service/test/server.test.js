const assert = require('node:assert');
const { test } = require('node:test');
const { createApp, createIncomingCommandHandler } = require('../server');

/**
 * Test HTTP & listener service Baileys TANPA nomor asli dan TANPA koneksi Baileys:
 * gateway null = service nonaktif; gateway palsu = perilaku kirim & daftar grup.
 * Tidak ada pesan yang benar-benar dikirim ke WhatsApp di sini.
 * Endpoint terproteksi memakai shared secret dummy 'test-secret-dummy'.
 */

const SECRET = 'test-secret-dummy';
const ADMIN_GROUP = '120363012345678901@g.us';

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

test('health melaporkan nonaktif bila gateway null dan tetap 200 tanpa secret', async () => {
    const server = await listen(createApp(null, { adminGroupJid: ADMIN_GROUP }));

    try {
        const response = await fetch(`${baseUrl(server)}/health`);
        const body = await response.json();

        assert.strictEqual(response.status, 200);
        assert.strictEqual(body.ok, true);
        assert.strictEqual(body.enabled, false);
        assert.strictEqual(body.connected, false);
        assert.strictEqual(body.adminGroupConfigured, true);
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

    const server = await listen(createApp(fakeGateway, { adminGroupJid: ADMIN_GROUP }));

    try {
        const response = await postSend(server, { to: ADMIN_GROUP, message: 'halo' });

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

    const server = await listen(createApp(fakeGateway, { secret: SECRET, adminGroupJid: ADMIN_GROUP }));

    try {
        for (const secret of [null, 'secret-salah']) {
            const response = await postSend(
                server,
                { to: ADMIN_GROUP, message: 'halo' },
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

test('send menolak nomor pribadi, grup tidak terdaftar, dan body tidak valid', async () => {
    const sent = [];
    const fakeGateway = {
        isConnected: () => true,
        getPhone: () => null,
        send: async (to, message) => {
            sent.push({ to, message });

            return 'msg-1';
        },
    };

    const server = await listen(createApp(fakeGateway, { secret: SECRET, adminGroupJid: ADMIN_GROUP }));

    try {
        const personalRes = await postSend(server, { to: '6281234567890', message: 'halo' });
        assert.strictEqual(personalRes.status, 403);
        assert.strictEqual((await personalRes.json()).error, 'personal_recipient_forbidden');

        const otherGroupRes = await postSend(server, { to: '120363099999999999@g.us', message: 'halo' });
        assert.strictEqual(otherGroupRes.status, 403);
        assert.strictEqual((await otherGroupRes.json()).error, 'recipient_not_allowed');

        for (const body of [{}, { to: 'abc', message: 'halo' }, { to: ADMIN_GROUP }]) {
            const response = await postSend(server, body);
            assert.strictEqual(response.status, 400);
            assert.strictEqual((await response.json()).error, 'invalid_request');
        }

        assert.deepStrictEqual(sent, []);
    } finally {
        server.close();
    }
});

test('send mengembalikan 503 bila grup admin belum dikonfigurasi atau gateway tidak terhubung', async () => {
    const noGroupServer = await listen(createApp(null, { secret: SECRET }));

    try {
        const res = await postSend(noGroupServer, { to: ADMIN_GROUP, message: 'halo' });
        assert.strictEqual(res.status, 503);
        assert.strictEqual((await res.json()).error, 'admin_group_not_configured');
    } finally {
        noGroupServer.close();
    }

    const server = await listen(createApp(null, { secret: SECRET, adminGroupJid: ADMIN_GROUP }));

    try {
        const response = await postSend(server, { to: ADMIN_GROUP, message: 'halo' });

        assert.strictEqual(response.status, 503);
        assert.strictEqual((await response.json()).error, 'gateway_not_connected');
    } finally {
        server.close();
    }
});

test('send ke grup admin berhasil lewat gateway palsu, status dan groups mengembalikan data', async () => {
    const sent = [];
    const fakeGateway = {
        isConnected: () => true,
        getPhone: () => '6281200000000@s.whatsapp.net',
        listGroups: async () => [{ jid: ADMIN_GROUP, subject: 'Nabe Coffee Admin' }],
        send: async (to, message) => {
            sent.push({ to, message });

            return 'msg-group-1';
        },
    };

    const server = await listen(createApp(fakeGateway, { secret: SECRET, adminGroupJid: ADMIN_GROUP }));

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
        assert.strictEqual(status.adminGroupJid, ADMIN_GROUP);

        const groupsRes = await fetch(`${baseUrl(server)}/groups`, {
            headers: { 'x-whatsapp-secret': SECRET },
        });
        assert.strictEqual(groupsRes.status, 200);
        assert.deepStrictEqual((await groupsRes.json()).groups, [
            { jid: ADMIN_GROUP, subject: 'Nabe Coffee Admin' },
        ]);

        const response = await postSend(server, { to: ADMIN_GROUP, message: '[Soragan] Reservasi Baru' });
        const body = await response.json();

        assert.strictEqual(response.status, 200);
        assert.strictEqual(body.ok, true);
        assert.strictEqual(body.messageId, 'msg-group-1');
        assert.deepStrictEqual(sent, [{ to: ADMIN_GROUP, message: '[Soragan] Reservasi Baru' }]);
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

    const server = await listen(createApp(failingGateway, { secret: SECRET, adminGroupJid: ADMIN_GROUP }));

    try {
        const response = await postSend(server, { to: ADMIN_GROUP, message: 'halo' });

        assert.strictEqual(response.status, 502);
        assert.strictEqual((await response.json()).error, 'boom');
    } finally {
        server.close();
    }
});

test('header secret UTF-8 multi-byte dengan panjang karakter sama tidak membuat crash timingSafeEqual', async () => {
    const server = await listen(createApp(null, { secret: 'abcd', adminGroupJid: ADMIN_GROUP }));

    try {
        const response = await postSend(server, { to: ADMIN_GROUP, message: 'halo' }, 'éééé');

        assert.strictEqual(response.status, 401);
        assert.strictEqual((await response.json()).error, 'unauthorized');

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

    const server = await listen(createApp(null, { secret: SECRET, adminGroupJid: ADMIN_GROUP }));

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
            body: JSON.stringify({ to: ADMIN_GROUP, message: 'a'.repeat(70000) }),
        });

        assert.strictEqual(oversized.status, 413);
        assert.strictEqual((await oversized.json()).error, 'payload_too_large');
    } finally {
        server.close();
    }
});

test('listener pesan masuk hanya meneruskan perintah "/" dari grup admin ke webhook Laravel', async () => {
    const webhookCalls = [];
    const replies = [];

    const handler = createIncomingCommandHandler({
        adminGroupJid: ADMIN_GROUP,
        webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
        secret: SECRET,
        fetchImpl: async (url, init) => {
            webhookCalls.push({ url, headers: init.headers, body: JSON.parse(init.body) });

            return {
                ok: true,
                json: async () => ({ ok: true, handled: true, reply: 'Daftar reservasi hari ini.' }),
            };
        },
        sendReply: async (to, message) => {
            replies.push({ to, message });
        },
    });

    await handler({
        type: 'notify',
        messages: [
            // Pesan bot sendiri -> abaikan
            { key: { remoteJid: ADMIN_GROUP, fromMe: true, id: 'm1' }, message: { conversation: '/hariini' } },
            // Chat pribadi di luar grup admin -> abaikan
            { key: { remoteJid: '6281234567890@s.whatsapp.net', fromMe: false, id: 'm2' }, message: { conversation: '/hariini' } },
            // Grup lain -> abaikan
            { key: { remoteJid: '120363099999999999@g.us', fromMe: false, id: 'm3' }, message: { conversation: '/hariini' } },
            // Obrolan biasa di grup admin tanpa "/" -> abaikan
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm4' }, message: { conversation: 'siap kak sudah oke' } },
            // Perintah valid di grup admin -> teruskan ke Laravel & balas ke grup
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm5' }, message: { extendedTextMessage: { text: '/hariini soragan' } } },
        ],
    });

    assert.strictEqual(webhookCalls.length, 1);
    assert.strictEqual(webhookCalls[0].headers['x-whatsapp-secret'], SECRET);
    assert.deepStrictEqual(webhookCalls[0].body, {
        group_jid: ADMIN_GROUP,
        message: '/hariini soragan',
        message_id: 'm5',
        from_me: false,
    });
    assert.deepStrictEqual(replies, [{ to: ADMIN_GROUP, message: 'Daftar reservasi hari ini.' }]);

    // Riwayat lama (append) tidak boleh memicu perintah ulang.
    const historyResult = await handler({
        type: 'append',
        messages: [
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm6' }, message: { conversation: '/konfirmasi NABE-1' } },
        ],
    });

    assert.strictEqual(historyResult.processed, 0);
    assert.strictEqual(webhookCalls.length, 1);
});

test('listener mencatat log dan memberi balasan singkat saat webhook gagal HTTP atau timeout', async () => {
    const replies = [];
    const logged = [];

    const failStatusHandler = createIncomingCommandHandler({
        adminGroupJid: ADMIN_GROUP,
        webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
        secret: SECRET,
        fetchImpl: async (url, init) => {
            assert.ok(init.signal);

            return { ok: false, status: 503 };
        },
        sendReply: async (to, message) => {
            replies.push({ to, message });
        },
        logger: {
            error: (...args) => logged.push(args.join(' ')),
        },
    });

    await failStatusHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm7' }, message: { conversation: '/hariini' } }],
    });

    assert.strictEqual(replies.length, 1);
    assert.strictEqual(replies[0].to, ADMIN_GROUP);
    assert.ok(replies[0].message.includes('HTTP 503'));
    assert.ok(logged.some((msg) => msg.includes('HTTP 503') && !msg.includes(SECRET)));

    const timeoutHandler = createIncomingCommandHandler({
        adminGroupJid: ADMIN_GROUP,
        webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
        secret: SECRET,
        fetchImpl: async () => {
            throw new Error('Request timed out');
        },
        sendReply: async (to, message) => {
            replies.push({ to, message });
        },
        logger: {
            error: (...args) => logged.push(args.join(' ')),
        },
    });

    await timeoutHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm8' }, message: { conversation: '/pending' } }],
    });

    assert.strictEqual(replies.length, 2);
    assert.ok(replies[1].message.includes('timeout'));
    assert.ok(logged.some((msg) => msg.includes('Request timed out') && !msg.includes(SECRET)));

    // Bila webhook sukses tetapi sendReply gagal, jangan kirim pesan "server tidak terjangkau" palsu.
    const replyCalls = [];
    const sendFailHandler = createIncomingCommandHandler({
        adminGroupJid: ADMIN_GROUP,
        webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
        secret: SECRET,
        fetchImpl: async () => ({
            ok: true,
            json: async () => ({ ok: true, handled: true, reply: 'Berhasil dikonfirmasi' }),
        }),
        sendReply: async (to, message) => {
            replyCalls.push({ to, message });
            throw new Error('socket closed');
        },
        logger: {
            error: (...args) => logged.push(args.join(' ')),
        },
    });

    await sendFailHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm9' }, message: { conversation: '/konfirmasi NABE-1' } }],
    });

    assert.strictEqual(replyCalls.length, 1);
    assert.strictEqual(replyCalls[0].message, 'Berhasil dikonfirmasi');
    assert.ok(logged.some((msg) => msg.includes('socket closed')));
});
