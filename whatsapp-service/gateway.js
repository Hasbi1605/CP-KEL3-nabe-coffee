const fs = require('node:fs/promises');
const path = require('node:path');
const makeWASocket = require('@whiskeysockets/baileys').default;
const {
    DisconnectReason,
    fetchLatestBaileysVersion,
    useMultiFileAuthState,
} = require('@whiskeysockets/baileys');
const pino = require('pino');
const qrcode = require('qrcode-terminal');

const QR_TTL_MS = 90000;
const LOGOUT_TIMEOUT_MS = 2500;
const VERSION_FETCH_TIMEOUT_MS = 2500;

/**
 * Samarkan nomor bot WhatsApp agar tidak terpampang penuh di layar admin.
 * Contoh: "6281234567890:12@s.whatsapp.net" -> "6281••••7890".
 *
 * @param {string|null|undefined} rawId
 * @returns {string|null}
 */
function maskWhatsAppPhone(rawId) {
    if (typeof rawId !== 'string' || rawId.trim() === '') {
        return null;
    }

    const digits = rawId.split('@')[0].split(':')[0].replace(/\D+/g, '');
    if (digits === '') {
        return null;
    }

    if (digits.length <= 6) {
        return `${digits.slice(0, 2)}••••`;
    }

    return `${digits.slice(0, 4)}••••${digits.slice(-4)}`;
}

/**
 * Pembungkus Baileys (satu session/nomor khusus bot untuk 1 grup admin).
 * Session disimpan di folder auth_info (multi-file) — folder itu
 * TIDAK BOLEH ter-commit (lihat .gitignore).
 * String QR hanya disimpan di memori sementara, tidak pernah dicetak ke log secara default.
 */
class BaileysGateway {
    /**
     * @param {{
     *   authDir: string,
     *   onMessage?: ((upsert: any) => Promise<any>)|null,
     *   createSocket?: typeof makeWASocket,
     *   fetchLatestVersion?: typeof fetchLatestBaileysVersion,
     *   useAuthState?: typeof useMultiFileAuthState,
     *   fsModule?: typeof fs,
     *   qrTtlMs?: number,
     *   reconnectDelayBaseMs?: number,
     *   logoutTimeoutMs?: number,
     *   versionFetchTimeoutMs?: number,
     *   printTerminalQr?: boolean,
     *   logger?: {log?: (...args: any[]) => void, warn?: (...args: any[]) => void, error?: (...args: any[]) => void}
     * }} options
     */
    constructor({
        authDir,
        onMessage = null,
        createSocket = makeWASocket,
        fetchLatestVersion = fetchLatestBaileysVersion,
        useAuthState = useMultiFileAuthState,
        fsModule = fs,
        qrTtlMs = QR_TTL_MS,
        reconnectDelayBaseMs = 5000,
        logoutTimeoutMs = LOGOUT_TIMEOUT_MS,
        versionFetchTimeoutMs = VERSION_FETCH_TIMEOUT_MS,
        printTerminalQr = false,
        logger = console,
    }) {
        this.authDir = authDir;
        this.onMessage = onMessage;
        this._createSocket = createSocket;
        this._fetchLatestVersion = fetchLatestVersion;
        this._useAuthState = useAuthState;
        this._fs = fsModule;
        this._qrTtlMs = qrTtlMs;
        this._reconnectDelayBaseMs = reconnectDelayBaseMs;
        this._logoutTimeoutMs = logoutTimeoutMs;
        this._versionFetchTimeoutMs = versionFetchTimeoutMs;
        this._printTerminalQr = printTerminalQr;
        this._logger = logger;

        this.sock = null;
        this.connected = false;
        this.state = 'disconnected';
        this.phone = null;
        this.qr = null;
        this.qrUpdatedAt = null;
        this.lastError = null;

        this._starting = false;
        this._busy = false;
        this._reconnectAttempts = 0;
        this._reconnectTimer = null;
        this._qrTimer = null;
        this._generation = 0;
        this._pendingAuthWrites = new Set();
    }

    async start() {
        if (this._starting || this.sock !== null) {
            return;
        }

        this._starting = true;
        this._clearReconnectTimer();
        this.state = 'connecting';
        this.lastError = null;

        const generation = ++this._generation;

        try {
            const { state, saveCreds } = await this._useAuthState(this.authDir);

            // Jika operasi reset/stop berjalan selama async auth load, batalkan start lama.
            if (generation !== this._generation) {
                return;
            }

            // Bungkus state.keys.set dengan guard generation agar penulisan key lama
            // tidak menyusul setelah folder auth_info dibersihkan.
            const guardedState = this._wrapAuthState(state, generation);

            const version = await this._fetchVersionBounded();

            if (generation !== this._generation) {
                return;
            }

            const socketOptions = {
                auth: guardedState,
                logger: pino({ level: 'silent' }),
                // QR tidak dicetak otomatis oleh Baileys; dikelola di memori saja.
                printQRInTerminal: false,
            };

            if (version) {
                socketOptions.version = version;
            }

            const sock = this._createSocket(socketOptions);
            this.sock = sock;

            sock.ev.on('creds.update', () => {
                if (generation !== this._generation) {
                    return;
                }

                this._trackAuthWrite(
                    Promise.resolve()
                        .then(() => saveCreds())
                        .catch((error) => {
                            if (this._logger && typeof this._logger.error === 'function') {
                                this._logger.error('Gagal menyimpan kredensial sesi Baileys:', error.message);
                            }
                        }),
                );
            });

            sock.ev.on('messages.upsert', (upsert) => {
                if (generation !== this._generation || typeof this.onMessage !== 'function') {
                    return;
                }

                this.onMessage(upsert).catch((error) => {
                    if (this._logger && typeof this._logger.error === 'function') {
                        this._logger.error('Gagal memproses pesan masuk:', error.message);
                    }
                });
            });

            sock.ev.on('connection.update', async (update) => {
                if (generation !== this._generation) {
                    return;
                }

                const { connection, lastDisconnect, qr } = update || {};

                if (qr) {
                    this._setQr(qr);
                    this.connected = false;
                    this.state = 'awaiting_qr';
                    this.lastError = null;

                    if (this._printTerminalQr) {
                        if (this._logger && typeof this._logger.log === 'function') {
                            this._logger.log('Scan kode QR berikut dengan WhatsApp nomor bot admin:');
                        }
                        qrcode.generate(qr, { small: true });
                    }
                }

                if (connection === 'connecting' && !qr) {
                    this.state = 'connecting';
                }

                if (connection === 'open') {
                    this._clearQr();
                    this.connected = true;
                    this.state = 'connected';
                    this._reconnectAttempts = 0;
                    this.lastError = null;
                    this.phone = sock && sock.user ? sock.user.id : null;

                    if (this._logger && typeof this._logger.log === 'function') {
                        this._logger.log('Baileys terhubung sebagai', maskWhatsAppPhone(this.phone) || '(terhubung)');
                    }

                    try {
                        const groups = await this.listGroups();
                        if (groups.length > 0 && this._logger && typeof this._logger.log === 'function') {
                            this._logger.log(`Daftar grup WhatsApp terdaftar untuk bot (${groups.length} grup).`);
                        }
                    } catch (error) {
                        if (this._logger && typeof this._logger.warn === 'function') {
                            this._logger.warn('Gagal memuat daftar grup:', error.message);
                        }
                    }
                }

                if (connection === 'close') {
                    this._clearQr();
                    this.connected = false;
                    this.phone = null;

                    const statusCode = lastDisconnect
                        && lastDisconnect.error
                        && lastDisconnect.error.output
                        ? lastDisconnect.error.output.statusCode
                        : null;

                    this._cleanupSocket();

                    // Logout = session tidak berlaku lagi; berhenti reconnect dan tunggu reset sesi.
                    if (statusCode === DisconnectReason.loggedOut) {
                        this.state = 'logged_out';
                        this.lastError = 'Sesi WhatsApp telah keluar. Lakukan reset sesi untuk memindai QR baru.';
                        this._reconnectAttempts = 0;
                        this._starting = false;
                        if (this._logger && typeof this._logger.log === 'function') {
                            this._logger.log('Baileys logout. Reset sesi untuk pairing ulang.');
                        }

                        return;
                    }

                    // 440 = sesi dipakai di perangkat/server lain; hentikan reconnect agar tidak saling menendang.
                    if (statusCode === DisconnectReason.connectionReplaced) {
                        this.state = 'conflict';
                        this.lastError = 'Sesi WhatsApp sedang dipakai di perangkat atau server lain (kode 440).';
                        this._reconnectAttempts = 0;
                        this._starting = false;
                        if (this._logger && typeof this._logger.warn === 'function') {
                            this._logger.warn('Baileys konflik sesi (440): reconnect otomatis dihentikan.');
                        }

                        return;
                    }

                    // 515 = restart normal Baileys tepat setelah pairing QR berhasil.
                    if (statusCode === DisconnectReason.restartRequired) {
                        this.state = 'connecting';
                        this.lastError = null;
                        this._reconnectAttempts = 0;
                        this._starting = false;
                        this._scheduleReconnect(Math.min(1000, this._reconnectDelayBaseMs));

                        return;
                    }

                    // Putus sementara lain: exponential backoff (5s, 10s, 20s, 40s, maks 60s).
                    const delayMs = Math.min(60000, this._reconnectDelayBaseMs * (2 ** Math.min(this._reconnectAttempts, 4)));
                    this._reconnectAttempts += 1;
                    this.state = 'disconnected';
                    this.lastError = statusCode !== null
                        ? `Koneksi terputus (kode ${statusCode}), mencoba menyambung ulang...`
                        : 'Koneksi terputus sementara, mencoba menyambung ulang...';
                    this._starting = false;

                    if (this._logger && typeof this._logger.log === 'function') {
                        this._logger.log(`Baileys terputus, mencoba sambung lagi dalam ${Math.round(delayMs / 1000)} detik...`);
                    }

                    this._scheduleReconnect(delayMs);
                }
            });
        } catch (error) {
            if (generation === this._generation) {
                this.connected = false;
                this.state = 'disconnected';
                this.lastError = error && error.message ? error.message : 'Gagal memulai sesi Baileys.';
                this._cleanupSocket();
            }
            throw error;
        } finally {
            if (generation === this._generation) {
                this._starting = false;
            }
        }
    }

    /**
     * Sambungkan ulang secara idempoten tanpa menghapus folder auth_info/.
     *
     * @returns {Promise<{ok: boolean, error?: string, status: object}>}
     */
    async reconnect() {
        if (this._busy) {
            return { ok: false, error: 'operation_in_progress', status: this.getStatus() };
        }

        if (this.connected && this.sock !== null) {
            return { ok: true, status: this.getStatus() };
        }

        this._busy = true;
        try {
            this._generation += 1;
            this._clearReconnectTimer();
            this._clearQr();
            this._cleanupSocket();
            this._starting = false;
            this._reconnectAttempts = 0;
            this.connected = false;
            this.phone = null;
            this.lastError = null;

            await this.start();

            return { ok: true, status: this.getStatus() };
        } finally {
            this._busy = false;
        }
    }

    /**
     * Putuskan sesi lama (logout selagi socket terbuka), lepas socket, tunggu
     * penulisan auth selesai, hapus isi authDir secara aman (mutex 1 operasi),
     * lalu mulai socket baru agar QR baru terbit.
     *
     * @returns {Promise<{ok: boolean, loggedOut?: boolean, error?: string, status: object}>}
     */
    async resetSession() {
        if (this._busy) {
            return { ok: false, error: 'operation_in_progress', status: this.getStatus() };
        }

        this._busy = true;
        let loggedOut = true;

        try {
            // 1. Invalidate generation lebih dulu agar event close/creds.update lama tidak memicu reconnect atau menulis ulang authDir.
            this._generation += 1;
            this._clearReconnectTimer();
            this._clearQr();

            const activeSock = this.sock;
            const wasConnected = this.connected;
            const prevState = this.state;
            const hasPairedCredentials = await this._hasPairedCredentials();

            this._starting = false;
            this.connected = false;
            this.phone = null;
            this._reconnectAttempts = 0;
            this.state = 'connecting';
            this.lastError = null;

            // 2. Panggil logout() SELAGI socket masih terbuka (sebelum _cleanupSocket memanggil end()).
            // loggedOut = false hanya bila ada kredensial tertaut (creds.me) tetapi logout gagal/timeout atau bot offline/conflict.
            if (activeSock && wasConnected && typeof activeSock.logout === 'function') {
                loggedOut = await this._logoutBounded(activeSock);
            } else if (hasPairedCredentials && prevState !== 'logged_out') {
                loggedOut = false;
            }

            // 3. Baru lepas listener & tutup socket lama.
            this._cleanupSocket();

            // 4. Tunggu penulisan kredensial lama yang sedang berjalan selesai sebelum menghapus folder sesi.
            await this._drainPendingAuthWrites();

            // 5. Bersihkan isi authDir tanpa menghapus direktori induknya.
            await this._clearAuthDir();

            // 6. Mulai ulang socket agar QR baru segera terbit.
            await this.start();

            return { ok: true, loggedOut, status: this.getStatus() };
        } catch (error) {
            this.connected = false;
            this.state = 'disconnected';
            this.lastError = error && error.message
                ? `Gagal mereset sesi WhatsApp: ${error.message}`
                : 'Gagal mereset sesi WhatsApp.';
            this._cleanupSocket();
            throw error;
        } finally {
            this._busy = false;
        }
    }

    async _logoutBounded(sock) {
        let timer = null;
        try {
            const outcome = await Promise.race([
                Promise.resolve()
                    .then(() => sock.logout())
                    .then(() => 'ok'),
                new Promise((resolve) => {
                    timer = setTimeout(() => resolve('timeout'), this._logoutTimeoutMs);
                }),
            ]);

            if (outcome === 'timeout' && this._logger && typeof this._logger.warn === 'function') {
                this._logger.warn('Logout socket lama melewati batas waktu (tetap lanjut hapus sesi lokal).');
            }

            return outcome === 'ok';
        } catch (error) {
            if (this._logger && typeof this._logger.warn === 'function') {
                this._logger.warn('Logout socket lama gagal (tetap lanjut hapus sesi lokal):', error.message);
            }

            return false;
        } finally {
            if (timer !== null) {
                clearTimeout(timer);
            }
        }
    }

    async _fetchVersionBounded() {
        if (typeof this._fetchLatestVersion !== 'function') {
            return undefined;
        }

        let timer = null;
        try {
            const latest = await Promise.race([
                Promise.resolve().then(() => this._fetchLatestVersion()),
                new Promise((resolve) => {
                    timer = setTimeout(() => resolve(null), this._versionFetchTimeoutMs);
                }),
            ]);

            return latest && latest.version ? latest.version : undefined;
        } catch (error) {
            if (this._logger && typeof this._logger.warn === 'function') {
                this._logger.warn('Gagal mengambil versi Baileys terbaru, memakai bawaan:', error.message);
            }

            return undefined;
        } finally {
            if (timer !== null) {
                clearTimeout(timer);
            }
        }
    }

    _wrapAuthState(state, generation) {
        if (!state || !state.keys || typeof state.keys.set !== 'function') {
            return state;
        }

        const originalKeys = state.keys;
        const wrappedKeys = {
            ...originalKeys,
            get: typeof originalKeys.get === 'function' ? originalKeys.get.bind(originalKeys) : undefined,
            set: (data) => {
                if (generation !== this._generation) {
                    return Promise.resolve();
                }

                return this._trackAuthWrite(Promise.resolve().then(() => originalKeys.set(data)));
            },
        };

        return {
            ...state,
            keys: wrappedKeys,
        };
    }

    _trackAuthWrite(promise) {
        this._pendingAuthWrites.add(promise);
        const cleanup = () => this._pendingAuthWrites.delete(promise);
        promise.then(cleanup, cleanup);

        return promise;
    }

    async _drainPendingAuthWrites() {
        if (this._pendingAuthWrites.size === 0) {
            return;
        }

        await Promise.allSettled(Array.from(this._pendingAuthWrites));
    }

    async _hasPairedCredentials() {
        if (typeof this._fs.readFile !== 'function') {
            return false;
        }

        try {
            const raw = await this._fs.readFile(path.join(this.authDir, 'creds.json'), 'utf8');
            const parsed = JSON.parse(raw);

            return Boolean(parsed && parsed.me);
        } catch {
            return false;
        }
    }

    async _clearAuthDir() {
        try {
            const entries = await this._fs.readdir(this.authDir);
            for (const entry of entries) {
                await this._fs.rm(path.join(this.authDir, entry), { recursive: true, force: true });
            }
        } catch (error) {
            if (error && error.code !== 'ENOENT') {
                throw error;
            }
        }

        await this._fs.mkdir(this.authDir, { recursive: true });
    }

    _scheduleReconnect(delayMs) {
        this._clearReconnectTimer();
        const generation = this._generation;
        this._reconnectTimer = setTimeout(() => {
            this._reconnectTimer = null;
            if (generation !== this._generation) {
                return;
            }
            this.start().catch((error) => {
                if (this._logger && typeof this._logger.error === 'function') {
                    this._logger.error('Gagal menyambung ulang Baileys:', error.message);
                }
            });
        }, delayMs);

        if (this._reconnectTimer && typeof this._reconnectTimer.unref === 'function') {
            this._reconnectTimer.unref();
        }
    }

    _clearReconnectTimer() {
        if (this._reconnectTimer !== null) {
            clearTimeout(this._reconnectTimer);
            this._reconnectTimer = null;
        }
    }

    _setQr(qr) {
        this._clearQrTimer();
        this.qr = qr;
        this.qrUpdatedAt = new Date().toISOString();

        if (this._qrTtlMs > 0) {
            this._qrTimer = setTimeout(() => {
                this._qrTimer = null;
                this.qr = null;
                this.qrUpdatedAt = null;
            }, this._qrTtlMs);

            if (this._qrTimer && typeof this._qrTimer.unref === 'function') {
                this._qrTimer.unref();
            }
        }
    }

    _clearQr() {
        this._clearQrTimer();
        this.qr = null;
        this.qrUpdatedAt = null;
    }

    _clearQrTimer() {
        if (this._qrTimer !== null) {
            clearTimeout(this._qrTimer);
            this._qrTimer = null;
        }
    }

    _cleanupSocket() {
        if (this.sock) {
            if (this.sock.ev && typeof this.sock.ev.removeAllListeners === 'function') {
                this.sock.ev.removeAllListeners();
            }
            if (typeof this.sock.end === 'function') {
                try {
                    this.sock.end(undefined);
                } catch {
                    // Abaikan error penutupan socket lama.
                }
            }
        }

        this.sock = null;
    }

    isConnected() {
        return this.connected;
    }

    getState() {
        return this.state;
    }

    getPhone() {
        return this.phone;
    }

    getMaskedPhone() {
        return maskWhatsAppPhone(this.phone);
    }

    getQr() {
        return {
            qr: this.qr,
            updatedAt: this.qrUpdatedAt,
        };
    }

    getStatus() {
        return {
            connected: this.connected,
            state: this.state,
            hasQr: typeof this.qr === 'string' && this.qr !== '',
            qrUpdatedAt: this.qrUpdatedAt,
            phone: this.getMaskedPhone(),
            lastError: this.lastError,
        };
    }

    /**
     * Ambil daftar grup WhatsApp yang diikuti bot (@g.us) tanpa nomor pribadi.
     *
     * @returns {Promise<Array<{jid: string, subject: string}>>}
     */
    async listGroups() {
        if (!this.connected || this.sock === null) {
            throw new Error('gateway_not_connected');
        }

        if (typeof this.sock.groupFetchAllParticipating !== 'function') {
            return [];
        }

        const participating = await this.sock.groupFetchAllParticipating();

        return Object.values(participating || {})
            .map((group) => ({
                jid: group.id,
                subject: group.subject || '',
            }))
            .sort((a, b) => a.subject.localeCompare(b.subject));
    }

    /**
     * @param {string} to JID grup admin terdaftar (...@g.us).
     * @param {string} message Isi pesan.
     * @returns {Promise<string|null>} ID pesan dari WhatsApp.
     */
    async send(to, message, quoted = null) {
        if (!this.connected || this.sock === null) {
            throw new Error('gateway_not_connected');
        }

        const jid = to.includes('@') ? to : `${to}@s.whatsapp.net`;
        const sent = await this.sock.sendMessage(jid, { text: message }, quoted ? { quoted } : {});

        return sent && sent.key && sent.key.id ? sent.key.id : null;
    }
}

module.exports = { BaileysGateway, maskWhatsAppPhone };
