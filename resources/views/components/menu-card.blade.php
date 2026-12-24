@props(['menu', 'showPromo' => true, 'branchTotal' => null])

@php
    $imageUrl = $menu['image_url'] ?? \App\Models\Menu::resolvePhotoUrl($menu['image'] ?? null);
    $cutoutUrl = $menu['cutout_url'] ?? null;
    $branchLabel = $menu['branch_label'] ?? $menu['branch_name'] ?? null;
@endphp

<article class="menu-card relative" data-menu-card="{{ $menu['name'] }}|{{ $menu['price'] }}" data-category="{{ $menu['category'] }}" data-price="{{ $menu['price'] }}">
    <div class="menu-stage">
        @if ($imageUrl)
            {{-- Unggahan admin belum tentu tanpa latar; latar putihnya dilebur ke warna panggung lewat CSS. --}}
            <div class="menu-float">
                <x-photo
                    :src="$cutoutUrl ?? $imageUrl"
                    sizes="(min-width: 64rem) 292px, 45vw"
                    alt="{{ $menu['name'] }}"
                    width="800"
                    height="800"
                    :class="$cutoutUrl ? 'menu-photo is-cutout' : 'menu-photo'"
                    loading="lazy"
                    decoding="async"
                />
            </div>
        @else
            <div class="grid size-full place-items-center" aria-hidden="true">
                <img
                    src="{{ asset('images/brand/logo-nabe-160.png') }}"
                    alt=""
                    class="h-14 w-auto opacity-70"
                    loading="lazy"
                >
            </div>
        @endif

        <div class="absolute left-1 top-1 flex flex-wrap gap-0.5 md:left-3 md:top-3 md:gap-2">
            @if ($menu['best_seller'])
                <span class="rounded bg-gold px-1 py-0.5 md:px-2.5 md:py-1 text-[10px] font-bold tracking-wider text-gold-ink">Terlaris</span>
            @endif

            @if ($menu['promo'] && $showPromo)
                <span class="rounded bg-blush px-1 py-0.5 md:px-2.5 md:py-1 text-[10px] font-bold tracking-wider text-blush-ink">Promo</span>
            @endif
        </div>
    </div>

    <div class="flex flex-1 flex-col items-start border-t border-soft p-3 sm:p-5">
        <div class="card-heading flex w-full flex-wrap md:items-center justify-between gap-1">
            <p class="text-[10px] font-bold tracking-wider text-primary">{{ $menu['category'] }}</p>
            {{-- Ketersediaan hanya disebut kalau menunya tidak ada di semua cabang. --}}
            @if ($branchLabel && count($menu['branch_names'] ?? []) !== $branchTotal)
                <span class="text-[11px] font-medium text-muted">{{ $branchLabel }}</span>
            @endif
        </div>
        <h3 class="mt-2 text-base leading-tight sm:text-xl font-bold text-ink">{{ $menu['name'] }}</h3>
        <p class="mt-2 text-sm leading-6 text-muted card-extra">{{ $menu['description'] }}</p>
        @if (! empty($menu['variant']))
            <p class="mt-2 text-[13px] font-medium leading-6 text-ink card-extra">Pilihan varian: {{ $menu['variant'] }}</p>
        @endif
        <strong class="mt-auto pt-3 text-sm sm:text-base text-ink">Rp{{ number_format($menu['price'], 0, ',', '.') }}</strong>

        <noscript>
            <a class="py-3 text-sm font-bold text-primary" href="{{ route('reservation.create', array_filter(['branch' => $menu['branch_id'] ?? null])) }}">Pesan lewat Reservasi</a>
        </noscript>
        <button
            type="button"
            class="menu-detail-trigger mt-2 flex min-h-11 w-full items-center justify-between border-t border-line text-[13px] font-bold text-primary after:absolute after:inset-0 cursor-pointer"
            aria-label="Lihat detail {{ $menu['name'] }}"
            aria-haspopup="dialog"
            data-branches="{{ implode(' · ', $menu['branch_names'] ?? [$branchLabel]) }}"
            data-menu-detail
            data-name="{{ $menu['name'] }}"
            data-category="{{ $menu['category'] }}"
            data-description="{{ $menu['description'] }}"
            data-variant="{{ $menu['variant'] ?? '' }}"
            data-price="Rp{{ number_format($menu['price'], 0, ',', '.') }}"
            data-image="{{ $cutoutUrl ?? $imageUrl ?? '' }}"
            data-cutout="{{ $cutoutUrl ? '1' : '' }}"
            data-branch-id="{{ $menu['branch_id'] ?? '' }}"
            data-best-seller="{{ $menu['best_seller'] ? 'Terlaris' : '' }}"
            data-promo="{{ $menu['promo'] ? 'Promo' : '' }}"
        >
            Lihat detail <span aria-hidden="true">↗</span>
        </button>
    </div>
</article>
