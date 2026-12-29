{{-- Jenis promo. Parameter: $choices (menu beserta ukuran dan harganya), $promotion bila mengubah. --}}
@php
    $current = $promotion ?? new App\Models\Promotion;
    $kind = old('kind', $current->kind->value);
    $isBundle = $current->kind === App\Enums\PromotionKind::Bundle;
    $rows = old('items', $isBundle ? array_map(fn (array $item): array => [
        'menu' => App\Models\ReservationItem::labelFor($item['name'], $item['variant']),
        'quantity' => $item['quantity'],
    ], $current->items) : []);
    $picked = old('menus', $isBundle ? [] : array_column($current->items ?? [], 'name'));
    $names = collect($choices)->pluck('name')->merge($picked)->unique()->sort();
    $select = 'min-h-11 w-full rounded-[5px] border border-line bg-white px-3 text-sm text-ink';
    $label = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
@endphp

<fieldset class="promo-offer" data-promo-offer>
    <legend class="{{ $label }}">Jenis promo</legend>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ([
            'info' => ['Info saja', 'Tampil sebagai pengumuman. Harga pre-order tidak berubah.'],
            'bundle' => ['Paket', 'Beberapa menu dijual dengan satu harga.'],
            'discount' => ['Diskon', 'Potongan harga untuk menu yang dipilih.'],
        ] as $value => [$name, $hint])
            <label class="promo-kind">
                <input type="radio" name="kind" value="{{ $value }}" @checked($kind === $value)>
                <span><b>{{ $name }}</b> {{ $hint }}</span>
            </label>
        @endforeach
    </div>
    @error('kind')<p class="mt-2 text-[12px] text-red">{{ $message }}</p>@enderror

    <div class="promo-part" data-for="bundle">
        <p class="{{ $label }}">Isi paket</p>
        <ul class="grid gap-2">
            @for ($i = 0; $i < 8; $i++)
                <li class="promo-item" data-promo-item>
                    <select name="items[{{ $i }}][menu]" aria-label="Menu ke-{{ $i + 1 }}" class="{{ $select }}">
                        <option value="">Pilih menu</option>
                        @foreach ($choices as $choice => $detail)
                            <option value="{{ $choice }}" data-price="{{ $detail['price'] }}" data-prices="{{ json_encode($detail['prices'], JSON_FORCE_OBJECT) }}" @selected(($rows[$i]['menu'] ?? '') === $choice)>{{ $choice }}{{ $detail['price'] === null ? ' (tidak dijual lagi)' : ', Rp'.number_format($detail['price'], 0, ',', '.') }}</option>
                        @endforeach
                    </select>
                    <input type="number" name="items[{{ $i }}][quantity]" value="{{ $rows[$i]['quantity'] ?? 1 }}" min="1" max="20" aria-label="Jumlah menu ke-{{ $i + 1 }}" class="{{ $select }}">
                </li>
            @endfor
        </ul>
        <button type="button" class="act mt-3" data-add-promo-item hidden>Tambah menu</button>
        @foreach (['items', 'items.*'] as $field)
            @error($field)<p class="mt-2 text-[12px] text-red">{{ $message }}</p>@enderror
        @endforeach
        <div class="mt-4 max-w-xs">
            <x-input name="price" type="number" label="Harga paket (Rp)" :value="$current->price" min="1" inputmode="numeric" />
            <p class="mt-1.5 text-[13px] text-muted" data-promo-normal role="status"></p>
        </div>
    </div>

    <div class="promo-part" data-for="discount">
        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="discount_type" class="{{ $label }}">Potongan</label>
                <select id="discount_type" name="discount_type" class="{{ $select }}">
                    <option value="percent" @selected(old('discount_type', $current->discount_type) === 'percent')>Persen (%)</option>
                    <option value="amount" @selected(old('discount_type', $current->discount_type) === 'amount')>Rupiah per porsi</option>
                </select>
            </div>
            <x-input name="discount_value" type="number" label="Besarnya" :value="$current->discount_value" min="1" inputmode="numeric" />
            <div>
                <label for="applies_to" class="{{ $label }}">Berlaku untuk</label>
                <select id="applies_to" name="applies_to" class="{{ $select }}">
                    @foreach (['all' => 'Semua menu'] + App\Enums\MenuCategory::options() + ['menus' => 'Menu tertentu'] as $value => $name)
                        <option value="{{ $value }}" @selected(old('applies_to', $current->applies_to) === $value)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <fieldset class="promo-menus">
            <legend class="{{ $label }}">Menu yang didiskon</legend>
            <div>
                @foreach ($names as $name)
                    <label><input type="checkbox" name="menus[]" value="{{ $name }}" @checked(in_array($name, $picked, true))> {{ $name }}</label>
                @endforeach
            </div>
            @error('menus')<p class="mt-2 text-[12px] text-red">{{ $message }}</p>@enderror
        </fieldset>
    </div>

    <p class="promo-part text-[13px] text-muted" data-for="orderable">Harga promo dipakai untuk pre-order dengan jadwal kunjungan di dalam periodenya. Paket dan diskon tidak digabung.</p>
</fieldset>
