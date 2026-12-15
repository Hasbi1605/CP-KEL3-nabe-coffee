@extends('layouts.app')

@section('title', 'Nabe Coffee — Good Coffee. Good Company.')

@section('content')
    <section class="home-hero relative isolate flex items-start overflow-hidden bg-primary-dark text-white md:items-center">
        <picture class="absolute inset-x-0 -top-8 bottom-0 -z-20" data-parallax>
            <source media="(max-width: 760px)" srcset="{{ asset('images/gallery/002-nabe-meandpartners-2.jpg') }}">
            <img src="{{ asset('images/gallery/vy6_7517-1.jpg') }}" fetchpriority="high"
                 alt="Tampak depan Nabe Coffee pada malam hari"
                 class="size-full object-cover object-[center_65%] brightness-95">
        </picture>
        <div class="absolute inset-0 -z-10 bg-linear-to-b from-primary-dark/75 via-primary-dark/35 to-ink/20 md:bg-linear-to-r md:from-primary-dark/90 md:via-primary-dark/55 md:to-primary-dark/10"></div>
        <div class="home-section relative w-full">
            <span class="eyebrow mb-4 text-lime">YOUR EVERYDAY HAPPY PLACE</span>
            <h1 class="mb-6 text-[clamp(58px,17vw,75px)] leading-[0.92] tracking-tight text-balance md:text-[clamp(75px,7.5vw,108px)]">
                LIGHT UP YOUR DAY
                <span class="mt-3 block font-sans font-medium normal-case text-[clamp(32px,4vw,49px)] tracking-tight">with Nabe.</span>
            </h1>
            <div class="hero-actions">
                <p class="mb-6 max-w-md text-[15px] leading-relaxed md:text-base">
                    Dari kopi pagi sampai obrolan malam, selalu ada tempat buat kamu di Nabe.
                </p>
                <div class="flex flex-wrap gap-3">
                    <x-button variant="lime" :href="route('reservation.create')" class="max-sm:px-3!">
                        Reservasi Sekarang <span aria-hidden="true">↗</span>
                    </x-button>
                    <x-button variant="glass" :href="route('menu.index')" class="max-sm:px-3!">
                        Lihat Menu <span aria-hidden="true">↗</span>
                    </x-button>
                </div>
            </div>
            <div class="hidden lg:flex flex-col items-center justify-center hero-sticker pointer-events-none select-none">
                <span class="text-[11px] font-bold tracking-wider">COFFEE &amp;</span>
                <strong class="my-1 font-display text-4xl leading-none tracking-tight">GOOD<br>TIMES!</strong>
                <span class="text-[9px] font-semibold">EVERY DAY, EVERY CUP</span>
            </div>
        </div>
        <a href="#{{ $signatureDrinks->isEmpty() ? 'about' : 'signature' }}" class="absolute bottom-3 left-1/2 -translate-x-1/2 whitespace-nowrap px-3 py-4 text-xs font-bold tracking-wider uppercase text-white drop-shadow-md">Jelajahi Nabe ↓</a>
    </section>

    @if ($branches->isNotEmpty())
        <div class="overflow-hidden bg-primary-dark text-white">
            <div class="mx-auto flex max-w-[1600px] flex-wrap items-center justify-between gap-x-6 gap-y-2 px-[22px] py-5 text-sm md:px-[7.1%]" data-reveal="strip">
                <a class="font-display text-2xl font-bold uppercase leading-none text-lime" href="#outlet">{{ $branches->count() }} Cabang di Jogja ↘</a>
                @foreach ($branches->groupBy(fn ($branch) => $branch->operatingHoursLabel()) as $hours => $group)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <strong>{{ $group->map(fn ($branch) => Str::after($branch->name, 'Nabe Coffee '))->join(' · ') }}</strong>
                        @if ($hours)<span class="text-[13px] text-white/85">{{ $hours }} WIB</span>@endif
                    </div>
                @endforeach
                <span class="text-[13px]">Rp25.000 – Rp50.000 / orang</span>
            </div>
        </div>
    @endif

    @if ($signatureDrinks->isNotEmpty())
        <section id="signature" class="home-section" aria-labelledby="signature-title">
            <div class="signature-intro" data-reveal>
                <span class="eyebrow mb-3 text-primary">Minuman andalan</span>
                <h2 id="signature-title" class="text-[clamp(44px,6vw,92px)] leading-[0.93]">MEET YOUR <span class="block text-primary">ESKOPSU.</span></h2>
            </div>
            <div hidden data-flavors aria-label="Pilih rasa Eskopsu" role="group" class="grid grid-cols-2 gap-2">
                @foreach ($signatureDrinks as $drink)
                    <button type="button" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-controls="drink-{{ $loop->index }}"
                            class="min-h-12 rounded-[5px] border border-line px-3 text-sm font-bold text-ink hover:border-primary aria-pressed:border-primary-dark aria-pressed:bg-primary-dark aria-pressed:text-white">
                        {{ Str::after($drink['name'], 'Eskopsu ') }}
                    </button>
                @endforeach
            </div>
            <div class="signature-list" aria-live="polite">
                @foreach ($signatureDrinks as $drink)
                    <article id="drink-{{ $loop->index }}" class="signature-drink">
                        @php $flavor = Str::slug($drink['name']); @endphp
                        <div class="drink-stage relative isolate" data-flavor="{{ $flavor }}">
                            <div class="drink-product relative size-full">
                                <img src="{{ asset('images/signature/'.$flavor.'.webp') }}"
                                     alt="{{ $drink['name'] }}" width="900" height="900" loading="lazy" class="size-full object-contain">
                            </div>
                        </div>
                        <div class="drink-info">
                            <h3 class="text-xl font-bold">{{ $drink['name'] }}</h3>
                            <p class="mt-1 text-muted">{{ $drink['description'] }}</p>
                            <strong class="mt-2 block text-primary">Mulai Rp{{ number_format($drink['price'], 0, ',', '.') }}</strong>
                            <x-button variant="outline" :href="route('menu.index', ['search' => $drink['name']])" class="mt-5">
                                Lihat di katalog <span aria-hidden="true">↗</span>
                            </x-button>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section id="about" class="border-y border-line bg-soft/60">
        <div class="home-section grid items-center gap-8 md:grid-cols-[0.9fr_1fr] lg:gap-20">
            <img src="{{ asset('images/gallery/vy6_7728-2.jpg') }}" alt="Meja komunal di bawah langit-langit tinggi Nabe Coffee"
                 loading="lazy" class="aspect-5/4 w-full rounded-[5px] object-cover md:aspect-4/5" data-reveal>
            <div class="space-y-6 leading-[1.7] text-muted" data-reveal>
                <div>
                    <span class="eyebrow mb-3 text-primary">Cerita Nabe</span>
                    <h2 class="section-title text-ink">BUKAN CUMA KOPI.<br /> INI TEMPAT KITA.</h2>
                    <p class="mt-5">Ada hari untuk bekerja sendiri. Ada hari untuk bertemu teman lama. Di empat sudut Jogja, Nabe hadir untuk keduanya.</p>
                </div>
                <div class="border-t border-line pt-5">
                    <span class="eyebrow text-primary">Visi kami</span>
                    <h3 class="mb-1 text-xl font-bold text-ink">A place to belong.</h3>
                    <p>Menjadi ruang ketiga yang inklusif dan menginspirasi di Yogyakarta, mempertemukan cita rasa kopi terbaik dengan kehangatan komunitas kreatif lokal.</p>
                </div>
                <div class="border-t border-line pt-5">
                    <span class="eyebrow text-primary">Misi kami</span>
                    <h3 class="mb-1 text-xl font-bold text-ink">Make good days happen.</h3>
                    <p>Menemani setiap harimu melalui konsistensi menu kopi pilihan, suasana ruang yang mendukung produktivitas, serta kemudahan sistem reservasi multi-cabang yang tertib kuota.</p>
                </div>
                <p class="text-[13px]">Grup afiliasi &middot; Majja Decospace &middot; Jogja Padel &middot; MEandPartners</p>
            </div>
        </div>
    </section>

    @php
        $gallery = [
            '005-nabe-meandpartners' => 'Teras di bawah langit malam',
            '003-nabe-meandpartners' => 'Tampak depan saat senja',
            'vy7_9237-1' => 'Papan nama Nabe',
            'dscf3404' => 'Di balik bar kopi',
            'dscf3521x' => 'Sudut untuk berbagi cerita',
            'dscf3710x' => 'Bangku di depan jendela',
            'vy6_0547-1' => 'Meja bersama',
            'vy6_0532-1' => 'Ruang kerja dan pertemuan',
            '008-nabe-meandpartners' => 'Bangku beton di halaman',
            'dscf3424x' => 'Etalase dan bar kopi',
        ];
    @endphp
    <section id="gallery" class="home-section">
        <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
            <div>
                <span class="eyebrow mb-3 text-primary">Suasana Nabe</span>
                <h2 class="section-title">THE EVERYDAY, BUT BETTER.</h2>
            </div>
            <button type="button" hidden data-gallery-open class="min-h-11 text-sm font-bold text-primary">Lihat semua foto ↗</button>
        </div>
        <div class="gallery-grid">
            @foreach ($gallery as $file => $caption)
                <a href="{{ asset("images/gallery/$file.jpg") }}" class="relative overflow-hidden rounded-[5px] bg-soft" data-photo="{{ $caption }}">
                    @if ($loop->iteration <= 5)
                        <img loading="lazy" src="{{ asset("images/gallery/previews/$file.webp") }}" class="size-full object-cover" alt="">
                    @endif
                    <span class="absolute inset-x-0 bottom-0 bg-linear-to-t from-ink/80 to-transparent px-5 pt-12 pb-4 text-[13px] font-bold text-white">{{ $caption }}</span>
                </a>
            @endforeach
        </div>
        <dialog id="gallery-viewer" class="fixed inset-0 m-auto w-fit overflow-auto bg-transparent text-white backdrop:bg-ink/95" aria-label="Galeri suasana Nabe">
            <div class="flex items-center justify-between">
                <p aria-live="polite" class="text-sm"></p>
                <button class="size-11 shrink-0 text-3xl" aria-label="Tutup galeri" autofocus>×</button>
            </div>
            <img alt="" class="h-[min(72dvh,850px)] w-[min(90vw,1280px)] object-contain">
            <div class="flex justify-between gap-4">
                <button class="min-h-12 text-sm font-bold" data-offset="-1">← Sebelumnya</button>
                <button class="min-h-12 text-sm font-bold" data-offset="1">Berikutnya →</button>
            </div>
        </dialog>
    </section>

    <section id="promo" class="bg-primary-dark text-white">
        <div class="home-section {{ $promotions->isEmpty() ? 'flex flex-wrap items-center justify-between gap-4 py-7!' : '' }}">
            <div>
                <span class="eyebrow mb-2 text-lime">PROMO &amp; SPESIAL BULAN INI</span>
                <h2 class="{{ $promotions->isEmpty() ? 'text-3xl' : 'section-title' }}">{{ $homepageContent['promo_title'] }}</h2>
                <p class="mt-2 max-w-2xl text-sm text-white/85">{{ $homepageContent['promo_text'] }}</p>
            </div>
            @if ($promotions->isEmpty())
                <p class="text-sm">Belum ada promo yang aktif saat ini.</p>
            @else
                @if ($promotions->count() >= 3)
                    <div class="flex justify-end gap-3">
                        <button type="button" data-promo-offset="-1" hidden class="size-11" aria-label="Promo sebelumnya">←</button>
                        <button type="button" data-promo-offset="1" hidden class="size-11" aria-label="Promo berikutnya">→</button>
                    </div>
                @endif
                <div @class(['promo-list mt-5 grid gap-5', 'md:grid-cols-2' => $promotions->count() === 2, 'promo-scroll' => $promotions->count() >= 3])>
                    @foreach ($promotions as $promotion)
                        <article class="flex snap-start flex-col overflow-hidden rounded-[5px] bg-cream text-ink lg:flex-row">
                            @if ($promotion->banner)
                                <img src="{{ asset('storage/' . ltrim($promotion->banner, '/')) }}" alt="{{ $promotion->title }}" loading="lazy" class="max-h-96 object-contain lg:w-2/5">
                            @endif
                            <div class="min-w-0 flex-1 space-y-3 p-6 text-sm leading-relaxed wrap-anywhere sm:p-8">
                                <h3 class="font-display text-3xl font-bold uppercase">{{ $promotion->title }}</h3>
                                <p>{{ $promotion->description }}</p>
                                <p>{{ $promotion->starts_at->format('d/m/Y H:i') }} &ndash; {{ $promotion->ends_at->format('d/m/Y H:i') }}</p>
                                @if ($promotion->terms)<p>Syarat: {{ $promotion->terms }}</p>@endif
                                <p class="border-t border-line pt-3 font-bold">{{ $promotion->branch?->name ?? 'Seluruh Cabang' }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section id="outlet" class="home-section relative">
        <span id="locations" class="sr-only top-0"></span>
        <h2 class="section-title">{{ $homepageContent['outlet_info_title'] }}</h2>
        <p class="mt-3 mb-6 max-w-2xl leading-relaxed text-muted">{{ $homepageContent['outlet_info_text'] }}</p>
        @if ($branches->isEmpty())
            <p class="text-muted">Informasi cabang sedang diperbarui. Silakan kembali lagi nanti.</p>
        @else
            <x-branch-card :branches="$branches" />
        @endif
    </section>
@endsection
