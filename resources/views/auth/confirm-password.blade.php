@extends('layouts.auth')

@section('title', 'Konfirmasi Kata Sandi — Nabe Coffee')

@section('content')
    <div class="w-full">
        <span class="eyebrow text-muted mb-2">VERIFIKASI ULANG OWNER</span>

        <h2 class="text-ink text-4xl sm:text-5xl font-display font-bold uppercase leading-[0.95] mb-3">
            KONFIRMASI SANDI.
        </h2>

        <p class="text-muted text-[13px] leading-relaxed mb-6">
            Aksi sensitif seperti mengubah akun, mereset sandi/2FA, atau mengatur bot WhatsApp memerlukan konfirmasi kata sandi terbaru (berlaku 10 menit).
        </p>

        @if (session('status'))
            <div class="mb-6 rounded-[5px] border border-primary/20 bg-sky p-4 text-[13px] text-primary-dark" role="status">
                {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.password.confirm.store') }}" class="space-y-5">
            @csrf

            <x-input
                name="current_password"
                type="password"
                label="Kata Sandi Saat Ini"
                placeholder="••••••••"
                required
                autofocus
                autocomplete="current-password"
            />

            <div class="flex flex-wrap items-center gap-3 pt-2">
                <x-button type="submit" variant="primary" class="w-full justify-center text-[13px] py-3.5 tracking-wider uppercase">
                    Konfirmasi &amp; Lanjutkan &rarr;
                </x-button>
                <a href="{{ route('admin.dashboard') }}" class="mx-auto inline-flex min-h-11 items-center text-[13px] font-bold text-primary hover:underline">
                    Kembali ke Dashboard
                </a>
            </div>
        </form>
    </div>
@endsection
