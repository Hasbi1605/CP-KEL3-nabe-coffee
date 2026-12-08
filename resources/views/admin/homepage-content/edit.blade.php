@extends('layouts.admin')

@section('title', 'Teks Halaman Utama — Nabe Coffee')
@section('page_title', 'Teks Halaman Utama')

@section('content')
    @php
        $outletInfoTitle = (string) old('content.outlet_info_title', $content['outlet_info_title']);
        $outletInfoText = (string) old('content.outlet_info_text', $content['outlet_info_text']);
        $promoTitle = (string) old('content.promo_title', $content['promo_title']);
        $promoText = (string) old('content.promo_text', $content['promo_text']);
    @endphp

    <div class="w-full py-8">
        <span class="eyebrow text-muted mb-2">CMS HALAMAN UTAMA</span>
        <h2 class="text-ink text-4xl font-display font-bold uppercase leading-none mb-3">TEKS INFO OUTLET &amp; PROMO.</h2>
        <p class="text-muted text-[13px] leading-relaxed mb-6">Teks ini tampil di section info cabang dan section promo halaman utama. Kosongkan untuk kembali ke teks bawaan.</p>

        @if (session('status'))
            <div class="mb-6 p-4 rounded-[5px] bg-sage border border-sage-ink/20 text-sage-ink text-[13px]" role="status">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.homepage-content.update') }}" class="space-y-5" data-submit-guard>
            @csrf
            @method('PUT')
            <div>
                <x-input name="content[outlet_info_title]" id="outlet_info_title" label="Judul info outlet" :value="$outletInfoTitle" maxlength="255" />
                <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="outlet_info_title">{{ mb_strlen($outletInfoTitle) }} / 255 karakter</p>
            </div>
            <div>
                <label for="outlet_info_text" class="block text-ink text-[12px] font-bold uppercase tracking-wider mb-2">Teks info outlet</label>
                <textarea name="content[outlet_info_text]" id="outlet_info_text" rows="3" maxlength="2000" class="w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ $outletInfoText }}</textarea>
                <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="outlet_info_text">{{ mb_strlen($outletInfoText) }} / 2000 karakter</p>
            </div>
            <div>
                <x-input name="content[promo_title]" id="promo_title" label="Judul section promo" :value="$promoTitle" maxlength="255" />
                <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="promo_title">{{ mb_strlen($promoTitle) }} / 255 karakter</p>
            </div>
            <div>
                <label for="promo_text" class="block text-ink text-[12px] font-bold uppercase tracking-wider mb-2">Teks section promo</label>
                <textarea name="content[promo_text]" id="promo_text" rows="3" maxlength="2000" class="w-full bg-white text-ink px-3 py-2.5 rounded-[5px] border border-line focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ $promoText }}</textarea>
                <p class="mt-1 text-right text-[11px] text-muted" data-char-counter="promo_text">{{ mb_strlen($promoText) }} / 2000 karakter</p>
            </div>
            <x-button type="submit" variant="primary" data-loading-text="Menyimpan..." class="w-full justify-center text-[13px] py-3 uppercase tracking-wider">Simpan Teks</x-button>
        </form>

        <p class="mt-6"><a href="{{ route('admin.promotions.index') }}" class="text-primary font-bold underline">Kembali ke CMS promo</a></p>
    </div>
@endsection
