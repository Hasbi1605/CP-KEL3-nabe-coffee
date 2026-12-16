@extends('layouts.admin')

@section('title', 'Ubah Promo')
@section('page_title', 'Ubah Promo')

@section('content')
    <div class="w-full py-8">
        <span class="eyebrow text-muted mb-2">CMS PROMO</span>
        <h2 class="text-ink text-4xl font-display font-bold uppercase leading-none mb-6">UBAH PROMO.</h2>
        <form method="POST" action="{{ route('admin.promotions.update', $promotion) }}" enctype="multipart/form-data" data-submit-guard>
            @csrf
            @method('PUT')
            @include('admin.promotions._form')
        </form>
        @include('admin.partials.delete-zone', [
            'title' => 'Hapus promo',
            'explanation' => 'Promo yang dihapus tidak dapat dikembalikan. Banner promo ikut dihapus dari penyimpanan.',
            'action' => route('admin.promotions.destroy', $promotion),
            'confirm' => 'Hapus promo '.$promotion->title.'? Banner promo juga akan dihapus dan tindakan ini tidak dapat dibatalkan.',
            'buttonLabel' => 'Hapus promo',
        ])
        <p class="mt-6"><a href="{{ route('admin.promotions.index') }}" class="text-primary font-bold underline">Kembali ke daftar promo</a></p>
    </div>
@endsection
