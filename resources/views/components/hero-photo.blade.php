@props(['name', 'sizes', 'extension' => 'jpg'])

{{-- HP tegak hanya menampilkan kurang dari separuh lebar foto, jadi yang diunduh cukup potongannya.
     Potongan 64% lebarnya diambil di titik 22%, sama dengan object-position di home.css, sehingga gambarnya tidak bergeser. --}}
<picture class="contents">
    @foreach (['avif', 'webp'] as $format)
        <source media="(max-width: 47.99rem) and (max-aspect-ratio: 2/3)" type="image/{{ $format }}" srcset="{{ asset("images/branches/phone/$name.$format") }}">
    @endforeach
    <x-photo src="images/branches/{{ $name }}.{{ $extension }}" :sizes="$sizes" width="1600" height="1067" alt="" {{ $attributes }} />
</picture>
