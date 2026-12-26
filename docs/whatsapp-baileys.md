# WhatsApp (Baileys) — Bot Grup Admin Lintas Cabang (Tugas 7.1/7.2/7.3)

Dokumen ini menjelaskan arsitektur bot WhatsApp (Baileys) untuk Nabe Coffee
sesuai keputusan PM 25 Des 2026:

- **Pelanggan (pembeli):** seluruh e-tiket, tanda terima pending, konfirmasi
  DP/refund, pembatalan, pindah jadwal, pengingat H-1, serta update status
  Karier/Kerja Sama/Proposal dikirim lewat **Email (Resend)** sebagai kanal
  utama — bukan lewat bot WhatsApp. Tautan `wa.me` tetap dipakai secara
  manual untuk koordinasi pembayaran/DP.
- **Bot WhatsApp (Baileys):** **hanya aktif di 1 grup admin** untuk semua
  cabang (`WHATSAPP_ADMIN_GROUP_JID`, berakhiran `@g.us`) dan **dilarang**
  mengirim pesan ke nomor pribadi atau nomor pelanggan.

## Ringkasan

| Bagian | Keterangan |
|---|---|
| Service Node.js | `whatsapp-service/` — endpoint HTTP `/health`, `/status`, `/qr`, `/groups`, `/admin-group`, `/reconnect`, `/reset-session`, `/send` + listener grup admin (`messages.upsert`) |
| Sisi Laravel | Panel Owner `/admin/whatsapp-bot` (`WhatsAppBotController`, `WhatsAppBotAdminClient`, `WhatsAppBotSettingsService`), `WhatsAppWebhookController`, `WhatsAppGroupCommandHandler` (9 perintah), `BranchNotificationDispatcher`, `SubmissionNotificationDispatcher`, `SendDailyAdminDigest` |
| Pencatatan | `notification_logs` (tujuan grup `@g.us`, channel `whatsapp`, status, retry, error terakhir) & jejak audit internal panel Owner |

## Fungsi Bot Grup Admin

1. **Notifikasi operasional ke grup admin** (diawali nama cabang, **tanpa** nomor HP/email/CV/data sensitif pelanggan):
   - Reservasi baru masuk (1 pesan per reservasi; label `(Auto-Confirm)` untuk reguler atau `[PRIORITAS TINGGI]` untuk rombongan ≥10 tamu / meeting room / event)
   - Eskalasi >15 menit belum dikonfirmasi (`app:escalate-unconfirmed-reservations`)
   - Pembatalan & ubah jadwal mandiri oleh pelanggan dari halaman Cek Status
   - Lamaran kerja, Partnership, dan Proposal baru masuk (ringkas + tautan admin)
   - Ringkasan jadwal harian otomatis pukul **08.00 WIB** (`app:send-daily-digest`)
2. **9 Perintah Admin lintas cabang di grup WA:**
   - `/hariini [cabang]` — daftar reservasi hari ini (semua cabang atau filter nama cabang)
   - `/besok [cabang]` — daftar reservasi besok (persiapan ruang & bahan)
   - `/pending [cabang]` — daftar reservasi yang menunggu konfirmasi
   - `/detail <kode>` — ringkasan 1 reservasi (cabang, jadwal, tamu, pre-order, acara/fasilitas, status DP — tanpa nomor HP)
   - `/konfirmasi <kode>` — konfirmasi reservasi → kirim e-tiket ke **email pembeli**
   - `/batal <kode> [alasan]` — batalkan reservasi → kirim kabar pembatalan ke **email pembeli**
   - `/checkin <kode>` — tandai tamu hadir (`completed`)
   - `/dp <kode> [nominal]` — tandai DP diterima (`down_payment_received`) → kirim konfirmasi DP ke **email pembeli**
   - `/bantuan` (alias `/help`) — tampilkan daftar perintah singkat

## Menjalankan service Baileys

```bash
cd whatsapp-service
npm install
WHATSAPP_SECRET="<secret-yang-sama-dengan-WHATSAPP_GATEWAY_SECRET>" \
  WHATSAPP_ADMIN_GROUP_JID="<id-grup-admin>@g.us" \
  WHATSAPP_COMMAND_WEBHOOK_URL="http://127.0.0.1:8000/whatsapp/webhook" \
  BAILEYS_ENABLED=true PORT=3001 node server.js
```

Tanpa `BAILEYS_ENABLED=true`, service berjalan dalam mode nonaktif
(`GET /health` menjawab `connected: false`, `POST /send` menjawab `503`).
Mode ini dipakai untuk pengembangan dan test.

## Panel Owner di Web (`/admin/whatsapp-bot`)

Owner (wajib login + verifikasi 2FA; Admin Cabang ditolak `403`) dapat mengelola
bot 100% dari dashboard **`/admin/whatsapp-bot`** tanpa terminal/SSH:

1. **Pairing & ganti nomor lewat QR:** klik tombol tampilkan QR (QR disimpan di
   memori Node saja, dirender lokal dengan `bacon-qr-code`, `Cache-Control: no-store`,
   dan tidak dicetak ke log service secara default).
2. **Pilih grup admin:** setelah bot terhubung dan dimasukkan ke grup admin,
   pilih grup dari daftar (`GET /groups`). Penyimpanan otomatis memperbarui
   storage privat Laravel (`storage/app/private/cms/whatsapp-bot-settings.json`)
   sekaligus menyinkronkan ke Node (`PUT /admin-group` → `WHATSAPP_STATE_FILE`)
   tanpa restart service.
3. **Pemulihan & tes kirim:** tombol **Sambungkan Ulang** (`POST /reconnect`),
   **Putuskan & Ganti Nomor** (`POST /reset-session`, logout selagi socket terbuka
   + hapus `auth_info/` dengan mutex), dan **Tes Kirim** pesan tetap ke grup aktif.

## Autentikasi & Allowlist Grup

- `/status`, `/qr`, `/groups`, `/admin-group`, `/reconnect`, `/reset-session`,
  dan `/send` dilindungi shared secret (`X-WhatsApp-Secret`) dengan
  `Cache-Control: no-store`. Fail-closed `503` bila `WHATSAPP_SECRET` kosong,
  `401` bila header salah.
- `POST /send` menolak **semua** nomor pribadi (`403 personal_recipient_forbidden`),
  menolak bila `WHATSAPP_ADMIN_GROUP_JID` belum diatur (`503 admin_group_not_configured`),
  dan menolak grup lain di luar `WHATSAPP_ADMIN_GROUP_JID` (`403 recipient_not_allowed`).
- Listener `messages.upsert` mengabaikan riwayat sinkronisasi (`append`),
  pesan milik bot sendiri (`fromMe`), chat pribadi / grup lain, serta obrolan
  biasa yang tidak diawali `/`. Perintah `/` dari grup admin diteruskan ke
  `WHATSAPP_COMMAND_WEBHOOK_URL` dengan header `X-WhatsApp-Secret`, dan
  webhook Laravel membalas hasilnya ke grup admin.
- Service secara default bind ke `127.0.0.1` (`WHATSAPP_HOST`). **Jangan
  mengekspos port Baileys ke internet.**

Variabel environment Laravel (lihat `.env.example`):

| Variabel | Default | Keterangan |
|---|---|---|
| `WHATSAPP_ENABLED` | `false` | `true` untuk mengaktifkan bot grup admin |
| `WHATSAPP_GATEWAY_URL` | `http://127.0.0.1:3001` | Alamat service Baileys |
| `WHATSAPP_GATEWAY_SECRET` | _(kosong)_ | Secret bersama `X-WhatsApp-Secret` untuk `/send`, `/groups`, dan `/whatsapp/webhook` |
| `WHATSAPP_ADMIN_GROUP_JID` | _(kosong)_ | JID grup WhatsApp admin berakhiran `@g.us` |
| `WHATSAPP_COMMAND_WEBHOOK_URL` | `http://127.0.0.1:8000/whatsapp/webhook` | Endpoint webhook Laravel penerima perintah grup |
| `WHATSAPP_GATEWAY_HOST` | `127.0.0.1` | Host bind service Node (default loopback) |
| `WHATSAPP_TIMEOUT` | `5` | Timeout HTTP ke gateway (detik) |
| `WHATSAPP_FAKE_GATEWAY` | `false` | `true` memakai gateway palsu (dev/demo, tidak mengirim) |

## Pairing QR & Batasan Risiko

1. Siapkan **1 nomor baru khusus bot** (bukan nomor pribadi anggota atau nomor
   resmi 4 cabang).
2. Jalankan service dengan `BAILEYS_ENABLED=true`, lalu buka **`/admin/whatsapp-bot`**
   dan pindai QR dari **WhatsApp → Perangkat Tertaut** (untuk pengembangan lokal
   lewat terminal, cetak QR hanya aktif bila `WHATSAPP_PRINT_TERMINAL_QR=true`).
3. Session tersimpan di `whatsapp-service/auth_info/` (atau `AUTH_DIR`) dan state
   grup admin di `WHATSAPP_STATE_FILE` (**keduanya diabaikan Git** — jangan pernah
   commit session, state, QR, atau nomor bot).
4. Bila service logout atau perlu ganti nomor, gunakan tombol **Putuskan & Ganti Nomor**
   di panel `/admin/whatsapp-bot`.
5. Bila bot mati atau terputus, proses reservasi/pengajuan di website **tetap
   berhasil** dan kegagalan pengiriman ke grup tercatat di `notification_logs`.

## Test

```bash
# Laravel (fake gateway, tidak ada pesan sungguhan)
./vendor/bin/pint --test
php artisan test --filter="WhatsAppAdminGroupTest|ReservationWhatsAppTest"

# Service Node (gateway palsu/nonaktif, tidak ada pesan sungguhan)
cd whatsapp-service && npm test
```
