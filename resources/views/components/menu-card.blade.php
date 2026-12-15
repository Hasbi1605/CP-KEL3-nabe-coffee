@props(['menu'])

@php
    $imageUrl = $menu['image_url'] ?? \App\Models\Menu::resolvePhotoUrl($menu['image'] ?? null);
    $branchLabel = $menu['branch_label'] ?? null;
@endphp

<article class="menu-card" data-menu-card data-category="{{ $menu['category'] }}" data-price="{{ $menu['price'] }}">
    <div class="relative aspect-4/3 overflow-hidden bg-white">
        @if ($imageUrl)
            {{-- Foto menu resmi adalah foto studio latar putih; object-contain
                 mencegah foto potret (mis. Cassava, Cheese Tea) terpotong. --}}
            <img
                src="{{ $imageUrl }}"
                alt="{{ $menu['name'] }}"
                class="size-full bg-white object-contain p-2"
                loading="lazy"
            >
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

        <div class="absolute left-3 top-3 flex flex-wrap gap-2">
            @if ($menu['best_seller'])
                <span class="rounded bg-gold px-2.5 py-1 text-[10px] font-bold tracking-wider text-gold-ink">Terlaris</span>
            @endif

            @if ($menu['promo'])
                <span class="rounded bg-blush px-2.5 py-1 text-[10px] font-bold tracking-wider text-blush-ink">Promo</span>
            @endif
        </div>
    </div>

    <div class="flex flex-1 flex-col items-start p-5">
        <div class="flex w-full items-center justify-between gap-2">
            <p class="text-[10px] font-bold tracking-wider text-primary">{{ $menu['category'] }}</p>
            @if ($branchLabel)
                <span class="text-[10px] font-medium text-muted">{{ $branchLabel }}</span>
            @endif
        </div>
        <h3 class="mt-2 text-xl font-bold text-ink">{{ $menu['name'] }}</h3>
        <p class="mt-2 text-sm leading-6 text-muted">{{ $menu['description'] }}</p>
        @if (! empty($menu['variant']))
            <p class="mt-2 text-[13px] font-medium leading-6 text-ink">Pilihan varian: {{ $menu['variant'] }}</p>
        @endif
        <strong class="mt-5 text-base text-ink">Rp{{ number_format($menu['price'], 0, ',', '.') }}</strong>

        <button
            type="button"
            class="menu-detail-trigger mt-5 inline-flex min-h-11 items-center justify-center rounded-[5px] bg-primary px-5 text-[13px] font-bold text-white hover:brightness-95"
            data-menu-detail
            data-name="{{ $menu['name'] }}"
            data-category="{{ $menu['category'] }}"
            data-description="{{ $menu['description'] }}"
            data-variant="{{ $menu['variant'] ?? '' }}"
            data-price="Rp{{ number_format($menu['price'], 0, ',', '.') }}"
            data-image="{{ $imageUrl ?? '' }}"
            data-branch-id="{{ $menu['branch_id'] ?? '' }}"
            data-best-seller="{{ $menu['best_seller'] ? 'Terlaris' : '' }}"
            data-promo="{{ $menu['promo'] ? 'Promo' : '' }}"
        >
            Lihat detail
        </button>
    </div>
</article>
