# Integrasi Akhir Seluruh Modul (7.4)

Dokumen ini mencatat cakupan integrasi yang sudah diverifikasi pada PR 7.4,
modul yang masih menunggu, seam antar modul, dan fallback yang dijamin.

> **Status:** integrasi **sebagian** — hanya untuk modul yang sudah merge ke
> `main` saat PR ini dibuat. Alur ujung-ke-ujung penuh baru bisa diuji setelah
> modul pending di bawah mendarat. Jangan membaca dokumen ini sebagai klaim
> bahwa seluruh alur PRD sudah terintegrasi.

## 1. Modul yang sudah terintegrasi (teruji)

| Modul | PR | Yang diuji pada level integrasi |
|---|---|---|
| Katalog menu + CMS promosi (3.3/3.4) | #15, #19 | Halaman `/menu` menampilkan menu dari database yang sama dengan yang dibaca chatbot; menu non-aktif hilang dari keduanya |
| Cek kuota (4.1) | #46 | `QuotaService::checkBySlot` dipakai sebagai seam sebelum reservasi dibuat; sisa kuota per slot (bukan total tanggal) |
| Alternatif saat kuota penuh (4.3) | #48 | Slot penuh → 3 alternatif terurut dari sisa kuota nyata; tanpa alternatif → pesan jelas, bukan error |
| Status reservasi admin (5.3) | #44 | Alur pending → rescheduled → confirmed → completed lewat controller + Policy; kode reservasi tidak berubah saat reschedule |
| Chatbot NLP (6.1) + widget (6.2) | #43, #42 | `POST /chatbot/message` memakai `POST /infer` FastAPI bila tersedia; rekomendasi menu dan promo dibaca dari `Menu`/`Promotion` yang sama dengan website |
| WhatsApp Baileys (7.3) | #45 | E-tiket hanya setelah confirmed; H-1 hanya untuk confirmed besok, rombongan besar didahulukan, tidak ada pengiriman ganda; kegagalan gateway tidak membatalkan perubahan status |

Tes integrasi: `tests/Feature/IntegrationEndToEndTest.php` (11 tes).
Tes ini sengaja **tidak menduplikasi** tes per modul — yang ditegaskan di sini
adalah sambungan antar modul, bukan perilaku tiap modul (itu sudah ditutup
oleh tes modulnya masing-masing).

## 2. Modul yang masih pending (belum teruji)

| Modul | Status saat PR 7.4 | Dampak pada integrasi |
|---|---|---|
| Form reservasi multi-cabang (4.2) | PR #47 masih terbuka | Reservasi pada tes dibuat lewat factory/model; seam-nya adalah `QuotaService::checkBySlot` + simpan reservasi pada slot tersedia. Alur form pelanggan akan tercakup saat 4.2 mendarat |
| UI status reservasi pelanggan (4.4) | Belum ada PR | Route `reservation.status` belum ada; chatbot `cek_reservasi` menjawab ramah ("layanan belum aktif") dan tidak error |
| Pre-order menu (5.1) | Belum ada PR | Tidak ada `reservation_items`; alur tidak mencakup pemesanan menu |
| DP/pembayaran manual (5.2) | Belum ada PR | Tidak ada `payments`; tidak ada data DP pada fitur mana pun |
| Forecasting + skor no-show (6.3) | PR #49 masih terbuka | Chatbot belum memakai ranking forecasting; pengingat H-1 masih memakai proksi rombongan besar (BR-4), bukan skor 6.3 |
| Dashboard analitik + heatmap (6.4) | Belum ada PR | Tidak ada pembacaan ranking/heatmap/risiko dari dashboard |
| Dispatcher Telegram/email (7.1) | Belum ada PR | Tidak ada notifikasi Telegram/email; `TELEGRAM_BOT_TOKEN` di `.env.example` masih placeholder |
| Perintah bot `/hariini` dsb. (7.2) | Belum ada PR | Tidak ada perintah bot yang terintegrasi |

## 3. Seam antar modul (kontrak yang dipakai)

- **Katalog ↔ chatbot:** keduanya membaca `menus` (hanya `is_available = true`)
  dan `promotions` (`activeNow()` + `forBranch()`). Label `Terlaris` berasal
  dari `is_best_seller`; label `Promo` dari promo aktif global/per cabang.
  Perubahan data di satu sisi langsung terlihat di sisi lain (diuji).
- **Kuota ↔ reservasi:** `QuotaService::checkBySlot(cabang, tanggal, jam)`
  mengembalikan `is_available` + `remaining_quota`; `checkAvailability`
  menghitung `max_quota − booked(pending + confirmed) − estimated_walk_in`,
  dipotong 0. Perhatian: `checkBySlot` memakai `whereDate` (bukan `where`)
  karena kolom `date` tersimpan sebagai datetime pada SQLite — lihat §5.
- **Reservasi ↔ WhatsApp:** controller status (5.3) memanggil job e-tiket
  **setelah** status tersimpan; job hanya berjalan bila status masih
  `confirmed`. Command `app:send-h1-reminders` (jadwal harian 07:00)
  hanya menargetkan `confirmed` untuk besok yang belum pernah terkirim.
  Idempotensi dijamin `notification_logs` (satu baris per reservasi+jenis).
- **Chatbot ↔ service AI:** `ChatbotReplyService` memanggil
  `POST {PYTHON_AI_SERVICE_URL}/infer`. Bila URL kosong, timeout, atau
  service mengembalikan `is_fallback`, dipakai pencocokan kata kunci Laravel
  (`source: laravel_fallback`, `ai_ready: false`).

## 4. Fallback yang diverifikasi

| Kegagalan | Perilaku yang dijamin | Tes |
|---|---|---|
| Service FastAPI mati/tidak terjangkau | Chatbot tetap menjawab dari data Laravel; endpoint `/chatbot/message` tetap 200 | `test_chatbot_tetap_menjawab_saat_service_ai_mati` |
| Service AI mengembalikan `is_fallback` | Intent menjadi `fallback`, `ai_ready: true` (service hidup tapi tidak yakin) | `test_chatbot_memakai_fallback_bila_service_ai_mengembalikan_fallback` |
| Gateway Baileys gagal / tidak aktif | Perubahan status tetap berhasil; log dicatat `failed` + `fallback_url` wa.me berisi kode reservasi | `test_gateway_gagal_status_tetap_berubah_dan_fallback_tercatat` |
| Slot penuh | Alternatif terurut dari sisa kuota nyata; bila tidak ada, pesan jelas | `test_slot_penuh_memberi_alternatif_dan_tidak_error`, `test_slot_penuh_tanpa_alternatif_mengembalikan_pesan` |
| Data kosong | Katalog 200 kosong; chatbot `empty: true`; `checkBySlot` null; H-1 menjadwalkan 0 reservasi | `test_data_kosong_tidak_error` |
| Aksi status tidak valid | State machine menolak (error validasi `status`); tidak ada notifikasi yang terkirim | `test_whatsapp_hanya_pada_event_yang_benar` |

## 5. Bug integrasi yang ditemukan dan diperbaiki

**`QuotaService::checkBySlot` mengembalikan `null` untuk slot yang ada (7.4).**
Penyebab: `CapacitySlot` memakai cast `date`, sehingga nilai tersimpan
sebagai datetime (`2026-12-02 00:00:00`) pada SQLite; `where('date', '2026-12-02')`
gagal karena perbandingan string eksak. Satu-satunya pemakaian `where('date', …)`
di `app/` — semua tempat lain sudah memakai `whereDate`. Perbaikan: ganti ke
`whereDate('date', $date)` (berlaku untuk SQLite maupun MySQL). Tanpa perbaikan
ini, form reservasi (4.2, PR #47) yang memakai seam tersebut akan selalu
menganggap slot tidak ditemukan saat pengujian memakai SQLite. Diregresi oleh
`test_alur_utama_katalog_sampai_checkin_lolos` dan
`test_data_kosong_tidak_error`.

Tidak ada bug fitur besar lain yang ditemukan. Tidak ada issue bug terpisah
yang dibuat pada PR ini.

## 6. Konfigurasi `.env.example` (7.4)

Yang ditambahkan pada PR ini (tanpa nilai rahasia):

- `PYTHON_AI_CONNECT_TIMEOUT=2.0` dan `PYTHON_AI_TIMEOUT=4.0` — sebelumnya
  dibaca `config/services.php` tetapi tidak terdokumentasi di `.env.example`.

Yang sudah ada dan tidak diubah: `PYTHON_AI_SERVICE_URL`,
`WHATSAPP_ENABLED`, `WHATSAPP_GATEWAY_URL`, `WHATSAPP_GATEWAY_SECRET`,
`WHATSAPP_GATEWAY_HOST`, `WHATSAPP_TIMEOUT`, `WHATSAPP_FAKE_GATEWAY`,
`TELEGRAM_BOT_TOKEN` (placeholder, 7.1 belum masuk).

## 7. Pemeriksaan yang dijalankan

Hasil lengkap dicatat di deskripsi PR: `./vendor/bin/pint --test`,
`php artisan test`, `npm run build`, `pytest ai/tests`, dan
`npm test` di `whatsapp-service/`.
