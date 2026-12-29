@props(['name', 'sizes', 'extension' => 'jpg', 'alt' => ''])

{{-- HP tegak hanya menampilkan kurang dari separuh lebar foto, jadi yang diunduh cukup potongannya.
     Potongan 64% lebarnya diambil di titik 22%, sama dengan object-position di home.css, sehingga gambarnya tidak bergeser.
     Layar lebar dan rapat mendapat foto siang sampai 3200 piksel supaya tetap tajam. Senja dan malam cukup 2400,
     karena keempat lapisnya digerakkan bersamaan saat digulir. --}}
@php
    $wide = collect([1600, 2400, 3200])
        ->filter(fn (int $width): bool => is_file(public_path("images/branches/wide/$name-$width.avif")))
        ->map(fn (int $width): string => asset("images/branches/wide/$name-$width.avif")." {$width}w")
        ->implode(', ');
@endphp
<picture class="contents">
    @if (is_file(public_path("images/branches/phone/$name.avif")))
        @foreach (['avif', 'webp'] as $format)
            <source media="(max-width: 47.99rem) and (max-aspect-ratio: 2/3)" type="image/{{ $format }}" srcset="{{ asset("images/branches/phone/$name.$format") }}">
        @endforeach
    @endif
    <source media="(min-width: 48rem)" type="image/avif" srcset="{{ $wide }}" sizes="{{ $sizes }}">
    <x-photo src="images/branches/{{ $name }}.{{ $extension }}" :sizes="$sizes" width="1600" height="1067" :alt="$alt" {{ $attributes }} />
</picture>
