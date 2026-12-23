<!DOCTYPE html>
<html lang="id" class="scroll-smooth scroll-pt-[76px] lg:scroll-pt-[88px]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $title ?? 'Nabe Coffee — Good Coffee. Good Company.')</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon-64.png') }}">

    <script>
        // Pembuka beranda cukup sekali per tab. Dipasang sebelum halaman digambar supaya tidak berkedip.
        try {
            if (sessionStorage.introSeen) document.documentElement.classList.add('intro-seen');
            sessionStorage.introSeen = '1';
        } catch {}
    </script>

    <!-- Vite Assets -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-cream text-ink font-sans antialiased min-h-screen flex flex-col selection:bg-lime selection:text-primary-dark">
    <!-- Topline Banner -->
    <div class="bg-primary text-white text-[10px] tracking-[1.4px] font-sans h-[30px] flex items-center justify-center gap-4 px-4 uppercase text-center">
        <span>GOOD COFFEE. GOOD COMPANY.</span>
        <span class="text-lime tracking-normal font-semibold lowercase first-letter:uppercase">See you at Nabe ↗</span>
    </div>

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
                <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="Nabe Coffee" width="480" height="432" class="h-10 lg:h-[46px] w-auto object-contain" />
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
                <x-button variant="primary" href="{{ route('reservation.create') }}" class="rounded-full! text-[11px]! min-h-11 px-4! uppercase whitespace-nowrap tracking-wider">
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
        <a href="{{ route('login') }}" class="mt-2 text-[12px] font-bold tracking-wider uppercase text-primary py-2 flex items-center justify-between">
            <span>Login Admin</span>
            <span class="text-primary text-[10px]">↗</span>
        </a>
    </div>

    <!-- Main Content Slot -->
    <main class="site-main relative z-10 flex-1 w-full overflow-x-clip bg-cream">
        @isset($slot)
            {{ $slot }}
        @else
            @yield('content')
        @endisset
    </main>

    <!-- Footer: tersingkap dari balik halaman. Jangkar #contact tetap ikut alur halaman
         supaya tautan Kontak dan penanda menu membaca posisi yang benar. -->
    <span id="contact" class="block"></span>
    <footer data-site-footer class="site-footer relative isolate mt-auto overflow-hidden px-6 pt-14 pb-6 lg:px-[7.1%] lg:pt-20">
        <div class="max-w-[1600px] mx-auto grid grid-cols-1 md:grid-cols-2 lg:grid-cols-[1.2fr_1fr_0.7fr] gap-12 lg:gap-20">
            <!-- Col 1: Brand & Social -->
            <div>
                <a href="{{ url('/') }}" class="inline-block mb-4">
                    <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="Nabe Coffee" class="h-10 w-auto object-contain" />
                </a>
                <p class="text-[12px] text-ink/75 leading-relaxed max-w-[320px] mb-5">
                    Good coffee. Good company.<br>
                    Empat sudut Jogja, satu tempat buat kita.
                </p>
                <a
                    href="https://www.instagram.com/nabecoffee.id/"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 text-[12px] font-bold text-primary hover:underline"
                >
                    <span>@nabecoffee.id</span>
                    <span>↗</span>
                </a>
            </div>

            <!-- Col 2: Locations & Opening Hours -->
            <div>
                <span class="eyebrow text-primary-dark mb-3">HUBUNGI KAMI</span>
                <p class="text-[13px] font-medium text-ink mb-1">{{ $footerMainBranch['title'] ?? 'Cabang Utama (Soragan)' }}</p>
                <p class="text-[12px] text-ink/75 leading-relaxed mb-3">
                    {{ $footerMainBranch['address'] ?? 'Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184' }}
                </p>
                <p class="text-[11px] text-ink/75 font-mono {{ ! empty($footerMainBranch['whatsapp_display']) ? 'mb-1.5' : 'mb-4' }}">
                    {{ $footerMainBranch['hours'] ?? 'Buka setiap hari · 07.00 – 00.00 WIB' }}
                </p>
                @if (! empty($footerMainBranch['whatsapp_display']))
                    <p class="text-[11px] text-ink/75 mb-4 font-mono">
                        WhatsApp: {{ $footerMainBranch['whatsapp_display'] }}
                    </p>
                @endif
                <div class="flex flex-wrap items-center gap-4">
                    @if (! empty($footerMainBranch['whatsapp_url']))
                        <a
                            href="{{ $footerMainBranch['whatsapp_url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 text-[12px] font-bold text-primary hover:underline"
                        >
                            <span>WhatsApp Cabang Utama</span>
                            <span>↗</span>
                        </a>
                    @endif
                    <a
                        href="https://www.instagram.com/nabecoffee.id/"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 text-[12px] font-bold text-primary hover:underline"
                    >
                        <span>Hubungi via Instagram</span>
                        <span>↗</span>
                    </a>
                </div>
            </div>

            <!-- Col 3: Explore Navigation -->
            <div>
                <span class="eyebrow text-primary-dark mb-3">JELAJAH</span>
                <ul class="columns-2 gap-8 text-[12px] [&>li]:pb-2.5">
                    <li>
                        <a href="{{ url('/#outlet') }}" class="text-ink hover:text-primary transition-colors">Cabang</a>
                    </li>
                    <li>
                        <a href="{{ route('menu.index') }}" class="text-ink hover:text-primary transition-colors">Menu</a>
                    </li>
                    <li>
                        <a href="{{ route('reservation.create') }}" class="text-ink hover:text-primary transition-colors">Reservasi Online</a>
                    </li>
                    <li>
                        <a href="{{ url('/status') }}" class="text-ink hover:text-primary transition-colors">Cek Status Reservasi</a>
                    </li>
                    @foreach ($joinLinks as $link)
                        <li>
                            <a href="{{ route($link['route']) }}" class="text-ink hover:text-primary transition-colors">{{ $link['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <!-- Matahari terbit di belakang nama Nabe -->
        <div class="footer-dawn relative mx-auto mt-14 max-w-[1600px]" aria-hidden="true">
            <span class="footer-sun"></span>
            <img src="{{ asset('images/brand/wordmark-nabe.webp') }}" alt="" width="1600" height="441" loading="lazy" class="footer-wordmark relative h-auto">
        </div>

        <!-- Footer Bottom Bar -->
        <div class="relative max-w-[1600px] mx-auto border-t border-primary-dark/25 mt-6 pt-5 lg:pr-44 flex flex-col sm:flex-row justify-between items-center gap-3 text-[11px] text-ink/75">
            <span>&copy; {{ date('Y') }} Nabe Coffee · Semua Hak Dilindungi</span>
            <span>Yogyakarta, Indonesia</span>
            <span class="font-bold tracking-wider text-ink">MADE FOR GOOD DAYS ↗</span>
        </div>
    </footer>

    <!-- Floating Chatbot Widget (Tugas 6.2) -->
    <x-chatbot-widget />

</body>
</html>
