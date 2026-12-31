<!DOCTYPE html>
<html lang="id" class="scroll-smooth scroll-pt-[76px] lg:scroll-pt-[88px]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Nabe Coffee Jogja — Light Up Your Day · Kafe & Reservasi 4 Cabang')</title>
    <meta name="description" content="@yield('description', 'Kafe Nabe Coffee Yogyakarta di 4 cabang (Kusumanegara, Demangan, Soragan, Batikan The Padel). Lihat katalog menu & harga, cek kuota, dan reservasi meja online.')">
    <link rel="canonical" href="@yield('canonical', url()->current())">
    @hasSection('robots')
        <meta name="robots" content="@yield('robots')">
    @endif

    <!-- Pratinjau saat tautan dibagikan (WhatsApp, Instagram, Facebook, X) -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Nabe Coffee">
    <meta property="og:locale" content="id_ID">
    <meta property="og:url" content="@yield('canonical', url()->current())">
    <meta property="og:title" content="@yield('title', 'Nabe Coffee Jogja — Light Up Your Day · Kafe & Reservasi 4 Cabang')">
    <meta property="og:description" content="@yield('description', 'Kafe Nabe Coffee Yogyakarta di 4 cabang (Kusumanegara, Demangan, Soragan, Batikan The Padel). Lihat katalog menu & harga, cek kuota, dan reservasi meja online.')">
    <meta property="og:image" content="{{ asset('images/brand/pratinjau-nabe.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Light up your day with Nabe. Matahari tersenyum di belakang segelas Eskopsu Nabe.">
    <meta name="twitter:card" content="summary_large_image">

    <!-- Favicon -->
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('images/brand/favicon-64.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/brand/favicon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/brand/apple-touch-icon.png') }}">

    @stack('structured_data')

    <script>
        // Pembuka beranda cukup sekali per tab. Dipasang sebelum halaman digambar supaya tidak berkedip.
        try {
            if (sessionStorage.introSeen) document.documentElement.classList.add('intro-seen');
            sessionStorage.introSeen = '1';
        } catch {}
    </script>

    <link rel="preload" href="/fonts/nabe-font-2.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/nabe-font-4.woff2" as="font" type="font/woff2" crossorigin>

    <!-- Vite Assets -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-cream text-ink font-sans antialiased min-h-screen flex flex-col selection:bg-lime selection:text-primary-dark">
    @php
        // Penanda halaman aktif untuk navigasi publik (#103)
        $navActive = [
            'home' => request()->routeIs('home'),
            'menu' => request()->routeIs('menu.index'),
            'status' => request()->routeIs('reservation.status*'),
        ];
        // Halaman kerja sama; tautan muncul begitu rutenya tersedia.
        $joinLinks = collect([
            ['route' => 'career.index', 'match' => 'career.*', 'label' => 'Career', 'detail' => 'Kerja bareng tim Nabe'],
            ['route' => 'partnership.create', 'match' => 'partnership.*', 'label' => 'Partnership', 'detail' => 'Kolaborasi brand dan supplier'],
            ['route' => 'proposal.create', 'match' => 'proposal.*', 'label' => 'Proposal', 'detail' => 'Acara, komunitas, dan sponsorship'],
        ])->filter(fn (array $link): bool => Route::has($link['route']));
        $joinActive = request()->routeIs(...$joinLinks->pluck('match'));
        $navLink = 'relative rounded-full px-2.5 xl:px-4 py-2.5 text-[11px] font-bold tracking-wider uppercase whitespace-nowrap transition-colors';
        $navLinkActive = 'bg-primary text-white';
        $drawerLink = 'font-display text-[34px] leading-none font-bold uppercase hover:text-primary py-2.5 flex items-center justify-between';
        // Route awal untuk skrip penanda aktif client-side (#112): home | menu | status | '' (tidak ada).
        $navRouteKey = (string) collect($navActive)->filter()->keys()->first();
    @endphp

    <!-- Header / Navbar: logo kiri · navigasi tengah · CTA kanan (#103) -->
    <header data-public-header data-nav-route="{{ $navRouteKey }}" class="sticky top-0 z-50 px-3 pt-2 lg:px-6 lg:pt-3">
        <div class="header-pill max-w-[1440px] mx-auto w-full pr-2 pl-5 lg:pr-3 lg:pl-7 h-[60px] lg:h-[68px] flex items-center justify-between gap-4 lg:grid lg:grid-cols-[1fr_auto_1fr] lg:gap-8">
            <!-- Zona kiri: logo resmi -->
            <a href="{{ url('/') }}" aria-label="Nabe Coffee Beranda" class="inline-flex shrink-0 items-center justify-self-start">
                <img src="{{ asset('images/brand/logo-nabe-160.webp') }}" alt="Nabe Coffee" width="160" height="144" class="h-10 lg:h-[46px] w-auto object-contain" />
            </a>

            <!-- Zona tengah: navigasi utama (desktop) -->
            <nav aria-label="Navigasi utama" data-nav-group="desktop" data-nav-active-class="{{ $navLinkActive }}" data-nav-inactive-class="text-ink" class="relative hidden lg:flex items-center justify-center xl:gap-1">
                <a href="{{ url('/') }}" data-nav-key="home" @class([$navLink, $navActive['home'] ? $navLinkActive : 'text-ink']) @if ($navActive['home']) aria-current="page" @endif>Beranda</a>
                <a href="{{ url('/#about') }}" data-nav-key="about" @class([$navLink, 'text-ink'])>Tentang Kami</a>
                <a href="{{ url('/#outlet') }}" data-nav-key="outlet" @class([$navLink, 'text-ink'])>Cabang</a>
                <a href="{{ route('menu.index') }}" data-nav-key="menu" @class([$navLink, $navActive['menu'] ? $navLinkActive : 'text-ink']) @if ($navActive['menu']) aria-current="page" @endif>Menu</a>
                <a href="{{ route('reservation.status') }}" data-nav-key="status" @class([$navLink, $navActive['status'] ? $navLinkActive : 'text-ink']) @if ($navActive['status']) aria-current="page" @endif>Cek Status</a>
                <div class="nav-more">
                    <button type="button" aria-expanded="false" aria-controls="nav-join" @class([$navLink, $joinActive ? $navLinkActive : 'text-ink']) @if ($joinActive) aria-current="true" @endif>
                        Bareng Nabe
                        <svg class="size-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2.5 4.5 3.5 3.5 3.5-3.5" /></svg>
                    </button>
                    <div id="nav-join" class="nav-panel" hidden>
                        @foreach ($joinLinks as $link)
                            <a href="{{ route($link['route']) }}" @if (request()->routeIs($link['match'])) aria-current="page" @endif>
                                <strong>{{ $link['label'] }}</strong>
                                <span>{{ $link['detail'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
                <a href="#contact" data-nav-key="contact" @class([$navLink, 'text-ink'])>Kontak</a>
            </nav>

            <!-- Zona kanan: CTA (desktop) -->
            <div class="hidden lg:flex items-center justify-self-end">
                <x-button variant="primary" href="{{ route('reservation.create') }}" class="rounded-full! text-[11px]! min-h-11 py-2.5! px-5! uppercase whitespace-nowrap tracking-wider">
                    Reservasi Sekarang <span aria-hidden="true">↗</span>
                </x-button>
            </div>

            <!-- Mobile: CTA ringkas + tombol menu -->
            <div class="flex items-center gap-2 lg:hidden">
                <x-button variant="primary" href="{{ route('reservation.create') }}" class="header-reserve rounded-full! text-[11px]! min-h-11 px-4! uppercase whitespace-nowrap tracking-wider">
                    Reservasi ↗
                </x-button>
                <button
                    type="button"
                    id="mobile-nav-toggle"
                    aria-label="Buka menu navigasi"
                    aria-controls="mobile-nav-drawer"
                    aria-expanded="false"
                    class="size-11 flex items-center justify-center rounded-full border border-line bg-white text-ink hover:bg-soft focus:ring-2 focus:ring-primary cursor-pointer"
                >
                    <svg id="hamburger-icon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg id="close-icon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </header>

    <!-- Mobile Navigation Drawer -->
    <div id="mobile-nav-backdrop" class="fixed inset-0 z-40 hidden bg-ink/30 lg:hidden"></div>
    <div id="mobile-nav-drawer" role="navigation" aria-label="Navigasi seluler" data-nav-group="drawer" data-nav-active-class="text-primary" data-nav-inactive-class="text-ink" class="fixed inset-x-3 z-50 mt-2 hidden lg:hidden overflow-y-auto overscroll-contain rounded-[28px] bg-cream px-6 py-5 flex-col shadow-lg">
        <a href="{{ url('/') }}" data-nav-key="home" @class([$drawerLink, $navActive['home'] ? 'text-primary' : 'text-ink']) @if ($navActive['home']) aria-current="page" @endif>
            <span>Beranda</span>
            <span class="font-sans text-base text-muted" aria-hidden="true">↗</span>
        </a>
        <a href="{{ url('/#about') }}" data-nav-key="about" @class([$drawerLink, 'text-ink'])>
            <span>Tentang Kami</span>
            <span class="font-sans text-base text-muted" aria-hidden="true">↗</span>
        </a>
        <a href="{{ url('/#outlet') }}" data-nav-key="outlet" @class([$drawerLink, 'text-ink'])>
            <span>Cabang</span>
            <span class="font-sans text-base text-muted" aria-hidden="true">↗</span>
        </a>
        <a href="{{ route('menu.index') }}" data-nav-key="menu" @class([$drawerLink, $navActive['menu'] ? 'text-primary' : 'text-ink']) @if ($navActive['menu']) aria-current="page" @endif>
            <span>Menu</span>
            <span class="font-sans text-base text-muted" aria-hidden="true">↗</span>
        </a>
        <a href="{{ route('reservation.status') }}" data-nav-key="status" @class([$drawerLink, $navActive['status'] ? 'text-primary' : 'text-ink']) @if ($navActive['status']) aria-current="page" @endif>
            <span>Cek Status Reservasi</span>
            <span class="font-sans text-base text-muted" aria-hidden="true">↗</span>
        </a>
        <a href="#contact" data-nav-key="contact" @class([$drawerLink, 'text-ink'])>
            <span>Kontak</span>
            <span class="font-sans text-base text-muted" aria-hidden="true">↗</span>
        </a>
        <p class="mt-3 flex flex-wrap gap-2 border-t border-line pt-5">
            @foreach ($joinLinks as $link)
                <a href="{{ route($link['route']) }}" @class(['inline-flex min-h-11 items-center rounded-full border px-5 text-sm font-bold', request()->routeIs($link['match']) ? 'border-primary bg-primary text-white' : 'border-line text-ink'])>{{ $link['label'] }}</a>
            @endforeach
        </p>
        <a href="{{ route('login') }}" rel="nofollow" class="mt-2 text-[12px] font-bold tracking-wider uppercase text-primary py-2 flex items-center justify-between">
            <span>Login Admin</span>
            <span class="text-primary text-[10px]">↗</span>
        </a>
    </div>

    <!-- Main Content Slot -->
    {{-- Jangan beri overflow di sini: di iPhone, elemen sticky di dalam induk yang memotong isinya bergetar saat digulir. --}}
    <main class="site-main relative z-10 flex-1 w-full bg-cream">
        @isset($slot)
            {{ $slot }}
        @else
            @yield('content')
        @endisset
    </main>

    <!-- Footer: langitnya mengikuti jam di Jogja dan bisa digeser. Jangkar #contact terpisah
         supaya tautan Kontak dan penanda menu membaca posisi yang benar. -->
    @php($openCount = $footerBranches->where('open', true)->count())
    <span id="contact" class="block"></span>
    <footer data-site-footer data-sky="{{ $footerSky }}" class="site-footer">
        <div class="footer-inner">
            <div class="grid gap-12 lg:grid-cols-[1.25fr_1fr] lg:gap-20">
                <p class="footer-now">
                    Jam <span data-footer-clock>{{ $footerClock }}</span> di Jogja.
                    <span data-footer-open class="block">{{ match (true) {
                        $footerBranches->isEmpty() => '',
                        $openCount === 0 => 'Semua cabang tutup.',
                        $openCount === $footerBranches->count() => 'Semua cabang buka.',
                        default => $openCount.' cabang buka.',
                    } }}</span>
                </p>
                <ul class="footer-branches">
                    @foreach ($footerBranches as $row)
                        <li>
                            <a href="{{ url('/#outlet') }}" data-footer-branch="{{ implode(',', $row['minutes']) }}" @if ($row['closed_today']) data-footer-closed @endif @class(['is-open' => $row['open']])>
                                <strong>{{ $row['name'] }}</strong>
                                <span>{{ $row['hours'] }}</span>
                                <span class="footer-state">{{ $row['open'] ? 'Buka' : 'Tutup' }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="footer-links">
                <div>
                    <h2>HUBUNGI KAMI</h2>
                    <p class="font-bold">{{ $footerMainBranch['title'] }}</p>
                    @if ($footerMainBranch['address'])<p>{{ $footerMainBranch['address'] }}</p>@endif
                    @if ($footerMainBranch['hours'])<p>{{ $footerMainBranch['hours'] }}</p>@endif
                    <p class="mt-3 flex flex-wrap gap-x-6">
                        @if (! empty($footerMainBranch['whatsapp_url']))
                            <a href="{{ $footerMainBranch['whatsapp_url'] }}" target="_blank" rel="noopener noreferrer">WhatsApp {{ $footerMainBranch['whatsapp_display'] }}</a>
                        @endif
                        <a href="{{ $instagram['url'] }}" target="_blank" rel="noopener noreferrer">Instagram {{ $instagram['handle'] }}</a>
                    </p>
                </div>
                <nav aria-label="Jelajah">
                    <h2>JELAJAH</h2>
                    <ul class="columns-2 gap-10">
                        <li><a href="{{ route('menu.index') }}">Menu</a></li>
                        <li><a href="{{ url('/#outlet') }}">Cabang</a></li>
                        <li><a href="{{ route('reservation.create') }}">Reservasi</a></li>
                        <li><a href="{{ url('/status') }}">Cek status</a></li>
                        @foreach ($joinLinks as $link)
                            <li><a href="{{ route($link['route']) }}">{{ $link['label'] }}</a></li>
                        @endforeach
                        <li><a href="{{ route('privacy') }}">Privasi</a></li>
                    </ul>
                </nav>
            </div>
        </div>

        <!-- Matahari dan bulan berjalan di belakang nama Nabe -->
        <div class="footer-dawn" data-footer-dawn aria-hidden="true">
            <span class="footer-sun"></span>
            @foreach ([[0, 21.7], [21.7, 49], [49, 77], [77, 100]] as [$from, $to])
                @php($span = $to - $from)
                <span class="footer-letter" style="--from: {{ $from }}%; --span: {{ $span }}%; --mw: {{ round(10000 / $span, 4) }}%; --mx: {{ round($from / (100 - $span) * 100, 4) }}%; --i: {{ $loop->index }}"></span>
            @endforeach
        </div>
        <p class="footer-base">&copy; {{ date('Y') }} Nabe Coffee</p>
    </footer>

    <!-- Floating Chatbot Widget (Tugas 6.2) -->
    <x-chatbot-widget />

</body>
</html>
