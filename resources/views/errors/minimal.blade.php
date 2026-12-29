{{-- Dipakai semua halaman galat. Tidak menyentuh database atau sesi supaya tetap tampil saat keduanya bermasalah. --}}
@php
    $status = $exception->getStatusCode();
    $reason = $exception->getMessage();
    [$heading, $message] = match (true) {
        $status === 403 => ['Tidak punya akses', in_array($reason, ['', 'This action is unauthorized.', 'Forbidden'], true) ? 'Akunmu tidak punya akses ke halaman ini.' : $reason],
        $status === 404 => ['Halaman tidak ditemukan', 'Alamatnya salah, atau halamannya sudah dihapus.'],
        $status === 413 => ['Berkas terlalu besar', 'Kembali ke formulir, lalu pilih berkas di bawah 2 MB.'],
        $status === 419 => ['Halaman kedaluwarsa', 'Halaman ini terbuka terlalu lama. Kembali, muat ulang, lalu kirim lagi.'],
        $status === 429 => ['Terlalu banyak percobaan', 'Tunggu satu menit, lalu coba lagi.'],
        $status === 503 => ['Sedang diperbarui', 'Website akan kembali sebentar lagi.'],
        $status >= 500 => ['Ada gangguan', 'Permintaanmu belum berhasil. Coba lagi beberapa saat.'],
        default => ['Permintaan tidak bisa diproses', 'Kembali ke halaman sebelumnya, lalu coba lagi.'],
    };
    $isAdmin = request()->is('admin', 'admin/*');
    $back = in_array($status, [413, 419, 429], true) ? request()->headers->get('referer') : null;
    $back = is_string($back) && parse_url($back, PHP_URL_HOST) === request()->getHost() ? $back : null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ $heading }} — Nabe Coffee</title>
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon-64.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-cream font-sans text-ink antialiased">
    <main class="mx-auto flex min-h-screen max-w-xl flex-col items-start justify-center gap-5 px-6 py-16">
        <img src="{{ asset('images/brand/logo-nabe-160.webp') }}" alt="Nabe Coffee" width="160" height="144" class="h-14 w-auto">
        <h1 class="text-5xl leading-none sm:text-6xl">{{ $heading }}</h1>
        <p class="text-lg leading-relaxed text-muted wrap-anywhere">{{ $message }}</p>
        <div class="mt-2 flex flex-wrap gap-3">
            @if ($back)
                <x-button :href="$back" class="min-h-11">Kembali ke formulir</x-button>
            @endif
            <x-button :href="$isAdmin ? url('/admin/dashboard') : url('/')" :variant="$back ? 'outline' : 'primary'" class="min-h-11">{{ $isAdmin ? 'Ke dashboard' : 'Ke beranda' }}</x-button>
        </div>
        <p class="text-[13px] text-muted">Kode {{ $status }}</p>
    </main>
</body>
</html>
