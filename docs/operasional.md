# Panduan Operasional Nabe Coffee

Panduan ini dipakai pengembang/operator untuk menjalankan seluruh sistem
secara lokal dan menyiapkan deployment VPS Ubuntu (termasuk profil hemat
memori 1 GiB RAM). Nilai rahasia selalu berada di file `.env` server atau
environment process manager; jangan pernah menulis token/password asli ke
repository.

## 1. Arsitektur proses

| Proses | Teknologi | Port default | Wajib |
|---|---|---:|---|
| Website + API internal | Laravel 12, Blade, Vite | 8000 lokal / Nginx 80 & 443 | Ya |
| Database | MySQL 8 | 3306 | Ya |
| Service AI | FastAPI + Uvicorn 1 worker | 5000 loopback | Untuk AI penuh; Laravel punya fallback |
| Gateway WhatsApp | Node.js + Baileys | 3001 loopback | Opsional (khusus 1 grup admin); e-tiket pelanggan lewat Email |
| Queue | Laravel queue worker | - | Ya untuk email & notifikasi |
| Scheduler | Laravel scheduler tiap menit | - | Ya untuk forecasting, H-1, digest, eskalasi, & expire pending |

## 2. Setup lokal lengkap

Prasyarat: PHP 8.2+, Composer, Node.js 20+, MySQL 8/MariaDB 10.6+,
Python 3.11+, dan Git.

```bash
git clone https://github.com/Hasbi1605/CP-KEL3-nabe-coffee.git
cd CP-KEL3-nabe-coffee
cp .env.example .env
```

Buat database `nabe_coffee_db`, sesuaikan `DB_USERNAME` dan
`DB_PASSWORD`, lalu:

```bash
composer setup
php artisan migrate:fresh --seed # data utama; akun awal hanya dari env SEED_*
php artisan db:seed --class=LocalDemoSeeder # opsional, khusus lokal/testing
```

Seed utama mengisi cabang, menu resmi, dan kuota. Akun Owner/Admin
Cabang hanya dibuat bila `SEED_OWNER_EMAIL`, `SEED_OWNER_PASSWORD`, dan
`SEED_BRANCH_ADMIN_PASSWORD` diatur pada environment — tidak ada
password default di kode. Data contoh pelanggan/reservasi tidak masuk
seed utama; jalankan `LocalDemoSeeder` secara eksplisit hanya untuk
pengembangan lokal/testing.

Jalankan Laravel, queue, log, dan Vite:

```bash
composer dev
```

Buka `http://localhost:8000`. Untuk scheduler lokal, jalankan terminal
kedua:

```bash
php artisan schedule:work
```

## 3. Service AI FastAPI

Service AI menolak seluruh endpoint selain `/health` dengan `503` bila
`AI_SERVICE_SECRET` kosong (fail-closed). Buat secret acak 32-byte
(`openssl rand -hex 32`) lalu pasang nilai yang sama sebagai `AI_SERVICE_SECRET`
di service Python dan `PYTHON_AI_SERVICE_SECRET` di `.env` Laravel. Khusus
pengembangan lokal tanpa secret, set `AI_ALLOW_UNAUTHENTICATED=true`.

```bash
cd ai
python3 -m venv .venv
source .venv/bin/activate
pip install --require-hashes -r requirements.lock
AI_SERVICE_SECRET="<secret-sama-dengan-laravel>" \
  uvicorn app.main:app --host 127.0.0.1 --port 5000 --workers 1
```

Pastikan `.env` Laravel berisi:

```env
PYTHON_AI_SERVICE_URL=http://127.0.0.1:5000
PYTHON_AI_SERVICE_SECRET=<secret-sama-dengan-ai>
PYTHON_AI_CONNECT_TIMEOUT=2.0
PYTHON_AI_TIMEOUT=4.0
```

Endpoint: `GET /health`, `POST /infer`, `POST /forecast`, dan
`POST /no-show-score`. Bila service mati, website tetap berjalan dengan
fallback Laravel/cold start. Test:

```bash
cd ai
pytest -q
```

## 4. WhatsApp Baileys

Laravel tidak mengirim WhatsApp langsung; ia memanggil gateway Node.

```bash
cd whatsapp-service
npm ci --omit=dev
WHATSAPP_SECRET="<samakan-dengan-WHATSAPP_GATEWAY_SECRET>" \
WHATSAPP_WEBHOOK_SECRET="<samakan-dengan-WHATSAPP_WEBHOOK_SECRET>" \
WHATSAPP_ADMIN_GROUP_JID="<id-grup-admin>@g.us" \
WHATSAPP_COMMAND_WEBHOOK_URL="http://127.0.0.1:8000/whatsapp/webhook" \
BAILEYS_ENABLED=true \
WHATSAPP_HOST=127.0.0.1 \
PORT=3001 \
npm start
```

Pairing QR dilakukan langsung dari dashboard Owner **`/admin/whatsapp-bot`**
(cetak QR di terminal nonaktif secara default agar QR tidak masuk log; aktifkan
hanya di lokal dengan `WHATSAPP_PRINT_TERMINAL_QR=true`). Session tersimpan di
`whatsapp-service/auth_info/` (atau `AUTH_DIR`) dan state grup di
`WHATSAPP_STATE_FILE` — keduanya diabaikan Git. Jangan salin folder session ke
repo, issue, chat publik, atau storage bersama.

Konfigurasi Laravel:

```env
WHATSAPP_ENABLED=true
WHATSAPP_GATEWAY_URL=http://127.0.0.1:3001
WHATSAPP_GATEWAY_SECRET=<secret-gateway-masuk>
WHATSAPP_WEBHOOK_SECRET=<secret-webhook-keluar-terpisah>
WHATSAPP_ADMIN_GROUP_JID=<id-grup-admin>@g.us
WHATSAPP_COMMAND_WEBHOOK_URL=http://127.0.0.1:8000/whatsapp/webhook
WHATSAPP_GATEWAY_HOST=127.0.0.1
WHATSAPP_TIMEOUT=5
WHATSAPP_FAKE_GATEWAY=false
```

Bila gateway logout/gagal, status reservasi tetap tersimpan, kegagalan
tercatat di `notification_logs`, dan fallback manual `wa.me` tersedia.
Detail pairing/recovery ada di `docs/whatsapp-baileys.md`.

## 5. Email, queue, scheduler, dan Telegram (cadangan)

Kanal yang aktif hanya grup WhatsApp admin (§4) dan email. Telegram
dibatalkan sebagai kanal aktif (PRD D9).

Data cabang pada database adalah sumber utama:

- `admin_whatsapp`: nomor admin cabang untuk tautan pelanggan;
- `pic_email`: email penanggung jawab cabang;
- `telegram_chat_id`: cadangan, biarkan kosong.

Environment server:

```env
TELEGRAM_ENABLED=false
MAIL_MAILER=smtp
MAIL_HOST=<host-smtp>
MAIL_PORT=587
MAIL_USERNAME=<username>
MAIL_PASSWORD=<password>
MAIL_FROM_ADDRESS=<alamat-pengirim>
```

Cara menyalakan Telegram bila suatu saat dibutuhkan ada di
`docs/telegram-bot.md`. Pastikan queue dan scheduler hidup:

```bash
php artisan queue:work --tries=3
php artisan schedule:work # lokal; produksi gunakan cron schedule:run tiap menit
```

Jadwal penting (`routes/console.php`):

- `ai:forecast --horizon=7` setiap 06:30 WIB (sinkronisasi ranking forecasting menu harian).
- `app:send-h1-reminders` setiap 07:00 WIB (pengingat H-1 ke email pelanggan).
- `app:send-daily-digest` setiap 08:00 WIB (ringkasan jadwal harian ke admin).
- `app:escalate-unconfirmed-reservations` setiap menit untuk prioritas
  tinggi yang belum dikonfirmasi setelah 15 menit.
- `app:expire-stale-reservations` setiap 15 menit untuk melepaskan kuota
  reservasi `pending` tanpa pembayaran yang kedaluwarsa.

## 6. Data dan konfigurasi bisnis

- Nomor WhatsApp admin resmi dari PM sudah diisi di `BranchSeeder`
  (Soragan `6282375534060`, Demangan `62895378125684`, Kusumanegara & Batikan
  berbagi `62895320865084`). Perubahan nomor cabang di produksi dilakukan
  melalui CRUD Cabang admin (re-seed tidak menimpa edit admin).
- Owner mengatur acuan DP pada `/admin/payment-settings`. Website tidak
  memproses pembayaran, tidak memakai gateway, dan tidak menerima bukti.
- Owner/Admin Cabang wajib mengaktifkan Google Authenticator. Owner dapat
  me-reset 2FA Admin Cabang sesuai prosedur aplikasi.

## 7. Verifikasi sebelum rilis

```bash
./vendor/bin/pint --test
php artisan test
npm run build
cd ai && pytest -q
cd ../whatsapp-service && npm test && npm audit --omit=dev
php artisan migrate --force
php artisan route:list
php artisan schedule:list
```

Periksa juga:

- `notification_logs` mencatat event sukses/gagal tanpa token/secret.
- `storage/`, `.env`, folder `auth_info/`, dump database, dan file data
  pelanggan asli tidak masuk Git.
- `/up`, `/`, `/menu`, `/reservasi`, `/status`, dan `/login` menjawab.
- FastAPI `/health` menjawab bila AI diaktifkan.

## 8. Catatan deployment VPS Ubuntu (termasuk profil 1 GiB RAM)

Deployment produksi berjalan langsung pada VPS Ubuntu menggunakan
**Nginx + PHP 8.3-FPM + MySQL 8 + Systemd (atau Supervisor) + FastAPI +
Baileys** tanpa Docker (instalasi produksi aktif berjalan di
`https://nabecoffe.app`). Untuk VPS hemat memori 1 GiB RAM (seperti target
awal EC2 Free Tier), gunakan template pada `deploy/ec2-1gb/` (Nginx dengan
blokir `/storage/app/private` & `^/storage/.*\.php$`, batas unggahan `16m`/PHP
`12M`, Supervisor, tuning MySQL 128 MiB, PHP-FPM `ondemand max_children=3`,
Uvicorn 1 worker, Baileys `--max-old-space-size=160`, dan panduan swap 2 GiB).
Build aset di mesin pengembangan/CI bila memori build sempit. Simpan `.env`
hanya di server, pastikan `APP_URL` persis sama dengan domain VPS (middleware
`trustHosts`), aktifkan `SESSION_SECURE_COOKIE=true` & `LOG_STACK=daily`,
batasi gateway Baileys & FastAPI pada loopback dengan shared secret, dan
pantau RAM/log. Backup database dan konfigurasi dilakukan di luar repository.

Foto unggahan admin diubah ke WebP oleh PHP, jadi server butuh ekstensi
`php8.3-gd` (dukungan WebP) dan `exif` (tersedia bawaan di `php8.3-common`).
Tanpa `gd`, foto tetap tersimpan dalam format aslinya. Untuk mengubah unggahan
lama, cadangkan database lalu jalankan sekali `php artisan photos:webp` (aman
diulang).

Status pengujian dan catatan pemeriksaan manual ada di `docs/uat-akhir.md`.
