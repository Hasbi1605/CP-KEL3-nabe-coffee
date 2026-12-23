@extends('layouts.app')

@section('title', $opening->title.' — Career Nabe Coffee')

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
                <p class="mt-5 text-lg font-bold">{{ $opening->type }}, {{ $opening->placeName() }}</p>
                @if ($opening->closes_at)
                    <p class="mt-1 text-muted">Lamaran diterima sampai {{ $opening->closes_at->translatedFormat('j F Y') }}</p>
                @endif
                <p class="mt-8 max-w-prose whitespace-pre-line text-[17px] leading-relaxed [overflow-wrap:anywhere]">{{ $opening->description }}</p>

                <form method="POST" action="{{ route('career.store', $opening) }}" enctype="multipart/form-data" data-submit-guard class="form-card mt-12">
                    @csrf
                    <h2 class="text-4xl sm:text-5xl">LAMAR POSISI INI</h2>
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
                        <x-button type="submit" class="w-full rounded-full! py-4! text-[14px]!" data-loading-text="Mengirim…">Kirim lamaran</x-button>
                        <p class="text-[12px] leading-relaxed text-muted">Data dan CV-mu hanya dipakai tim Nabe untuk proses lamaran ini. Nabe tidak pernah meminta biaya apa pun dari pelamar.</p>
                    </fieldset>
                </form>
            @endif
        </div>
        <x-name-badge :name="session('application.name') ?? 'Nama kamu'" :role="$opening->title" :place="$opening->placeName()" />
    </section>
@endsection
