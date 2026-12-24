@props(['key', 'name', 'qty' => 0])

{{-- Tombol jumlah pre-order. `key` adalah ID menu, atau "ID:pilihan" untuk menu dengan beberapa ukuran. --}}
<div class="preorder-stepper {{ $qty > 0 ? 'is-on' : '' }}" data-stepper="{{ $key }}">
    <button type="button" data-qty-minus="{{ $key }}" aria-label="Kurangi {{ $name }}" class="size-11 round-btn">&minus;</button>
    <input type="hidden" name="preorder_items[{{ $key }}]" value="{{ $qty }}" data-qty-input="{{ $key }}" />
    <b data-qty-display="{{ $key }}" class="min-w-[20px] text-center text-[13px] font-bold text-ink">{{ $qty }}</b>
    <button type="button" data-qty-plus="{{ $key }}" aria-label="Tambah {{ $name }}" class="size-11 round-btn">+</button>
</div>
