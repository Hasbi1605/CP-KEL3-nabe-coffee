# Revisi Pak Albert ASN 5

Dokumen ini merangkum perbaikan yang dikerjakan setelah hasil QA serta dua penegasan fitur untuk kebutuhan pelaporan ASN 5.

## 1. Tombol Keluar di Sidebar Admin

### Perubahan

- Tombol **Keluar** ditambahkan pada footer sidebar admin.
- Tombol tampil untuk **Owner** dan **Admin Cabang** pada seluruh halaman yang memakai layout admin.
- Tombol memakai form `POST` ke route `logout` yang sudah ada, lengkap dengan perlindungan `@csrf`.
- Setelah logout, sesi dan status verifikasi 2FA dibersihkan, kemudian pengguna diarahkan kembali ke halaman login.
- Membuka dashboard setelah logout akan diarahkan kembali ke halaman login.
- Pesan setelah logout:

  > Anda telah berhasil keluar. Sampai jumpa kembali.

### Bukti

Tombol **Keluar** dapat dilihat pada bagian bawah sidebar.

**Tampilan desktop**

![Tombol Keluar pada sidebar dashboard desktop](revisi-pak-albert-asn-5/01-sidebar-logout-desktop-pr62.png)

**Tampilan mobile**

![Tombol Keluar pada sidebar dashboard mobile](revisi-pak-albert-asn-5/02-sidebar-logout-mobile-pr62.png)

### Referensi

- Pull Request: [#62](https://github.com/Hasbi1605/CP-KEL3-nabe-coffee/pull/62)
- Commit gabungan: `b8a1155`

---

## 2. Data Parent Tidak Dapat Dihapus Jika Masih Memiliki Data Turunan

### Perubahan

Penghapusan data sekarang diperiksa terlebih dahulu dari sisi server sebelum perintah hapus dijalankan.

Aturan yang berlaku:

- **Cabang** tidak dapat dihapus apabila masih memiliki:
  - menu;
  - slot kuota;
  - reservasi;
  - promo; atau
  - akun pengguna/Admin Cabang.
- **Menu** tidak dapat dihapus apabila sudah dipakai pada item reservasi.
- **Slot kuota** tidak dapat dihapus apabila sudah memiliki reservasi.
- Parent yang tidak memiliki data turunan tetap dapat dihapus seperti sebelumnya.
- Penolakan penghapusan menampilkan jumlah dan jenis data turunan yang masih terkait.
- Foto menu tidak ikut terhapus apabila penghapusan menu ditolak.

Contoh pesan penolakan:

> Cabang tidak dapat dihapus karena masih memiliki 8 menu, 7 slot kuota, 8 reservasi, 1 promo, dan 1 akun pengguna. Hapus atau pindahkan data tersebut terlebih dahulu.

### Bukti

Halaman detail cabang menyediakan tombol **Hapus**, tetapi penghapusan tetap diperiksa dari server.

![Detail cabang dan tombol Hapus](revisi-pak-albert-asn-5/03-detail-cabang-tombol-hapus.png)

Ketika tombol **Hapus** ditekan pada cabang yang masih memiliki data turunan, sistem menolak penghapusan dan menampilkan alasannya.

![Penolakan penghapusan cabang yang masih memiliki data turunan](revisi-pak-albert-asn-5/04-penolakan-hapus-cabang-ber-child.png)

### Referensi

- Pull Request: [#61](https://github.com/Hasbi1605/CP-KEL3-nabe-coffee/pull/61)
- Commit gabungan: `4c4edb6`
- Dokumentasi teknis: [Penjaga Penghapusan Parent](penghapusan-parent.md)

---

## 3. Penegasan: Sistem Alternatif Saat Kuota Penuh Sudah Diimplementasikan

**Sistem Alternatif Saat Kuota Penuh sudah diimplementasikan dan dapat digunakan pada form reservasi.**

### Cara kerja

1. Sistem menghitung sisa kuota slot:

   ```text
   sisa kuota = kuota maksimum
              - tamu terbooked berstatus pending dan confirmed
              - estimasi walk-in
   ```

2. Apabila sisa kuota lebih kecil daripada jumlah tamu yang diminta, slot dinyatakan tidak mencukupi atau penuh.
3. Sistem menampilkan panel **“Slot penuh — alternatif untukmu”**.
4. Alternatif ditawarkan secara berurutan:
   - jam terdekat di cabang yang sama pada tanggal yang sama;
   - cabang lain pada jam yang sama; dan
   - pilihan berikutnya yang masih memiliki sisa kuota mencukupi, termasuk fallback hari lain bila diperlukan.
5. Pelanggan dapat menekan tombol **Pilih** untuk memakai alternatif yang ditawarkan.

### Bukti

Pada contoh berikut, slot pukul 09.00 hanya tersisa 1 kursi, sedangkan jumlah tamu yang dipilih adalah 2 orang. Sistem menampilkan alternatif:

- Nabe Coffee Kusumanegara pukul 10.00, tersisa 11 kursi;
- Nabe Coffee Batikan pukul 09.00, tersisa 4 kursi.

![Sistem alternatif saat kuota penuh pada form reservasi](revisi-pak-albert-asn-5/06-alternatif-kuota-penuh.png)

Dengan bukti tersebut, fitur Sistem Alternatif Saat Kuota Penuh ditegaskan **sudah berhasil diimplementasikan**, baik dari perhitungan kuota di backend maupun tampilan panel alternatif pada form reservasi pelanggan.

---

## Ringkasan Status

| Perbaikan / Fitur | Status |
|---|---|
| Tombol Keluar di sidebar admin | Selesai dan sudah digabungkan ke `main` |
| Larangan menghapus parent yang masih memiliki data turunan | Selesai dan sudah digabungkan ke `main` |
| Sistem Alternatif Saat Kuota Penuh | Sudah diimplementasikan dan berfungsi |
