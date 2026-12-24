@extends('layouts.admin')

@section('title', 'Akun Saya')
@section('page_title', 'Akun Saya')
@section('inline_errors', '1')

@section('content')
    <div class="w-full max-w-3xl">
        <p class="mb-6 text-[13px] leading-relaxed wrap-anywhere text-muted">{{ $user->name }} &middot; {{ $user->email }} &middot; {{ $user->role->label() }}</p>

        @if ($user->must_change_password)
            <p class="mb-6 rounded-[5px] border border-red/30 bg-blush px-4 py-3 text-[13px] text-blush-ink" role="alert">Anda masih memakai kata sandi sementara. Ganti dulu untuk membuka halaman lain.</p>
        @endif

        @if (session('recovery_codes'))
            @include('admin.partials.secret-once', [
                'title' => 'Kode cadangan 2FA yang baru',
                'note' => 'Hanya tampil sekali. Simpan di tempat aman. Kode lama tidak berlaku lagi.',
                'secret' => implode("\n", session('recovery_codes')),
            ])
        @endif

        <form method="POST" action="{{ route('admin.account.password') }}" class="space-y-5 rounded-[5px] border border-line bg-white p-5" data-submit-guard>
            @csrf
            @method('PUT')
            <h2 class="text-xl">Ganti kata sandi</h2>
            <x-input name="current_password" type="password" label="Kata sandi saat ini" required autocomplete="current-password" />
            <x-input name="password" type="password" label="Kata sandi baru" hint="Minimal 10 karakter." required minlength="10" autocomplete="new-password" />
            <x-input name="password_confirmation" type="password" label="Ulangi kata sandi baru" required minlength="10" autocomplete="new-password" />
            <x-button type="submit" variant="primary" data-loading-text="Menyimpan…" class="min-h-11 w-full sm:w-auto">Ganti kata sandi</x-button>
        </form>

        @unless ($user->must_change_password)
            <form method="POST" action="{{ route('admin.account.recovery-codes') }}" class="mt-6 space-y-4 rounded-[5px] border border-line bg-white p-5" data-submit-guard data-confirm="Buat kode cadangan baru? Kode lama tidak bisa dipakai lagi.">
                @csrf
                <h2 class="text-xl">Kode cadangan 2FA</h2>
                <p class="text-[13px] leading-relaxed text-muted">Buat kode baru jika kode lama habis atau hilang.</p>
                <div>
                    <label for="recovery_password" class="mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink">Kata sandi saat ini</label>
                    <input type="password" id="recovery_password" name="current_password" required autocomplete="current-password"
                        class="w-full rounded-[5px] border border-line bg-white px-4 py-3 text-[14px] text-ink focus:border-primary focus:ring-1 focus:ring-primary"
                        @error('current_password', 'recovery') aria-invalid="true" aria-describedby="recovery_password-error" @enderror>
                    @error('current_password', 'recovery')
                        <p id="recovery_password-error" class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <x-button type="submit" variant="outline" data-loading-text="Membuat..." class="min-h-11 w-full sm:w-auto">Buat kode baru</x-button>
            </form>
        @endunless
    </div>
@endsection
