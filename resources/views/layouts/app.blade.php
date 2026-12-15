<!DOCTYPE html>
<html lang="id" class="scroll-smooth scroll-pt-[76px] lg:scroll-pt-[84px]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $title ?? 'Nabe Coffee — Good Coffee. Good Company.')</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon-64.png') }}">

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
        $navLink = 'text-[11px] font-bold tracking-wider uppercase whitespace-nowrap transition-colors hover:text-primary';
        $navLinkActive = 'text-primary underline decoration-2 underline-offset-[6px]';
        $drawerLink = 'text-[12px] font-bold tracking-wider uppercase hover:text-primary py-2 border-b border-line/40 flex items-center justify-between';
        // Route awal untuk skrip penanda aktif client-side (#112): home | menu | status | '' (tidak ada).
        $navRouteKey = (string) collect($navActive)->filter()->keys()->first();
    @endphp

    <!-- Header / Navbar: logo kiri · navigasi tengah · CTA kanan (#103) -->
    <header data-public-header data-nav-route="{{ $navRouteKey }}" class="sticky top-0 z-30 bg-cream/95 backdrop-blur-sm border-b border-line transition-all">
        <div class="max-w-[1440px] mx-auto w-full px-6 lg:px-10 h-[76px] lg:h-[84px] flex items-center justify-between gap-4 lg:grid lg:grid-cols-[1fr_auto_1fr] lg:gap-8">
            <!-- Zona kiri: logo resmi -->
            <a href="{{ url('/') }}" aria-label="Nabe Coffee Beranda" class="inline-flex shrink-0 items-center justify-self-start transition-transform duration-200 hover:scale-105">
                <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="Nabe Coffee" width="480" height="432" class="h-11 lg:h-[56px] w-auto object-contain" />
            </a>

            <!-- Zona tengah: navigasi utama (desktop) -->
            <nav aria-label="Navigasi utama" data-nav-group="desktop" data-nav-active-class="{{ $navLinkActive }}" data-nav-inactive-class="text-ink" class="hidden lg:flex items-center justify-center gap-6 xl:gap-8">
                <a href="{{ url('/') }}" data-nav-key="home" @class([$navLink, $navActive['home'] ? $navLinkActive : 'text-ink']) @if ($navActive['home']) aria-current="page" @endif>Beranda</a>
                <a href="{{ url('/#about') }}" data-nav-key="about" @class([$navLink, 'text-ink'])>Tentang Kami</a>
                <a href="{{ url('/#outlet') }}" data-nav-key="outlet" @class([$navLink, 'text-ink'])>Cabang</a>
                <a href="{{ route('menu.index') }}" data-nav-key="menu" @class([$navLink, $navActive['menu'] ? $navLinkActive : 'text-ink']) @if ($navActive['menu']) aria-current="page" @endif>Menu</a>
                <a href="{{ route('reservation.status') }}" data-nav-key="status" @class([$navLink, $navActive['status'] ? $navLinkActive : 'text-ink']) @if ($navActive['status']) aria-current="page" @endif>Cek Status</a>
                <a href="#contact" data-nav-key="contact" @class([$navLink, 'text-ink'])>Kontak</a>
            </nav>

            <!-- Zona kanan: CTA (desktop) -->
            <div class="hidden lg:flex items-center justify-self-end">
                <x-button variant="primary" href="{{ route('reservation.create') }}" class="text-[11px]! py-2.5! px-5! uppercase whitespace-nowrap tracking-wider">
                    Reservasi Sekarang <span aria-hidden="true">↗</span>
                </x-button>
            </div>

            <!-- Mobile: CTA ringkas + tombol menu -->
            <div class="flex items-center gap-3 lg:hidden">
                <x-button variant="primary" href="{{ route('reservation.create') }}" class="text-[10px] py-2 px-3 uppercase tracking-wider">
                    Reservasi ↗
                </x-button>
                <button
                    type="button"
                    id="mobile-nav-toggle"
                    aria-label="Buka menu navigasi"
                    aria-controls="mobile-nav-drawer"
                    aria-expanded="false"
                    class="w-10 h-10 flex items-center justify-center rounded-[5px] border border-line bg-white text-ink hover:bg-soft focus:ring-2 focus:ring-primary cursor-pointer"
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
    <div id="mobile-nav-drawer" data-nav-group="drawer" data-nav-active-class="text-primary" data-nav-inactive-class="text-ink" class="hidden lg:hidden border-b border-line bg-cream px-6 py-5 flex-col gap-4 shadow-lg animate-fadeIn">
        <a href="{{ url('/') }}" data-nav-key="home" @class([$drawerLink, $navActive['home'] ? 'text-primary' : 'text-ink']) @if ($navActive['home']) aria-current="page" @endif>
            <span>Beranda</span>
            <span class="text-muted text-[10px]">↗</span>
        </a>
        <a href="{{ url('/#about') }}" data-nav-key="about" @class([$drawerLink, 'text-ink'])>
            <span>Tentang Kami</span>
            <span class="text-muted text-[10px]">↗</span>
        </a>
        <a href="{{ url('/#outlet') }}" data-nav-key="outlet" @class([$drawerLink, 'text-ink'])>
            <span>Cabang</span>
            <span class="text-muted text-[10px]">↗</span>
        </a>
        <a href="{{ route('menu.index') }}" data-nav-key="menu" @class([$drawerLink, $navActive['menu'] ? 'text-primary' : 'text-ink']) @if ($navActive['menu']) aria-current="page" @endif>
            <span>Menu</span>
            <span class="text-muted text-[10px]">↗</span>
        </a>
        <a href="{{ route('reservation.status') }}" data-nav-key="status" @class([$drawerLink, $navActive['status'] ? 'text-primary' : 'text-ink']) @if ($navActive['status']) aria-current="page" @endif>
            <span>Cek Status Reservasi</span>
            <span class="text-muted text-[10px]">↗</span>
        </a>
        <a href="#contact" data-nav-key="contact" @class([$drawerLink, 'text-ink'])>
            <span>Kontak</span>
            <span class="text-muted text-[10px]">↗</span>
        </a>
        <a href="{{ route('login') }}" class="text-[12px] font-bold tracking-wider uppercase text-primary py-2 flex items-center justify-between">
            <span>Login Admin</span>
            <span class="text-primary text-[10px]">↗</span>
        </a>
    </div>

    <!-- Main Content Slot -->
    <main class="flex-1 w-full">
        @isset($slot)
            {{ $slot }}
        @else
            @yield('content')
        @endisset
    </main>

    <!-- Footer -->
    <footer id="contact" class="bg-cream border-t border-line pt-14 pb-8 px-6 lg:px-[7.1%] mt-auto">
        <div class="max-w-[1600px] mx-auto grid grid-cols-1 md:grid-cols-2 lg:grid-cols-[1.2fr_1fr_0.7fr] gap-12 lg:gap-20">
            <!-- Col 1: Brand & Social -->
            <div>
                <a href="{{ url('/') }}" class="inline-block mb-4">
                    <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="Nabe Coffee" class="h-10 w-auto object-contain" />
                </a>
                <p class="text-[12px] text-muted leading-relaxed max-w-[320px] mb-5">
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
                <span class="eyebrow text-muted mb-3">HUBUNGI KAMI</span>
                <p class="text-[13px] font-medium text-ink mb-1">{{ $footerMainBranch['title'] ?? 'Cabang Utama (Kusumanegara)' }}</p>
                <p class="text-[12px] text-muted leading-relaxed mb-3">
                    {{ $footerMainBranch['address'] ?? 'Jl. Kusumanegara No.11, Semaki, Kec. Umbulharjo, Kota Yogyakarta, DIY 55166' }}
                </p>
                <p class="text-[11px] text-muted mb-4 font-mono">
                    {{ $footerMainBranch['hours'] ?? 'Buka setiap hari · 07.00 – 00.00 WIB' }}
                </p>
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
                <span class="eyebrow text-muted mb-3">JELAJAH</span>
                <ul class="space-y-2.5 text-[12px]">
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
                    <li class="pt-2 border-t border-line/60">
                        <a href="{{ route('login') }}" class="text-primary font-bold hover:underline flex items-center gap-1">
                            <span>Panel Admin</span>
                            <span class="text-[10px]">↗</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Footer Bottom Bar -->
        <div class="max-w-[1600px] mx-auto border-t border-line mt-12 pt-6 flex flex-col sm:flex-row justify-between items-center gap-3 text-[11px] text-muted">
            <span>&copy; {{ date('Y') }} Nabe Coffee · Semua Hak Dilindungi</span>
            <span>Yogyakarta, Indonesia</span>
            <span class="font-bold tracking-wider text-ink">MADE FOR GOOD DAYS ↗</span>
        </div>
    </footer>

    <!-- Floating Chatbot Widget (Tugas 6.2) -->
    <x-chatbot-widget />

    <!-- Mobile Menu Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const toggleBtn = document.getElementById('mobile-nav-toggle');
            const drawer = document.getElementById('mobile-nav-drawer');
            const hamburgerIcon = document.getElementById('hamburger-icon');
            const closeIcon = document.getElementById('close-icon');

            function closeDrawer() {
                if (!toggleBtn || !drawer) return;
                toggleBtn.setAttribute('aria-expanded', 'false');
                drawer.classList.add('hidden');
                drawer.classList.remove('flex');
                hamburgerIcon.classList.remove('hidden');
                closeIcon.classList.add('hidden');
            }

            function openDrawer() {
                if (!toggleBtn || !drawer) return;
                toggleBtn.setAttribute('aria-expanded', 'true');
                drawer.classList.remove('hidden');
                drawer.classList.add('flex');
                hamburgerIcon.classList.add('hidden');
                closeIcon.classList.remove('hidden');
            }

            if (toggleBtn && drawer) {
                toggleBtn.addEventListener('click', function () {
                    const isExpanded = toggleBtn.getAttribute('aria-expanded') === 'true';
                    if (isExpanded) {
                        closeDrawer();
                    } else {
                        openDrawer();
                    }
                });

                // Tutup drawer secara otomatis saat link navigasi di dalam drawer diklik
                const drawerLinks = drawer.querySelectorAll('a');
                drawerLinks.forEach(function (link) {
                    link.addEventListener('click', closeDrawer);
                });
            }
        });
    </script>
</body>
</html>
