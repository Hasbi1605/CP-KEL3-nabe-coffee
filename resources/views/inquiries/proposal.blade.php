@extends('layouts.app')

@section('title', 'Proposal Acara & Komunitas di Nabe Coffee Jogja')
@section('description', 'Ajukan ruang acara komunitas, kegiatan kampus, workshop, meeting, atau sponsorship di 4 cabang Nabe Coffee Yogyakarta.')
@section('canonical', route('proposal.create'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    <section id="form" class="proposal home-section scroll-mt-24">
        @unless (session('inquiry'))
        <div class="proposal-intro">
            <p class="eyebrow mb-2 text-primary">Acara Komunitas &amp; Sponsorship Nabe Coffee Yogyakarta</p>
            <h1>BIG PLANS? <span>START HERE.</span></h1>
            <p class="mt-6 max-w-lg text-lg leading-relaxed text-muted">Komunitas, kampus, kelas, atau sponsorship. Isi rencananya, posternya ikut jadi.</p>
        </div>
        @endunless

        {{-- Poster ikut terisi saat formulir diketik. Hiasan, jadi disembunyikan dari pembaca layar. --}}
        <div class="poster-wrap" aria-hidden="true">
            <div class="poster" data-poster>
                <p class="poster-top"><span data-poster-text="category">{{ session('poster.category') ?? 'Acara komunitas' }}</span><span data-poster-text="guests" data-suffix=" orang">{{ session('poster.guests') ?? '25 orang' }}</span></p>
                <p class="poster-name" data-poster-text="event_name">{{ session('poster.event_name') ?? 'Nama acaramu' }}</p>
                <div class="poster-sky"><span class="poster-sun"></span></div>
                <div class="poster-foot">
                    <p class="poster-date" data-poster-text="event_date">{{ session('poster.event_date') ?? 'Tanggal acara' }}</p>
                    <p class="poster-bottom"><span data-poster-text="organization">{{ session('poster.organization') ?? 'Nama komunitasmu' }}</span><span data-poster-text="branch_id">{{ session('poster.branch_id') ?? 'Nabe Coffee' }}</span></p>
                </div>
            </div>
        </div>

        <div class="proposal-form">
            @if (session('inquiry'))
                <x-receipt :receipt="session('inquiry')" :again="route('proposal.create').'#form'" heading="h1" />
            @elseif ($branches->isEmpty())
                <p class="form-card text-muted">Pengajuan proposal sedang ditutup sementara. Silakan kembali lagi nanti.</p>
            @else
                <form method="POST" action="{{ route('proposal.store') }}" enctype="multipart/form-data" data-submit-guard class="form-card">
                    @csrf
                    <x-input name="event_name" label="Nama acara" required maxlength="150" data-poster-from="event_name" />
                    <fieldset>
                        <legend class="mb-2 text-[12px] font-bold uppercase tracking-wider">Jenis acara <span class="text-red">*</span></legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($categories as $category)
                                <label class="chip"><input type="radio" name="category" value="{{ $category }}" required data-poster-from="category" @checked(old('category') === $category)>{{ $category }}</label>
                            @endforeach
                        </div>
                        @error('category')<p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    <fieldset>
                        <legend class="mb-2 text-[12px] font-bold uppercase tracking-wider">Cabang <span class="text-red">*</span></legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($branches as $branch)
                                <label class="chip"><input type="radio" name="branch_id" value="{{ $branch->id }}" required data-poster-from="branch_id" @checked((int) old('branch_id') === $branch->id)>{{ Str::after($branch->name, 'Nabe Coffee ') }}</label>
                            @endforeach
                        </div>
                        @error('branch_id')<p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-input name="event_date" type="date" label="Tanggal" required min="{{ now()->addDay()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}" data-poster-from="event_date" />
                        <x-input name="guests" type="number" label="Jumlah orang" required min="1" max="200" inputmode="numeric" data-poster-from="guests" />
                    </div>
                    <fieldset>
                        <legend class="mb-2 text-[12px] font-bold uppercase tracking-wider">Butuh apa saja?</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($facilities as $facility)
                                <label class="chip"><input type="checkbox" name="facilities[]" value="{{ $facility }}" @checked(in_array($facility, (array) old('facilities', []), true))>{{ $facility }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-textarea name="message" label="Ceritakan acaranya" required minlength="20" maxlength="3000" rows="5" placeholder="Konsep, susunan acara singkat, dan bantuan yang kamu harapkan." />
                    @include('inquiries._contact', ['organizationLabel' => 'Komunitas atau organisasi'])
                    <x-pdf-input name="attachment" label="Berkas proposal (opsional)" />
                    <x-turnstile action="inquiry" />
                    <x-button type="submit" class="w-full rounded-full! py-4! text-[14px]!" data-loading-text="Mengirim…">Kirim proposal</x-button>
                    <p class="text-[12px] leading-relaxed text-muted">Mengirim proposal belum memesan tempat. Tanggal dan fasilitas dipastikan setelah tim Nabe membalas. <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-bold text-primary underline underline-offset-4">Lihat cara datamu dipakai.</a></p>
                </form>
            @endif
        </div>
    </section>
@endsection
