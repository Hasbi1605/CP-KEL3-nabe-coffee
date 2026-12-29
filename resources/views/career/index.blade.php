@extends('layouts.app')

@section('title', 'Lowongan Kerja Nabe Coffee Jogja — Career')
@section('description', 'Lowongan kerja kafe Nabe Coffee Yogyakarta untuk posisi Barista, Kitchen, Kasir, dan operasional di 4 cabang Jogja. Lamar online langsung.')
@section('canonical', route('career.index'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    <section class="career-hero home-section">
        <div>
            <p class="eyebrow mb-3 text-primary">Lowongan Kerja Kafe Nabe Coffee Yogyakarta</p>
            <h1>GOOD PEOPLE. <span>GOOD WORK.</span></h1>
            <p class="mt-7 max-w-md text-lg max-sm:text-base leading-relaxed text-muted">Kopi enak datang dari tim yang betah. Cari tempatmu di Nabe.</p>
        </div>
        <x-name-badge />
    </section>

    <section id="lowongan" class="home-section scroll-mt-24">
        <h2 class="section-title">FIND YOUR FIT.</h2>

        @if ($hasOpenings)
            <form method="GET" action="{{ route('career.index') }}#lowongan" class="mb-7 mt-6 flex flex-wrap sm:mb-12 sm:mt-8 items-center gap-2" data-auto-submit>
                <label for="q" class="sr-only">Cari posisi</label>
                <input type="search" name="q" id="q" value="{{ $search }}" placeholder="Cari posisi" class="min-h-11 min-w-0 flex-1 rounded-full border border-line bg-white px-5 text-[15px] sm:w-64 sm:flex-none">
                <x-button type="submit" class="min-h-11 rounded-full! sm:mr-4">Cari</x-button>
                <fieldset class="job-branches flex flex-wrap gap-2 max-sm:w-[calc(100%+44px)] sm:max-lg:w-full">
                    <legend class="sr-only">Cabang</legend>
                    <label class="chip"><input type="radio" name="branch" value="" @checked(! $branchId)>Semua cabang</label>
                    @foreach ($branches as $branch)
                        <label class="chip"><input type="radio" name="branch" value="{{ $branch->id }}" @checked($branchId === $branch->id)>{{ Str::after($branch->name, 'Nabe Coffee ') }}</label>
                    @endforeach
                </fieldset>
            </form>

            @if ($openings->isEmpty())
                <p class="py-10 text-lg text-muted">Belum ada lowongan yang cocok. <a href="{{ route('career.index') }}#lowongan" class="font-bold text-primary underline underline-offset-4">Lihat semua lowongan</a></p>
            @else
                <ul class="job-wall">
                    @foreach ($openings as $opening)
                        @php($longest = max(array_map('mb_strlen', preg_split('/\s+/', $opening->title))))
                        <li>
                            <a href="{{ route('career.show', $opening) }}" class="poster" style="--fit: {{ round(min(25, 185 / $longest, 120 / sqrt(mb_strlen($opening->title))), 1) }}">
                                <span class="poster-top"><span>{{ $opening->type }}</span><span>{{ $opening->placeName() }}</span></span>
                                <span class="poster-head">
                                    <h3 class="poster-name">{{ $opening->title }}</h3>
                                    <span class="poster-sky" aria-hidden="true"><span class="poster-sun"></span></span>
                                </span>
                                <span class="poster-foot">
                                    <span class="block leading-snug">{{ $opening->summary }}</span>
                                    <span class="poster-bottom"><span>{{ $opening->closes_at ? 'Sampai '.$opening->closes_at->translatedFormat('j F') : 'Masih dibuka' }}</span><span class="text-primary">Lamar</span></span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @else
            <p class="mt-6 max-w-xl text-lg leading-relaxed text-muted">Belum ada lowongan yang dibuka saat ini. Kabar lowongan baru kami bagikan di <a href="{{ $instagram['url'] }}" target="_blank" rel="noopener" class="font-bold text-primary underline underline-offset-4">Instagram Nabe</a>.</p>
        @endif
    </section>
@endsection
