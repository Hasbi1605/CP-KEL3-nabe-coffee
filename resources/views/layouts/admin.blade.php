{{--
    Layout admin Nabe Coffee.

    Identitas pengguna ($role, $userName, $branchName, $initials) diisi oleh
    AdminLayoutComposer langsung dari akun yang sedang login.
--}}
@php
    $role = $role ?? 'branch';
    $userName = $userName ?? 'Pengguna';
    $branchName = $branchName ?? '-';
    $initials = $initials ?? 'PG';

    // Ikon SVG garis (stroke 1.75), isi di dalam <svg>
    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
        'cabang' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'menu' => '<path d="M18 8h1a4 4 0 0 1 0 8h-1"/><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/>',
        'kuota' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'tutup' => '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
        'cms' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'analitik' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'reservasi' => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'pembayaran' => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'pengguna' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'notifikasi' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'bot-wa' => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
        'kerjasama' => '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22 6 12 13 2 6"/>',
        'karier' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
    ];

    $dashboard = ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.dashboard', 'active' => ['admin.dashboard']];
    $karier = ['label' => 'Karier', 'icon' => 'karier', 'route' => 'admin.openings.index', 'active' => ['admin.openings.*', 'admin.applications.*']];
    $kerjaSama = ['label' => $role === 'owner' ? 'Kerja Sama' : 'Proposal', 'icon' => 'kerjasama', 'route' => 'admin.inquiries.index', 'active' => ['admin.inquiries.*']];
    $menu = ['label' => 'Menu', 'icon' => 'menu', 'route' => 'admin.menus.index', 'active' => ['admin.menus.*']];
    $reservasi = ['label' => 'Reservasi', 'icon' => 'reservasi', 'route' => 'admin.reservations.index', 'active' => ['admin.reservations.*']];
    $tutup = ['label' => 'Tutup cabang', 'icon' => 'tutup', 'route' => 'admin.closures.index', 'active' => ['admin.closures.*']];
    $log = ['label' => 'Log Notifikasi', 'icon' => 'notifikasi', 'route' => 'admin.notifications.index', 'active' => ['admin.notifications.*']];

    // Dikelompokkan menurut seberapa sering dipakai: pekerjaan harian, isi website, lalu pengaturan.
    $menuGroups = $role === 'owner'
        ? [
            'Harian' => [
                $dashboard,
                $reservasi,
                ['label' => 'Kuota', 'icon' => 'kuota', 'route' => 'admin.capacity-slots.index', 'active' => ['admin.capacity-slots.*']],
                $tutup,
                $kerjaSama,
                $karier,
            ],
            'Isi website' => [
                $menu,
                ['label' => 'Promo & Teks', 'icon' => 'cms', 'route' => 'admin.promotions.index', 'active' => ['admin.promotions.*', 'admin.homepage-content.*']],
                ['label' => 'Cabang', 'icon' => 'cabang', 'route' => 'admin.branches.index', 'active' => ['admin.branches.*']],
            ],
            'Laporan & pengaturan' => [
                ['label' => 'Analitik', 'icon' => 'analitik', 'route' => 'admin.analytics', 'active' => ['admin.analytics']],
                ['label' => 'Pembayaran', 'icon' => 'pembayaran', 'route' => 'admin.payment-settings.edit', 'active' => ['admin.payment-settings.*']],
                ['label' => 'Bot WhatsApp', 'icon' => 'bot-wa', 'route' => 'admin.whatsapp-bot.index', 'active' => ['admin.whatsapp-bot.*']],
                $log,
                ['label' => 'Pengguna', 'icon' => 'pengguna', 'route' => 'admin.users.index', 'active' => ['admin.users.*']],
            ],
        ]
        : [
            'Harian' => [
                $dashboard,
                $reservasi,
                $menu,
                $tutup,
                $kerjaSama,
                $log,
            ],
        ];
    $navCounts = $navCounts ?? [];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dashboard') · Admin Nabe Coffee</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('images/brand/favicon-64.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-app min-h-screen">
<div class="flex min-h-screen">

    {{-- Latar gelap saat sidebar terbuka di HP --}}
    <div id="admin-backdrop" class="fixed inset-0 z-30 hidden bg-ink/40 lg:hidden"></div>

    {{-- Sidebar --}}
    <aside id="admin-sidebar"
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-line bg-white transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
        <div class="flex items-center justify-between px-5 pb-3 pt-5">
            <a href="{{ url('/') }}" aria-label="Nabe Coffee, ke website">
                <img src="{{ asset('images/brand/logo-nabe-160.png') }}" alt="Nabe Coffee" class="h-14 w-auto">
            </a>
            <button type="button" id="sidebar-close" aria-label="Tutup menu"
                    class="-mr-5 grid h-14 w-14 shrink-0 place-items-center rounded-[5px] text-ink hover:bg-soft lg:hidden">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        {{-- Identitas user untuk layar kecil (di layar lebar ada di topbar) --}}
        <div class="mx-3 mb-3 rounded-[5px] border border-line bg-cream px-3 py-2.5 sm:hidden">
            <p class="text-sm font-bold leading-tight text-ink">{{ $userName }}</p>
            <p class="text-[13px] leading-tight text-muted">{{ $branchName }}</p>
        </div>

        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 pb-4" aria-label="Menu admin">
            @foreach ($menuGroups as $group => $menuItems)
                @if (count($menuGroups) > 1)
                    <p class="px-3 pb-1 pt-4 text-[13px] text-muted first:pt-1">{{ $group }}</p>
                @endif
                @foreach ($menuItems as $item)
                    @php($sedangAktif = request()->routeIs(...$item['active']))
                    <a href="{{ route($item['route']) }}"
                       @if ($sedangAktif) aria-current="page" @endif
                       class="nav-item">
                        <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$item['icon']] !!}</svg>
                        {{ $item['label'] }}
                        @if (($navCounts[$item['icon']] ?? 0) > 0)
                            <span class="nav-count">{{ $navCounts[$item['icon']] }}<span class="sr-only"> menunggu</span></span>
                        @endif
                    </a>
                @endforeach
            @endforeach
        </nav>

        <div class="border-t border-line p-4">
            <a href="{{ route('admin.account.edit') }}" class="mb-2 block text-sm font-bold text-primary hover:underline" @if (request()->routeIs('admin.account.*')) aria-current="page" @endif>Akun saya</a>
            <a href="{{ url('/') }}" class="block text-sm font-bold text-primary hover:underline">Lihat website</a>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button type="submit"
                        class="flex w-full items-center gap-3 rounded-[5px] border border-line bg-cream px-3 py-2 text-sm font-bold text-blush-ink transition-colors hover:border-red/40 hover:bg-blush">
                    <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['logout'] !!}</svg>
                    Keluar
                </button>
            </form>
        </div>
    </aside>

    {{-- Area utama --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-line bg-cream px-5 py-3.5 lg:px-8">
            <button type="button" id="sidebar-open" aria-expanded="false" aria-controls="admin-sidebar" aria-label="Buka menu"
                    class="rounded-[5px] border border-line bg-white p-2 text-ink hover:bg-soft lg:hidden">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>

            <h1 class="min-w-0 flex-1 truncate text-3xl sm:text-4xl">@yield('page_title', 'Dashboard')</h1>

            <a href="{{ route('admin.account.edit') }}" title="Akun saya" class="flex items-center gap-3">
                <div class="sr-only text-right sm:not-sr-only sm:block">
                    <p class="text-sm font-bold leading-tight text-ink">{{ $userName }}</p>
                    <p class="text-[13px] leading-tight text-muted">{{ $branchName }}</p>
                </div>
                <span class="grid h-10 w-10 place-items-center rounded-full bg-primary text-xs font-bold text-white" title="{{ $userName }}, {{ $branchName }}" aria-hidden="true">{{ $initials }}</span>
            </a>
        </header>

        <main class="flex-1 px-5 py-6 lg:px-8">
            {{-- Pesan sukses/error dari CRUD (PR #61) dan ringkasan error validasi --}}
            @if (session('success'))
                <p class="admin-toast" role="status" data-toast>{{ session('success') }}</p>
            @endif
            @if (session('status'))
                <p class="admin-toast" role="status" data-toast>{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p class="mb-4 rounded-[5px] border border-red/30 bg-blush px-4 py-3 text-sm text-blush-ink" role="alert">{{ session('error') }}</p>
            @endif
            @if (session('affected_reservations'))
                @include('admin.partials.affected-reservations', ['notice' => session('affected_reservations')])
            @endif
            @if ($errors->any() && $__env->hasSection('inline_errors'))
                {{-- Halaman yang sudah menempelkan error di tiap field (#67) cukup diberi ringkasan singkat. --}}
                <p class="mb-4 rounded-[5px] border border-red/30 bg-blush px-4 py-3 text-[13px] text-blush-ink" role="alert">
                    Ada {{ count($errors->all()) }} isian yang perlu diperbaiki. Periksa field bertanda merah di bawah.
                </p>
            @elseif ($errors->any())
                <div class="mb-4 rounded-[5px] border border-red/30 bg-blush px-4 py-3 text-sm text-blush-ink" role="alert">
                    <p class="font-bold">Terjadi kesalahan validasi:</p>
                    <ul class="mt-1 list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<script>
    (function () {
        var sidebar = document.getElementById('admin-sidebar');
        var backdrop = document.getElementById('admin-backdrop');
        var opener = document.getElementById('sidebar-open');
        var closer = document.getElementById('sidebar-close');
        var desktop = window.matchMedia('(min-width: 1024px)');
        var open = false;

        // Di HP, sidebar yang tertutup dikeluarkan dari urutan fokus keyboard (inert).
        // Di desktop sidebar selalu tampil, jadi tidak boleh inert.
        function render() {
            var drawerOpen = open && !desktop.matches;
            sidebar.classList.toggle('-translate-x-full', !open);
            backdrop.classList.toggle('hidden', !drawerOpen);
            sidebar.inert = !desktop.matches && !open;
            opener.setAttribute('aria-expanded', drawerOpen ? 'true' : 'false');
        }

        function setOpen(value) {
            var wasOpen = open;
            open = value;
            render();
            if (value) {
                closer.focus();
            } else if (wasOpen) {
                opener.focus(); // balikin fokus ke tombol pembuka
            }
        }

        opener.addEventListener('click', function () { setOpen(true); });
        closer.addEventListener('click', function () { setOpen(false); });
        backdrop.addEventListener('click', function () { setOpen(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && open) { setOpen(false); }
        });
        desktop.addEventListener('change', function () {
            if (desktop.matches) { open = false; }
            render();
        });

        render();
    })();
</script>
</body>
</html>
