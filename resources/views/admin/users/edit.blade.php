@extends('layouts.admin')

@section('title', 'Ubah Akun')
@section('page_title', 'Ubah Akun')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.users.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke daftar pengguna</a>
        @include('admin.partials.step-up-notice')
        <p class="mb-6 text-[13px] leading-relaxed text-muted">Mengganti peran atau cabang akan mengeluarkan akun ini dari semua perangkat.</p>

        <form action="{{ route('admin.users.update', $user) }}" method="POST" data-submit-guard>
            @csrf
            @method('PUT')
            @include('admin.users._form', ['submitLabel' => 'Simpan', 'cancelUrl' => route('admin.users.index')])
        </form>

        <div class="mt-6 rounded-[5px] border border-line bg-white p-5">
            <h2 class="mb-3 text-xl">Akses akun</h2>
            @if ($user->is(auth()->user()))
                <p class="text-[13px] leading-relaxed text-muted">Ini akun Anda. Ganti kata sandi di <a href="{{ route('admin.account.edit') }}" class="font-bold text-primary underline">Akun saya</a>.</p>
            @else
                <div class="flex flex-col gap-3 sm:flex-row">
                    <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" data-submit-guard data-confirm="Reset kata sandi {{ $user->name }}? Akun ini akan keluar dari semua perangkat.">
                        @csrf
                        <x-button type="submit" variant="outline" data-loading-text="Mereset..." class="min-h-11 w-full">Reset kata sandi</x-button>
                    </form>

                    @if ($user->disabled_at)
                        <form method="POST" action="{{ route('admin.users.activate', $user) }}" data-submit-guard>
                            @csrf
                            @method('PATCH')
                            <x-button type="submit" variant="outline" data-loading-text="Mengaktifkan..." class="min-h-11 w-full">Aktifkan akun</x-button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.users.deactivate', $user) }}" data-submit-guard data-confirm="Nonaktifkan {{ $user->name }}? Akun ini tidak bisa masuk sampai diaktifkan lagi.">
                            @csrf
                            @method('PATCH')
                            <button type="submit" data-loading-text="Menonaktifkan..." class="inline-flex min-h-11 w-full items-center justify-center rounded-[5px] border border-red/40 bg-blush px-6 text-[13px] font-bold text-blush-ink hover:bg-red hover:text-white">Nonaktifkan akun</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection
