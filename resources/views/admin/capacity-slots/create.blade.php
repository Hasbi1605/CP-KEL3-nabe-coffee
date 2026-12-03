@extends('layouts.admin')

@section('title', 'Tambah Kuota')
@section('page_title', 'Tambah Kuota')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.capacity-slots.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke daftar kuota</a>
        <p class="eyebrow mb-1 text-muted">Data master · Kuota</p>
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Isian bertanda <span class="text-red" aria-hidden="true">*</span><span class="sr-only">bintang</span> wajib diisi.</p>

        <form action="{{ route('admin.capacity-slots.store') }}" method="POST" data-submit-guard>
            @csrf
            @include('admin.capacity-slots._form', [
                'submitLabel' => 'Simpan',
                'cancelUrl' => route('admin.capacity-slots.index'),
            ])
        </form>
    </div>
@endsection
