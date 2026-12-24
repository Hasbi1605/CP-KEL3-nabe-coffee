@props(['src', 'sizes', 'width' => null, 'height' => null])

{{-- Foto dengan beberapa ukuran, supaya HP tidak mengunduh foto selebar layar komputer.
     `sizes` adalah lebar foto di layar; untuk object-cover hitung lebar sebelum terpotong. --}}
@php
    $srcset = App\Services\Media\ImageVariants::srcset($src, $width === null ? null : (int) $width);
@endphp
<img src="{{ asset($src) }}" @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif @if ($height) width="{{ $width }}" height="{{ $height }}" @endif {{ $attributes }}>
