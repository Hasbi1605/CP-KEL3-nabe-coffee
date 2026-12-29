@unless (\App\Http\Middleware\EnsurePasswordRecentlyConfirmed::isFresh(request()))
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-[5px] border border-gold bg-cream px-4 py-3 text-[13px]">
        <p class="text-ink">
            <strong>Verifikasi ulang diperlukan:</strong> konfirmasi kata sandi Anda sebelum membuat/mengubah akun, mereset sandi/2FA, atau mengubah pengaturan bot WhatsApp.
        </p>
        <a href="{{ route('admin.password.confirm') }}" class="inline-flex min-h-10 shrink-0 items-center rounded-[5px] bg-primary px-3.5 text-[12px] font-bold text-white hover:brightness-95">
            Konfirmasi sandi
        </a>
    </div>
@endunless
