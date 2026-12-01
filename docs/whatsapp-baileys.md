# WhatsApp (Baileys) — E-Tiket & Pengingat H-1 (Tugas 7.3)

Dokumen ini menjelaskan service WhatsApp pelanggan Nabe Coffee: e-tiket
setelah reservasi dikonfirmasi dan pengingat H-1, lewat gateway Baileys.
Keputusan kanal sudah final (PRD §10 D6): **Baileys**, service Node.js
terpisah — bukan WhatsApp Business API resmi dan bukan gateway berbayar.

## Ringkasan

| Bagian | Keterangan |
|---|---|
| Service Node.js | `whatsapp-service/` — endpoint HTTP `/health`, `/status`, `/send` |
| Sisi Laravel | `app/Services/WhatsApp/` (gateway, template, service), `app/Jobs/` (e-tiket, pengingat), `app:send-h1-reminders` |
| Pencatatan | `notification_logs` (tujuan, channel, status, retry, error terakhir) |
| Fallback | Tautan `wa.me` bila gateway tidak aktif/logout |

## Cara kerja

1. Admin Cabang/Owner menerima reservasi di web (`ReservationController@accept`).
   Setelah status menjadi `confirmed`, job `SendReservationEticket` di-dispatch.
2. Job memanggil `WhatsAppNotificationService`, yang mengirim e-tiket lewat
   gateway Baileys dan mencatat hasilnya ke `notification_logs`.
3. Setiap pagi pukul 07.00, scheduler menjalankan `app:send-h1-reminders`:
   reservasi `confirmed` untuk besok mendapat pengingat H-1 lewat job
   `SendReservationReminder`. Rombongan besar (≥ 10 tamu, PRD BR-4)
   didahulukan — skor risiko no-show asli dari tugas 6.3 belum ada,
   jadi ini proksinya.
4. Bila gateway gagal: job diulang queue sampai 3 kali dengan backoff
   (60, 120 detik). Setelah itu pengiriman dinyatakan gagal dan tautan
   `wa.me` dicatat di log sebagai fallback agar admin bisa mengirim manual.
   **Kegagalan pengiriman tidak pernah membatalkan perubahan status
   reservasi.**

## Menjalankan service Baileys

```bash
cd whatsapp-service
npm install
WHATSAPP_SECRET="<secret-yang-sama-dengan-WHATSAPP_GATEWAY_SECRET>" \
  BAILEYS_ENABLED=true PORT=3001 node server.js
```

Tanpa `BAILEYS_ENABLED=true`, service berjalan dalam mode nonaktif
(`GET /health` menjawab `connected: false`, `POST /send` menjawab `503`).
Mode ini dipakai untuk pengembangan dan test.

## Autentikasi endpoint

`POST /send` dilindungi **shared secret** (defense in depth bersama
binding loopback di bawah):

- Buat secret acak: `openssl rand -hex 32`.
- Isi nilai yang **sama** di dua tempat: `WHATSAPP_GATEWAY_SECRET` di
  `.env` Laravel, dan `WHATSAPP_SECRET` di environment service Node.
  Jangan pernah commit nilai aslinya.
- Laravel mengirim secret itu sebagai header `X-WhatsApp-Secret` di
  setiap panggilan ke `/send` (`HttpWhatsAppGateway`).
- Fail-closed: bila service dijalankan tanpa `WHATSAPP_SECRET`,
  `/send` menolak **semua** permintaan dengan `503 secret_not_configured`.
  Bila secret ada tapi header hilang/salah, jawabannya `401 unauthorized`.
- `GET /health` tetap tanpa autentikasi (hanya status, tidak ada data
  sensitif).

## Binding loopback

Service secara default hanya mendengarkan `127.0.0.1` (env
`WHATSAPP_HOST`, default `127.0.0.1`) — hanya bisa dijangkau dari mesin
yang sama dengan Laravel. **Jangan mengekspos port Baileys langsung ke
internet.** Ubah `WHATSAPP_HOST` ke `0.0.0.0` hanya bila service
benar-benar berada di jaringan internal, dan autentikasi secret harus
tetap aktif.

Variabel environment Laravel (lihat `.env.example`):

| Variabel | Default | Keterangan |
|---|---|---|
| `WHATSAPP_ENABLED` | `false` | `true` untuk mengaktifkan pengiriman |
| `WHATSAPP_GATEWAY_URL` | `http://127.0.0.1:3001` | Alamat service Baileys |
| `WHATSAPP_GATEWAY_SECRET` | _(kosong)_ | Secret bersama untuk `POST /send` (header `X-WhatsApp-Secret`); isi nilai yang sama sebagai `WHATSAPP_SECRET` di service Node |
| `WHATSAPP_GATEWAY_HOST` | `127.0.0.1` | Host bind service Node (default loopback) |
| `WHATSAPP_TIMEOUT` | `5` | Timeout HTTP ke gateway (detik) |
| `WHATSAPP_FAKE_GATEWAY` | `false` | `true` memakai gateway palsu (dev/demo, tidak mengirim) |

## Pairing QR (pertama kali)

1. Pastikan satu nomor WhatsApp resmi Nabe sudah disiapkan untuk capstone.
   Jangan memakai nomor pribadi anggota tim.
2. Jalankan service dengan `BAILEYS_ENABLED=true`. Kode QR tampil di terminal.
3. Di HP nomor resmi: WhatsApp → Perangkat Tertaut → Tautkan perangkat →
   scan QR.
4. Setelah terhubung, session tersimpan otomatis di
   `whatsapp-service/auth_info/`. **Jangan pernah commit folder ini**
   (sudah masuk `.gitignore`).

## Penyimpanan session

- Lokasi: `whatsapp-service/auth_info/` (multi-file, dibuat Baileys).
- Jangan commit file session, QR, nomor pribadi, atau credential apa pun.
- Jangan salin folder `auth_info` ke mesin lain lewat repo — pindahkan
  lewat jalur privat bila memang perlu, lalu hapus dari sumbernya.

## Logout / recovery

- Bila service menampilkan "Baileys terputus", service mencoba sambung
  ulang sendiri setelah 5 detik.
- Bila menampilkan "Baileys logout" (session tidak berlaku lagi):
  1. Hentikan service.
  2. Hapus folder `whatsapp-service/auth_info/`.
  3. Jalankan lagi dan pairing ulang dari langkah Pairing QR di atas.
- Selama gateway tidak aktif, pengiriman dicatat gagal beserta tautan
  `wa.me` di `notification_logs`; admin mengirim manual lewat tautan itu.

## Fallback wa.me

Setiap kegagalan pengiriman menyimpan tautan
`https://wa.me/<nomor>?text=<pesan>` di kolom `fallback_url` log.
Nomor dinormalisasi dulu: `0812...` / `812...` menjadi `62812...`.
Admin membuka tautan itu untuk mengirim pesan yang sama secara manual.

## Nomor dummy untuk pengembangan

Semua nomor contoh dan test memakai nomor **dummy** (format `62812...`
yang jelas bukan nomor asli). Jangan mengarang nomor resmi dan jangan
memakai nomor pribadi anggota tim di kode, test, maupun dokumentasi.

## Batasan risiko Baileys

- Ini jalur tidak resmi: dapat logout, perlu pairing ulang, dan nomor
  dapat dibatasi oleh WhatsApp.
- Jangan dipakai untuk blast promo massal — hanya pesan transaksional
  (konfirmasi, e-tiket, pengingat H-1).
- Tahap awal memakai **satu session/nomor** untuk semua cabang; isi pesan
  dibedakan per cabang. Jangan membuat 4 session cabang terpisah tanpa
  keputusan baru PM.
- Service ini tidak auto-start dari Laravel; jalankan terpisah (mis. sebagai
  service sistem di server).

## Endpoint service

- `GET /health` → `{ ok, enabled, connected }`
- `GET /status` → `{ ok, enabled, connected, phone }`
- `POST /send` dengan body `{ "to": "62812...", "message": "..." }` dan
  header `X-WhatsApp-Secret` → berhasil `{ ok: true, messageId }`,
  gagal `{ ok: false, error }` (400 permintaan tidak valid,
  401 secret hilang/salah, 502 gateway error, 503 tidak terhubung atau
  secret belum dikonfigurasi di service).

## Test

```bash
# Laravel (fake gateway, tidak ada pesan sungguhan)
./vendor/bin/pint --test
php artisan test --filter=ReservationWhatsAppTest

# Service Node (gateway palsu/nonaktif, tidak ada pesan sungguhan)
cd whatsapp-service && npm test
```
