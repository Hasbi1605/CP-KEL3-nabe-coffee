@props(['shape'])

{{-- Stiker hiasan: sudutnya terkelupas saat disentuh dan bisa ditarik. Bagian belakang
     memakai siluet yang sama, jadi lipatannya mengikuti bentuk stiker. --}}
@php
    $outline = [
        'round' => '<circle cx="100" cy="100" r="92" />',
        'cup' => '<path d="M52 44h96l-12 128q-1 12-13 12H77q-12 0-13-12Z" stroke-width="26" stroke-linejoin="round" stroke="currentColor" /><path d="M112 40 128 8" stroke-width="30" stroke-linecap="round" stroke="currentColor" />',
        'domes' => '<circle cx="100" cy="100" r="92" />',
        'note' => '<rect x="8" y="50" width="184" height="100" rx="26" />',
    ][$shape];
@endphp

<div data-sticker {{ $attributes->class('sticker') }} aria-hidden="true">
    <svg viewBox="0 0 200 200" class="sticker-front">
        <g class="text-cream" fill="currentColor">{!! $outline !!}</g>
        @switch($shape)
            @case('round')
                <circle cx="100" cy="100" r="82" class="fill-lime" />
                <path id="sticker-ring" d="M100 100m-65 0a65 65 0 1 1 130 0a65 65 0 1 1 -130 0" fill="none" />
                <text class="fill-primary-dark font-sans text-[13.5px] font-bold"><textPath href="#sticker-ring" textLength="398">YOUR EVERYDAY HAPPY PLACE · NABE COFFEE · </textPath></text>
                <text x="100" y="99" text-anchor="middle" class="fill-primary-dark font-display text-[40px] font-bold">GOOD</text>
                <text x="100" y="131" text-anchor="middle" class="fill-primary-dark font-display text-[40px] font-bold">TIMES!</text>
                @break
            @case('cup')
                <path d="M112 44 128 8" class="stroke-red" stroke-width="8" stroke-linecap="round" />
                <path d="M54 58h92l-11 114q-1 10-11 10H76q-10 0-11-10Z" class="fill-orange" />
                <path d="M54 58h92l-3 34q-22 14-43 2t-43 4Z" class="fill-cream" />
                <rect x="44" y="42" width="112" height="16" rx="8" class="fill-primary" />
                <g transform="translate(76 112) scale(.1)" class="fill-primary-dark"><path d="M7 257a113 113 0 0 1 226 0Q120 282 7 257ZM127 119a113 113 0 0 1 226 0Q240 144 127 119ZM247 257a113 113 0 0 1 226 0Q360 282 247 257Z" /></g>
                @break
            @case('domes')
                <g transform="translate(36 58) scale(.267)" class="fill-primary"><path d="M7 257a113 113 0 0 1 226 0Q120 282 7 257ZM127 119a113 113 0 0 1 226 0Q240 144 127 119ZM247 257a113 113 0 0 1 226 0Q360 282 247 257Z" /></g>
                @break
            @case('note')
                <rect x="16" y="58" width="168" height="84" rx="19" class="fill-gold" />
                <text x="100" y="115" text-anchor="middle" class="fill-primary-dark font-hand text-[44px]" transform="rotate(-4 100 100)">satu lagi?</text>
                @break
        @endswitch
    </svg>
    <svg viewBox="0 0 200 200" class="sticker-back text-soft" fill="currentColor">{!! $outline !!}</svg>
</div>
