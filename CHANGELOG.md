# Changelog

Semua perubahan penting pada proyek ini dicatat di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/). Setiap rilis sprint diberi versi `0.<nomor-sprint>.0`, misalnya `0.1.0` untuk Sprint 1.

## Cara menambah entri

Setiap PR **wajib** menambahkan satu baris di bagian `[Unreleased]`, di bawah kategori yang sesuai:

- **Added**: fitur baru
- **Changed**: perubahan pada fitur yang sudah ada
- **Fixed**: perbaikan bug
- **Removed**: fitur atau file yang dihapus
- **Security**: perbaikan terkait keamanan

Format baris: `- <deskripsi singkat> (<ID tugas>, #<nomor PR>)`

Contoh: `- Halaman login admin (1.2, #4)`

Di akhir setiap sprint, PM memindahkan isi `[Unreleased]` ke versi baru dengan tanggal.

---

## [Unreleased]

- Filter data master (Cabang/Menu/Kuota/Promo), tampil sisa kuota di daftar Kuota (QuotaService PR #46), ringkasan relasi di detail Cabang (UX, #68)
- Tambah daftar pengguna admin (filter cabang, cari nama/email) dan tautkan angka Akun Pengguna di detail Cabang (UX, #68)
- Label `QR Code Demo` pada aktivasi 2FA diganti label netral, data contoh pelanggan/reservasi dikeluarkan dari seed utama ke `LocalDemoSeeder` eksplisit khusus local/testing, dan akun awal seeder hanya dibuat dari kredensial environment `SEED_*` tanpa password default (81)
- Storefront kini membaca cabang langsung dari database: kartu cabang statis dan section outlet duplikat dihapus, jam/maps mengikuti `opens_at`/`closes_at`/`maps_url`, fasilitas tidak lagi dikarang dengan label konfirmasi, dan nomor WA admin resmi PM terisi (Soragan 6282375534060, Demangan 62895378125684, Batikan–Kusumanegara berbagi 62895320865084) (77)
- Publikasi daftar 80 menu resmi hasil ekstraksi gambar Drive MENU NABE, manifest aset folder KEBUTUHAN OSCAR, serta foto menu dan suasana Nabe terkurasi untuk menggantikan data/aset dummy pada tugas lanjutan (#83)
- Tamu reservasi berstatus `rescheduled` kini tetap dihitung memakan kuota slot tujuan, sehingga slot tidak kelebihan booking setelah penjadwalan ulang (4.1).

### Removed
- Promo dummy acak dari `PromotionSeeder` (`Diskon 20% Semua Menu Kopi` dan promo factory per cabang) dihapus karena data promo resmi belum diterima dari mitra; saat `PromotionSeeder::officialPromotions()` kosong, storefront menampilkan empty state resmi `"Belum ada promo yang aktif saat ini."` (#79)
- Fallback foto stok `images/menu/1461023058943-07fcbe16d735.jpg` dan fallback Unsplash di branch-card dihapus; menu/cabang tanpa foto kini memakai wadah netral berlogo Nabe, dan hero katalog memakai `images/placeholders/hero-cafe.jpg` (80, #85)

### Changed
- Menyamakan hirarki aksi daftar Reservasi (primer/netral/ghost merah) dengan halaman detail, menyembunyikan/menonaktifkan field DP yang tidak dipilih beserta simulasi dinamis acuan DP pada Pengaturan Pembayaran (`PaymentSettingsRequest` juga menerima payload tanpa field nonaktif), menyatukan kontrol periode Analitik pada pill `7 Hari` / `30 Hari`, serta menambahkan pratinjau thumbnail banner, penghitung karakter CMS, dan perlindungan klik ganda `data-submit-guard` (#69)
- Seluruh foto placeholder (`images/placeholders/*`) pada beranda (`welcome.blade.php`), katalog menu (`menu/index.blade.php`), dan halaman status reservasi (`reservations/status.blade.php`) diganti foto suasana Nabe Coffee terkurasi dari `public/images/gallery/` (`vy6_7517-1.jpg`, `dscf3424x.jpg`, `vy6_0532-1.jpg`, `dscf3469x.jpg`, `008-nabe-meandpartners.jpg`, `vy6_0547-1.jpg`) dengan label suasana umum yang jujur, dan folder `public/images/placeholders/` dihapus (#78)
- `MenuSeeder` sekarang menyemai 80 menu resmi Nabe Coffee untuk seluruh cabang (4 × 80 = 320 record) dari data terstruktur `database/seeders/data/official_menus.php` (`docs/daftar-menu-resmi.md` & `docs/manifest-aset-drive.md`), memakai `Harga sistem (Rp)` sebagai harga basis, mempertahankan keterangan varian pada `tags` dan dokumentasi, menautkan `photo` hanya ke 39 file berstatus `Dipakai` di `public/images/menu-drive/` (`null` untuk 41 menu yang belum terpetakan), serta tidak lagi memakai `Menu::factory()` untuk data utama (82)
- Tampilan CRUD Cabang, Menu, dan Kuota diseragamkan dengan design system: error per field dengan aria-invalid, petunjuk field teknis, badge status dan thumbnail menu, empty state dengan tombol tambah, area hapus seragam, dan perlindungan klik ganda (#67)
- Keputusan produk 26 Nov 2026 dicatat di PRD §10 dan AGENTS.md: tanpa payment gateway, DP/pelunasan via WhatsApp, kanal WhatsApp memakai Baileys, dan service Python memakai FastAPI (D1/D2/D6/D7)

### Security
- Memperbaiki fail-open webhook Telegram (wajib `TELEGRAM_ENABLED=true`, `webhook_secret` terisi, `throttle:60,1`, serta abaikan pesan grup non-`/`), memindahkan otorisasi `Policy` ke `authorize()` pada 3 FormRequest reservasi/pembayaran untuk mencegah bocoran lintas cabang (`403` bukan `422`), memblokir `branch_admin` dengan `branch_id = null`, serta mengeraskan 2FA (anti-replay TOTP, rate limit & regenerasi sesi setup, pencabutan sesi aktif + `remember_token` saat reset 2FA, tombol keluar di setup/challenge, fix checkbox `remember=on`, QR fit container, fallback clipboard HTTP) (1.3, 1.5)
- Reset 2FA wajib lolos verifikasi Owner dan hanya untuk Admin Cabang; konsumsi kode cadangan memakai transaksi dan row lock agar tidak dapat dipakai ulang oleh request stale (1.5, #23)
- Sinkronisasi login dan 2FA dengan main; dashboard admin wajib login dan lolos verifikasi dua langkah (1.5, #23)
- CRUD cabang, menu, dan kuota mewajibkan verifikasi 2FA setelah sinkronisasi hasil merge #21 (1.5, #23)
- Penghapusan parent yang masih memiliki data turunan ditolak dari server: cabang (menu, slot kuota, reservasi, promo, akun pengguna), menu yang dipakai item reservasi, dan slot kuota yang memiliki reservasi, dengan pesan yang menyebut jumlah dan jenis data turunan; foreign key cascade dipertahankan (59, #61)

### Fixed
- Urutan migrasi `notification_logs` dipindah setelah `reservations` dengan pengecualian eksplisit PM terhadap aturan riwayat migrasi (belum ada database produksi; database lokal wajib `migrate:fresh`) untuk mencegah kegagalan FK MySQL 8 (`Error 1824`/`3730`), `CapacitySlotSeeder` dibuat idempoten tanpa Faker (hari `0..+7`, 3 sesi/hari, kuota deterministik), kredensial `SEED_*` dipindah ke `config/seeding.php`, `BranchSeeder`/`MenuSeeder`/`UserSeeder` memakai `firstOrCreate` agar tidak menimpa edit admin, format waktu slot dinormalisasi `H:i:00`, dan tampilan jam tutup `23:59` diseragamkan ke `00.00` (1.1)
- Memperbaiki live search katalog `/menu` (tidak lagi memfilter harga `0` saat "Semua harga"), menampilkan empty state server-side saat hasil kosong, deduplikasi menu lintas cabang saat "Semua cabang" dengan label jumlah cabang + opsi harga hingga Rp50.000 + `loading="lazy"`, menyatukan resolusi foto menu via `Menu::photoUrl()` untuk admin & storefront + `storage:link` di `composer setup`, memperbaiki link navigasi `"Menu"` ke `route('menu.index')` + tambah `"Cek Status"`, menyambungkan tombol modal detail menu ke `/reservasi`, menata ulang lebar form filter agar tidak tertutup pil chatbot, dan membersihkan teks internal `(tugas 3.4)`/`(5.1)` (3.3, 3.4)
- Menyimpan `event_purpose`, `facilities`, dan `notes` ke tabel `reservations` (mencegah data loss), memakai `ReservationPriorityDetector` pada `Reservation::creating` (BR-4), membungkus seluruh mutasi kuota (create pelanggan, reschedule pelanggan & admin, update kuota admin) dalam `DB::transaction()` + `CapacitySlot::lockForUpdate()`, memvalidasi sisa kuota pada reschedule admin serta larangan `max_quota < booked_guests`, memperbaiki generator kode reservasi agar tahan tabrakan, menyetel default `APP_TIMEZONE=Asia/Jakarta` (WIB), dan memasang `throttle` pada `/reservasi` & `/reservasi/slots` (4.1, 4.2, 5.3)
- Mengatasi crash `RangeError` `timingSafeEqual` pada `whatsapp-service/server.js` akibat header UTF-8 multi-byte, menambahkan Express JSON/error middleware dan proteksi secret pada `GET /status`, menstabilkan reconnect Baileys di `gateway.js` (`fetchLatestBaileysVersion`, exponential backoff, `removeAllListeners`), menghentikan infinite flood `notification_logs` pada cron eskalasi `EscalateUnconfirmedReservations` & `BranchNotificationDispatcher`, mengizinkan pengiriman e-tiket baru setelah reschedule + mereset `last_error` saat retry sukses, mengecualikan status `queued` di `SendH1Reminders`, memakai `rawurlencode` di `WaMeLink` + null-safe & `WIB` di template WA, serta menghapus `--tries=1` dari `composer dev` (7.1, 7.3)
- Memperbaiki UX form reservasi & halaman status: kartu alternatif lintas-hari kini menampilkan & memperbarui tanggal tujuan (`dateInput.value = alt.date`), menyelaraskan default `preorder_pathway` ↔ `payment_scheme`, menambahkan pencarian & filter kategori menu pada Step 3, memvalidasi seluruh step antara saat melompat via progress bar, menerima & menormalisasi format nomor HP (`0812-3456-7890` / `+62...`) untuk mencegah duplikasi `customers`, menolak jam yang sudah lewat hari ini / pre-order 0 item / skema outlet saat DP wajib, menampilkan rincian pre-order di `/status` dan membatasi alternatif reschedule `/status` ke cabang yang sama, serta menghapus pemanggilan ganda `getSlotsForDate()` dan N+1 `branch` pada adapter alternatif (4.2, 4.3, 4.4)
- Identitas pengguna, cabang, inisial avatar, heading tunggal `<h1>`, banner error validasi tunggal, status aktif sidebar pada halaman turunan (`create`/`edit`/`show`), serta penyembunyian menu nonaktif permanen disamakan di seluruh halaman admin lewat `AdminLayoutComposer` dan `layouts/admin.blade.php` (65)
- Dashboard utama `/admin/dashboard` kini menampilkan statistik operasional dan ringkasan cabang dari database asli (`branches` dan `reservations`) melalui `DashboardController` dan `AnalyticsDashboardService::buildOperationalOverview()`, menghapus data dummy serta banner contoh, menyelaraskan definisi status aktif/pending dan rentang tanggal dengan halaman Analitik, serta menjaga isolasi cabang untuk Admin Cabang (66)

### Added
- Menyambungkan `MenuForecastService::historyForBranch()` ke agregasi `reservation_items` + sinkronisasi `menus.is_best_seller` + caching, menghubungkan `NoShowScoreService` ke tabel `payments` & histori `$training` (serta mengurangi query N+1 riwayat pelanggan di `AnalyticsDashboardService` + menyamakan ambang risiko tinggi `0.60`), mengkalibrasi `prior_score()` FastAPI agar cold-start dapat mendeteksi risiko tinggi (`0.70`), menambahkan shared secret `X-AI-Secret`, menonaktifkan Swagger `/docs` default, menambahkan batas `max_length` payload, menerapkan `HISTORY_LOOKBACK_DAYS`, memperbaiki parsing tanggal/jam WIB di `ai/app/nlp/entities.py`, serta memperbaiki 7 bug chatbot (tampilkan semua 4 cabang termasuk Soragan, deduplikasi rekomendasi & integrasi forecast, intent ubah/batal, `nabe-`, `?branch=`, hitungan menu unik, `00.00 WIB`, dan sanitasi URL di `chatbot.js`) (6.1, 6.2, 6.3)
- Menambahkan tombol **Reset 2FA** di `/admin/users` (UC-6) dan merender flash `session('status')` di `layouts/admin.blade.php`, membuat layar **Log Notifikasi** (`/admin/notifications`) + panel riwayat notifikasi, tautan fallback `wa.me`, dan tombol **Coba kirim ulang** di detail reservasi (terisolasi per cabang), menyinkronkan `payments.status = canceled` saat reservasi dibatalkan, mengizinkan simpan catatan pembayaran tanpa ubah status + menyaring dropdown ke transisi valid, menambahkan pemilih slot nyata & `old()` pada reschedule admin, menambahkan filter status & pencarian di daftar reservasi, memperbaiki konversi bracket→dot-notation pada `<x-input>`, menyamakan rentang 7/30 hari Dashboard & Analitik, menghilangkan N+1 `QuotaService` lewat `checkAvailabilityBatch()`, serta membungkus `DeletionGuard` di dalam transaksi (5.3, 6.4, 7.1)
- Dokumen `docs/revisi-pak-albert-asn-5.md` untuk pelaporan ASN 5: perubahan tombol Keluar di sidebar admin, larangan menghapus parent yang masih memiliki data turunan, serta penegasan bahwa Sistem Alternatif Saat Kuota Penuh sudah diimplementasikan, lengkap dengan screenshot hasil perbaikan.
- Tombol **Keluar** (form `POST /logout` dengan `@csrf`) di footer sidebar layout admin untuk Owner dan Admin Cabang, serta pembaruan pesan flash setelah logout menjadi `"Anda telah berhasil keluar. Sampai jumpa kembali."` (60)
- Perbaikan alur masuk admin: setelah login dan verifikasi/aktivasi 2FA, Owner serta Admin Cabang diarahkan ke `/admin/dashboard` (bukan beranda publik), route login tidak lagi ditimpa middleware `guest` bawaan ke `home`, dan mode dashboard mengikuti akun yang login bukan query `?role=` (64)
- Pembersihan bahasa antarmuka admin: pesan akses ditolak, aktivasi/reset 2FA, daftar promo kosong, dan label cabang kini memakai sapaan “Anda” yang profesional dan konsisten.
- UAT akhir dan dokumentasi operasional: `docs/uat-akhir.md` mencatat hasil test otomatis, pemeriksaan HTTP manual lokal (termasuk kegagalan lingkungan MySQL lokal dan pengulangan bersih SQLite), skenario per peran, daftar wajib sebelum UAT eksternal, serta keterbatasan Baileys/cold start/Soragan D5; `docs/operasional.md` menjadi panduan setup Laravel, FastAPI, Baileys, Telegram/email, queue/scheduler, dan deployment EC2 (7.5)
- Integrasi akhir final seluruh modul: test ujung-ke-ujung form reservasi → pre-order → catatan DP → status pelanggan → penandaan admin → konfirmasi bot Telegram → e-tiket WhatsApp → dashboard Owner → pengingat H-1 → check-in, termasuk penolakan perintah bot lintas cabang dan pembaruan `docs/integrasi-akhir.md` dari status parsial menjadi final (7.4)
- Penyelesaian DP via WhatsApp & penandaan pembayaran manual: skema `payments` tanpa file bukti, konfigurasi acuan DP Owner (wajib/opsional, persen/nominal) yang tidak hardcoded, catatan pembayaran otomatis bersama reservasi, tautan `wa.me` per cabang berisi ringkasan reservasi/pre-order/total/DP yang aman (tanpa email/telepon pelanggan), penandaan status pembayaran terakhir oleh admin pada detail reservasi dengan isolasi cabang, dan status pelanggan yang tetap `pending` sampai admin mengonfirmasi reservasi (5.2)
- Dashboard analitik owner & heatmap jam sibuk (`/admin/analytics`): filter per cabang atau semua cabang, statistik reservasi harian/mingguan/bulanan, grafik tren reservasi 7 vs 30 hari berbasis Blade/Tailwind, heatmap jam sibuk berbasis `QuotaService`, ranking 5 menu teratas & saran stok dari `MenuForecastService`, daftar reservasi risiko tinggi no-show dari `NoShowScoreService`, dan penolakan `403` untuk admin cabang (6.4, #36)
- Perintah bot Telegram per cabang: webhook `POST /telegram/webhook` dengan secret opsional, perintah `/hariini`, `/konfirmasi <kode reservasi>`, dan `/batal <kode reservasi>`, isolasi ketat berdasarkan chat cabang, jawaban “Perintah tidak dikenali”, pemicu e-tiket yang sama seperti dashboard web, pencatatan dispatcher 7.1, serta dokumentasi `docs/telegram-bot.md` (7.2)
- Bot dispatcher notifikasi internal per `branch_id` (Telegram + email PIC cabang) untuk event reservasi baru, perubahan status, pembatalan, dan prioritas tinggi (rombongan ≥10 orang, event, meeting room), lengkap dengan queue job retry (`$tries = 3`, backoff), pencatatan `notification_logs`, serta command/scheduler eskalasi 15 menit `app:escalate-unconfirmed-reservations` (7.1)
- Pre-order menu pada reservasi: tabel `reservation_items` dan model `ReservationItem` beserta relasi ke `Reservation` dan `Menu`, pemakaian ulang `MenuCatalogService` untuk menampilkan menu tersedia per cabang di Step 3 form reservasi, validasi backend (tolak menu lintas cabang dan menu tidak tersedia), perhitungan kuantitas/subtotal/total di backend, penyimpanan item bersama reservasi `pending`, ringkasan item dan total sebelum tautan WhatsApp di Step 6, serta feature test `ReservationPreorderTest` (5.1)
- Forecasting menu & skor no-show: endpoint FastAPI `POST /forecast` (moving average + exponential smoothing per menu per cabang, ranking 5 teratas, label Terlaris, saran stok) dan `POST /no-show-score` (Logistic Regression bila latih cukup, skor prior bila cold start; skor selalu 0–1), client Laravel `app/Services/Ai/` (gagal aman + fallback cold start lokal), command `ai:forecast`, dan dokumen kontrak di `docs/forecasting-no-show.md`; hasil tidak disimpan di database (dihitung on-demand) — tanpa histori order (5.1 belum ada) dan tanpa DP (5.2 belum ada), hari ini berjalan cold start (6.3, #49)
- UI halaman cek status reservasi pelanggan (`/status`): pencarian terverifikasi kode reservasi + nomor WhatsApp, timeline & badge status, detail reservasi, serta alur ubah jadwal berbasis kuota 4.1/4.3 dan pembatalan (4.4, #50)
- Form reservasi multi-cabang (`/reservasi`): pilih cabang, tanggal, jam/slot, jumlah tamu, acara, fasilitas, dan data pelanggan; reservasi tersimpan `pending` ke database dengan sisa kuota dari `QuotaService` (pending + confirmed, estimasi walk-in) serta alternatif saat penuh dari service 4.3 (4.2, #47)
- Integrasi akhir seluruh modul (7.4, scope modul yang sudah merge): tes end-to-end katalog → kuota → alternatif → status admin → e-tiket WhatsApp → pengingat H-1 → check-in, chatbot memakai data menu/promo yang sama dengan website, fallback FastAPI mati / gateway gagal / slot penuh / data kosong, dokumen `docs/integrasi-akhir.md`, dan perbaikan `QuotaService::checkBySlot` yang mengembalikan null untuk slot yang ada (ganti `where` menjadi `whereDate`) — modul 5.1, 5.2, 6.4, 7.1, 7.2 masih menunggu integrasi final (7.4, #51)
- WhatsApp (Baileys) e-tiket + pengingat H-1: service Node.js Baileys terpisah (`whatsapp-service/`, endpoint /health, /status, /send), Job e-tiket setelah reservasi confirmed, command + jadwal harian pengingat H-1, pencatatan ke `notification_logs` dengan retry dan fallback wa.me, beserta fondasi minimal notification_logs karena 7.1 belum masuk main (7.3, #39)
- Kelola status reservasi oleh admin cabang (web): daftar harian dengan filter tanggal/cabang, aksi Accept/Reject/Reschedule/Check-in sesuai UC-11, isolasi per cabang via Policy, penanda rombongan besar dan kuota penuh per slot via `QuotaService`, di atas fondasi 4.1 (`customers`, `reservations.customer_id`/`capacity_slot_id`/`reservation_code`) — disinkronkan dini ke branch #46 sebelum merge (5.3, #32)
- Service Python FastAPI untuk NLP chatbot (9 intent UC-5 dan 4 entity dasar) dengan TF-IDF + Logistic Regression, dataset sintetis bahasa Indonesia, tes `pytest`, dan dokumentasi kontrak API di `ai/README.md` (6.1)
- UI widget chatbot publik ("Hai, Nabe di sini!"), endpoint Laravel `/chatbot/message` terhubung ke service NLP `POST /infer` (`PYTHON_AI_SERVICE_URL`) dengan fallback data Laravel (6.2, #42)
- Backend katalog menu dari database + CMS promosi owner (CRUD + banner) dan CMS teks info outlet/promo halaman utama (3.4)
- Two-Factor Authentication Google Authenticator (TOTP): aktivasi QR + kode cadangan 8x sekali pakai, verifikasi tiap login, kunci 60 detik setelah 5x salah, reset oleh owner (1.5)
- CRUD data master cabang, menu, dan kuota (CapacitySlot) untuk owner, lengkap dengan Form Request berbahasa Indonesia, upload foto menu, dan feature test (2.2, #7)
- Validasi & logika login admin: form request, throttle 5x, logout, redirect sesuai peran, middleware role owner/admin cabang (1.3)
- UI katalog menu dengan filter kategori, harga, pilihan cabang, kartu menu, dan detail menu dummy (3.3, #15)
- Komponen Blade `branch-card` info cabang dengan integrasi Google Maps iframe dan tombol WhatsApp (3.2, #9)
- Halaman company profile & landing page: hero, cerita brand, visi-misi, galeri suasana, promo, dan info 4 cabang (3.1, #19)
- Layout publik (navbar, footer, topline), komponen Blade button/input/badge, halaman login admin, dan halaman Two-Factor Authentication (1.2, #17)
- Skema database awal: tabel `menus`, `capacity_slots`, `promotions` + `branches` dan kolom `users` (`role`, `branch_id`, 2FA), beserta     model, factory, dan seeder (1.1, 1.4, #13)
- Dokumen proyek: `AGENTS.md`, `CONTRIBUTING.md`, `docs/PRD.md`, dan `README.md` khusus Nabe Coffee
- Template Pull Request, template issue tugas, dan `CODEOWNERS`
- Tugas 1.5 Two-Factor Authentication (Google Authenticator) di sprint backlog, PRD, dan AGENTS.md
- Keputusan hosting AWS EC2 Free Tier, dan diagram layer sistem untuk UTS (`docs/diagram-layer-sistem.png`)
- `DESIGN.md` dari Figma Nabe Coffe, dan token warna & font di `resources/css/app.css`
- Prototipe desain (React, acuan saja) di `docs/prototype/`, logo resmi Nabe di `docs/brand/` dan `public/images/brand/`
- Layout admin (sidebar, topbar, menu per role), komponen Blade `stat-card`, dan halaman dashboard admin dengan data dummy (2.1, #20)
- Logika cek kuota reservasi: tabel `customers` + `reservations`, enum `ReservationStatus`, `QuotaService` (sisa kuota = kuota admin − booked pending/confirmed − estimasi walk-in, tidak negatif), kode reservasi unik, penanda rombongan ≥10 tamu (4.1, #46)
- Sistem alternatif saat kuota penuh: 3 pilihan terurut dari sisa kuota nyata per slot (jam terdekat di cabang yang sama, cabang lain pada jam yang sama, lalu jam tersepi), tanpa menawarkan slot yang tidak mencukupi dan dengan pesan jelas bila tidak ada alternatif (4.3)

### Changed
- Warna `primary` diganti ke `#006d8b` mengikuti warna logo resmi Nabe

### Fixed
- Publikasi promo aktif dan penanganan kegagalan penyimpanan teks serta penghapusan banner CMS (3.4, #24)
- Integrasi CMS dengan layout admin, CRUD kategori menu, serta proteksi Owner dan 2FA setelah sinkronisasi main (3.4, #24)

## [0.0.0] - 2026-10-21

### Added
- Inisialisasi proyek Laravel 12 dengan konfigurasi MySQL dan locale Indonesia (Darrel)
