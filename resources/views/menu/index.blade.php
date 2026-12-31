@extends('layouts.app')

@section('title', 'Menu & Harga Nabe Coffee Jogja — Katalog Lengkap')
@section('description', 'Daftar menu dan harga lengkap Nabe Coffee Yogyakarta: kopi signature Eskopsu, non-kopi, makanan berat, dan camilan di 4 cabang Jogja.')
@section('canonical', route('menu.index'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    @php
        // Satu wakil per kategori supaya isi menu langsung terbayang.
        $lineup = collect($menus)->whereNotNull('cutout_url')->groupBy('category')->map->first()->take(4)->values();
    @endphp

    <section class="menu-top">
        <div>
            <p class="eyebrow mb-2 text-primary">Katalog Menu &amp; Harga Nabe Coffee Jogja</p>
            <h1>GOOD MOOD, GREAT MENU.</h1>
        </div>
        @if ($lineup->isNotEmpty())
            <div class="menu-lineup" aria-hidden="true">
                @foreach ($lineup as $menu)
                    <x-photo :src="$menu['cutout_url']" sizes="(min-width: 48rem) 190px, 30vw" alt="" width="800" height="800" style="--i: {{ $loop->index }}" />
                @endforeach
            </div>
        @endif
    </section>

    <section class="menu-section">
        <form id="menu-filters" method="GET" action="{{ route('menu.index') }}" class="grid gap-3 grid-cols-2 lg:grid-cols-[1fr_1.25fr_220px_auto]">
            <input type="hidden" name="category" value="{{ $filters['category'] ?? '' }}">
            <label class="flex min-w-0 flex-col gap-2 text-[11px] font-bold tracking-wider text-ink">
                <span>Pilih cabang</span>
                <select id="branch_id" name="branch_id" class="w-full h-[46px] rounded-[5px] border border-line bg-white px-3 text-sm font-normal text-ink" aria-label="Pilih cabang">
                    <option value="">Semua cabang</option>
                    @foreach ($branchModels as $branch)
                        <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>{{ Str::after($branch->name, 'Nabe Coffee ') }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex min-w-0 flex-col gap-2 text-[11px] font-bold tracking-wider text-ink">
                <span>Cari menu</span>
                <input id="menu-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" type="search" placeholder="Cari menu, misal latte" class="w-full h-[46px] rounded-[5px] border border-line bg-white px-3 text-sm font-normal text-ink placeholder:text-muted">
            </label>
            <label class="flex min-w-0 flex-col gap-2 text-[11px] font-bold tracking-wider text-ink">
                <span>Rentang harga</span>
                <select id="menu-price-filter" name="max_price" class="w-full h-[46px] rounded-[5px] border border-line bg-white px-3 text-sm font-normal text-ink">
                    <option value="">Semua harga</option>
                    @foreach ([20000 => 'Sampai Rp20.000', 25000 => 'Sampai Rp25.000', 30000 => 'Sampai Rp30.000', 40000 => 'Sampai Rp40.000', 50000 => 'Sampai Rp50.000'] as $price => $label)
                        <option value="{{ $price }}" @selected(($filters['max_price'] ?? null) == $price)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-end">
                <button type="submit" class="inline-flex h-[46px] items-center justify-center rounded-[5px] bg-primary px-5 text-[13px] font-bold text-white hover:brightness-95 max-lg:w-full max-sm:px-2">Terapkan Filter</button>
            </div>
        </form>

        <div class="menu-bar">
        <nav class="mt-3 flex gap-2 overflow-x-auto py-2" aria-label="Kategori menu">
            @foreach (['' => 'Semua'] + $categories as $value => $label)
                <a data-category-filter="{{ $value }}"
                   href="{{ route('menu.index', array_filter([...$filters, 'category' => $value], 'filled')) }}"
                   class="menu-category-tab shrink-0 rounded-[5px] border border-line px-4 py-3 text-xs font-bold"
                   @if (($filters['category'] ?? '') === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        </div>

        <div class="flex items-center justify-between border-b border-line text-sm">
            <p><span role="status" id="menu-count">{{ count($menus) }} menu ditemukan</span></p>
            <a class="py-3 font-bold text-primary hover:underline" href="{{ route('menu.index') }}">Reset filter</a>
        </div>

        <div id="menu-results">
            @fragment('results')
            @php
                // Kategori mengikuti urutan tombolnya, jadi minuman dan makanan tidak tercampur.
                $menuGroups = collect($categories)->mapWithKeys(fn ($label) => [$label => collect($menus)->where('category', $label)])->filter->isNotEmpty();
            @endphp
            <div id="menu-grid" class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 xl:grid-cols-4">
                @foreach ($menuGroups as $category => $group)
                    @if ($menuGroups->count() > 1)
                        <h2 class="menu-group">{{ $category }}</h2>
                    @endif
                    @foreach ($group as $menu)
                    <x-menu-card :menu="$menu" :branch-total="count($branchModels)" />
                    @endforeach
                @endforeach
            </div>

            <div id="menu-empty-state" class="{{ empty($menus) ? '' : 'hidden' }} mt-6 rounded-[5px] border border-line bg-white p-8 text-center">
                <h3 class="text-xl font-bold">Menu belum tersedia</h3>
                <p class="mx-auto mt-3 max-w-md text-sm leading-7 text-muted">Belum ada menu yang sesuai filter. Coba kategori atau rentang harga lain.</p>
            </div>
            @endfragment
        </div>
    </section>

    <dialog id="menu-detail-modal" aria-labelledby="menu-modal-name" class="w-full md:w-[min(92vw,760px)] border-0 bg-transparent p-0 backdrop:bg-ink/60">
        <div class="relative grid overflow-hidden rounded-[5px] bg-white sm:grid-cols-2">
            <div class="menu-step">
                <button type="button" data-modal-step="-1" aria-label="Menu sebelumnya">←</button>
                <button type="button" data-modal-step="1" aria-label="Menu berikutnya">→</button>
            </div>
            <button type="button" class="absolute right-3 top-3 z-10 grid size-11 place-items-center rounded-full bg-white text-xl text-ink hover:bg-soft" data-modal-close aria-label="Tutup detail menu">×</button>
            <div class="menu-stage h-[min(32dvh,250px)] sm:h-full" data-modal-stage>
                <img id="menu-modal-image" alt="" class="menu-photo hidden">
            </div>
            <div id="menu-modal-image-fallback" class="grid h-[min(32dvh,250px)] w-full place-items-center bg-soft sm:aspect-auto sm:h-full" aria-hidden="true">
                <img src="{{ asset('images/brand/logo-nabe-480.png') }}" alt="" loading="lazy" class="h-16 w-auto opacity-70">
            </div>
            <div class="p-5 sm:p-9 bg-cream">
                <div id="menu-modal-badges" class="flex flex-wrap gap-2"></div>
                <p id="menu-modal-category" class="mt-3 text-[11px] font-bold tracking-wider text-primary"></p>
                <h2 id="menu-modal-name" class="mt-2 text-[42px]">Detail menu</h2>
                <p id="menu-modal-description" class="mt-3 text-sm leading-7 text-muted"></p>
                <div id="menu-modal-price" class="mt-4"></div>
                <p class="mt-4 border-t border-line pt-4 text-[13px] leading-6">
                    <strong class="block">Tersedia di</strong>
                    <span id="menu-modal-branches"></span>
                </p>
                <a
                    id="menu-modal-reserve-link"
                    data-base-url="{{ route('reservation.create') }}"
                    href="{{ route('reservation.create', array_filter(['branch' => $filters['branch_id'] ?? null])) }}"
                    class="mt-5 inline-flex w-full min-h-11 items-center justify-center gap-1.5 rounded-[5px] bg-primary px-5 text-[13px] font-bold text-white hover:brightness-95"
                >
                    <span>Pesan lewat Reservasi</span>
                    <span aria-hidden="true">&nearr;</span>
                </a>
                <p class="mt-3 text-xs leading-5 text-muted">Pilih menu ini di langkah Pre-Order pada formulir reservasi.</p>
            </div>
        </div>
    </dialog>
@endsection
