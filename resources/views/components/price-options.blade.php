@props(['menu'])

{{-- Harga menu. Kalau ada beberapa ukuran atau pilihan, tiap pilihan ditulis di atas harganya. --}}
@if (count($menu['price_options'] ?? []) > 1)
    <dl {{ $attributes->class('price-options') }}>
        @foreach ($menu['price_options'] as $option)
            <div>
                <dt>{{ $option['label'] }}</dt>
                <dd>Rp{{ number_format($option['price'], 0, ',', '.') }}</dd>
            </div>
        @endforeach
    </dl>
@else
    <p {{ $attributes->class('price-options') }}>
        <b>Rp{{ number_format($menu['price'], 0, ',', '.') }}</b>
        @if (! empty($menu['variant'])) {{ $menu['variant'] }} @endif
    </p>
@endif
