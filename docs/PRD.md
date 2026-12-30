# Product Requirements Document (PRD)
## Sistem Informasi Company Profile & Reservasi Multi-Cabang Nabe Coffee

| | |
|---|---|
| **Judul lengkap** | Rancang Bangun Sistem Informasi Company Profile dan Reservasi Multi-Cabang dengan Forecasting Menu Terbaik, Chatbot Rekomendasi, dan Notifikasi Real-Time pada Nabe Coffee |
| **Mitra** | Nabe Coffee (@nabecoffee.id), satu grup dengan Majja Decospace, Jogja Padel, dan MEandPartners |
| **Tim** | Kelompok 3, Sistem Informasi, Universitas Mercu Buana Yogyakarta |
| **Pemilik dokumen** | Product Owner (Muhammad Hasbi Ash Shiddiqi) |
| **Sumber** | Form Usulan Judul Capstone, Laporan Capstone (Bab I–III), Sprint Backlog, Pedoman Wawancara |
| **Sumber aset resmi mitra** | Folder Google Drive “KEBUTUHAN OSCAR” dari pihak Nabe Coffee (aset menu/foto; ambil hanya file yang dipakai dan catat sumbernya, jangan menyalin seluruh folder): https://drive.google.com/drive/folders/1D8hxfs0uwPzhMlQS1dLtNvQ9krV6OgoA?usp=sharing |
| **Status** | Draft v1, 7 Nov 2026; keputusan D1/D2/D6/D7 ditutup 26 Nov 2026; pembaruan kanal notifikasi, Hybrid Auto-Confirm, & ringkasan harian oleh PM pada 25 Des 2026; penguatan keamanan OWASP Top 10, anti-bot, & keputusan risiko diterima grup WhatsApp (D10) oleh PM pada 29 Des 2026 |

Kalau dokumen ini berbeda dengan laporan, **laporan resmi yang menjadi acuan**. Perbedaan dicatat di §10.

---

## 1. Latar belakang dan masalah

Nabe Coffee punya 4 cabang aktif di Yogyakarta, tapi belum punya website resmi dan sistem booking terpusat. Reservasi masih manual lewat WhatsApp di tiap cabang. Akibatnya:

1. **Tidak ada kanal informasi resmi.** Info menu, promo, lokasi, dan jam operasional tersebar di kanal tidak resmi.
2. **Reservasi manual dan tidak terpusat.** Ada risiko chat terlewat, double-booking, dan bentrok jadwal.
3. **Penempatan fleksibel tanpa standar kuota.** Kafe tidak memakai meja tetap; tempat disiapkan sesuai jumlah tamu. Rombongan besar dan acara yang butuh fasilitas (charger, sound, mic) perlu penanda khusus.
4. **Pelanggan tidak bisa layanan mandiri.** Sisa kuota, kepadatan, dan status reservasi hanya bisa ditanyakan lewat chat admin.
5. **Rekap manual tanpa analitik prediktif.** Menu terlaris dan jam sibuk direkap manual, belum ada prediksi menu dan peringatan no-show.
6. **Skema pembayaran belum baku.** Belum ada aturan pasti antara lunas dan DP pengunci slot. **Ditutup 26 Nov 2026 (§10 D1/D2):** website tidak memproses pembayaran dan tidak memakai payment gateway; DP/pelunasan diselesaikan lewat WhatsApp, admin menandai hasilnya secara manual.

## 2. Tujuan

| # | Tujuan | Indikator keberhasilan |
|---|---|---|
| G1 | Kanal informasi resmi dan terpusat | Profil, menu, promo, lokasi, dan jam 4 cabang tampil di satu website dan bisa diubah lewat CMS |
| G2 | Reservasi multi-cabang yang tertib kuota | Tidak ada slot yang terisi melebihi kuota. Saat penuh, muncul 3 alternatif |
| G3 | Layanan mandiri pelanggan | Pelanggan bisa melihat sisa kuota, status reservasi, dan bertanya ke chatbot tanpa menghubungi admin |
| G4 | Analitik prediktif untuk keputusan stok dan shift | Dashboard menampilkan ranking menu, heatmap jam sibuk, dan daftar risiko no-show per cabang |
| G5 | Setiap event reservasi tersampaikan ke cabang yang tepat | Notifikasi masuk ke grup WhatsApp admin (menyebut cabangnya) dan email cabang sesuai `branch_id`, tercatat di log |

## 3. Cabang (lingkup)

| Cabang | Alamat | Jam operasional* |
|---|---|---|
| Kusumanegara | Jl. Kusumanegara No.11, Semaki, Umbulharjo, Kota Yogyakarta 55166 | 07.00–00.00 |
| Demangan | Jl. Demangan Baru, Mrican, Caturtunggal, Depok, Sleman 55281 | 07.00–00.00 |
| Soragan | Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184 | 07.00–00.00 |
| Batikan (THE PADEL) | Jl. Batikan No.9, Umbulharjo, Kota Yogyakarta 55161 | 09.00–22.00 |

\*Sesuai laporan. Form usulan mencatat Soragan 10.00–24.00, jadi perlu dikonfirmasi ulang ke mitra (§10). Kisaran harga Rp25.000–Rp50.000 per orang.

## 4. Aktor dan hak akses

| Aktor | Login? | Hak akses |
|---|---|---|
| **Pelanggan** | Tidak | Melihat company profile dan katalog, membuat reservasi, pre-order dan bayar, cek/ubah/batal reservasi, chatbot |
| **Admin Cabang** (`branch_admin`) | Ya | Hanya data cabangnya sendiri: kelola status reservasi, merespons notifikasi grup WhatsApp/email |
| **Owner** (`owner`) | Ya | Semua cabang: CMS, data master dan kuota, dashboard analitik dan heatmap |
| **Sistem** (chatbot, dispatcher) | — | Aktor otomatis: menjawab chatbot, mengirim notifikasi, pengingat H-1, eskalasi |

## 5. Kebutuhan fungsional (use case)

Penomoran mengikuti tabel use case description di laporan Bab 3.3.

### UC-1 Melihat Company Profile dan Katalog (Pelanggan)
- Landing page berisi galeri suasana kafe, visi-misi, dan cerita brand.
- Katalog menu dengan kategori **kopi, non-kopi, makanan berat, camilan**, filter harga, label **Terlaris** dari hasil forecasting, dan penanda promo.
- Info per cabang: alamat, Google Maps, jam operasional, dan tombol WhatsApp admin.
- Detail menu menampilkan harga dan ketersediaan.

### UC-2 Melakukan Reservasi (Pelanggan) — *base use case*
1. Pilih cabang, tanggal, dan jam.
2. Sistem menampilkan **sisa kuota** dan **estimasi kepadatan**.
3. Isi jumlah tamu, deskripsi acara, dan kebutuhan fasilitas.
4. Pilih jalur: **Pre-Order Menu** (UC-3) atau **Order Langsung di Outlet** (UC-4).
5. Reservasi tersimpan dengan status `pending` dan notifikasi dikirim ke cabang.
- **Kuota penuh:** tampilkan pesan "Kuota penuh" dan 3 alternatif terurut:
  1. jam terdekat di cabang yang sama;
  2. cabang terdekat yang masih tersedia;
  3. jam sepi.
- Reservasi ≥ 10 orang, event, atau meeting room otomatis ditandai **rombongan besar / prioritas tinggi**.

### UC-3 Melakukan Pre-Order Menu (Pelanggan) — *extend UC-2*
1. Pilih menu pre-order. Sistem menampilkan tagihan dan total.
2. Pelanggan memilih jalur penyelesaian: **Lunas** atau **DP** (pengunci slot).
3. Sistem mengarahkan pelanggan ke WhatsApp admin cabang (link `wa.me` berisi ringkasan reservasi + kode reservasi). Pembayaran dan pengiriman bukti transfer terjadi di chat WhatsApp.
4. Admin memverifikasi pembayaran di WhatsApp, lalu menandai status pembayaran secara manual di dashboard web; reservasi tersimpan sebagai `pending` beserta item pre-order dan status pembayaran terakhir.
- Kalau pembayaran di WhatsApp tidak dilanjutkan atau verifikasi gagal: admin membatalkan reservasi; sistem tidak memproses pembayaran apa pun.
- **Keputusan 26 Nov 2026 (§10 D1/D2):** website tidak memproses pembayaran, tidak memakai payment gateway, dan tidak menyediakan unggah bukti bayar. Skema DP (wajib/opsional, nominal/persen) tetap bisa dikonfigurasi Owner sebagai acuan admin saat berkomunikasi via WhatsApp.

### UC-4 Melakukan Order Menu Langsung di Outlet (Pelanggan) — *extend UC-2*
- Reservasi langsung disimpan sebagai `pending` tanpa pembayaran online. Pemesanan dan pembayaran dilakukan di outlet.

### UC-5 Konsultasi Chatbot (Pelanggan)
- Widget chatbot 24/7 berbahasa Indonesia.
- **Intent:** `rekomendasi_menu`, `tanya_promo`, `reservasi_baru`, `cek_reservasi` / `ubah_reservasi` / `batal_reservasi`, `tanya_jam`, `tanya_lokasi`, `tanya_menu`. Pertanyaan soal lowongan, proposal/partnership, dan menu termurah dikenali dari kata kuncinya di Laravel.
- **Entity:** cabang, tanggal, jam, jumlah orang.
- Rekomendasi **3 menu terbaik** per cabang diambil real-time dari hasil forecasting dan promo aktif.
- Kalau intent tidak dikenali, chatbot memberi pesan fallback dan meminta pelanggan mengulang pertanyaan.

### UC-6 Login (Owner, Admin Cabang)
- Login dengan email dan kata sandi. Setelah login, pengguna diarahkan ke dashboard sesuai peran.
- Kalau gagal, tampilkan "Email atau kata sandi salah".
- **Two-Factor Authentication (tugas 1.5):** setelah email dan kata sandi benar, Owner dan Admin Cabang memasukkan kode 6 digit dari aplikasi **Google Authenticator** (TOTP, RFC 6238).
  - **Aktivasi pertama:** sistem menampilkan QR code, pengguna memindainya di Google Authenticator, lalu mengonfirmasi dengan satu kode.
  - **Kode cadangan:** sistem memberi 8 kode cadangan sekali pakai untuk keadaan darurat, misalnya HP hilang.
  - **Kode salah:** tampilkan "Kode autentikasi salah". Setelah 5 kali salah, login dikunci sementara selama 1 menit.
  - **Wajib** untuk semua akun Owner dan Admin Cabang. Owner bisa me-reset 2FA milik Admin Cabang yang kehilangan akses.

### UC-7 Mengelola Konten / CMS (Owner)
- Unggah atau ubah banner promosi dan teks informasi outlet, lalu terbitkan ke halaman publik.
- Promo memuat judul, periode, syarat, dan cabang.
- Kalau data tidak lengkap, tampilkan "Data tidak valid".

### UC-8 Melihat Dashboard Analytics & Heatmap (Owner)
- Filter per cabang atau semua cabang (pusat).
- Statistik reservasi harian, mingguan, dan bulanan.
- Heatmap jam sibuk, ranking 5 menu teratas dengan saran stok, dan daftar reservasi berisiko no-show tinggi.
- Kalau tidak ada data, tampilkan "Data tidak ditemukan".

### UC-9 Mengelola Data Master & Kuota (Owner)
- CRUD cabang, menu (harga, stok, foto, tags), dan kuota `CapacitySlot` per cabang per tanggal + jam.
- Kontak per cabang: nomor WhatsApp admin dan email penanggung jawab. Telegram chat ID boleh kosong (cadangan, D9).

### UC-10 Merespons Notifikasi Admin (Grup WhatsApp / Email)
- Saat ada reservasi baru, sistem mengirim notifikasi ke **satu grup WhatsApp admin** (semua cabang, tanpa nomor HP pelanggan) dan email cabang terkait. Telegram tidak dipakai; kodenya hanya disimpan sebagai cadangan (D9).
- Perintah bot dari admin di grup. Awalan `/` boleh dihilangkan, salah ketik ringan tetap dikenali, dan `<kode>` bisa diganti dengan membalas pesan reservasinya, nomor di daftar, nama pelanggan, atau 4 angka terakhir kode (pilihan yang belum pasti ditanyakan dulu):
  - `/reservasi [tanggal] [cabang]` menampilkan reservasi mendatang, atau jadwal satu tanggal;
  - `/hariini [cabang]` menampilkan daftar reservasi hari ini;
  - `/besok [cabang]` menampilkan daftar reservasi besok;
  - `/pending [cabang]` menampilkan daftar reservasi menunggu konfirmasi;
  - `/detail <kode>` menampilkan detail reservasi beserta nomor WhatsApp dan email pelanggan (keputusan PM 27 Des 2026; daftar dan notifikasi otomatis tetap tanpa kontak);
  - `/konfirmasi <kode>` mengubah status ke `confirmed` dan mengirim e-tiket ke email pelanggan;
  - `/batal <kode> [alasan]` mengubah status ke `canceled` dan mengabari email pelanggan;
  - `/checkin <kode>` menandai kehadiran tamu (`completed`);
  - `/tidak datang <kode>` mencatat tamu terkonfirmasi yang tidak datang, setelah jamnya dimulai;
  - `/dp <kode> [nominal]` menandai DP diterima dan mengirim konfirmasi DP ke email pelanggan;
  - `/lunas <kode> [nominal]` menandai pembayaran lunas dan mengabari email pelanggan;
  - `/kuota [tanggal] [cabang]` menampilkan sisa kursi tiap sesi;
  - `/belum beres [cabang]` menampilkan reservasi lewat yang belum dicatat hasilnya atau uangnya belum diurus;
  - `/lamaran [cabang]`, `/proposal [cabang]`, `/partnership` menampilkan kiriman yang belum selesai diproses; `/detail` juga berlaku untuk ketiganya;
  - `/dibahas` menandai proposal dan mengabari email pengirim. Menerima, menyetujui, menolak, CV, dan lampiran tetap di web. Lamaran dan partnership di grup hanya menampilkan nama, posisi atau jenisnya, dan tautan, karena keduanya khusus Owner (keputusan PM 27 Des 2026);
  - `/bantuan` menampilkan daftar perintah.
- **Hybrid Auto-Confirm (keputusan PM 25 Des 2026):** reservasi reguler (≤9 orang, bukan acara/meeting room, tanpa DP wajib — termasuk pre-order Bayar di Outlet) langsung otomatis `confirmed` dan langsung menerbitkan e-tiket ke email pelanggan; reservasi rombongan ≥10 orang, meeting room/acara, atau yang memerlukan verifikasi DP tetap `pending` menunggu admin.
- **Ringkasan harian 08.00 WIB:** sistem mengirim ringkasan jadwal reservasi hari ini dan daftar `pending` setiap pukul 08.00 WIB ke email admin (dan grup WA admin pada #177).
- Kalau 15 menit belum dikonfirmasi (prioritas tinggi), sistem melakukan **eskalasi** ke penanggung jawab cabang.
- Perintah berawalan `/` yang tidak valid dijawab "Perintah tidak dikenali" beserta petunjuk `bantuan`. Obrolan biasa tidak dijawab.

### UC-11 Mengelola Status Reservasi Outlet (Admin Cabang, web)
- Daftar reservasi harian outlet. Aksi yang tersedia:
  - **Accept** → `confirmed`
  - **Reject** → `canceled`
  - **Reschedule** → `rescheduled`
  - **Check-in** → `completed`

### Kebutuhan tambahan dari laporan (belum punya UC sendiri)
- **Cek/ubah/batal reservasi oleh pelanggan** (misalnya lewat kode reservasi + nomor HP).
- **Ulasan/saran pelanggan** (entitas `Review`).
- **Pengingat H-1** ke pelanggan, dan prioritas konfirmasi H-1 untuk reservasi berisiko no-show.

## 6. Modul AI

| Modul | Metode | Input | Output | Tugas |
|---|---|---|---|---|
| **Forecasting menu terbaik** | Moving average dan exponential smoothing per menu per cabang. Naik ke model time-series setelah > 100 transaksi. | Histori order per menu per cabang | Skor, ranking 5 teratas, label *Terlaris*, saran stok | 6.3 |
| **Chatbot rekomendasi** | Intent classification + entity extraction dengan TF-IDF + Logistic Regression, plus fallback | Teks pelanggan | Intent, entity, jawaban | 6.1, 6.2 |
| **Skor risiko no-show** | Klasifikasi Logistic Regression | Riwayat pelanggan, jumlah tamu, DP/tidak, jarak waktu booking, dll. | Skor 0–1 dan label risiko | 6.3 |
| **Dispatcher notifikasi** | Rule-based routing + prioritas. Internal: satu grup WhatsApp admin (Baileys, kirim notifikasi + terima perintah `/hariini`, `/konfirmasi`, `/batal`) + email cabang (Telegram hanya cadangan, tidak aktif; D9). Pelanggan: **Email** (Resend SMTP) sebagai kanal utama untuk e-tiket, kabar status, dan pengingat H-1; tautan manual `wa.me` hanya untuk koordinasi DP/cadangan manual | Event reservasi | Pesan grup WhatsApp/email/Telegram, log, retry, eskalasi | 7.1, 7.2, 7.3 |

**Cold start:** sebelum ada data transaksi, label *Terlaris* diambil dari daftar best-seller yang diinput admin.

## 7. Aturan bisnis

| Kode | Aturan |
|---|---|
| BR-1 | Status reservasi: `pending`, `confirmed`, `rescheduled`, `canceled`, `completed` |
| BR-2 | Sisa kuota = kuota admin − tamu terbooked (`pending` + `confirmed`) − estimasi walk-in. Tidak boleh negatif. |
| BR-3 | Estimasi walk-in berasal dari persentase historis atau input admin per slot |
| BR-4 | Rombongan ≥ 10 orang, event, atau meeting room ditandai prioritas tinggi |
| BR-5 | Admin Cabang hanya mengakses data cabangnya (`branch_id`). Owner mengakses semua cabang. |
| BR-6 | Skema DP (wajib/opsional, nominal/persen) bisa dikonfigurasi Owner sebagai acuan admin. Penyelesaian DP/pelunasan terjadi lewat WhatsApp; website tidak memproses pembayaran (keputusan D1/D2) |
| BR-7 | Notifikasi internal lewat satu grup WhatsApp admin semua cabang (Baileys, notifikasi + 16 perintah natural admin, lihat UC-10) dan email cabang (Telegram hanya cadangan, tidak aktif; D9), ditambah ringkasan harian 08.00 WIB. Seluruh notifikasi pelanggan (tanda terima pending, e-tiket, pembayaran/refund, perubahan status, pengingat H-1, serta tanda terima & update status Karier/Kerja Sama/Proposal) dikirim lewat **Email** sebagai kanal utama (keputusan PM 25 Des 2026, D4/D6); bot WhatsApp tidak mengirim pesan ke pelanggan; tautan `wa.me` dipakai manual untuk DP atau cadangan manual bila email gagal |
| BR-8 | Notifikasi yang gagal dikirim ulang (retry) dan setiap pengiriman dicatat di `notification_logs` |
| BR-9 | Reservasi prioritas tinggi yang 15 menit belum dikonfirmasi dieskalasi |
| BR-10 | Pembatasan anti-bot & anti-spam publik: maksimal **2 reservasi aktif mendatang** per nomor WhatsApp ternormalisasi dan per email kanonik, kode reservasi acak kriptografis (`NABE-YYYYMMDD-XXXXXX`), Cloudflare Turnstile Managed, serta pembatasan laju sadar IPv6 `/64` pada formulir publik dan login |
| BR-11 | **Pelepasan otomatis & circuit breaker adaptif:** reservasi `pending` dibatalkan otomatis oleh `app:expire-stale-reservations` bila (a) jam kunjungannya sudah lewat, (b) jadwal kunjungannya `≤ 2 jam lagi` dan sudah menunggu minimal 30 menit (berlaku pula untuk rombongan prioritas tinggi/menunggu DP), atau (c) menggantung > 24 jam untuk reservasi reguler (tidak berlaku untuk prioritas tinggi/menunggu DP). Bila terjadi lonjakan tidak wajar (≥ 6 reservasi online dalam 10 menit lintas cabang, atau > 50% kuota cabang+tanggal terpakai booking tanpa DP), circuit breaker aktif selama 60 menit: auto-confirm dimatikan sementara, notifikasi WA diringkas, dan jatah email global (80/hari; 3/hari per penerima) memprioritaskan kabar perubahan status admin. Admin cabang juga dapat memakai fitur **Batal Massal** pada cabang miliknya |
| BR-12 | **Audit keamanan & konfirmasi ulang Owner (step-up):** seluruh aktivitas autentikasi, 2FA, kelola pengguna, pengaturan bot WA, batal massal, dan mutasi reservasi/pembayaran (web maupun grup WA beserta `wa_sender` & nama pengirim) dicatat di log audit keamanan (`storage/logs/security-*.log`, izin `0600`). Aksi sensitif Owner (kelola pengguna & sesi bot WA) mewajibkan konfirmasi ulang kata sandi setiap 10 menit |

## 8. Kebutuhan non-fungsional

- **Responsif:** semua halaman publik nyaman dibuka di HP. Mayoritas pelanggan datang dari Google Maps lewat HP.
- **Bahasa:** antarmuka bahasa Indonesia.
- **Keamanan:**
  - password di-hash (kebijakan sandi baru minimal 12 karakter + pemeriksaan kebocoran `uncompromised`);
  - 2FA Google Authenticator (TOTP) wajib untuk Owner dan Admin Cabang, secret TOTP disimpan terenkripsi, kode cadangan 2FA di-hash bcrypt, dan cookie `remember_me` baru diterbitkan setelah 2FA lolos;
  - konfirmasi ulang sandi (step-up 10 menit) untuk aksi sensitif Owner (kelola pengguna & konfigurasi/reset sesi bot WhatsApp);
  - proteksi CSRF bawaan Laravel, trusted hosts tanpa mempercayai `X-Forwarded-Host`, header keamanan (CSP, HSTS, `nosniff`, `SAMEORIGIN`), dan enkripsi sesi aktif secara baku;
  - isolasi data per cabang di level Policy pada web (untuk grup WhatsApp lihat keputusan risiko diterima D10);
  - autentikasi internal fail-closed (`AI_SERVICE_SECRET` wajib pada FastAPI, pemisahan `WHATSAPP_GATEWAY_SECRET` & `WHATSAPP_WEBHOOK_SECRET`);
  - validasi unggahan ketat: foto dibatasi 24 MP + re-encode fail-closed WebP; PDF publik dipindai linear O(N) anti-konten aktif + kuota penyimpanan privat; tautan Google Maps dibatasi allowlist host & path resmi;
  - rahasia (token bot, SMTP, secret AI/WhatsApp, session Baileys) hanya di `.env` / storage privat (`0600`), tidak ter-commit;
- **Kinerja:** cek sisa kuota terasa instan, kurang dari 1 detik di jaringan normal.
- **Keandalan notifikasi:** pengiriman lewat queue dengan retry.
- **Privasi:** data transaksi dari mitra untuk forecasting dipakai dalam bentuk anonim.

## 9. Arsitektur dan layer sistem

Diagram layer sistem untuk UTS (dari bawah ke atas, mengikuti format dosen):

| Layer | Isi |
|---|---|
| Integrated Information System Application | Sistem Informasi Company Profile & Reservasi Multi-Cabang Nabe Coffee |
| Web | Web responsif (desktop & HP). Tidak ada aplikasi desktop atau mobile native. Notifikasi admin lewat grup WhatsApp dan email. |
| Two Factor Authentication | Login email + kata sandi, lalu kode Google Authenticator (TOTP) untuk Owner & Admin Cabang |
| OLTP / OLAP | **OLTP:** reservasi, kuota, pre-order, pembayaran, status, CMS, data master. **OLAP:** dashboard, heatmap, forecasting, skor no-show. |
| Database & Web Server | Nginx + PHP-FPM (Laravel 12) + MySQL 8, service Python (FastAPI) untuk modul AI, service Node.js (Baileys) untuk gateway WhatsApp |
| Virtual Machine / LXC Container | VPS Ubuntu Server (rencana awal UTS: AWS EC2 / Docker; implementasi produksi aktif dijalankan langsung via Systemd + Nginx + PHP 8.3-FPM tanpa Docker) |
| Hardware Virtualization | Hypervisor cloud (KVM) |
| IT Hardware Infrastructure | Server fisik di data center cloud, ditambah laptop tim untuk pengembangan |

**Hosting:** Rencana awal di UTS menggunakan AWS EC2 Free Tier (1 GiB RAM + swap 1–2 GB), sehingga seluruh stack dirancang hemat memori (Uvicorn 1 worker, Baileys tanpa Chromium). Implementasi produksi aktif berjalan langsung di VPS Ubuntu 24.04 (`https://nabecoffe.app`) memakai Nginx + PHP 8.3-FPM + MySQL 8 + Systemd tanpa Docker, dan tetap kompatibel untuk dideploy pada VPS Ubuntu 1 GiB RAM.

**Pola aplikasi:** MVC 3 lapis (Boundary → Control → Entity).
- **Boundary:** halaman Blade (LoginPage, KatalogPage, BookingForm, PaymentPage, DaftarReservasiPage, DashboardAnalyticsPage, CMSForm, ChatbotWidget) dan gateway WhatsApp (Baileys). Bot Telegram hanya cadangan (D9).
- **Control:** AuthController, BookingController, PaymentController, ForecastingController, ChatbotController, NotificationDispatcher.
- **Entity:** model pada [AGENTS.md §7](../AGENTS.md#7-konvensi-kode-dan-domain).

## 10. Keputusan terbuka dan inkonsistensi

| # | Hal | Status |
|---|---|---|
| D1 | Skema DP final (wajib/opsional, nominal) | **Diputuskan (26 Nov 2026):** DP/pelunasan tidak diproses di website. Pelanggan diarahkan ke WhatsApp admin cabang (tautan `wa.me` berisi ringkasan + kode reservasi) untuk menyelesaikan DP/pelunasan dan mengirim bukti transfer di chat. Admin memverifikasi di WhatsApp lalu menandai status pembayaran secara manual di dashboard web. Skema DP tetap bisa dikonfigurasi Owner sebagai acuan admin. |
| D2 | Payment gateway atau hanya unggah bukti transfer | **Diputuskan (26 Nov 2026):** tidak memakai payment gateway (tanpa Midtrans/Xendit/dll.) dan website tidak menyediakan unggah bukti bayar. Bukti transfer dikirim lewat WhatsApp. |
| D3 | Two-Factor Authentication untuk admin | **Diputuskan (8 Nov 2026):** Google Authenticator (TOTP), wajib untuk Owner & Admin Cabang. Masuk backlog sebagai tugas 1.5 (Hasbi). |
| D8 | Hosting | **Diputuskan (8 Nov 2026) & diperbarui (29 Des 2026):** Rencana awal AWS EC2 Free Tier (1 GiB RAM). Implementasi produksi aktif berjalan langsung pada VPS Ubuntu 24.04 (`https://nabecoffe.app`) dengan Nginx + PHP 8.3-FPM + MySQL 8 + Systemd tanpa Docker, tetap kompatibel untuk VPS hemat memori 1 GiB RAM (`deploy/ec2-1gb/`). |
| D4 | E-tiket di UC-10 tertulis "Telegram/Email pelanggan", sedangkan Batasan Masalah menyebut WhatsApp/email | **Diperbarui PM (25 Des 2026):** **Email** menjadi kanal utama ke pelanggan (e-tiket, pembatalan, pindah jadwal, pengingat H-1) via Resend SMTP. Bot WhatsApp tidak dipakai untuk mengirim pesan ke pelanggan; tautan `wa.me` hanya untuk komunikasi manual DP/cadangan manual. |
| D5 | Jam operasional Soragan (laporan 07.00–00.00, form 10.00–24.00) | Konfirmasi ke mitra |
| D6 | Kanal WhatsApp: API resmi, gateway pihak ketiga, atau tautan `wa.me` | **Diperbarui PM (25–29 Des 2026):** gateway WhatsApp memakai **Baileys** (service Node.js terpisah, satu nomor khusus bot) dan **hanya aktif di satu grup WhatsApp admin semua cabang** untuk: (1) mengirim notifikasi operasional tanpa nomor HP pelanggan + ringkasan pagi 08.00 WIB, dan (2) menerima 16 perintah natural admin lintas cabang (kontak pelanggan hanya di `detail`, keputusan PM 27 Des 2026; daftar lengkap pada UC-10 & `docs/whatsapp-baileys.md`). Bot **tidak** mengirim pesan otomatis ke pelanggan (pelanggan menggunakan **Email** sebagai kanal utama, D4). Tautan manual `wa.me` tetap dipakai untuk penyelesaian DP bersama admin. Session Baileys disimpan di storage privat dan tidak ter-commit. |
| D7 | Framework service Python (FastAPI/Flask) | **Diputuskan (26 Nov 2026):** **FastAPI** (Uvicorn 1 worker, Pydantic v2, scikit-learn). Dipakai tugas 6.1 (chatbot) dan 6.3 (forecasting & skor no-show). Laravel memanggil lewat HTTP (`PYTHON_AI_SERVICE_URL`) dan tetap menjadi sumber data; service Python tidak mengakses MySQL secara langsung pada tahap awal. Bila service Python tidak tersedia, Laravel memakai fallback: label Terlaris dari admin, fallback chatbot, dan skor no-show kosong. |
| D9 | Telegram sebagai kanal notifikasi admin | **Diputuskan PM (29 Des 2026):** Telegram **dibatalkan** sebagai kanal aktif. Kanal yang berjalan hanya **grup WhatsApp admin** (D6) dan **email** (D4). Kode bot Telegram tetap disimpan sebagai cadangan, dengan `TELEGRAM_ENABLED=false` dan chat ID cabang kosong. |
| D10 | Isolasi cabang & 2FA pada satu grup WhatsApp admin lintas cabang (temuan audit keamanan H-01) | **Risiko diterima — Keputusan PM (29 Des 2026):** operasional satu grup WhatsApp admin lintas cabang (BR-7/D6) dipertahankan sesuai kebutuhan lapangan tanpa pemblokiran pengirim `@lid` atau pemetaan paksa ke tabel `users`. Mitigasi wajib yang diterapkan: (1) seluruh perintah mutasi grup WA (`konfirmasi`, `batal`, `dp`, `lunas`, `checkin`, `tidak datang`, `dibahas`) mencatat identitas pengirim (`wa_sender` JID/LID dan `wa_sender_name`) ke `storage/logs/security-*.log`; (2) saat akun staf dinonaktifkan di `/admin/users`, panel menampilkan pengingat wajib kepada Owner agar segera mengeluarkan staf terkait dari grup WhatsApp admin (prosedur offboarding). |

## 11. Di luar lingkup

- Aplikasi mobile native dan aplikasi desktop
- Sistem kasir/POS dan manajemen stok bahan
- Pemilihan meja spesifik. Kapasitas dihitung per slot, bukan per meja.
- Program loyalti dan membership pelanggan

## 12. Jadwal

7 sprint dalam 10 minggu (19 Okt – 23 Des 2026). UTS setelah Week 5. Rincian tugas dan PIC ada di [AGENTS.md §5](../AGENTS.md#5-sprint-backlog-dan-pemilik-tugas).

| Sprint | Minggu | Fokus |
|---|---|---|
| 1 | W1 | Autentikasi & pengguna |
| 2 | W1–2 | Data master cabang, menu & kuota |
| 3 | W3–4 | Company profile, katalog & CMS |
| 4 | W5–6 | Reservasi inti |
| 5 | W7–8 | Pre-order, pembayaran & status reservasi admin |
| 6 | W8–9 | Chatbot & forecasting |
| 7 | W9–10 | Notifikasi, integrasi akhir & UAT |
