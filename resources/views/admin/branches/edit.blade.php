@extends('layouts.admin')

@section('title', 'Ubah Cabang')
@section('page_title', 'Ubah Cabang')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.branches.show', $branch) }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke detail cabang</a>
        <p class="eyebrow mb-1 text-muted">Data master · Cabang</p>
        <h2 class="mb-1 text-2xl font-bold text-ink">Ubah Cabang: {{ $branch->name }}</h2>
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Isian bertanda <span class="text-red" aria-hidden="true">*</span><span class="sr-only">bintang</span> wajib diisi.</p>

        <form action="{{ route('admin.branches.update', $branch) }}" method="POST" data-submit-guard>
            @csrf
            @method('PUT')
            @include('admin.branches._form', [
                'submitLabel' => 'Simpan Perubahan',
                'cancelUrl' => route('admin.branches.show', $branch),
            ])
        </form>
    </div>
@endsection
