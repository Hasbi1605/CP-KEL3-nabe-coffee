@props([
    'action' => 'submit',
])

@php
    $turnstile = app(\App\Services\Security\TurnstileService::class);
    $enabled = $turnstile->isEnabled();
    $siteKey = $turnstile->siteKey();
@endphp

@if ($enabled)
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce

    <div class="space-y-1.5">
        @if ($siteKey !== '')
            <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-action="{{ $action }}" data-theme="light"></div>
        @else
            <p class="rounded-[5px] bg-blush p-3 text-[12px] font-medium text-blush-ink" role="alert">
                Verifikasi keamanan belum terkonfigurasi dengan lengkap. Silakan hubungi admin.
            </p>
        @endif

        @error('cf-turnstile-response')
            <p class="text-[12px] font-medium text-red" role="alert">{{ $message }}</p>
        @enderror
    </div>
@endif
