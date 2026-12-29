# Integrasi Akhir Seluruh Modul (7.4)

Dokumen ini adalah catatan putaran final integrasi setelah seluruh modul
Sprint 4–7 tersedia di `main`: form reservasi, status pelanggan, pre-order,
pembayaran manual WhatsApp, status admin, chatbot/FastAPI, forecasting dan
no-show, dashboard analitik, dispatcher Telegram/email, perintah bot,
gateway WhatsApp Baileys, pengingat H-1, dan check-in.

> **Status:** integrasi final. Klaim pada dokumen ini hanya untuk perilaku
> yang dibuktikan oleh test otomatis yang tercantum di bawah. Pemeriksaan
> manual/UAT pengguna dicatat terpisah pada tugas 7.5 dan tidak digantikan
> oleh test otomatis.
>
> **Kanal notifikasi (29 Des 2026):** yang aktif hanya grup WhatsApp admin
> dan email. Telegram hanya cadangan (PRD D9); bagian Telegram di bawah
> menjelaskan perilaku kode yang diuji, bukan kanal yang berjalan.

## 1. Alur final yang dibuktikan

Test utama: `test_alur_final_form_reservasi_preorder_dp_admin_bot_dan_dashboard_lolos`
pada `tests/Feature/IntegrationEndToEndTest.php`.

1. Pelanggan mengirim form publik `/reservasi` dengan cabang, slot, jumlah
   tamu, pre-order, dan skema DP.
2. Reservasi `pending`, item `reservation_items`, dan catatan `payments`
   tersimpan konsisten. Total dihitung backend (2 × Rp50.000 = Rp100.000)
   dan acuan DP mengikuti konfigurasi Owner (30% = Rp30.000).
3. Dispatcher 7.1 mencatat event reservasi baru ke Telegram cabang terkait.
4. Tiket pelanggan memuat tautan `wa.me` ke nomor cabang dan total/DP yang
   sama. Mengklik tautan tidak mengubah status reservasi.
5. Halaman status pelanggan menemukan reservasi hanya dengan kode dan nomor
   telepon yang cocok, lalu menampilkan status pembayaran terakhir.
6. Admin menandai DP diterima. Penandaan tercatat beserta admin/waktu dan
   tidak mengubah status reservasi.
7. Bot Telegram cabang yang sama mengonfirmasi reservasi. Konfirmasi memicu
   e-tiket WhatsApp dan notifikasi perubahan status internal.
8. Dashboard Owner membaca reservasi, heatmap, dan menu dari data final yang
   sama, bukan data tiruan terpisah.
9. Command H-1 mengirim pengingat tepat sekali walaupun dijalankan dua kali.
10. Admin melakukan check-in sehingga reservasi selesai.
11. Grup Telegram cabang lain tidak dapat membatalkan reservasi tersebut;
    status final tidak berubah.

## 2. Cakupan modul

| Area | Integrasi final |
|---|---|
| Company profile, katalog, CMS | Website dan chatbot membaca menu/promo aktif yang sama dari database. |
| Kuota dan alternatif | Sisa kuota memakai booked `pending + confirmed` dikurangi estimasi walk-in; slot penuh menawarkan alternatif nyata atau pesan yang jelas. |
| Reservasi pelanggan | Form database 4.2, halaman status 4.4, reschedule berbasis kuota, dan pembatalan mengikuti state machine. |
| Pre-order | Item hanya dari menu tersedia pada cabang yang sama; harga/subtotal/total dihitung server dan disimpan transaksional. |
| Pembayaran | Website tidak memproses pembayaran dan tidak menyimpan bukti. Catatan status manual dibuat bersama reservasi; penyelesaian dan bukti berlangsung di WhatsApp. |
| Admin cabang/Owner | Policy membatasi Admin Cabang pada cabangnya; Owner dapat melihat pusat dan mengatur acuan DP. |
| Chatbot dan AI | FastAPI dipakai saat tersedia; fallback Laravel menjaga endpoint tetap menjawab. Ranking/no-show dikonsumsi dashboard tanpa menduplikasi algoritma 6.3. |
| Dashboard | Statistik, tren, heatmap `QuotaService`, Top 5, dan risiko no-show membaca data final. |
| Telegram/email | Dispatcher hanya ke PIC/grup cabang terkait, dicatat di `notification_logs`, dengan retry queue. |
| Perintah bot | `/hariini`, `/konfirmasi`, dan `/batal` dibatasi chat cabang; perintah tidak dikenal dan percobaan lintas cabang ditolak aman. |
| WhatsApp | E-tiket hanya setelah `confirmed`; H-1 hanya untuk reservasi confirmed besok dan idempoten; kegagalan gateway tidak membatalkan status. |

## 3. Fallback yang diverifikasi

| Kegagalan | Perilaku |
|---|---|
| FastAPI mati atau timeout | Chatbot memakai fallback Laravel dan endpoint tetap menjawab. |
| FastAPI mengembalikan fallback | Intent menjadi fallback tanpa error; `ai_ready` tetap menandakan service hidup. |
| Gateway Baileys gagal/logout | Perubahan status tetap tersimpan; log gagal dan fallback `wa.me` tercatat. |
| Telegram/email gagal | Kegagalan tercatat dan queue melakukan retry; channel/proses lain tidak digagalkan. |
| Nomor WhatsApp cabang kosong | Tiket tidak mengarang nomor; UI menyatakan kontak belum dikonfigurasi. |
| Slot penuh | Alternatif nyata ditawarkan; bila tidak ada, pesan jelas ditampilkan. |
| Data kosong | Katalog, chatbot, kuota, dashboard, H-1, dan eskalasi tetap aman tanpa error. |
| Perintah bot lintas cabang/chat asing | Tidak ada data yang dibaca/ditulis dan reservasi tidak berubah. |
| Transisi status tidak valid | State machine menolak dan tidak mengirim notifikasi event yang salah. |

## 4. Konfigurasi yang wajib tersedia

Gunakan `.env.example` sebagai daftar nama variabel. Jangan commit nilai
asli token, secret, password, session Baileys, atau data pelanggan.

- Laravel/MySQL, queue, scheduler, mail.
- `PYTHON_AI_SERVICE_URL` dan timeout AI.
- `WHATSAPP_ENABLED`, URL/secret/host gateway Baileys, dan timeout.
- `TELEGRAM_ENABLED=false` (cadangan, PRD D9).
- `branches.admin_whatsapp` dan `branches.pic_email` diisi melalui data
  cabang; `branches.telegram_chat_id` boleh kosong. Nomor dummy hanya untuk
  pengembangan dan harus diganti sebelum UAT eksternal/demo.

## 5. Bug integrasi yang telah ditutup

1. `QuotaService::checkBySlot` dahulu mengembalikan `null` pada SQLite
   karena membandingkan kolom tanggal sebagai string; kini memakai
   `whereDate` untuk SQLite/MySQL.
2. Adapter form reservasi kini memakai service alternatif final 4.3 dan
   `QuotaService` yang sama dengan dashboard/status.
3. Pada cold start forecasting, dashboard tidak lagi menampilkan nol palsu
   untuk stok/estimasi; nilai tidak tersedia ditampilkan sebagai belum
   tersedia.
4. Test integrasi lama telah diperbarui ketika halaman status 4.4 aktif:
   chatbot sekarang menautkan “Cek Status”, bukan menyatakan belum aktif.
5. Selama putaran final, query daftar bot `/hariini` diperbaiki agar kolom
   join tidak ambigu; pembuatan catatan pembayaran juga dibuat atomik
   bersama reservasi dan itemnya.

Tidak ada test yang dinonaktifkan untuk mencapai hasil ini.

## 6. Pemeriksaan putaran final

Hasil eksekusi dicatat pada deskripsi PR 7.4 final:

- `./vendor/bin/pint --test`
- `php artisan test`
- `npm run build`
- `pytest -q ai/tests` dalam virtual environment Python
- `npm --prefix whatsapp-service ci`, `npm --prefix whatsapp-service test`
- `npm --prefix whatsapp-service audit --omit=dev`
