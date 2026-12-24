@extends('layouts.app')

@section('title', 'Privasi — Nabe Coffee')
@section('description', 'Data yang diminta situs Nabe Coffee, gunanya, dan siapa yang bisa melihatnya.')

@section('content')
    <section class="home-section">
        <h1 class="section-title">YOUR PRIVACY.</h1>
        <p class="mt-4 max-w-2xl leading-relaxed text-muted">Ini data yang kami minta di situs Nabe Coffee, gunanya, dan siapa yang bisa melihatnya.</p>

        <div class="mt-8 max-w-3xl space-y-8 leading-relaxed [&_h2]:mb-3 [&_h2]:text-3xl [&_li]:mt-2 [&_ul]:list-disc [&_ul]:pl-5">
            <section>
                <h2>Reservasi</h2>
                <ul>
                    <li>Yang kamu isi: nama, nomor WhatsApp, email, cabang, tanggal, jam, jumlah tamu, menu yang dipesan, pilihan pembayaran, serta acara, fasilitas, dan catatan bila ada.</li>
                    <li>Gunanya untuk menyiapkan tempat dan pesananmu, lalu menghubungimu soal reservasi.</li>
                    <li>Yang bisa melihat: pemilik Nabe dan admin cabang yang kamu pilih.</li>
                    <li>Konfirmasi dan pengingat dikirim ke WhatsApp. Tim cabang mendapat pemberitahuan lewat Telegram dan email yang memuat nama, nomor WhatsApp, dan isi reservasimu.</li>
                    <li>Riwayat reservasi yang selesai atau batal dipakai untuk memperkirakan kemungkinan tamu tidak datang. Perhitungan itu tidak memakai nama, nomor, atau email.</li>
                    <li>Kode reservasi dan nomor WhatsApp dipakai untuk membuka halaman Cek Status, jadi jangan bagikan kode reservasimu.</li>
                </ul>
            </section>

            <section>
                <h2>Pembayaran</h2>
                <p>Situs ini tidak memproses pembayaran dan tidak meminta data kartu atau rekening. DP atau pelunasan diurus lewat WhatsApp admin cabang, lalu admin mencatat status, nominal, dan catatannya.</p>
            </section>

            <section>
                <h2>Lamaran kerja</h2>
                <ul>
                    <li>Yang kamu isi: nama, nomor WhatsApp, email, CV, dan jawaban pertanyaan lowongan.</li>
                    <li>Gunanya hanya untuk proses lamaran.</li>
                    <li>Yang bisa melihat: pemilik Nabe, serta admin cabang bila lowongannya untuk cabang itu.</li>
                </ul>
            </section>

            <section>
                <h2>Partnership dan proposal</h2>
                <ul>
                    <li>Yang kamu isi: nama, nama usaha atau komunitas, nomor WhatsApp, email, kategori, cerita, dan berkas bila dilampirkan. Proposal acara juga memuat nama acara, tanggal, jumlah orang, cabang, dan fasilitas.</li>
                    <li>Gunanya untuk menilai pengajuan dan menghubungimu.</li>
                    <li>Yang bisa melihat: pemilik Nabe. Proposal acara juga bisa dilihat admin cabang yang kamu pilih.</li>
                </ul>
            </section>

            <section>
                <h2>Nabe Buddy dan kunjungan situs</h2>
                <ul>
                    <li>Pesan yang kamu ketik ke Nabe Buddy diproses untuk menjawabmu dan tidak disimpan. Tidak perlu menulis data pribadi di sana.</li>
                    <li>Situs memakai cookie agar formulir berjalan, dan mencatat alamat IP serta jenis browser selama kunjungan.</li>
                    <li>Situs dilayani lewat Cloudflare, sehingga Cloudflare ikut memproses data kunjungan itu.</li>
                    <li>Peta cabang dimuat dari Google Maps, sehingga Google ikut menerima data kunjungan seperti alamat IP.</li>
                </ul>
            </section>

            <section>
                <h2>Lama disimpan</h2>
                <p>Data disimpan sampai tidak diperlukan lagi atau sampai kamu memintanya dihapus.</p>
            </section>

            <section>
                <h2>Perbaiki atau hapus data</h2>
                <p>Hubungi cabang utama kami. Sebutkan namamu, nomor WhatsApp yang dipakai, dan kode reservasi, lamaran, atau pengajuanmu.</p>
                @if ($footerMainBranch['whatsapp_url'])
                    <x-button :href="$footerMainBranch['whatsapp_url']" target="_blank" rel="noopener noreferrer" class="mt-4 rounded-full!">WhatsApp {{ $footerMainBranch['whatsapp_display'] }}</x-button>
                @else
                    <p class="mt-3">Nomor WhatsApp belum tersedia. Hubungi kami lewat <a href="#contact" class="font-bold text-primary underline underline-offset-4">kontak di bawah</a>.</p>
                @endif
            </section>
        </div>
    </section>
@endsection
