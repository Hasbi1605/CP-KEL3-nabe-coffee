@extends('layouts.app')

@section('title', 'Nabe Coffee Jogja — Light Up Your Day · Kafe & Reservasi 4 Cabang')
@section('description', 'Kafe Nabe Coffee Yogyakarta di 4 cabang: Kusumanegara, Demangan, Soragan, dan Batikan (The Padel). Lihat katalog menu, harga, dan reservasi meja online.')
@section('canonical', url('/'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    @php
        // Matahari di hero berjalan dari jam buka sampai jam tutup cabang di fotonya.
        [$heroOpens, $heroCloses] = $branches->first()?->operatingMinutes() ?? [7 * 60, 24 * 60];
    @endphp
    <section class="home-hero" data-hero>
        <div class="hero-stage bg-primary-dark text-white" data-opens="{{ $heroOpens }}" data-closes="{{ $heroCloses }}">
            <div class="hero-photo" role="img" aria-label="Nabe Coffee Kusumanegara, dari siang sampai lampunya menyala malam hari">
                @php
                    $heroSizes = '(min-width: 48rem) max(114vw, 170vh), max(100vw, 113vh)';
                @endphp
                <x-hero-photo name="kusumanegara" :sizes="$heroSizes" alt="Suasana Nabe Coffee Kusumanegara Yogyakarta" fetchpriority="high" />
                {{-- Foto siang yang sudah diwarnai senja, supaya browser tidak perlu mencampur warnanya saat digulir.
                     Foto selain siang menyusul setelah halaman selesai dimuat, lihat .hero-later. --}}
                <x-hero-photo name="kusumanegara-dusk" extension="webp" sizes="(min-width: 48rem) max(114vw, 170vh), 40vh" loading="lazy" class="hero-dusk hero-later" />
                <x-hero-photo name="kusumanegara-night" :sizes="$heroSizes" loading="lazy" class="hero-blue hero-later" />
                <x-hero-photo name="kusumanegara-late" extension="webp" :sizes="$heroSizes" loading="lazy" class="hero-night hero-later" />
            </div>
            <div class="hero-sun" aria-hidden="true"><span>{{ sprintf('%02d.%02d', intdiv($heroOpens, 60), $heroOpens % 60) }}</span></div>

            <div class="hero-copy">
                <p class="eyebrow mb-2 text-lime">Nabe Coffee Yogyakarta &middot; 4 Cabang &amp; Reservasi Meja</p>
                <h1>
                    <span class="hero-line" data-glow="LIGHT UP YOUR DAY">LIGHT UP YOUR DAY</span>
                    <span class="hero-with font-hand normal-case text-lime">with Nabe.</span>
                </h1>
                <div class="hero-actions">
                    <p class="max-w-md text-[15px] leading-relaxed md:text-base">
                        Dari kopi pagi sampai obrolan malam, selalu ada tempat buat kamu di Nabe.
                    </p>
                    <a href="#about" class="hidden min-h-11 items-center text-sm font-bold lg:inline-flex">Jelajahi Nabe ↓</a>
                </div>
            </div>

            {{-- Pembuka: tiga kubah logo terbit, berubah jadi jendela, lalu membesar jadi foto.
                 Lubangnya gambar diam yang diperbesar, bukan mask, supaya layar tidak digambar ulang tiap bingkai. --}}
            <div class="hero-intro" aria-hidden="true">
                <svg class="intro-cover fill-cream">
                    <svg x="50%" y="50%" overflow="visible">
                        <path transform="translate(-240 -75)" fill-rule="evenodd" d="M-9999-9999H9999V9999H-9999ZM127 119a113 113 0 0 1 226 0Q240 144 127 119ZM7 257a113 113 0 0 1 226 0Q120 282 7 257ZM247 257a113 113 0 0 1 226 0Q360 282 247 257Z" />
                    </svg>
                </svg>
                <div class="intro-logo">
                    @foreach (range(1, 3) as $dome)
                        <svg viewBox="0 0 226 126" class="intro-dome fill-primary"><path d="M0 113a113 113 0 0 1 226 0Q113 138 0 113Z" /></svg>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section id="about" class="home-section">
        <h2 class="story-title" data-rise>BUKAN CUMA KOPI.<br /> INI TEMPAT KITA.</h2>
        <p class="story-text" data-light>Kerja sendiri atau ketemu teman, Nabe ada di empat sudut Jogja.</p>
        <div class="story-pair mt-10 grid gap-9 md:mt-20 md:grid-cols-12 md:gap-6">
            <figure class="md:col-span-6 lg:col-span-5">
                <div class="arch aspect-4/5"><span class="arch-lift"><x-photo src="images/gallery/meja-komunal.webp" sizes="(min-width: 64rem) 50vw, (min-width: 48rem) 60vw, 46vw" width="1280" height="1600" alt="Meja komunal di bawah langit-langit tinggi Nabe Coffee" loading="lazy" /></span></div>
                <figcaption class="mt-6 max-w-md leading-[1.7] text-muted">
                    <span class="text-sm font-bold text-primary">Visi kami</span>
                    <h3 class="mb-2 font-display text-4xl font-bold uppercase leading-none text-ink">A place to belong.</h3>
                    <p>Menjadi ruang ketiga yang inklusif dan menginspirasi di Yogyakarta, mempertemukan cita rasa kopi terbaik dengan kehangatan komunitas kreatif lokal.</p>
                </figcaption>
            </figure>
            <figure class="md:col-span-6 md:mt-40 lg:col-start-7">
                <div class="arch aspect-square"><span class="arch-lift"><x-photo src="images/gallery/bar-kopi.webp" sizes="(min-width: 48rem) 60vw, 57vw" width="1280" height="1280" alt="Bar kopi Nabe Coffee dengan bangku di sepanjang jendela" loading="lazy" /></span></div>
                <figcaption class="mt-6 max-w-md leading-[1.7] text-muted">
                    <span class="text-sm font-bold text-primary">Misi kami</span>
                    <h3 class="mb-2 font-display text-4xl font-bold uppercase leading-none text-ink">Make good days happen.</h3>
                    <p>Menemani setiap harimu melalui konsistensi menu kopi pilihan, suasana ruang yang mendukung produktivitas, serta kemudahan sistem reservasi multi-cabang yang tertib kuota.</p>
                </figcaption>
            </figure>
        </div>
    </section>

    <div class="dome-edge text-soft" aria-hidden="true"></div>
    <section id="outlet" class="relative bg-soft">
        <span id="locations" class="sr-only top-0"></span>
        <div class="home-section">
            <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
                <h2 class="section-title max-w-4xl" data-rise>{{ $homepageContent['outlet_info_title'] }}</h2>
                @if ($branches->isNotEmpty())
                    <p class="font-hand text-3xl text-primary md:text-4xl">{{ $branches->count() }} Cabang di Jogja</p>
                @endif
            </div>
            <p class="mt-4 max-w-2xl leading-relaxed text-muted">{{ $homepageContent['outlet_info_text'] }}</p>
            @if ($branches->isEmpty())
                <p class="mt-6 text-muted">Informasi cabang sedang diperbarui. Silakan kembali lagi nanti.</p>
            @else
                <x-branch-card :branches="$branches" />
                <p class="mt-5 text-[13px] text-muted">Kisaran Rp25.000 – Rp50.000 per orang.</p>

                <div id="faq" class="mt-14 border-t border-line pt-10">
                    <span class="eyebrow text-primary">Tanya Jawab Seputar Nabe Coffee Jogja</span>
                    <h3 class="mt-2 font-display text-3xl font-bold uppercase leading-none text-ink sm:text-4xl">Informasi Singkat Cabang &amp; Reservasi</h3>
                    <div class="mt-6 divide-y divide-line border-y border-line">
                        <details class="group py-4" open>
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[15px] font-bold text-ink">
                                <span>Di mana saja lokasi dan jam buka 4 cabang Nabe Coffee di Yogyakarta?</span>
                                <span class="text-primary transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Nabe Coffee adalah coffee shop di Yogyakarta dengan 4 cabang: Kusumanegara atau Nabe Coffee Kusuma (Jl. Kusumanegara No.11, Semaki, Umbulharjo, 07.00–00.00 WIB), Demangan (Jl. Demangan Baru, Mrican, Caturtunggal, Depok, Sleman, 07.00–00.00 WIB), Soragan (Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul, 07.00–00.00 WIB), dan Batikan di area The Padel Yogyakarta (Jl. Batikan No.9, Umbulharjo, 09.00–22.00 WIB).</p>
                        </details>
                        <details class="group py-4">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[15px] font-bold text-ink">
                                <span>Bagaimana cara reservasi meja dan cek kuota di Nabe Coffee?</span>
                                <span class="text-primary transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Buka halaman <a href="{{ route('reservation.create') }}" class="font-bold text-primary underline underline-offset-4">Reservasi</a>, pilih cabang, tanggal, jam kunjungan, dan jumlah tamu. Sistem menampilkan sisa kuota kursi secara real-time, lalu kamu bisa memilih pre-order menu atau pesan langsung di outlet. E-Tiket dan kabar status dikirim otomatis ke email.</p>
                        </details>
                        <details class="group py-4">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[15px] font-bold text-ink">
                                <span>Apakah reservasi Nabe Coffee memerlukan DP atau pembayaran di website?</span>
                                <span class="text-primary transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Website Nabe Coffee tidak memproses pembayaran online (tanpa payment gateway). Reservasi reguler untuk ≤9 orang tanpa DP langsung dikonfirmasi otomatis. Untuk reservasi dengan DP, rombongan besar (≥10 orang), atau meeting room, koordinasi pembayaran dilakukan langsung melalui WhatsApp resmi admin cabang terkait.</p>
                        </details>
                        <details class="group py-4">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[15px] font-bold text-ink">
                                <span>Berapa kisaran harga dan apa menu andalan Nabe Coffee?</span>
                                <span class="text-primary transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Kisaran harga menu Nabe Coffee sekitar Rp25.000–Rp50.000 per orang. Menu favorit meliputi seri kopi signature Eskopsu (Eskopsu Nabe, Eskopsu Aren, Eskopsu Honey, Eskopsu Salted Caramel), coffee mocktail, non-kopi, makanan berat, dan camilan. Daftar harga terbaru tiap cabang tersedia di <a href="{{ route('menu.index') }}" class="font-bold text-primary underline underline-offset-4">Katalog Menu</a>.</p>
                        </details>
                        <details class="group py-4">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[15px] font-bold text-ink">
                                <span>Apakah Nabe Coffee cocok untuk WFC, meeting, atau acara komunitas?</span>
                                <span class="text-primary transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 max-w-3xl text-sm leading-relaxed text-muted">Ya, keempat cabang Nabe Coffee nyaman untuk bekerja dari kafe (WFC), diskusi kelompok, hingga acara komunitas. Saat mengisi reservasi, kamu dapat menandai kebutuhan fasilitas (terminal charger, sound, microphone, meeting room), atau mengajukan kolaborasi lewat halaman <a href="{{ route('proposal.create') }}" class="font-bold text-primary underline underline-offset-4">Proposal Acara</a>.</p>
                        </details>
                    </div>
                </div>
            @endif
        </div>
    </section>

    @if ($signatureDrinks->isNotEmpty())
        <section id="signature" class="signature" aria-labelledby="signature-title">
            <h2 id="signature-title" data-rise>MEET YOUR <span>{{ $signatureDrinks->every(fn (array $drink): bool => Str::contains($drink['name'], 'Eskopsu', true)) ? 'ESKOPSU.' : 'PICKS.' }}</span></h2>
            <ul class="drink-row">
                @foreach ($signatureDrinks as $drink)
                    @php
                        $price = 'Mulai Rp'.number_format($drink['price'], 0, ',', '.');
                    @endphp
                    <li>
                        <a href="{{ route('menu.index', ['search' => $drink['name']]) }}" class="drink" data-flavor="{{ $drink['flavor'] }}" data-name="{{ $drink['name'] }}" data-price="{{ $price }}">
                            <span class="drink-stage">
                                <span class="drink-dome"></span>
                                @if ($drink['image'])
                                    <x-photo :src="$drink['image']" sizes="(min-width: 64rem) 22vw, 60vw" :alt="$drink['name'].' — menu kopi signature Nabe Coffee Yogyakarta'" :width="$drink['size']" :height="$drink['size']" loading="lazy" :class="$drink['framed'] ? 'drink-cup is-framed' : 'drink-cup'" />
                                @else
                                    <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="" loading="lazy" class="drink-cup is-empty">
                                @endif
                            </span>
                            <span class="drink-info">
                                <strong class="font-display text-3xl font-bold uppercase leading-none">{{ $drink['name'] }}</strong>
                                <span class="mt-2 block text-sm text-muted">{{ $drink['description'] }}</span>
                                <span class="mt-2 block text-sm font-bold text-primary">{{ $price }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="lens" aria-hidden="true">
                <span class="lens-glass"></span>
                <span class="lens-label"><b data-lens></b><span data-lens></span></span>
            </div>
        </section>
    @endif

    <section id="promo" class="bg-primary-dark text-white">
        <div class="home-section {{ $promotions->isEmpty() ? 'flex flex-wrap items-center justify-between gap-4 py-7!' : '' }}">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <div>
                    <span class="eyebrow mb-3 text-lime">PROMO &amp; SPESIAL BULAN INI</span>
                    <h2 class="{{ $promotions->isEmpty() ? 'text-3xl' : 'section-title' }}" @if ($promotions->isNotEmpty()) data-rise @endif>{{ $homepageContent['promo_title'] }}</h2>
                    <p class="mt-3 max-w-2xl text-sm leading-relaxed text-white/85">{{ $homepageContent['promo_text'] }}</p>
                </div>
                @if ($promotions->count() >= 3)
                    <div class="flex gap-2 max-md:hidden">
                        <button type="button" data-promo-offset="-1" hidden class="size-12 rounded-full border border-white/40 hover:bg-white/10" aria-label="Promo sebelumnya">←</button>
                        <button type="button" data-promo-offset="1" hidden class="size-12 rounded-full border border-white/40 hover:bg-white/10" aria-label="Promo berikutnya">→</button>
                    </div>
                @endif
            </div>
            @if ($promotions->isEmpty())
                <p class="text-sm">Belum ada promo yang aktif saat ini.</p>
            @else
                <div class="promo-row">
                    @foreach ($promotions as $promotion)
                        @php $sellers = $promotionBranches[$promotion->id] ?? []; @endphp
                        <article data-promo @class(['promo-panel', 'is-open' => $loop->first])>
                            @if ($promotion->banner)
                                <x-photo :src="'storage/'.ltrim($promotion->banner, '/')" sizes="(min-width: 64rem) 50vw, 100vw" :alt="$promotion->title" loading="lazy" class="promo-banner" />
                            @endif
                            <h3><button type="button" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="promo-{{ $loop->index }}">{{ $promotion->title }}</button></h3>
                            <div id="promo-{{ $loop->index }}" class="promo-detail wrap-anywhere">
                                <p>{{ $promotion->description }}</p>
                                @if ($promotion->terms)<p class="text-[13px]">Syarat: {{ $promotion->terms }}</p>@endif
                                <p class="text-[13px] font-bold text-primary-dark">{{ $sellers !== [] && count($sellers) < count($branches) ? collect($sellers)->pluck('name')->join(', ', ' dan ') : ($promotion->branch?->name ?? 'Seluruh Cabang') }} &middot; {{ $promotion->starts_at->format('d/m/Y H:i') }} &ndash; {{ $promotion->ends_at->format('d/m/Y H:i') }}</p>
                                @if ($sellers !== [])
                                    <p><x-button :href="route('reservation.create', ['promo' => $promotion->id])" class="rounded-full!">Pesan promo ini <span aria-hidden="true">↗</span></x-button></p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    @php
        $gallery = [
            // Dua pasang kolom: tiga foto mendatar bersebelahan dengan dua foto tegak, tingginya seimbang.
            [
                ['005-nabe-meandpartners' => 'Teras di bawah langit malam', 'dscf3404' => 'Di balik bar kopi', 'dscf3521x' => 'Sudut untuk berbagi cerita'],
                ['003-nabe-meandpartners' => 'Tampak depan saat senja', 'vy6_0547-1' => 'Meja bersama'],
            ],
            [
                ['dscf3710x' => 'Bangku di depan jendela', '008-nabe-meandpartners' => 'Bangku beton di halaman', 'vy6_0532-1' => 'Ruang kerja dan pertemuan'],
                ['vy7_9237-1' => 'Papan nama Nabe', 'dscf3424x' => 'Etalase dan bar kopi'],
            ],
        ];
    @endphp
    <section id="gallery" class="home-section">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-x-4 gap-y-1 md:mb-16">
            <h2 class="section-title" data-rise>THE EVERYDAY, BUT BETTER.</h2>
            <div class="flex items-center gap-6">
                <p class="font-hand text-3xl text-primary">Suasana Nabe</p>
                <button type="button" hidden data-gallery-open class="min-h-11 text-sm font-bold text-primary">Lihat semua foto ↗</button>
            </div>
        </div>
        <div class="gallery-wall">
            @foreach ($gallery as $pair)
                <div class="gallery-pair">
                    @foreach ($pair as $column)
                        <div class="gallery-column">
                            @foreach ($column as $file => $caption)
                                <a href="{{ App\Services\Media\ImageVariants::url(asset("images/gallery/$file.jpg"), 1280) }}" data-photo="{{ $caption }}" @class([count($column) === 3 ? 'aspect-5/4' : 'aspect-4/5'])>
                                    <x-photo :src="'images/gallery/previews/'.$file.'.webp'" sizes="(min-width: 48rem) 24vw, 46vw" width="800" :height="count($column) === 3 ? 640 : 1000" :alt="$caption" loading="lazy" />
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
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

    <div class="dome-edge text-primary" aria-hidden="true"></div>
    <section class="charm-board bg-primary text-white" aria-labelledby="visit-title">
        <div class="relative text-center">
            <h2 id="visit-title" data-rise>KAPAN MAMPIR?</h2>
            <p class="mx-auto mt-5 max-w-md leading-relaxed text-white/90">Pilih cabang, tentukan jamnya, mejamu kami siapkan.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <x-button variant="lime" :href="route('reservation.create')" class="rounded-full!">Pilih meja <span aria-hidden="true">↗</span></x-button>
                <x-button variant="glass" :href="route('reservation.status')" class="rounded-full!">Cek reservasi <span aria-hidden="true">↗</span></x-button>
            </div>
        </div>
        <div class="charm-row" aria-hidden="true">
            @foreach (['coin', 'cup', 'domes', 'buddy', 'badge', 'bean'] as $shape)
                <x-charm :shape="$shape" />
            @endforeach
        </div>
    </section>
@endsection
