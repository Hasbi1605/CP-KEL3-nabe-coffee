@extends('layouts.admin')

@section('title', 'Ubah Kuota')
@section('page_title', 'Ubah Kuota')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.capacity-slots.show', $slot) }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke detail kuota</a>
        <p class="eyebrow mb-1 text-muted">Data master · Kuota</p>
        <h2 class="mb-1 text-2xl font-bold text-ink">Ubah Kuota: {{ $slot->branch->name }}, {{ $slot->date->format('d-m-Y') }}</h2>
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Isian bertanda <span class="text-red" aria-hidden="true">*</span><span class="sr-only">bintang</span> wajib diisi.</p>

        <form action="{{ route('admin.capacity-slots.update', $slot) }}" method="POST" data-submit-guard>
            @csrf
            @method('PUT')
            @include('admin.capacity-slots._form', [
                'submitLabel' => 'Simpan Perubahan',
                'cancelUrl' => route('admin.capacity-slots.show', $slot),
            ])
        </form>
    </div>
@endsection
