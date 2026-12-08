const makeWASocket = require('@whiskeysockets/baileys').default;
const {
    DisconnectReason,
    fetchLatestBaileysVersion,
    useMultiFileAuthState,
} = require('@whiskeysockets/baileys');
const pino = require('pino');
const qrcode = require('qrcode-terminal');

/**
 * Pembungkus Baileys (satu session/nomor resmi Nabe untuk capstone).
 * Session disimpan di folder auth_info (multi-file) — folder itu
 * TIDAK BOLEH ter-commit (lihat .gitignore).
 */
class BaileysGateway {
    /**
     * @param {{authDir: string}} options
     */
    constructor({ authDir }) {
        this.authDir = authDir;
        this.sock = null;
        this.connected = false;
        this.phone = null;
        this._starting = false;
        this._reconnectAttempts = 0;
        this._reconnectTimer = null;
    }

    async start() {
        if (this._starting || this.sock !== null) {
            return;
        }

        this._starting = true;

        if (this._reconnectTimer !== null) {
            clearTimeout(this._reconnectTimer);
            this._reconnectTimer = null;
        }

        try {
            const { state, saveCreds } = await useMultiFileAuthState(this.authDir);

            let version;
            if (typeof fetchLatestBaileysVersion === 'function') {
                try {
                    const latest = await fetchLatestBaileysVersion();
                    version = latest && latest.version ? latest.version : undefined;
                } catch (error) {
                    console.warn('Gagal mengambil versi Baileys terbaru, memakai bawaan:', error.message);
                }
            }

            const socketOptions = {
                auth: state,
                logger: pino({ level: 'silent' }),
                // Nomor resmi Nabe dicetak di server saat pairing; jangan
                // tulis nomor apa pun di kode atau file konfigurasi.
                printQRInTerminal: false,
            };

            if (version) {
                socketOptions.version = version;
            }

            this.sock = makeWASocket(socketOptions);

            this.sock.ev.on('creds.update', saveCreds);

            this.sock.ev.on('connection.update', (update) => {
                const { connection, lastDisconnect, qr } = update;

                if (qr) {
                    console.log('Scan kode QR berikut dengan WhatsApp nomor resmi Nabe:');
                    qrcode.generate(qr, { small: true });
                }

                if (connection === 'open') {
                    this.connected = true;
                    this._reconnectAttempts = 0;
                    this.phone = this.sock && this.sock.user ? this.sock.user.id : null;
                    console.log('Baileys terhubung sebagai', this.phone);
                }

                if (connection === 'close') {
                    this.connected = false;
                    this.phone = null;

                    const statusCode = lastDisconnect
                        && lastDisconnect.error
                        && lastDisconnect.error.output
                        ? lastDisconnect.error.output.statusCode
                        : null;

                    this._cleanupSocket();

                    // Logout = session tidak berlaku lagi; pairing ulang manual.
                    if (statusCode === DisconnectReason.loggedOut) {
                        console.log('Baileys logout. Hapus folder auth_info lalu pairing ulang (lihat docs/whatsapp-baileys.md).');
                        this._reconnectAttempts = 0;
                        this._starting = false;

                        return;
                    }

                    // Putus selain logout: exponential backoff (5s, 10s, 20s, 40s, maks 60s)
                    // untuk mencegah reconnect storm dan memboroskan CPU/RAM EC2 1 GiB.
                    const delayMs = Math.min(60000, 5000 * (2 ** Math.min(this._reconnectAttempts, 4)));
                    this._reconnectAttempts += 1;
                    console.log(`Baileys terputus, mencoba sambung lagi dalam ${Math.round(delayMs / 1000)} detik...`);
                    this._starting = false;

                    this._reconnectTimer = setTimeout(() => {
                        this._reconnectTimer = null;
                        this.start().catch((error) => {
                            console.error('Gagal menyambung ulang Baileys:', error.message);
                        });
                    }, delayMs);
                }
            });
        } finally {
            this._starting = false;
        }
    }

    _cleanupSocket() {
        if (this.sock && this.sock.ev && typeof this.sock.ev.removeAllListeners === 'function') {
            this.sock.ev.removeAllListeners();
        }

        this.sock = null;
    }

    isConnected() {
        return this.connected;
    }

    getPhone() {
        return this.phone;
    }

    /**
     * @param {string} to Nomor tujuan format internasional (62xxx).
     * @param {string} message Isi pesan.
     * @returns {Promise<string|null>} ID pesan dari WhatsApp.
     */
    async send(to, message) {
        if (!this.connected || this.sock === null) {
            throw new Error('gateway_not_connected');
        }

        const jid = to.includes('@') ? to : `${to}@s.whatsapp.net`;
        const sent = await this.sock.sendMessage(jid, { text: message });

        return sent && sent.key && sent.key.id ? sent.key.id : null;
    }
}

module.exports = { BaileysGateway };
