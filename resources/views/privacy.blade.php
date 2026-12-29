@extends('layouts.app')

@section('title', 'Kebijakan Privasi — Nabe Coffee Yogyakarta')
@section('description', 'Data yang diminta situs Nabe Coffee Yogyakarta, gunanya, dan siapa yang bisa melihatnya.')
@section('canonical', route('privacy'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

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
                    <li>Konfirmasi, perubahan jadwal, dan pengingat dikirim ke emailmu.</li>
                    <li>Yang bisa melihat: pemilik Nabe dan admin semua cabang. Cabang yang kamu pilih menerima email berisi nama, nomor WhatsApp, dan isi reservasimu.</li>
                    <li>Grup WhatsApp internal admin semua cabang juga menerima nama dan isi reservasimu. Nomor WhatsApp dan emailmu hanya muncul di sana saat admin membuka detailnya.</li>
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
                    <li>Yang bisa melihat: hanya pemilik Nabe. Grup WhatsApp internal admin semua cabang hanya menerima nama dan posisi yang kamu lamar.</li>
                    <li>Tanda terima dan kabar status dikirim ke emailmu.</li>
                </ul>
            </section>

            <section>
                <h2>Partnership dan proposal</h2>
                <ul>
                    <li>Yang kamu isi: nama, nama usaha atau komunitas, nomor WhatsApp, email, kategori, cerita, dan berkas bila dilampirkan. Proposal acara juga memuat nama acara, tanggal, jumlah orang, cabang, dan fasilitas.</li>
                    <li>Gunanya untuk menilai pengajuan dan menghubungimu.</li>
                    <li>Partnership dilihat pemilik Nabe. Grup WhatsApp internal admin semua cabang hanya menerima nama dan kategorinya.</li>
                    <li>Proposal acara dilihat pemilik Nabe dan admin semua cabang, termasuk kontakmu. Lampirannya hanya dibuka pemilik Nabe dan admin cabang yang kamu pilih.</li>
                    <li>Tanda terima dan kabar status dikirim ke emailmu.</li>
                </ul>
            </section>

            <section>
                <h2>Nabe Buddy, email, dan kunjungan situs</h2>
                <ul>
                    <li>Pesan yang kamu ketik ke Nabe Buddy diproses untuk menjawabmu dan tidak disimpan. Tidak perlu menulis data pribadi di sana.</li>
                    <li>Situs memakai cookie agar formulir berjalan, dan mencatat alamat IP serta jenis browser selama kunjungan.</li>
                    <li>Email dikirim lewat layanan Resend, sehingga Resend ikut memproses alamat dan isi emailnya.</li>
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
