# Nabe Coffee — Sistem Informasi Company Profile & Reservasi Multi-Cabang

Sistem informasi company profile dan reservasi multi-cabang untuk **Nabe Coffee** (Yogyakarta). Sistem ini dilengkapi forecasting menu terbaik, chatbot rekomendasi, skor risiko no-show, dan notifikasi real-time per cabang.

Capstone Project Kelompok 3, Program Studi Sistem Informasi, Fakultas Teknologi Informasi, Universitas Mercu Buana Yogyakarta, 2026.

> Spesifikasi produk: [docs/PRD.md](docs/PRD.md) · Aturan kerja tim: [CONTRIBUTING.md](CONTRIBUTING.md) · Aturan agent AI: [AGENTS.md](AGENTS.md) · Riwayat: [CHANGELOG.md](CHANGELOG.md)

---

## Fitur utama

**Sisi pelanggan (web publik, tanpa login)**
- Company profile: landing page, galeri, visi-misi, info 4 cabang + Google Maps
- Katalog menu dengan kategori, filter harga, label *Terlaris*, dan penanda promo
- Reservasi multi-cabang dengan cek sisa kuota real-time dan 3 alternatif otomatis saat penuh
- Pre-order menu dengan DP/pelunasan yang diselesaikan melalui WhatsApp admin (website tidak memproses pembayaran), atau order langsung di outlet
- Cek status reservasi, ubah jadwal, dan pembatalan dengan kode reservasi + nomor WhatsApp
- Chatbot 24/7 (*Nabe Buddy*) untuk rekomendasi menu, promo, jam, lokasi, dan status reservasi
- Halaman Karier (`/career`) serta Partnership & Proposal (`/partnership`) lengkap dengan unggahan CV/lampiran PDF privat dan cek status pengajuan

**Sisi manajemen (admin panel)**
- Login Owner dan Admin Cabang wajib **2FA Google Authenticator (TOTP)**, dengan data terisolasi per cabang
- Data master cabang, menu, dan kuota, serta CMS konten dan promosi
- Kelola status reservasi (Confirmed, Canceled, Rescheduled, Completed, Hybrid Auto-Confirm) dan penandaan pembayaran manual dari verifikasi WhatsApp
- Konfigurasi acuan DP Owner (wajib/opsional, persen/nominal) tanpa payment gateway
- Dashboard analitik, heatmap jam sibuk, ranking menu (forecasting), dan daftar risiko no-show
- Manajemen lowongan & pelamar Karier (khusus Owner), kotak masuk Partnership & Proposal, serta panel **Bot WhatsApp** (`/admin/whatsapp-bot`)
- Notifikasi ke satu grup WhatsApp admin (Baileys, 16 perintah natural) dan email cabang, dengan email (Resend SMTP) sebagai kanal utama ke pelanggan

## Stack & dokumentasi teknis

Laravel 12 (PHP 8.2/8.3) · MySQL 8 · Blade + Tailwind CSS 4 + Vite 7 · FastAPI + scikit-learn (Python 3.11/3.12) · Node.js Baileys · Nginx + PHP-FPM + Systemd

- Panduan setup lokal, semua service, queue/scheduler, & deployment VPS: [docs/operasional.md](docs/operasional.md) & [deploy/ec2-1gb/README.md](deploy/ec2-1gb/README.md)
- Modul AI (chatbot NLP, forecasting menu, skor no-show): [ai/README.md](ai/README.md) & [docs/forecasting-no-show.md](docs/forecasting-no-show.md)
- Bot grup WhatsApp admin (Baileys): [docs/whatsapp-baileys.md](docs/whatsapp-baileys.md) & [whatsapp-service/README.md](whatsapp-service/README.md)
- Catatan integrasi & UAT akhir: [docs/integrasi-akhir.md](docs/integrasi-akhir.md) & [docs/uat-akhir.md](docs/uat-akhir.md)

## Menjalankan secara lokal

### Prasyarat
- PHP 8.2+ (disarankan 8.3 beserta ekstensi `gd` WebP & `exif`) dan Composer
- Node.js 20+ (atau 22 LTS) dan npm
- Python 3.11+ (opsional untuk service AI FastAPI penuh; Laravel punya fallback lokal)
- MySQL 8 (atau MariaDB 10.6+)
- Git

### Langkah

```bash
git clone https://github.com/Hasbi1605/CP-KEL3-nabe-coffee.git
cd CP-KEL3-nabe-coffee
```

1. Buat database kosong bernama `nabe_coffee_db` di MySQL.
2. Salin konfigurasi lalu sesuaikan `DB_USERNAME` dan `DB_PASSWORD`:
   ```bash
   cp .env.example .env
   ```
3. Install dan siapkan semuanya:
   ```bash
   composer setup
   ```
   Perintah ini menjalankan `composer install`, `key:generate`, `migrate`, `npm install`, dan `npm run build`.
4. Jalankan server pengembangan (web server, queue, log, dan Vite sekaligus):
   ```bash
   composer dev
   ```
5. Buka http://localhost:8000

### Perintah lain

| Perintah | Fungsi |
|---|---|
| `php artisan test` | Menjalankan semua tes |
| `./vendor/bin/pint` | Merapikan format kode PHP |
| `php artisan migrate:fresh --seed` | Reset database dan isi data utama (cabang, menu resmi, kuota; akun awal hanya dari env `SEED_OWNER_*`/`SEED_BRANCH_ADMIN_PASSWORD`) |
| `php artisan db:seed --class=LocalDemoSeeder` | (Lokal/testing saja) isi data contoh pelanggan & reservasi |
| `php artisan schedule:work` | Menjalankan scheduler lokal (H-1 dan eskalasi reservasi) |
| `cd ai && pytest -q` | Menjalankan tes service FastAPI |
| `cd whatsapp-service && npm test` | Menjalankan tes gateway Baileys |

Untuk menjalankan FastAPI, Baileys, email, queue produksi, dan scheduler secara bersamaan, ikuti [docs/operasional.md](docs/operasional.md). `composer dev` tidak menggantikan pairing Baileys. Bot Telegram hanya cadangan dan tidak aktif ([docs/telegram-bot.md](docs/telegram-bot.md)).

## Struktur folder penting

```
app/               Kode Laravel (Models, Http, Services, Policies, Notifications, ...)
ai/                Service Python FastAPI (chatbot NLP, forecasting menu, skor no-show)
whatsapp-service/  Gateway Node.js Baileys untuk bot 1 grup WhatsApp admin
database/          Migration (29 berkas), seeder, factory
deploy/            Template konfigurasi deployment VPS Ubuntu (Nginx, PHP-FPM, MySQL, Supervisor)
docs/              Dokumentasi proyek (PRD, operasional, Baileys, forecasting, integrasi, UAT)
resources/         View Blade, Tailwind CSS 4, JS
routes/            Definisi route web dan jadwal scheduler (console.php)
tests/             Feature & Unit test
```

## Tim

| Nama | Peran | GitHub |
|---|---|---|
| Muhammad Hasbi Ash Shiddiqi | Product Owner | [Hasbi1605](https://github.com/Hasbi1605) |
| Darrel Radhitya Aryastya Rianto | Scrum Master | [DarrelRadhitya](https://github.com/DarrelRadhitya) |
| Rian Deo Arbi Sembiring | Development Team (Frontend / QA) | [riandeoarbi-a11y](https://github.com/riandeoarbi-a11y) |
| Ferdi | Development Team (Backend) | [Ferdii08](https://github.com/Ferdii08) |
| M Galih Novan Pratama | Development Team (Database / Backend) | [GalihNovanP](https://github.com/GalihNovanP) |
| Ariq Fairuza Kusman | Development Team (Frontend) | [ariqfairuza23](https://github.com/ariqfairuza23) |
| Setiawan Yudawira | Development Team (AI & Integrasi) | [yudawiraa](https://github.com/yudawiraa) |

## Cara berkontribusi

1. Ambil tugas sesuai ID di sprint backlog.
2. Buat branch dari `main`, misalnya `feat/3.3-ui-katalog-menu`.
3. Commit, push, lalu buka Pull Request ke `main`.
4. Tunggu review. **Merge ke `main` hanya dilakukan oleh Product Owner.**

Detail lengkap ada di [CONTRIBUTING.md](CONTRIBUTING.md).
