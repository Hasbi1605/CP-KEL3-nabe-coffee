@extends('layouts.admin')

@section('title', 'Ubah Menu')
@section('page_title', 'Ubah Menu')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.menus.show', $menu) }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke detail menu</a>
        <p class="eyebrow mb-1 text-muted">Data master · Menu</p>
        <h2 class="mb-1 text-2xl font-bold text-ink">Ubah Menu: {{ $menu->name }}</h2>
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Isian bertanda <span class="text-red" aria-hidden="true">*</span><span class="sr-only">bintang</span> wajib diisi.</p>

        <form action="{{ route('admin.menus.update', $menu) }}" method="POST" enctype="multipart/form-data" data-submit-guard>
            @csrf
            @method('PUT')
            @include('admin.menus._form', [
                'submitLabel' => 'Simpan Perubahan',
                'cancelUrl' => route('admin.menus.show', $menu),
            ])
        </form>
    </div>
@endsection
