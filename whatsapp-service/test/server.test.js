const assert = require('node:assert');
const { EventEmitter } = require('node:events');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { test } = require('node:test');
const { DisconnectReason } = require('@whiskeysockets/baileys');
const {
    BaileysGateway,
    createAdminGroupStore,
    createApp,
    createIncomingCommandHandler,
    maskWhatsAppPhone,
    resolveWebhookSecret,
} = require('../server');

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

test('listener meneruskan pesan teks grup admin beserta pesan yang dibalas, dan hanya membalas yang ditangani Laravel', async () => {
    const webhookCalls = [];
    const replies = [];

    const handler = createIncomingCommandHandler({
        adminGroupJid: ADMIN_GROUP,
        webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
        secret: SECRET,
        fetchImpl: async (url, init) => {
            const body = JSON.parse(init.body);
            webhookCalls.push({ url, headers: init.headers, body });

            return {
                ok: true,
                json: async () => (body.message === 'siap kak sudah oke'
                    ? { ok: true, handled: false, reply: null }
                    : { ok: true, handled: true, reply: `Jawaban ${body.message}` }),
            };
        },
        sendReply: async (to, message, quoted) => {
            replies.push({ to, message, quotedId: quoted.key.id });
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
            // Foto tanpa teks -> abaikan
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm3b' }, message: { imageMessage: {} } },
            // Obrolan biasa -> diteruskan, tetapi tidak dibalas karena Laravel mendiamkannya
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm4' }, message: { conversation: 'siap kak sudah oke' } },
            // Perintah valid di grup admin -> teruskan ke Laravel & balas ke grup
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm5', participant: '111@lid' }, pushName: 'Admin Soragan', message: { extendedTextMessage: { text: 'besok soragan' } } },
            // Balasan ke pesan bot, di grup dengan pesan sementara
            {
                key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm5b', participant: '222@lid' },
                message: {
                    ephemeralMessage: {
                        message: {
                            extendedTextMessage: {
                                text: 'konfirmasi',
                                contextInfo: { quotedMessage: { conversation: 'Radit\n└ NABE-20261227-0003' } },
                            },
                        },
                    },
                },
            },
            // Balasan ke foto tetap ditandai sebagai balasan
            {
                key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm5c', participant: '222@lid' },
                message: { extendedTextMessage: { text: 'besok', contextInfo: { quotedMessage: { imageMessage: {} } } } },
            },
        ],
    });

    assert.deepStrictEqual(webhookCalls.map((call) => call.body.message_id), ['m4', 'm5', 'm5b', 'm5c']);
    assert.strictEqual(webhookCalls[1].headers['x-whatsapp-secret'], SECRET);
    assert.deepStrictEqual(webhookCalls[1].body, {
        group_jid: ADMIN_GROUP,
        message: 'besok soragan',
        message_id: 'm5',
        quoted_text: null,
        sender: '111@lid',
        sender_name: 'Admin Soragan',
        from_me: false,
    });
    assert.strictEqual(webhookCalls[2].body.quoted_text, 'Radit\n└ NABE-20261227-0003');
    assert.strictEqual(webhookCalls[2].body.sender, '222@lid');
    assert.strictEqual(webhookCalls[3].body.quoted_text, '[media]');
    assert.deepStrictEqual(replies, [
        { to: ADMIN_GROUP, message: 'Jawaban besok soragan', quotedId: 'm5' },
        { to: ADMIN_GROUP, message: 'Jawaban konfirmasi', quotedId: 'm5b' },
        { to: ADMIN_GROUP, message: 'Jawaban besok', quotedId: 'm5c' },
    ]);

    // Riwayat lama (append) tidak boleh memicu perintah ulang.
    const historyResult = await handler({
        type: 'append',
        messages: [
            { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm6' }, message: { conversation: '/konfirmasi NABE-1' } },
        ],
    });

    assert.strictEqual(historyResult.processed, 0);
    assert.strictEqual(webhookCalls.length, 4);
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

    // Obrolan biasa tidak dibalas error saat server bermasalah, perintah tanpa "/" tetap dikabari.
    await failStatusHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm7b' }, message: { conversation: 'pagi semua' } }],
    });
    assert.strictEqual(replies.length, 1);
    await failStatusHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm7c' }, message: { conversation: 'konfirmasi 2' } }],
    });
    await failStatusHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm7d' }, message: { conversation: 'Help' } }],
    });
    await failStatusHandler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm7e' }, message: { conversation: 'reservasi 28 des' } }],
    });
    assert.strictEqual(replies.length, 4);
    replies.splice(1);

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

test('endpoint /qr, /reconnect, /reset-session, dan /admin-group terproteksi secret & langsung berlaku', async () => {
    const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'nabe-wa-store-'));
    const stateFile = path.join(tmpDir, 'state.json');
    const store = createAdminGroupStore({ initialJid: ADMIN_GROUP, stateFile });
    const sent = [];
    let resetCalls = 0;
    let reconnectCalls = 0;
    let qrValue = 'fake-qr-string-123';

    const fakeGateway = {
        isConnected: () => true,
        getPhone: () => '6281234567890:1@s.whatsapp.net',
        getStatus: () => ({
            connected: true,
            state: 'connected',
            hasQr: qrValue !== null,
            qrUpdatedAt: qrValue ? '2026-12-26T08:00:00.000Z' : null,
            phone: maskWhatsAppPhone('6281234567890:1@s.whatsapp.net'),
            lastError: null,
        }),
        getQr: () => ({ qr: qrValue, updatedAt: '2026-12-26T08:00:00.000Z' }),
        reconnect: async () => {
            reconnectCalls += 1;

            return { ok: true };
        },
        resetSession: async () => {
            resetCalls += 1;
            qrValue = 'fake-qr-after-reset';

            return { ok: true };
        },
        send: async (to, message) => {
            sent.push({ to, message });

            return 'msg-dyn-1';
        },
    };

    const server = await listen(createApp(fakeGateway, { secret: SECRET, adminGroupStore: store }));
    const headers = { 'content-type': 'application/json', 'x-whatsapp-secret': SECRET };

    try {
        // Tanpa secret wajib 401
        const unauthQr = await fetch(`${baseUrl(server)}/qr`);
        assert.strictEqual(unauthQr.status, 401);

        // GET /qr mengembalikan QR dengan Cache-Control: no-store
        const qrRes = await fetch(`${baseUrl(server)}/qr`, { headers: { 'x-whatsapp-secret': SECRET } });
        assert.strictEqual(qrRes.status, 200);
        assert.strictEqual(qrRes.headers.get('cache-control'), 'no-store');
        const qrBody = await qrRes.json();
        assert.strictEqual(qrBody.qr, 'fake-qr-string-123');

        // POST /reconnect & POST /reset-session
        const recRes = await fetch(`${baseUrl(server)}/reconnect`, { method: 'POST', headers });
        assert.strictEqual(recRes.status, 200);
        assert.strictEqual(reconnectCalls, 1);

        const resetRes = await fetch(`${baseUrl(server)}/reset-session`, { method: 'POST', headers });
        assert.strictEqual(resetRes.status, 200);
        assert.strictEqual(resetCalls, 1);

        // PUT /admin-group menolak nomor pribadi (403) dan format rusak (400)
        const personalRes = await fetch(`${baseUrl(server)}/admin-group`, {
            method: 'PUT',
            headers,
            body: JSON.stringify({ admin_group_jid: '6281234567890' }),
        });
        assert.strictEqual(personalRes.status, 403);

        const badRes = await fetch(`${baseUrl(server)}/admin-group`, {
            method: 'PUT',
            headers,
            body: JSON.stringify({ admin_group_jid: 'bukan-jid' }),
        });
        assert.strictEqual(badRes.status, 400);

        // PUT /admin-group ke grup baru langsung mengubah allowlist /send & persisten ke stateFile
        const NEW_GROUP = '120363999888777666@g.us';
        const saveRes = await fetch(`${baseUrl(server)}/admin-group`, {
            method: 'PUT',
            headers,
            body: JSON.stringify({ admin_group_jid: NEW_GROUP }),
        });
        assert.strictEqual(saveRes.status, 200);
        assert.strictEqual((await saveRes.json()).adminGroupJid, NEW_GROUP);

        // Grup lama sekarang ditolak 403, grup baru diterima 200
        assert.strictEqual((await postSend(server, { to: ADMIN_GROUP, message: 'halo' })).status, 403);
        assert.strictEqual((await postSend(server, { to: NEW_GROUP, message: 'halo grup baru' })).status, 200);
        assert.strictEqual(sent.length, 1);
        assert.strictEqual(sent[0].to, NEW_GROUP);

        // State file tersimpan persisten
        const reloadedStore = createAdminGroupStore({ initialJid: ADMIN_GROUP, stateFile });
        assert.strictEqual(reloadedStore.get(), NEW_GROUP);

        // Listener perintah dinamis juga ikut berpindah ke grup baru
        const webhookHits = [];
        const dynamicHandler = createIncomingCommandHandler({
            getAdminGroupJid: () => store.get(),
            webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
            secret: SECRET,
            fetchImpl: async (url, init) => {
                webhookHits.push(JSON.parse(init.body));

                return { ok: true, json: async () => ({ ok: true, handled: true, reply: 'OK' }) };
            },
            sendReply: async () => {},
        });

        await dynamicHandler({
            type: 'notify',
            messages: [
                { key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'old-1' }, message: { conversation: '/hariini' } },
                { key: { remoteJid: NEW_GROUP, fromMe: false, id: 'new-1' }, message: { conversation: '/hariini' } },
            ],
        });
        assert.strictEqual(webhookHits.length, 1);
        assert.strictEqual(webhookHits[0].group_jid, NEW_GROUP);
    } finally {
        server.close();
        fs.rmSync(tmpDir, { recursive: true, force: true });
    }
});

test('BaileysGateway mengelola siklus state (awaiting_qr, connected, 515, 440, logged_out), urutan logout sebelum end, dan mutex resetSession', async () => {
    const tmpAuthDir = fs.mkdtempSync(path.join(os.tmpdir(), 'nabe-wa-auth-'));
    fs.writeFileSync(path.join(tmpAuthDir, 'creds.json'), '{"me":"old"}');

    const createdSockets = [];
    const callOrder = [];
    let logoutCalls = 0;

    const createFakeSocket = () => {
        const ev = new EventEmitter();
        let ended = false;
        const sock = {
            ev,
            user: { id: '6281234567890:4@s.whatsapp.net' },
            end: () => {
                ended = true;
                callOrder.push('end');
            },
            logout: async () => {
                if (ended) {
                    throw new Error('Connection Closed');
                }
                callOrder.push('logout');
                logoutCalls += 1;
                await new Promise((r) => setTimeout(r, 25));
            },
            groupFetchAllParticipating: async () => ({}),
        };
        createdSockets.push(sock);

        return sock;
    };

    const loggedLines = [];
    const stdoutWrites = [];
    const origStdoutWrite = process.stdout.write.bind(process.stdout);

    const gateway = new BaileysGateway({
        authDir: tmpAuthDir,
        createSocket: createFakeSocket,
        fetchLatestVersion: async () => ({ version: [2, 3000, 1] }),
        useAuthState: async () => ({ state: {}, saveCreds: async () => {} }),
        reconnectDelayBaseMs: 5000,
        logger: {
            log: (...a) => loggedLines.push(a.join(' ')),
            warn: (...a) => loggedLines.push(a.join(' ')),
            error: (...a) => loggedLines.push(a.join(' ')),
        },
    });

    try {
        await gateway.start();
        assert.strictEqual(gateway.getState(), 'connecting');
        assert.strictEqual(createdSockets.length, 1);

        // QR terbit -> awaiting_qr, tersimpan di memori, TIDAK mencetak QR ke stdout (default printTerminalQr=false)
        process.stdout.write = (chunk) => {
            stdoutWrites.push(String(chunk));

            return true;
        };
        try {
            createdSockets[0].ev.emit('connection.update', { qr: 'qr-dummy-token-1' });
        } finally {
            process.stdout.write = origStdoutWrite;
        }
        assert.strictEqual(gateway.getState(), 'awaiting_qr');
        assert.strictEqual(gateway.getQr().qr, 'qr-dummy-token-1');
        assert.strictEqual(stdoutWrites.length, 0);
        assert.strictEqual(loggedLines.some((l) => l.includes('qr-dummy-token-1')), false);

        // 515 restartRequired -> tetap connecting (tidak terlihat putus)
        createdSockets[0].ev.emit('connection.update', {
            connection: 'close',
            lastDisconnect: { error: { output: { statusCode: DisconnectReason.restartRequired } } },
        });
        assert.strictEqual(gateway.getState(), 'connecting');
        assert.strictEqual(gateway.getQr().qr, null);

        // Reconnect manual tanpa hapus creds.json
        const recResult = await gateway.reconnect();
        assert.strictEqual(recResult.ok, true);
        assert.ok(fs.existsSync(path.join(tmpAuthDir, 'creds.json')));
        const sock2 = createdSockets[createdSockets.length - 1];

        // Open -> connected + nomor tersamarkan + QR bersih
        sock2.ev.emit('connection.update', { connection: 'open' });
        assert.strictEqual(gateway.getState(), 'connected');
        assert.strictEqual(gateway.getMaskedPhone(), '6281••••7890');
        assert.strictEqual(gateway.getQr().qr, null);

        // Reset session bersamaan (double-submit) -> operasi kedua ditolak mutex operation_in_progress
        // Urutan wajib: logout() dipanggil SEBELUM end() sehingga loggedOut = true.
        callOrder.length = 0;
        const [firstReset, secondReset] = await Promise.all([
            gateway.resetSession(),
            gateway.resetSession(),
        ]);
        assert.strictEqual(firstReset.ok, true);
        assert.strictEqual(firstReset.loggedOut, true);
        assert.strictEqual(secondReset.ok, false);
        assert.strictEqual(secondReset.error, 'operation_in_progress');
        assert.strictEqual(logoutCalls, 1);
        assert.deepStrictEqual(callOrder, ['logout', 'end']);
        // Isi authDir lama telah dihapus
        assert.strictEqual(fs.existsSync(path.join(tmpAuthDir, 'creds.json')), false);

        // Reset saat belum pernah pairing (creds.json tidak punya me) -> loggedOut = true (tidak ada perangkat lama)
        fs.writeFileSync(path.join(tmpAuthDir, 'creds.json'), '{}');
        const unpairedReset = await gateway.resetSession();
        assert.strictEqual(unpairedReset.ok, true);
        assert.strictEqual(unpairedReset.loggedOut, true);

        // Reset saat offline tetapi creds.json punya me -> loggedOut = false (peringatan lepas manual di HP)
        fs.writeFileSync(path.join(tmpAuthDir, 'creds.json'), '{"me":{"id":"6281234567890:1@s.whatsapp.net"}}');
        const offlineReset = await gateway.resetSession();
        assert.strictEqual(offlineReset.ok, true);
        assert.strictEqual(offlineReset.loggedOut, false);

        // 440 connectionReplaced -> conflict dan berhenti reconnect
        const sock3 = createdSockets[createdSockets.length - 1];
        sock3.ev.emit('connection.update', {
            connection: 'close',
            lastDisconnect: { error: { output: { statusCode: DisconnectReason.connectionReplaced } } },
        });
        assert.strictEqual(gateway.getState(), 'conflict');
        assert.strictEqual(gateway._reconnectTimer, null);

        // Reconnect lalu 401 loggedOut -> logged_out dan berhenti reconnect
        await gateway.reconnect();
        const sock4 = createdSockets[createdSockets.length - 1];
        sock4.ev.emit('connection.update', {
            connection: 'close',
            lastDisconnect: { error: { output: { statusCode: DisconnectReason.loggedOut } } },
        });
        assert.strictEqual(gateway.getState(), 'logged_out');
        assert.strictEqual(gateway._reconnectTimer, null);

        // Reset dari state logged_out walau creds.json masih ada -> loggedOut = true (sesi memang sudah logout)
        fs.writeFileSync(path.join(tmpAuthDir, 'creds.json'), '{"me":{"id":"6281234567890:1@s.whatsapp.net"}}');
        const loggedOutReset = await gateway.resetSession();
        assert.strictEqual(loggedOutReset.ok, true);
        assert.strictEqual(loggedOutReset.loggedOut, true);
    } finally {
        gateway._clearReconnectTimer();
        gateway._clearQrTimer();
        fs.rmSync(tmpAuthDir, { recursive: true, force: true });
    }
});

test('BaileysGateway menangani timeout fetchLatestVersion, gagal hapus auth_info, race start lama, dan gagal simpan stateFile', async () => {
    const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'nabe-wa-edge-'));

    try {
        // 1. fetchLatestVersion menggantung -> timeout cepat & tetap pakai versi bawaan tanpa macet _busy
        const created = [];
        const slowVersionGateway = new BaileysGateway({
            authDir: path.join(tmpDir, 'auth-1'),
            createSocket: (opts) => {
                created.push(opts);

                return { ev: new EventEmitter(), end: () => {} };
            },
            fetchLatestVersion: () => new Promise(() => {}), // never resolves
            useAuthState: async () => ({ state: {}, saveCreds: async () => {} }),
            versionFetchTimeoutMs: 40,
            logger: { log: () => {}, warn: () => {}, error: () => {} },
        });
        const rec = await slowVersionGateway.reconnect();
        assert.strictEqual(rec.ok, true);
        assert.strictEqual(slowVersionGateway._busy, false);
        assert.strictEqual(created.length, 1);
        assert.strictEqual(created[0].version, undefined);

        // 2. Gagal hapus auth_info (EACCES) -> state berubah disconnected + lastError (tidak macet connecting)
        const failingFs = {
            readdir: async () => ['creds.json'],
            rm: async () => {
                const err = new Error('EACCES permission denied');
                err.code = 'EACCES';
                throw err;
            },
            mkdir: async () => {},
        };
        const eaccesGateway = new BaileysGateway({
            authDir: path.join(tmpDir, 'auth-2'),
            createSocket: () => ({ ev: new EventEmitter(), end: () => {} }),
            fetchLatestVersion: async () => ({ version: [2, 3000, 1] }),
            useAuthState: async () => ({ state: {}, saveCreds: async () => {} }),
            fsModule: failingFs,
            logger: { log: () => {}, warn: () => {}, error: () => {} },
        });
        await assert.rejects(() => eaccesGateway.resetSession(), /EACCES/);
        assert.strictEqual(eaccesGateway.getState(), 'disconnected');
        assert.ok(eaccesGateway.lastError && eaccesGateway.lastError.includes('EACCES'));
        assert.strictEqual(eaccesGateway._busy, false);

        // 3. Start generasi lama selesai belakangan tidak boleh menjatuhkan _starting milik start baru
        let resolveFirstAuth;
        let resolveSecondAuth;
        let authCall = 0;
        const raceGateway = new BaileysGateway({
            authDir: path.join(tmpDir, 'auth-3'),
            createSocket: () => ({ ev: new EventEmitter(), end: () => {} }),
            fetchLatestVersion: async () => ({ version: [2, 3000, 1] }),
            useAuthState: () => {
                authCall += 1;

                return new Promise((resolve) => {
                    if (authCall === 1) resolveFirstAuth = resolve;
                    else resolveSecondAuth = resolve;
                });
            },
            logger: { log: () => {}, warn: () => {}, error: () => {} },
        });
        const p1 = raceGateway.start();
        raceGateway._generation += 1;
        raceGateway._starting = false;
        const p2 = raceGateway.start();
        assert.strictEqual(raceGateway._starting, true);
        resolveFirstAuth({ state: {}, saveCreds: async () => {} });
        await p1;
        // Start pertama yang basi tidak boleh mengubah _starting milik start kedua
        assert.strictEqual(raceGateway._starting, true);
        resolveSecondAuth({ state: {}, saveCreds: async () => {} });
        await p2;
        assert.strictEqual(raceGateway._starting, false);

        // 4. createAdminGroupStore.set() tidak mengubah memori jika tulis file gagal
        const blockedDir = path.join(tmpDir, 'blocked-file');
        fs.writeFileSync(blockedDir, 'not-a-directory');
        const store = createAdminGroupStore({
            initialJid: ADMIN_GROUP,
            stateFile: path.join(blockedDir, 'state.json'),
        });
        assert.throws(() => store.set('120363999888777666@g.us'));
        assert.strictEqual(store.get(), ADMIN_GROUP);
    } finally {
        fs.rmSync(tmpDir, { recursive: true, force: true });
    }
});

test('resolveWebhookSecret memisahkan WHATSAPP_WEBHOOK_SECRET dari WHATSAPP_SECRET dengan fallback aman', async () => {
    assert.strictEqual(
        resolveWebhookSecret({ WHATSAPP_SECRET: 'gw-secret', WHATSAPP_WEBHOOK_SECRET: 'wh-secret' }),
        'wh-secret',
    );
    assert.strictEqual(
        resolveWebhookSecret({ WHATSAPP_SECRET: 'gw-secret', WHATSAPP_WEBHOOK_SECRET: '' }),
        'gw-secret',
    );
    assert.strictEqual(resolveWebhookSecret({}), null);

    // Pastikan handler webhook keluar mengirim WHATSAPP_WEBHOOK_SECRET terpisah dari secret gateway masuk.
    const seenHeaders = [];
    const handler = createIncomingCommandHandler({
        adminGroupJid: ADMIN_GROUP,
        webhookUrl: 'http://127.0.0.1:8000/whatsapp/webhook',
        secret: resolveWebhookSecret({ WHATSAPP_SECRET: 'gw-secret', WHATSAPP_WEBHOOK_SECRET: 'wh-secret-pisah' }),
        sendReply: async () => {},
        fetchImpl: async (_url, options) => {
            seenHeaders.push(options.headers['x-whatsapp-secret']);

            return { ok: true, status: 200, json: async () => ({ ok: true, handled: false, reply: null }) };
        },
    });

    await handler({
        type: 'notify',
        messages: [{ key: { remoteJid: ADMIN_GROUP, fromMe: false, id: 'm-split' }, message: { conversation: '/hariini' } }],
    });

    assert.deepStrictEqual(seenHeaders, ['wh-secret-pisah']);
});
