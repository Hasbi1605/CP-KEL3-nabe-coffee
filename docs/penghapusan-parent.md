# Cegah Penghapusan Parent yang Masih Memiliki Data Turunan (Issue #59)

## Masalah

Controller `destroy()` memanggil `delete()` tanpa memeriksa data turunan,
sementara foreign key memakai `cascadeOnDelete`. Menghapus satu cabang
bisa ikut menghapus menu, slot kuota, promo, reservasi, item pre-order,
dan catatan pembayaran. Temuan QA menyeluruh Sprint 1–7 + catatan dosen:
tabel parent yang sedang punya child harusnya tidak bisa dihapus.

## Penjaga server

`app/Services/DeletionGuard.php` memeriksa relasi sebelum penghapusan dan
mengembalikan daftar data turunan ("jumlah label", mis. "8 menu"). Daftar
kosong berarti parent boleh dihapus. Controller menolak dengan
`redirect()->back()->with('error', ...)`; pesan menyebutkan jumlah dan
jenis data turunan, dan layout admin menampilkan flash `error` (merah).

Relasi yang dilindungi:

| Parent | Diblokir bila masih memiliki |
|---|---|
| Cabang | menu, slot kuota, reservasi, promo, akun pengguna (Admin Cabang) |
| Menu | item reservasi (`reservation_items`); pesan menyarankan menonaktifkan menu lewat kolom Tersedia (`is_available`) |
| Slot kuota | reservasi |

Parent tanpa child tetap dapat dihapus seperti sebelumnya. Foto menu dan
banner promo hanya dihapus **setelah** record berhasil dihapus, jadi file
tidak hilang bila penghapusan ditolak atau gagal.

Dialog konfirmasi hapus menjelaskan dampaknya: cabang/menu/kuota yang
dihapus tidak dapat dikembalikan, penghapusan ditolak bila masih ada data
turunan, dan foto/banner ikut terhapus bila penghapusan berhasil.

## Evaluasi foreign key cascade

Semua `cascadeOnDelete` di migration **dipertahankan, tidak diubah**:

- `menus.branch_id`, `capacity_slots.branch_id`, `promotions.branch_id`,
  `reservations.branch_id`, `reservations.capacity_slot_id`,
  `reservations.customer_id`, `reservation_items.reservation_id`,
  `reservation_items.menu_id`, `payments.reservation_id`.
- Alasan: penjaga server menutup satu-satunya jalur penghapusan parent
  lewat aplikasi. Cascade hanya bisa aktif bila parent memang boleh
  dihapus (tidak punya child), sehingga tidak ada lagi data yang ikut
  terhapus. Mengubah constraint butuh migration baru yang menyentuh
  skema produksi tanpa menutup celah tambahan — risikonya lebih besar
  daripada manfaatnya.
- `Reservation`, `Payment`, dan `Customer` tidak punya aksi hapus di
  aplikasi sama sekali (tidak ada route/controller destroy), jadi cascade
  dari ketiganya tidak dapat dipicu lewat UI maupun API.

## Yang sengaja tidak dikerjakan

- **Hapus customer**: tidak ada aksi hapus customer di main (tidak ada
  route maupun controller). Fitur hapus customer baru tidak dibuat;
  bila nanti ditambahkan, penjaga yang sama wajib dipakai
  (`Customer::reservations()->count()`).
- **Nonaktifkan cabang**: tidak ada fitur penonaktifan cabang di main,
  jadi pesan penolakan cabang tidak menyebut opsi itu (berbeda dengan
  menu yang memang punya kolom Tersedia).
- **Menyembunyikan tombol hapus**: tombol tetap tampil; server yang
  memutuskan. Menyembunyikan tombol saja tidak menutup celah
  (request DELETE langsung tetap bisa dikirim).
- **Mengubah migration lama**: dilarang AGENTS.md §7 dan tidak
  diperlukan (lihat evaluasi cascade di atas).

## Test

`tests/Feature/Admin/DeleteParentGuardTest.php` (8 test): cabang bermenu
ditolak + data utuh, cabang berslot + reservasi ditolak + data utuh,
cabang berpromo + akun ditolak, slot berreservasi ditolak, menu terpakai
ditolak + foto tetap ada, parent tanpa child tetap bisa dihapus, Admin
Cabang tetap 403 saat menghapus data pusat, dan pesan error tampil di
halaman admin.
