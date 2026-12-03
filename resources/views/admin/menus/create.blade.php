@extends('layouts.admin')

@section('title', 'Tambah Menu')
@section('page_title', 'Tambah Menu')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.menus.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke daftar menu</a>
        <p class="eyebrow mb-1 text-muted">Data master · Menu</p>
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Isian bertanda <span class="text-red" aria-hidden="true">*</span><span class="sr-only">bintang</span> wajib diisi.</p>

        <form action="{{ route('admin.menus.store') }}" method="POST" enctype="multipart/form-data" data-submit-guard>
            @csrf
            @include('admin.menus._form', [
                'submitLabel' => 'Simpan',
                'cancelUrl' => route('admin.menus.index'),
            ])
        </form>
    </div>
@endsection
