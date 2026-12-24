@props(['price', 'sale' => null])

{{-- Harga normal dicoret kalau ada harga promo. --}}
<span data-price="{{ $price }}">@if ($sale !== null && $sale < $price)<s><span class="sr-only">Harga normal </span>Rp{{ number_format($price, 0, ',', '.') }}</s> <span class="sr-only">Harga promo </span>@endif<span>Rp{{ number_format($sale ?? $price, 0, ',', '.') }}</span></span>
