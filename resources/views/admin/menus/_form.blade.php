{{--
    Form menu yang dipakai bersama oleh create dan edit (Issue #67).
    Nama field, aturan wajib, dan perilaku foto sama seperti sebelumnya;
    yang berubah hanya tampilan, petunjuk, pratinjau foto, dan error per field.
--}}
@php
    $menu = $menu ?? null;
    $labelClass = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
    $controlClass = 'w-full rounded-[5px] border bg-white px-4 py-3 text-[14px] text-ink transition-colors duration-150 placeholder:text-muted/60 focus:ring-1';
    $stateClass = fn (string $field): string => $errors->has($field)
        ? 'border-red focus:border-red focus:ring-red'
        : 'border-line hover:border-primary/60 focus:border-primary focus:ring-primary';
    $hintClass = 'mt-1.5 text-[12px] leading-relaxed text-muted';

    // Tag bisa kembali sebagai array dari old() setelah validasi gagal.
    $tagsValue = old('tags', $menu?->tags);
    $tagsValue = is_array($tagsValue) ? implode(', ', $tagsValue) : (string) $tagsValue;
    $tagsHasError = $errors->has('tags') || $errors->has('tags.*');
@endphp

<div class="space-y-5 rounded-[5px] border border-line bg-white p-5">
    <div>
        <label for="branch_id" class="{{ $labelClass }}">Cabang <span class="text-red" aria-hidden="true">*</span></label>
        <select id="branch_id" name="branch_id" required
            class="{{ $controlClass }} {{ $stateClass('branch_id') }}"
            @error('branch_id') aria-invalid="true" aria-describedby="branch_id-error" @enderror>
            @unless ($menu)
                <option value="">-- Pilih Cabang --</option>
            @endunless
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected(old('branch_id', $menu?->branch_id) == $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
        @include('admin.partials.field-error', ['errorKey' => 'branch_id', 'errorId' => 'branch_id-error'])
    </div>

    <div>
        <label for="name" class="{{ $labelClass }}">Nama Menu <span class="text-red" aria-hidden="true">*</span></label>
        <input type="text" id="name" name="name" value="{{ old('name', $menu?->name) }}" required maxlength="255"
            placeholder="Contoh: Kopi Susu Gula Aren"
            class="{{ $controlClass }} {{ $stateClass('name') }}"
            @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        @include('admin.partials.field-error', ['errorKey' => 'name', 'errorId' => 'name-error'])
    </div>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div>
            <label for="category" class="{{ $labelClass }}">Kategori <span class="text-red" aria-hidden="true">*</span></label>
            <select id="category" name="category" required
                class="{{ $controlClass }} {{ $stateClass('category') }}"
                @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                @unless ($menu)
                    <option value="">-- Pilih Kategori --</option>
                @endunless
                @foreach (\App\Models\Menu::CATEGORIES as $category)
                    <option value="{{ $category }}" @selected(old('category', $menu?->category) === $category)>{{ \App\Models\Menu::CATEGORY_LABELS[$category] }}</option>
                @endforeach
            </select>
            @include('admin.partials.field-error', ['errorKey' => 'category', 'errorId' => 'category-error'])
        </div>

        <div>
            <label for="price" class="{{ $labelClass }}">Harga (Rp) <span class="text-red" aria-hidden="true">*</span></label>
            <input type="number" id="price" name="price" value="{{ old('price', $menu?->price) }}" min="0" step="1" required inputmode="numeric"
                placeholder="25000"
                class="{{ $controlClass }} {{ $stateClass('price') }}"
                aria-describedby="price-hint @error('price') price-error @enderror"
                @error('price') aria-invalid="true" @enderror>
            <p id="price-hint" class="{{ $hintClass }}">Angka saja tanpa titik, mis. 25000 untuk Rp25.000.</p>
            @include('admin.partials.field-error', ['errorKey' => 'price', 'errorId' => 'price-error'])
        </div>
    </div>

    @if (! empty($siblings) && $siblings->isNotEmpty())
        <fieldset aria-describedby="apply_to-hint">
            <legend class="{{ $labelClass }}">Terapkan harga ini juga ke:</legend>
            <div class="grid gap-1 sm:grid-cols-2 sm:gap-x-6">
                @foreach ($siblings as $sibling)
                    @php
                        $row = $sibling->toCatalogArray();
                    @endphp
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 py-1 text-[14px] text-ink">
                        <input type="checkbox" name="apply_to[]" value="{{ $sibling->id }}" class="h-5 w-5 shrink-0 cursor-pointer rounded border-line accent-primary" @checked(in_array($sibling->id, (array) old('apply_to', [])))>
                        <span>{{ Str::after($sibling->branch->name, 'Nabe Coffee ') }}
                            <span class="block text-[12px] text-muted">
                                @if (count($row['price_options']) > 1)
                                    {{ collect($row['price_options'])->map(fn (array $option): string => $option['label'].' Rp'.number_format($option['price'], 0, ',', '.'))->join(', ') }}
                                @else
                                    Rp{{ number_format($sibling->price, 0, ',', '.') }}
                                @endif
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
            <p id="apply_to-hint" class="{{ $hintClass }}">Hanya harga yang disalin, termasuk harga per ukuran.</p>
            @include('admin.partials.field-error', ['errorKey' => 'apply_to.*', 'errorId' => 'apply_to-error'])
        </fieldset>
    @endif

    <div>
        <label for="photo" class="{{ $labelClass }}">{{ $menu ? 'Foto Menu (kosongkan jika tidak diganti)' : 'Foto Menu' }}</label>
        <div class="mb-3 flex items-center gap-3 @if (! $menu?->photoUrl()) hidden @endif" data-image-preview-wrapper="menu-photo">
            <img
                @if ($menu?->photoUrl()) src="{{ $menu->photoUrl() }}" @endif
                alt="{{ $menu?->photoUrl() ? 'Foto saat ini: ' . $menu->name : 'Pratinjau foto menu' }}"
                data-image-preview-img="menu-photo"
                class="h-16 w-16 rounded-[5px] border border-line object-cover"
                loading="lazy"
            >
            <p class="text-[12px] text-muted" data-image-preview-label="menu-photo">{{ $menu?->photoUrl() ? 'Foto saat ini. Unggah file baru untuk menggantinya.' : 'Pratinjau foto yang dipilih.' }}</p>
        </div>
        <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp"
            data-image-preview="menu-photo"
            class="{{ $controlClass }} {{ $stateClass('photo') }} file:mr-3 file:cursor-pointer file:rounded-[5px] file:border-0 file:bg-cream file:px-3 file:py-1.5 file:text-[12px] file:font-bold file:text-primary"
            aria-describedby="photo-hint @error('photo') photo-error @enderror"
            @error('photo') aria-invalid="true" @enderror>
        <p id="photo-hint" class="{{ $hintClass }}">JPG, PNG, atau WebP. Foto besar otomatis diperkecil. Foto persegi tampil paling rapi di katalog.</p>
        @include('admin.partials.field-error', ['errorKey' => 'photo', 'errorId' => 'photo-error'])
    </div>

    <div>
        <label for="tags" class="{{ $labelClass }}">Tag (opsional, pisahkan dengan koma)</label>
        <input type="text" id="tags" name="tags" value="{{ $tagsValue }}"
            placeholder="Contoh: manis, dingin, signature"
            class="{{ $controlClass }} {{ $tagsHasError ? 'border-red focus:border-red focus:ring-red' : 'border-line hover:border-primary/60 focus:border-primary focus:ring-primary' }}"
            aria-describedby="tags-hint @if ($tagsHasError) tags-error @endif"
            @if ($tagsHasError) aria-invalid="true" @endif>
        <p id="tags-hint" class="{{ $hintClass }}">Setiap tag maksimal 100 karakter. Untuk menu dengan beberapa ukuran, tulis satu tag seperti <b>Varian: R 20000 / L 24000</b>. Harga pilihan pertama mengikuti kolom harga.</p>
        @if ($errors->has('tags'))
            @include('admin.partials.field-error', ['errorKey' => 'tags', 'errorId' => 'tags-error'])
        @else
            @include('admin.partials.field-error', ['errorKey' => 'tags.*', 'errorId' => 'tags-error'])
        @endif
    </div>

    <fieldset>
        <legend class="{{ $labelClass }}">Status Menu</legend>
        <div class="flex flex-col gap-2 sm:flex-row sm:gap-6">
            <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-[14px] text-ink">
                <input type="hidden" name="is_available" value="0">
                <input type="checkbox" name="is_available" value="1" class="h-5 w-5 cursor-pointer rounded border-line accent-primary" @checked(old('is_available', $menu ? $menu->is_available : true))>
                <span>Tersedia <span class="block text-[12px] text-muted">Matikan bila menu sedang habis atau tidak dijual.</span></span>
            </label>
            <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-[14px] text-ink">
                <input type="hidden" name="is_best_seller" value="0">
                <input type="checkbox" name="is_best_seller" value="1" class="h-5 w-5 cursor-pointer rounded border-line accent-primary" @checked(old('is_best_seller', $menu?->is_best_seller))>
                <span>Terlaris <span class="block text-[12px] text-muted">Menandai menu sebagai Terlaris.</span></span>
            </label>
        </div>
    </fieldset>

    @include('admin.partials.form-actions')
</div>
