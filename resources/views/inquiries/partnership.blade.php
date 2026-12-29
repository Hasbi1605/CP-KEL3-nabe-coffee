@extends('layouts.app')

@section('title', 'Partnership Nabe Coffee Jogja — Kerja Sama Brand & Supplier')
@section('description', 'Ajukan kerja sama brand, kolaborasi produk, supplier kopi dan bahan, atau kemitraan komunitas bersama Nabe Coffee Yogyakarta.')
@section('canonical', route('partnership.create'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    <section class="merge-hero">
        <p class="eyebrow mb-2 text-primary">Kerja Sama Brand &amp; Supplier Nabe Coffee Yogyakarta</p>
        <h1><span>BETTER,</span> <span>TOGETHER.</span></h1>
        {{-- Dua foto bertemu jadi satu kubah. --}}
        <div class="merge-dome">
            <x-photo src="images/gallery/dscf3440x.jpg" sizes="(min-width: 48rem) 60vw, 70vw" alt="Bar kopi Nabe Coffee" width="1920" height="1536" />
            <x-photo src="images/gallery/vy6_7391-1.jpg" sizes="(min-width: 48rem) 60vw, 70vw" alt="Bangku panjang di dalam Nabe Coffee" width="1920" height="1280" />
        </div>
        <p class="merge-lead">Punya brand, produk, atau tempat yang cocok dengan Nabe? Mari mulai dari satu obrolan.</p>
    </section>

    <section id="form" class="home-section scroll-mt-24">
        @if (session('inquiry'))
            <x-receipt :receipt="session('inquiry')" :again="route('partnership.create').'#form'" />
        @else
            <form method="POST" action="{{ route('partnership.store') }}" enctype="multipart/form-data" data-submit-guard class="grid gap-7 md:gap-10 lg:grid-cols-[1fr_1.05fr] lg:gap-16">
                @csrf
                <fieldset class="min-w-0">
                    <legend class="section-title mb-4 md:mb-6 font-display font-bold uppercase leading-[0.97]">Mau kerja sama apa?</legend>
                    <div class="picks">
                        @foreach ($categories as $category => $detail)
                            <label class="pick">
                                <input type="radio" name="category" value="{{ $category }}" required @checked(old('category') === $category)>
                                <span class="pick-name">{{ $category }}</span>
                                <span class="pick-detail">{{ $detail }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('category')<p class="mt-3 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
                </fieldset>
                <div class="form-card">
                    @include('inquiries._contact', ['organizationLabel' => 'Nama usaha atau brand'])
                    <x-textarea name="message" label="Ceritakan rencananya" required minlength="20" maxlength="3000" rows="6" placeholder="Apa yang kamu tawarkan, dan apa yang kamu harapkan dari Nabe?" />
                    <x-pdf-input name="attachment" label="Company profile atau katalog (opsional)" />
                    <x-turnstile action="inquiry" />
                    <x-button type="submit" class="w-full rounded-full! py-4! text-[14px]!" data-loading-text="Mengirim…">Kirim pengajuan</x-button>
                    <p class="text-[12px] leading-relaxed text-muted">Data ini hanya dipakai tim Nabe untuk menghubungimu. <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-bold text-primary underline underline-offset-4">Lihat cara datamu dipakai.</a></p>
                </div>
            </form>
        @endif
        <p class="mt-14 text-muted">Mau bikin acara di Nabe? <a href="{{ route('proposal.create') }}" class="font-bold text-primary underline underline-offset-4">Kirim proposal acara</a></p>
    </section>
@endsection
