@php
    $isEdit = isset($promotion);
    $titleValue = (string) old('title', $promotion->title ?? '');
    $descriptionValue = (string) old('description', $promotion->description ?? '');
    $termsValue = (string) old('terms', $promotion->terms ?? '');
    $hasBanner = $isEdit && $promotion->banner;
@endphp

<div class="space-y-5">
    <div>
        <x-input name="title" id="promo_title" label="Judul promo" :value="$titleValue" required maxlength="255" />
        <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="promo_title">{{ mb_strlen($titleValue) }} / 255 karakter</p>
    </div>
    <div>
        <label for="description" class="block text-ink text-[12px] font-bold uppercase tracking-wider mb-2">Deskripsi</label>
        <textarea name="description" id="description" rows="3" maxlength="2000" class="w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line focus:border-primary focus:ring-1 focus:ring-primary">{{ $descriptionValue }}</textarea>
        <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="description">{{ mb_strlen($descriptionValue) }} / 2000 karakter</p>
    </div>
    @include('admin.promotions._offer')
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <x-input name="starts_at" type="datetime-local" label="Mulai" :value="old('starts_at', isset($promotion) ? $promotion->starts_at->format('Y-m-d\TH:i') : '')" required />
        <x-input name="ends_at" type="datetime-local" label="Selesai" :value="old('ends_at', isset($promotion) ? $promotion->ends_at->format('Y-m-d\TH:i') : '')" required />
    </div>
    <div>
        <label for="terms" class="block text-ink text-[12px] font-bold uppercase tracking-wider mb-2">Syarat &amp; ketentuan</label>
        <textarea name="terms" id="terms" rows="2" maxlength="2000" class="w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line focus:border-primary focus:ring-1 focus:ring-primary">{{ $termsValue }}</textarea>
        <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="terms">{{ mb_strlen($termsValue) }} / 2000 karakter</p>
    </div>
    <div>
        <label for="branch_id" class="block text-ink text-[12px] font-bold uppercase tracking-wider mb-2">Cabang</label>
        <select name="branch_id" id="branch_id" class="w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line">
            <option value="">Semua cabang</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected(old('branch_id', $promotion->branch_id ?? null) == $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="banner" class="block text-ink text-[12px] font-bold uppercase tracking-wider mb-2">Banner (JPG, PNG, atau WebP; otomatis diperkecil)</label>
        <div class="mb-3 flex items-center gap-3 @if (! $hasBanner) hidden @endif" data-image-preview-wrapper="promo-banner">
            <img
                src="{{ $hasBanner ? asset('storage/'.$promotion->banner) : '' }}"
                alt="{{ $hasBanner ? 'Banner saat ini: '.$promotion->title : 'Pratinjau banner promo' }}"
                data-image-preview-img="promo-banner"
                class="h-20 w-32 rounded-[5px] border border-line object-cover"
                loading="lazy"
            >
            <div class="text-[12px] text-muted">
                <p data-image-preview-label="promo-banner">{{ $hasBanner ? 'Banner saat ini. Unggah file baru untuk menggantinya.' : 'Pratinjau banner yang dipilih.' }}</p>
                @if ($hasBanner)
                    <a href="{{ asset('storage/'.$promotion->banner) }}" target="_blank" rel="noopener noreferrer" class="font-bold text-primary underline">Lihat ukuran penuh</a>
                @endif
            </div>
        </div>
        <input type="file" name="banner" id="banner" accept=".jpg,.jpeg,.png,.webp" data-image-preview="promo-banner" class="w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line">
        @if ($hasBanner)
            <label class="mt-2 flex items-center gap-2 text-[12px]"><input type="checkbox" name="remove_banner" value="1" @checked(old('remove_banner'))> Hapus banner</label>
        @endif
    </div>
    <x-button type="submit" variant="primary" data-loading-text="Menyimpan..." class="w-full justify-center text-[13px] py-3 uppercase tracking-wider">{{ $isEdit ? 'Simpan Perubahan' : 'Tambah Promo' }}</x-button>
</div>
