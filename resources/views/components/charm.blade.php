@props(['shape'])

{{-- Gantungan akrilik 3D: siluet polos di tengah dan di balik tiap gambar memberinya ketebalan.
     Yang tergambar selalu tiga lapis saja. Hiasan, digerakkan oleh resources/js/motion/charms.js. --}}
@php
    $domes = '<path d="M7 257a113 113 0 0 1 226 0Q120 282 7 257ZM127 119a113 113 0 0 1 226 0Q240 144 127 119ZM247 257a113 113 0 0 1 226 0Q360 282 247 257Z" />';
    $scallop = collect(range(0, 11))->map(fn (int $i): string => sprintf('<circle cx="%.1f" cy="%.1f" r="25" />', 100 + 71 * cos($i * M_PI / 6), 100 + 71 * sin($i * M_PI / 6)))->implode('');

    // Siluet, warna tepi, jari-jari tabrakan, dan jarak pusat ke alas (bagian dari ukuran penuh).
    [$outline, $edge, $radius, $foot] = [
        'coin' => ['<circle cx="100" cy="100" r="96" />', 'primary-dark', .48, .48],
        'cup' => ['<path d="M44 52h112l-13 132q-1 10-11 10H68q-10 0-11-10Z" stroke="currentColor" stroke-width="10" stroke-linejoin="round" /><rect x="32" y="36" width="136" height="24" rx="12" /><path d="M112 44 126 8" stroke="currentColor" stroke-width="16" stroke-linecap="round" />', 'primary-dark', .42, .49],
        'domes' => ['<g transform="translate(4 30) scale(.4)" stroke="currentColor" stroke-width="66" stroke-linejoin="round">'.$domes.'</g>', 'primary', .45, .32],
        'buddy' => ['<path d="M8 146a92 92 0 0 1 184 0q0 12-12 12H20q-12 0-12-12Z" />', 'red', .44, .29],
        'badge' => ['<circle cx="100" cy="100" r="74" />'.$scallop, 'gold-ink', .48, .48],
        'bean' => ['<ellipse cx="100" cy="100" rx="66" ry="92" transform="rotate(38 100 100)" />', 'ink', .42, .42],
    ][$shape];
    $shine = 'charm-shine-'.$shape;
@endphp

<div data-charm data-radius="{{ $radius }}" data-foot="{{ $foot }}" class="charm" style="--edge: var(--color-{{ $edge }})">
    <div class="charm-body">
        <svg viewBox="0 0 200 200" fill="currentColor" class="charm-edge is-middle">{!! $outline !!}</svg>
        @foreach (['front', 'back'] as $side)
            <svg viewBox="0 0 200 200" fill="currentColor" class="charm-edge is-{{ $side }}">{!! $outline !!}</svg>
            <svg viewBox="0 0 200 200" class="charm-{{ $side }}">
                @switch($shape)
                    @case('coin')
                        <circle cx="100" cy="100" r="96" class="fill-lime" />
                        <circle cx="100" cy="100" r="89" fill="none" class="stroke-primary-dark" stroke-width="2" />
                        @if ($side === 'front')
                            <path id="charm-ring" d="M100 100m-70 0a70 70 0 1 1 140 0a70 70 0 1 1 -140 0" fill="none" />
                            <text class="fill-primary-dark font-sans text-[14.5px] font-bold"><textPath href="#charm-ring" textLength="430">YOUR EVERYDAY HAPPY PLACE · NABE COFFEE · </textPath></text>
                            <text x="100" y="98" text-anchor="middle" class="fill-primary-dark font-display text-[44px] font-bold">GOOD</text>
                            <text x="100" y="134" text-anchor="middle" class="fill-primary-dark font-display text-[44px] font-bold">TIMES!</text>
                        @else
                            <g transform="translate(36 58) scale(.267)" class="fill-primary-dark">{!! $domes !!}</g>
                        @endif
                        @break
                    @case('cup')
                        <path d="M112 44 126 8" class="stroke-red" stroke-width="13" stroke-linecap="round" />
                        <path d="M44 52h112l-13 132q-1 10-11 10H68q-10 0-11-10Z" class="fill-orange stroke-orange" stroke-width="7" stroke-linejoin="round" />
                        <path d="M44 56h112l-4 40q-26 17-52 2t-52 5Z" class="fill-cream" />
                        <rect x="32" y="36" width="136" height="24" rx="12" class="fill-primary" />
                        @if ($side === 'front')
                            <g transform="translate(64 116) scale(.15)" class="fill-primary-dark">{!! $domes !!}</g>
                        @else
                            <text x="100" y="152" text-anchor="middle" class="fill-primary-dark font-hand text-[40px]">nabe</text>
                        @endif
                        @break
                    @case('domes')
                        <g transform="translate(4 30) scale(.4)" class="stroke-cream fill-cream" stroke-width="62" stroke-linejoin="round">{!! $domes !!}</g>
                        <g transform="translate(4 30) scale(.4)" class="fill-primary">{!! $domes !!}</g>
                        @break
                    @case('buddy')
                        <path d="M8 146a92 92 0 0 1 184 0q0 12-12 12H20q-12 0-12-12Z" class="fill-orange" />
                        @if ($side === 'front')
                            <ellipse cx="74" cy="112" rx="8" ry="12" class="fill-ink" /><ellipse cx="126" cy="112" rx="8" ry="12" class="fill-ink" />
                            <path d="M84 132q16 14 32 0" fill="none" class="stroke-ink" stroke-width="6" stroke-linecap="round" />
                        @else
                            <path d="M62 112q12 9 24 0M114 112q12 9 24 0M88 134h24" fill="none" class="stroke-ink" stroke-width="6" stroke-linecap="round" />
                        @endif
                        @break
                    @case('badge')
                        <g class="fill-gold"><circle cx="100" cy="100" r="74" />{!! $scallop !!}</g>
                        <text x="100" y="98" text-anchor="middle" class="fill-primary-dark font-hand text-[54px]" transform="rotate(-6 100 100)">{{ $side === 'front' ? 'satu' : 'boleh' }}</text>
                        <text x="100" y="140" text-anchor="middle" class="fill-primary-dark font-hand text-[54px]" transform="rotate(-6 100 100)">{{ $side === 'front' ? 'lagi?' : 'dong!' }}</text>
                        @break
                    @case('bean')
                        <g transform="rotate(38 100 100)"><ellipse cx="100" cy="100" rx="66" ry="92" class="fill-gold-ink" /><path d="M104 10q-34 46-4 90t-4 90" fill="none" class="stroke-orange" stroke-width="9" stroke-linecap="round" /></g>
                        @break
                @endswitch
                <radialGradient id="{{ $shine }}-{{ $side }}" cx=".32" cy=".22" r=".85"><stop offset="0" stop-color="white" stop-opacity=".95" /><stop offset=".45" stop-color="white" stop-opacity=".12" /><stop offset="1" stop-color="black" stop-opacity=".4" /></radialGradient>
                <g class="charm-shine" fill="url(#{{ $shine }}-{{ $side }})">{!! str_replace('stroke="currentColor"', '', $outline) !!}</g>
            </svg>
        @endforeach
    </div>
</div>
