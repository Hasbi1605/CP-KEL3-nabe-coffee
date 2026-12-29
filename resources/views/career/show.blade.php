@extends('layouts.app')

@section('title', $opening->title.' — Lowongan Kerja Nabe Coffee Yogyakarta')
@section('description', 'Lowongan '.$opening->title.' di Nabe Coffee. Lihat syaratnya dan kirim lamaranmu.')
@section('canonical', route('career.show', $opening))

@if (! empty($structuredData) && ! $preview)
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    @if ($preview)
        <p class="bg-gold px-5 py-3 text-center text-sm font-bold text-gold-ink" role="status">
            Pratinjau. Halaman ini hanya terlihat olehmu. <a href="{{ route('admin.openings.edit', $opening) }}" class="underline underline-offset-4">Kembali mengubah</a>
        </p>
    @endif

    <section id="form" class="job-page home-section scroll-mt-24">
        <div class="min-w-0">
            @if (session('application'))
                <x-receipt heading="h1" :receipt="session('application')" :again="route('career.index').'#lowongan'"
                           message="Lamaranmu sudah masuk. Tim Nabe akan menghubungimu lewat WhatsApp atau email yang kamu isi."
                           code-label="Kode lamaran" again-label="Lihat lowongan lain" />
            @else
                <a href="{{ route('career.index') }}#lowongan" class="inline-flex min-h-11 items-center text-sm font-bold text-primary underline-offset-4 hover:underline">Semua lowongan</a>
                <h1>{{ $opening->title }}</h1>
                <p class="mt-6 max-w-prose text-xl leading-relaxed [overflow-wrap:anywhere] sm:text-2xl">{{ $opening->summary }}</p>

                <dl class="job-facts">
                    <div><dt>Jenis kerja</dt><dd>{{ $opening->type }}</dd></div>
                    <div><dt>Penempatan</dt><dd>{{ $opening->placeName() }}</dd></div>
                    <div><dt>Lamaran</dt><dd>{{ $opening->closes_at ? 'Sampai '.$opening->closes_at->translatedFormat('j F Y') : 'Masih dibuka' }}</dd></div>
                </dl>
                <x-button href="#lamar" class="mt-8 rounded-full! px-9! py-4! text-[15px]!">Lamar posisi ini</x-button>

                <div class="job-sections">
                    @foreach ($opening->sections() as $section)
                        <section @class(['is-wide' => $section['items'] === []])>
                            @if ($section['title'])<h2>{{ $section['title'] }}</h2>@endif
                            @foreach ($section['text'] as $text)<p>{{ $text }}</p>@endforeach
                            @if ($section['items'])
                                <ul>@foreach ($section['items'] as $entry)<li>{{ $entry }}</li>@endforeach</ul>
                            @endif
                        </section>
                    @endforeach
                    <section class="is-wide">
                        <h2>Setelah kamu melamar</h2>
                        <ol class="job-steps">
                            <li><strong>Lamaran dibaca</strong>Tim Nabe membaca jawaban dan CV kamu.</li>
                            <li><strong>Wawancara</strong>Kalau cocok, kamu dihubungi lewat WhatsApp atau email.</li>
                            <li><strong>Mulai bekerja</strong>Kalau diterima, tanggal mulai dibicarakan bersama.</li>
                        </ol>
                    </section>
                </div>

                <form id="lamar" method="POST" action="{{ route('career.store', $opening) }}" enctype="multipart/form-data" data-submit-guard class="form-card mt-14 scroll-mt-4">
                    @csrf
                    <div>
                        <h2 class="text-4xl sm:text-5xl">LAMAR POSISI INI</h2>
                        <p class="mt-3 leading-relaxed text-muted">Siapkan CV dalam bentuk PDF, maksimal 2 MB.@if ($opening->questions) Ada {{ count($opening->questions) }} pertanyaan singkat tentang posisi ini.@endif</p>
                    </div>
                    <fieldset @disabled($preview) class="grid min-w-0 gap-6">
                        <x-input name="name" label="Nama lengkap" required maxlength="120" autocomplete="name" data-badge-from />
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-input name="whatsapp" type="tel" label="Nomor WhatsApp" required placeholder="08xxxxxxxxxx" autocomplete="tel" />
                            <x-input name="email" type="email" label="Email" required maxlength="150" autocomplete="email" />
                        </div>
                        @foreach ($opening->questions as $question)
                            @include('career._question')
                        @endforeach
                        <x-pdf-input name="cv" label="CV" required />
                        <div class="sr-only" aria-hidden="true">
                            <label for="website">Kosongkan kolom ini</label>
                            <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
                        </div>
                        <x-turnstile action="career" />
                        <x-button type="submit" class="w-full rounded-full! py-4! text-[14px]!" data-loading-text="Mengirim…">Kirim lamaran</x-button>
                        <p class="text-[12px] leading-relaxed text-muted">Data dan CV-mu hanya dipakai tim Nabe untuk proses lamaran ini. Nabe tidak pernah meminta biaya apa pun dari pelamar. <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-bold text-primary underline underline-offset-4">Lihat cara datamu dipakai.</a></p>
                    </fieldset>
                </form>
            @endif
        </div>
        <x-name-badge :name="session('application.name') ?? 'Nama kamu'" :role="$opening->title" :place="$opening->placeName()" />
    </section>
@endsection
