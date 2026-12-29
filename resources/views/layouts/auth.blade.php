<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', $title ?? 'Autentikasi Admin — Nabe Coffee')</title>

    <!-- Favicon -->
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('images/brand/favicon-64.png') }}">

    <!-- Vite Assets -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-cream text-ink font-sans antialiased min-h-screen selection:bg-lime selection:text-primary-dark">
    <main class="min-h-screen grid grid-cols-1 lg:grid-cols-[1.1fr_1fr] relative">
        <!-- Back Link to Public Website -->
        <a
            href="{{ url('/') }}"
            class="absolute top-4 left-4 lg:top-8 lg:left-10 z-20 text-white/90 hover:text-white text-[12px] font-bold tracking-wider uppercase inline-flex items-center gap-2 transition-colors duration-150 drop-shadow-sm focus:ring-2 focus:ring-lime rounded-[3px] px-2 py-1"
        >
            <span>&larr;</span>
            <span>Kembali ke Website</span>
        </a>

        <!-- Left Side: Brand Story with Grid Pattern -->
        <div class="grid-pattern text-white px-6 pt-16 pb-7 lg:px-[10%] lg:py-[100px] flex flex-col justify-between lg:min-h-screen relative overflow-hidden">
            <div>
                <!-- Logo -->
                <div class="max-lg:hidden lg:mb-16">
                    <a href="{{ url('/') }}" class="inline-flex items-center px-4 py-2.5 rounded-[5px] bg-cream border border-line shadow-sm transition-transform hover:scale-105">
                        <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="Nabe Coffee" class="h-9 lg:h-11 w-auto object-contain" />
                    </a>
                </div>

                <!-- Eyebrow -->
                <span class="eyebrow text-lime mb-2 lg:mb-4">
                    NABE / BEHIND THE COUNTER
                </span>

                <!-- Title Heading -->
                <h1 class="text-white text-4xl sm:text-5xl lg:text-[85px] font-display font-bold uppercase leading-[0.93] tracking-tight lg:mb-6">
                    GOOD DAYS.<br class="max-lg:hidden" />
                    WELL PLANNED.
                </h1>

                <!-- Description -->
                <p class="max-lg:hidden text-white/80 text-[14px] leading-relaxed max-w-[380px]">
                    Empat cabang, satu ruang terpusat untuk mengelola reservasi kuota, menu, dan operasional harian kafe.
                </p>
            </div>

            <!-- Footer Note / Warning -->
            <div class="max-lg:hidden mt-12 pt-6 border-t border-white/15">
                <span class="text-[10px] sm:text-[11px] text-white/70 tracking-wider uppercase block">
                    Area resmi manajemen &middot; Akses terbatas untuk Owner &amp; Admin Cabang
                </span>
            </div>
        </div>

        <!-- Right Side: Form Container -->
        <div class="flex items-center justify-center bg-cream px-6 py-9 lg:px-[15%] lg:py-[70px]">
            <div class="w-full max-w-[460px]">
                @isset($slot)
                    {{ $slot }}
                @else
                    @yield('content')
                @endisset
            </div>
        </div>
    </main>
</body>
</html>

