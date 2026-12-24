@props(['menu'])

{{-- Harga menu. Kalau ada beberapa ukuran atau pilihan, tiap pilihan ditulis di atas harganya. --}}
@if (count($menu['price_options'] ?? []) > 1)
    <dl {{ $attributes->class('price-options') }}>
        @foreach ($menu['price_options'] as $option)
            <div>
                <dt>{{ $option['label'] }}</dt>
                <dd><x-price :price="$option['price']" :sale="$option['sale'] ?? null" /></dd>
            </div>
        @endforeach
    </dl>
@else
    <p {{ $attributes->class('price-options') }}>
        <b><x-price :price="$menu['price']" :sale="$menu['sale'] ?? null" /></b>
        @if (! empty($menu['variant'])) {{ $menu['variant'] }} @endif
    </p>
@endif
