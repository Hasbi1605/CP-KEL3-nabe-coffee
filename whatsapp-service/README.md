# Nabe WhatsApp Service (Baileys)

Service Node.js terpisah sebagai gateway bot WhatsApp **khusus 1 grup admin
lintas semua cabang** Nabe Coffee (tugas 7.1/7.2/7.3). Keputusan PM 25 Des 2026:

- **Pelanggan (pembeli)** dikabari lewat **Email (Resend)** sebagai kanal utama
  — bot WhatsApp **tidak** mengirim pesan ke nomor pribadi atau nomor pelanggan.
- **Grup admin WhatsApp** menerima notifikasi operasional (reservasi baru,
  eskalasi >15 menit, ubah/batal mandiri, lamaran/partnership/proposal baru,
  dan ringkasan harian 08.00 WIB) serta meneruskan 9 perintah `/` admin ke
  webhook Laravel (`POST /whatsapp/webhook`).

Dokumentasi lengkap (pairing QR, ambil JID grup `@g.us`, 9 perintah admin,
logout/recovery, risiko Baileys): [docs/whatsapp-baileys.md](../docs/whatsapp-baileys.md).

## Menjalankan

```bash
cd whatsapp-service
npm install
WHATSAPP_SECRET="<secret-yang-sama-dengan-WHATSAPP_GATEWAY_SECRET>" \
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

- `GET /health` — `{ ok, enabled, connected, adminGroupConfigured }`
- `GET /status` — `{ ok, enabled, connected, phone, adminGroupJid }`
- `GET /groups` — `{ ok, groups: [{ jid, subject }] }` (daftar grup `@g.us` yang diikuti bot)
- `POST /send` — body JSON `{ "to": "<id-grup>@g.us", "message": "..." }`
  + header `X-WhatsApp-Secret`, hanya mengizinkan `WHATSAPP_ADMIN_GROUP_JID`
  (nomor pribadi ditolak `403`, grup lain ditolak `403`).

## Session

Session Baileys tersimpan di `whatsapp-service/auth_info/` (dibuat otomatis
saat pairing pertama dengan **nomor khusus bot**). Folder itu masuk `.gitignore`
— jangan pernah commit isi session, QR, atau nomor bot.

## Test

```bash
npm test
```

Test memakai gateway palsu / nonaktif — tidak ada pesan yang dikirim
ke nomor atau grup asli.
