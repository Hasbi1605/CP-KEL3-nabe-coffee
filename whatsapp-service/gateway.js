const makeWASocket = require('@whiskeysockets/baileys').default;
const { DisconnectReason, useMultiFileAuthState } = require('@whiskeysockets/baileys');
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
    }

    async start() {
        if (this._starting || this.sock !== null) {
            return;
        }

        this._starting = true;

        try {
            const { state, saveCreds } = await useMultiFileAuthState(this.authDir);

            this.sock = makeWASocket({
                auth: state,
                logger: pino({ level: 'silent' }),
                // Nomor resmi Nabe dicetak di server saat pairing; jangan
                // tulis nomor apa pun di kode atau file konfigurasi.
                printQRInTerminal: false,
            });

            this.sock.ev.on('creds.update', saveCreds);

            this.sock.ev.on('connection.update', (update) => {
                const { connection, lastDisconnect, qr } = update;

                if (qr) {
                    console.log('Scan kode QR berikut dengan WhatsApp nomor resmi Nabe:');
                    qrcode.generate(qr, { small: true });
                }

                if (connection === 'open') {
                    this.connected = true;
                    this.phone = this.sock.user ? this.sock.user.id : null;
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

                    // Logout = session tidak berlaku lagi; pairing ulang manual.
                    if (statusCode === DisconnectReason.loggedOut) {
                        console.log('Baileys logout. Hapus folder auth_info lalu pairing ulang (lihat docs/whatsapp-baileys.md).');
                        this.sock = null;
                        this._starting = false;

                        return;
                    }

                    // Putus selain logout: coba sambung lagi.
                    console.log('Baileys terputus, mencoba sambung lagi dalam 5 detik...');
                    this.sock = null;
                    this._starting = false;
                    setTimeout(() => this.start().catch((error) => {
                        console.error('Gagal menyambung ulang Baileys:', error.message);
                    }), 5000);
                }
            });
        } finally {
            this._starting = false;
        }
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
