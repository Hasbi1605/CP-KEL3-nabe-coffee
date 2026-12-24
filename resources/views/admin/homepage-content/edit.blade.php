@extends('layouts.admin')

@section('title', 'Halaman Utama')
@section('page_title', 'Halaman Utama')

@section('content')
    @php
        $outletInfoTitle = (string) old('content.outlet_info_title', $content['outlet_info_title']);
        $outletInfoText = (string) old('content.outlet_info_text', $content['outlet_info_text']);
        $promoTitle = (string) old('content.promo_title', $content['promo_title']);
        $promoText = (string) old('content.promo_text', $content['promo_text']);
        $panel = 'space-y-5 rounded-[5px] border border-line bg-white p-5';
        $control = 'w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line focus:border-primary focus:ring-1 focus:ring-primary';
        $fieldLabel = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
        $heading = 'font-display text-2xl font-bold uppercase leading-none text-ink';
    @endphp

    <div class="w-full max-w-3xl py-8">

        @if (session('status'))
            <div class="mb-6 p-4 rounded-[5px] bg-sage border border-sage-ink/20 text-sage-ink text-[13px]" role="status">{{ session('status') }}</div>
        @endif

        @if ($missingMenus !== [])
            <div class="mb-6 p-4 rounded-[5px] bg-gold text-gold-ink text-[13px] leading-relaxed" role="alert">
                Tidak tampil di beranda karena sedang tidak tersedia: <strong>{{ implode(', ', $missingMenus) }}</strong>.
            </div>
        @endif

        <form method="POST" action="{{ route('admin.homepage-content.update') }}" class="space-y-5" data-submit-guard>
            @csrf
            @method('PUT')

            <section class="{{ $panel }}" aria-labelledby="text-title">
                <div>
                    <h3 id="text-title" class="{{ $heading }}">Teks</h3>
                    <p class="mt-2 text-[13px] leading-relaxed text-muted">Kosongkan untuk kembali ke teks bawaan.</p>
                </div>
                <div>
                    <x-input name="content[outlet_info_title]" id="outlet_info_title" label="Judul info outlet" :value="$outletInfoTitle" maxlength="255" />
                    <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="outlet_info_title">{{ mb_strlen($outletInfoTitle) }} / 255 karakter</p>
                </div>
                <div>
                    <label for="outlet_info_text" class="{{ $fieldLabel }}">Teks info outlet</label>
                    <textarea name="content[outlet_info_text]" id="outlet_info_text" rows="3" maxlength="2000" class="{{ $control }}">{{ $outletInfoText }}</textarea>
                    <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="outlet_info_text">{{ mb_strlen($outletInfoText) }} / 2000 karakter</p>
                </div>
                <div>
                    <x-input name="content[promo_title]" id="promo_title" label="Judul section promo" :value="$promoTitle" maxlength="255" />
                    <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="promo_title">{{ mb_strlen($promoTitle) }} / 255 karakter</p>
                </div>
                <div>
                    <label for="promo_text" class="{{ $fieldLabel }}">Teks section promo</label>
                    <textarea name="content[promo_text]" id="promo_text" rows="3" maxlength="2000" class="{{ $control }}">{{ $promoText }}</textarea>
                    <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="promo_text">{{ mb_strlen($promoText) }} / 2000 karakter</p>
                </div>
            </section>

            <section class="{{ $panel }}" aria-labelledby="featured-title">
                <div>
                    <h3 id="featured-title" class="{{ $heading }}">Menu di beranda</h3>
                    <p class="mt-2 text-[13px] leading-relaxed text-muted">Paling banyak {{ $featuredLimit }}, tampil sesuai urutan. Keterangan kosong diisi dari keterangan menunya.</p>
                </div>
                @for ($i = 0; $i < $featuredLimit; $i++)
                    @php
                        $selected = (string) old("content.featured.$i.name", $featured[$i]['name'] ?? '');
                        $note = (string) old("content.featured.$i.description", $featured[$i]['description'] ?? '');
                        // Beda huruf besar-kecil tetap menu yang sama.
                        $selected = $menuOptions->first(fn (string $name): bool => mb_strtolower($name) === mb_strtolower($selected)) ?? $selected;
                    @endphp
                    <div class="grid gap-3 border-t border-line pt-5 sm:grid-cols-[2fr_3fr]">
                        <div class="min-w-0">
                            <label for="featured_name_{{ $i }}" class="{{ $fieldLabel }}">Menu ke-{{ $i + 1 }}</label>
                            <select name="content[featured][{{ $i }}][name]" id="featured_name_{{ $i }}" data-clears="featured_description_{{ $i }}" class="{{ $control }}">
                                <option value="">Kosong</option>
                                @if ($selected !== '' && ! $menuOptions->contains($selected))
                                    <option value="{{ $selected }}" selected>{{ $selected }} (tidak tersedia)</option>
                                @endif
                                @foreach ($menuOptions as $name)
                                    <option value="{{ $name }}" @selected($selected === $name)>{{ $name }}</option>
                                @endforeach
                            </select>
                            @include('admin.partials.field-error', ['errorKey' => "content.featured.$i.name", 'errorId' => "featured_name_{$i}-error"])
                        </div>
                        <div class="min-w-0">
                            <label for="featured_description_{{ $i }}" class="{{ $fieldLabel }}">Keterangan (opsional)</label>
                            <input type="text" name="content[featured][{{ $i }}][description]" id="featured_description_{{ $i }}" value="{{ $note }}" maxlength="120" class="{{ $control }}">
                            @include('admin.partials.field-error', ['errorKey' => "content.featured.$i.description", 'errorId' => "featured_description_{$i}-error"])
                        </div>
                    </div>
                @endfor
                @include('admin.partials.field-error', ['errorKey' => 'content.featured', 'errorId' => 'featured-error'])
            </section>

            <section class="{{ $panel }}" aria-labelledby="contact-title">
                <h3 id="contact-title" class="{{ $heading }}">Kontak</h3>
                <x-input type="url" name="content[instagram_url]" id="instagram_url" label="Alamat Instagram" :value="$content['instagram_url']" maxlength="255" />
                @if ($branches->isNotEmpty())
                    <div>
                        <label for="main_branch_id" class="{{ $fieldLabel }}">Cabang utama</label>
                        <select name="content[main_branch_id]" id="main_branch_id" class="{{ $control }}" aria-describedby="main_branch_id-hint">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) old('content.main_branch_id', $mainBranchId) === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p id="main_branch_id-hint" class="mt-1.5 text-[12px] leading-relaxed text-muted">Alamat dan WhatsApp-nya tampil di bagian bawah situs dan halaman Privasi.</p>
                        @include('admin.partials.field-error', ['errorKey' => 'content.main_branch_id', 'errorId' => 'main_branch_id-error'])
                    </div>
                @endif
            </section>

            <x-button type="submit" variant="primary" data-loading-text="Menyimpan..." class="w-full justify-center text-[13px] py-3 uppercase tracking-wider">Simpan</x-button>
        </form>

        <p class="mt-6"><a href="{{ route('admin.promotions.index') }}" class="text-primary font-bold underline">Kembali ke CMS promo</a></p>
    </div>
@endsection
