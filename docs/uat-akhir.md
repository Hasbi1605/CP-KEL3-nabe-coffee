# UAT Akhir dan Catatan Pemeriksaan Manual (7.5)

Dokumen ini mencatat pemeriksaan yang benar-benar dijalankan untuk
penutupan capstone. Hasil test otomatis dan pemeriksaan HTTP manual
dipisahkan secara eksplisit agar tidak dibaca sebagai UAT mitra yang
sudah terjadi.

## Ringkasan status

- **Pemeriksaan teknis otomatis:** selesai dan lolos pada putaran final.
- **Pemeriksaan HTTP manual lokal:** selesai untuk halaman publik utama,
  route penting, dan kegagalan service AI yang disimulasikan.
- **UAT bersama mitra/pengguna eksternal:** **belum dilaksanakan dalam
  sesi ini**. Status jujurnya adalah siap diuji, bukan “UAT mitra lolos”.
  Sebelum demonstrasi eksternal, jalankan daftar pada bagian 5 dengan
  nomor resmi cabang dan kredensial yang disiapkan secara aman.

## 1. Hasil test otomatis putaran final

| Pemeriksaan | Perintah | Hasil |
|---|---|---|
| Format PHP | `./vendor/bin/pint --test` | Lolos |
| Backend Laravel | `php artisan test` | **233 passed (1397 assertions)** sebelum dokumentasi 7.5 |
| Integrasi akhir | `php artisan test --filter=IntegrationEndToEndTest` | **12 passed** |
| Build aset | `npm run build` | Lolos |
| Service AI | `pytest -q ai/tests` pada virtual environment | **64 passed** |
| Gateway WhatsApp | `npm --prefix whatsapp-service test` | **8 passed** |
| Audit dependensi Node | `npm --prefix whatsapp-service audit --omit=dev` | **0 vulnerabilities** |

Setelah PR dokumentasi ini, angka Laravel pada tabel diperbarui di
deskripsi PR berdasarkan eksekusi terakhir sebelum merge.

## 2. Skenario UAT yang dicakup pemeriksaan

Status arti:

- **Otomatis lulus:** dibuktikan feature/integration test.
- **Manual lokal lulus:** endpoint dibuka pada server lokal pengembangan.
- **Siap UAT eksternal:** fungsi tersedia, tetapi belum dicoba bersama
  mitra/pengguna dan layanan eksternal asli.

| Area | Skenario | Status |
|---|---|---|
| Pelanggan | Company profile, cabang, Google Maps, dan katalog | Otomatis + manual lokal lulus; siap UAT eksternal |
| Pelanggan | Reservasi cabang/tanggal/jam/tamu | Otomatis lulus |
| Pelanggan | Kuota penuh dan alternatif | Otomatis lulus |
| Pelanggan | Pre-order, subtotal, dan total backend | Otomatis lulus |
| Pelanggan | WhatsApp DP/lunas dan ringkasan aman | Otomatis lulus; gateway asli siap UAT eksternal |
| Pelanggan | Cek status, ubah jadwal, dan batal | Otomatis lulus |
| Pelanggan | Chatbot rekomendasi/promo/status | Otomatis + manual lokal lulus; FastAPI asli siap UAT eksternal |
| Admin Cabang | Login, 2FA, daftar harian, ubah status | Otomatis lulus; akun asli siap UAT eksternal |
| Admin Cabang | Isolasi cabang dan penandaan pembayaran | Otomatis lulus |
| Admin Cabang | Perintah Telegram cabang | Otomatis lulus; hanya cadangan, tidak masuk UAT eksternal (PRD D9) |
| Owner | Data master, CMS, kuota, konfigurasi DP | Otomatis lulus |
| Owner | Dashboard, heatmap, forecasting, no-show | Otomatis lulus; data produksi siap UAT eksternal |
| Integrasi | E-tiket dan pengingat H-1 | Otomatis lulus dengan gateway palsu; Baileys asli siap UAT eksternal |
| Integrasi | FastAPI mati, Baileys gagal, Telegram/email gagal, data kosong | Otomatis lulus |

## 3. Pemeriksaan HTTP manual lokal

Server lokal dijalankan dengan database pengembangan dan aset yang sudah
dibangun. Pemeriksaan berikut dilakukan tanpa mengirim pesan eksternal:

| URL | Hasil yang diharapkan |
|---|---|
| `/` | 200, halaman company profile tampil |
| `/menu` | 200, katalog tampil |
| `/reservasi` | 200, form reservasi tampil |
| `/status` | 200, form cek status tampil |
| `/login` | 200, form login tampil |
| `/up` | 200, health Laravel tampil |
| FastAPI `/health` | 200 bila service Python dinyalakan |
| FastAPI `/forecast` | 200 untuk histori valid dan cold start aman |
| FastAPI `/no-show-score` | 200 dengan skor selalu 0–1 |

Hasil aktual pada mesin pengembangan 1 Desember 2026: pemeriksaan
pertama dengan `.env` MySQL lokal memberi 500 karena MySQL Homebrew
mendengarkan port 3307 dan kredensial lokal tidak cocok; itu kegagalan
lingkungan, bukan kegagalan aplikasi. Pemeriksaan diulang bersih dengan
SQLite sementara hasil `migrate:fresh --seed`: `/`, `/menu`,
`/reservasi`, `/status`, `/login`, dan `/up` semuanya HTTP 200.
FastAPI lokal juga dihidupkan sebentar: `/health` 200,
`/forecast` histori menghasilkan skor 10.86 dan saran stok 84,
cold start aman, dan `/no-show-score` menghasilkan 0.15/rendah.

## 4. Bug dan penutupan

Tidak ada bug penghalang rilis yang terbuka dari pemeriksaan otomatis
putaran final. Bug integrasi historis yang sudah ditutup dicatat di
`docs/integrasi-akhir.md`, termasuk `whereDate` pada kuota, adapter
alternatif, nol palsu dashboard cold start, asumsi route status lama,
dan kolom ambigu pada daftar bot.

Temuan baru saat UAT eksternal harus dibuat sebagai issue `bug` terpisah
dengan tingkat keparahan, langkah reproduksi, pemilik perbaikan, dan
status penutupan. Jangan menutup temuan hanya dengan mengubah test.

## 5. Daftar wajib sebelum UAT eksternal/demo mitra

- [x] Nomor resmi cabang pada `branches.admin_whatsapp` sudah diisi di
      `BranchSeeder` (Soragan `6282375534060`, Demangan `62895378125684`,
      Kusumanegara & Batikan `62895320865084`); verifikasi ulang sebelum
      demo eksternal.
- [ ] Isi kredensial SMTP dan ID grup WhatsApp admin hanya di server, bukan
      repository, lalu isi email PIC di data cabang. Telegram tidak perlu
      disiapkan (PRD D9).
- [ ] Pairing Baileys dilakukan di server melalui QR; folder
      `whatsapp-service/auth_info/` tetap privat dan tidak ter-commit.
- [ ] Siapkan akun Owner/Admin Cabang asli dan aktifkan 2FA masing-masing.
- [ ] Nyalakan worker queue dan scheduler; verifikasi H-1 07:00 serta
      eskalasi reservasi tiap menit tercatat di `notification_logs`.
- [ ] Konfirmasi jam operasional Soragan ke mitra (PRD D5) sebelum data
      demo dianggap final.
- [ ] Jalankan skenario bagian 2 bersama perwakilan tim/mitra dan catat
      nama penguji, tanggal, hasil, serta temuan pada issue/PR UAT.

## 6. Keterbatasan yang diakui

- **Baileys adalah jalur tidak resmi.** Session dapat logout dan perlu
  pairing ulang; tidak ditujukan untuk blast promo massal. Fallback
  manual `wa.me` tetap tersedia.
- **Forecasting masih cold start** sampai histori `reservation_items`
  produksi cukup. Label awal dapat berasal dari `is_best_seller` admin,
  skor yang belum tersedia tidak ditampilkan sebagai nol.
- **Skor no-show memakai prior heuristic** bila data latih Logistic
  Regression belum memenuhi syarat minimum.
- **Website tidak memproses pembayaran.** Bukti transfer hanya lewat
  WhatsApp dan admin menandai hasilnya secara manual.
- **Jam Soragan (PRD D5)** masih memerlukan konfirmasi mitra.
- EC2 Free Tier 1 GiB menuntut Uvicorn satu worker dan proses queue,
  scheduler, Laravel, FastAPI, serta Baileys dipantau pemakaian memorinya.
