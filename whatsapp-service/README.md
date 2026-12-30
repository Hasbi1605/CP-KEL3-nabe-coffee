# Nabe WhatsApp Service (Baileys)

Service Node.js terpisah sebagai gateway bot WhatsApp **khusus 1 grup admin
lintas semua cabang** Nabe Coffee (tugas 7.1/7.2/7.3). Keputusan PM 25 Des 2026:

- **Pelanggan (pembeli)** dikabari lewat **Email (Resend)** sebagai kanal utama
  — bot WhatsApp **tidak** mengirim pesan ke nomor pribadi atau nomor pelanggan.
- **Grup admin WhatsApp** menerima notifikasi operasional (reservasi baru,
  eskalasi >15 menit, ubah/batal mandiri, lamaran/partnership/proposal baru,
  dan ringkasan harian 08.00 WIB) serta meneruskan pesan teks admin ke
  webhook Laravel (`POST /whatsapp/webhook`).

Dokumentasi lengkap (pairing QR, ambil JID grup `@g.us`, 16 perintah natural admin,
logout/recovery, risiko Baileys): [docs/whatsapp-baileys.md](../docs/whatsapp-baileys.md).

## Menjalankan

```bash
cd whatsapp-service
npm install
WHATSAPP_SECRET="<secret-yang-sama-dengan-WHATSAPP_GATEWAY_SECRET>" \
  WHATSAPP_WEBHOOK_SECRET="<secret-terpisah-sama-dengan-WHATSAPP_WEBHOOK_SECRET>" \
  WHATSAPP_ADMIN_GROUP_JID="<id-grup-admin>@g.us" \
  WHATSAPP_COMMAND_WEBHOOK_URL="http://127.0.0.1:8000/whatsapp/webhook" \
  BAILEYS_ENABLED=true PORT=3001 node server.js
```

Tanpa `BAILEYS_ENABLED=true`, service berjalan dalam mode nonaktif:
endpoint `/health` menjawab `connected: false` dan `/send` menjawab
`503 gateway_not_connected`. Mode ini dipakai untuk pengembangan dan test.

Service hanya mendengarkan `127.0.0.1` secara default (env `WHATSAPP_HOST`)
dan endpoint terproteksi (`/status`, `/groups`, `/send`) wajib membawa header
`X-WhatsApp-Secret` yang sama dengan `WHATSAPP_SECRET` service.
Jangan mengekspos port service langsung ke internet.

## Endpoint

Semua endpoint selain `/health` wajib header `X-WhatsApp-Secret` dan mengirim `Cache-Control: no-store`.

- `GET /health` — `{ ok, enabled, connected, state, adminGroupConfigured }`
- `GET /status` — `{ ok, enabled, connected, state, hasQr, qrUpdatedAt, phone, adminGroupJid, lastError }`
- `GET /qr` — `{ ok, state, qr, updatedAt }` (QR terbaru di memori saja; tidak dicetak ke log kecuali `WHATSAPP_PRINT_TERMINAL_QR=true`)
- `GET /groups` — `{ ok, groups: [{ jid, subject }] }` (daftar grup `@g.us` yang diikuti bot)
- `PUT /admin-group` — body JSON `{ "admin_group_jid": "<id>@g.us" | null }`, memperbarui allowlist & listener grup secara langsung serta menyimpannya ke `WHATSAPP_STATE_FILE` (default `.runtime-state.json`, di luar `auth_info/`)
- `POST /reconnect` — menyambungkan ulang tanpa menghapus sesi `auth_info/`
- `POST /reset-session` — mutex 1 operasi: logout selagi socket terbuka, bersihkan `auth_info/`, lalu mulai ulang agar QR baru terbit (`loggedOut: true/false`)
- `POST /send` — body JSON `{ "to": "<id-grup>@g.us", "message": "..." }`, hanya mengizinkan grup admin aktif (nomor pribadi / grup lain ditolak `403`).

## Session & Panel Admin

Session Baileys tersimpan di `whatsapp-service/auth_info/` (atau env `AUTH_DIR`),
sedangkan JID grup admin dinamis disimpan di `WHATSAPP_STATE_FILE` (default
`whatsapp-service/.runtime-state.json`). Keduanya masuk `.gitignore` — jangan
pernah commit isi session, state, QR, atau nomor bot. Owner dapat memantau
status, memindai QR, mengganti nomor, dan memilih grup admin langsung dari
dashboard **`/admin/whatsapp-bot`**.

## Test

```bash
npm test
```

Test memakai gateway palsu / nonaktif — tidak ada pesan yang dikirim
ke nomor atau grup asli.
