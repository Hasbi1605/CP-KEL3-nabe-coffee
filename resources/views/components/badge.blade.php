@props([
    'variant' => 'pending',
])

@php
    $variants = [
        'pending' => 'bg-gold text-gold-ink',
        'gold' => 'bg-gold text-gold-ink',
        'terlaris' => 'bg-gold text-gold-ink',
        'confirmed' => 'bg-sage text-sage-ink',
        'sage' => 'bg-sage text-sage-ink',
        'terkirim' => 'bg-sage text-sage-ink',
        'rescheduled' => 'bg-sky text-primary-dark',
        'sky' => 'bg-sky text-primary-dark',
        'canceled' => 'bg-blush text-blush-ink',
        'grey' => 'bg-grey text-grey-ink',
        'completed' => 'bg-primary text-white',
        'charcoal' => 'bg-charcoal text-white',
        'promo' => 'bg-blush text-blush-ink',
        'blush' => 'bg-blush text-blush-ink',
        'gagal' => 'bg-blush text-blush-ink',
        'primary' => 'bg-primary text-white',
        'priority' => 'gap-1 bg-white text-blush-ink ring-1 ring-inset ring-red',
        'lime' => 'bg-lime text-primary-dark',
    ];

    $classes = 'inline-flex items-center px-2.5 py-1 rounded-[4px] font-sans font-bold text-[10px] uppercase tracking-wider leading-none ' . ($variants[strtolower($variant)] ?? $variants['pending']);
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    @if ($variant === 'priority')
        <svg viewBox="0 0 24 24" class="size-3 shrink-0" fill="currentColor" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z" /></svg>
    @endif
    {{ $slot }}
</span>

