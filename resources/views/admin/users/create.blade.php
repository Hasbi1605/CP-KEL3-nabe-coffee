@extends('layouts.admin')

@section('title', 'Tambah Akun')
@section('page_title', 'Tambah Akun')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.users.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke daftar pengguna</a>
        @include('admin.partials.step-up-notice')
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Kata sandi sementara dibuat otomatis dan tampil satu kali setelah akun disimpan.</p>

        <form action="{{ route('admin.users.store') }}" method="POST" data-submit-guard>
            @csrf
            @include('admin.users._form', ['submitLabel' => 'Buat akun', 'cancelUrl' => route('admin.users.index')])
        </form>
    </div>
@endsection
