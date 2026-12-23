{{-- Tanda terima setelah pengajuan terkirim. Parameter: $inquiry (code, name), $again, $heading (bawaan h2) --}}
<div class="receipt" role="status">
    <{{ $heading ?? 'h2' }}>TERIMA KASIH, {{ Str::upper(Str::before($inquiry['name'], ' ')) }}.</{{ $heading ?? 'h2' }}>
    <p class="mt-4 max-w-md leading-relaxed">Pengajuanmu sudah masuk ke tim Nabe. Kami akan membalas lewat WhatsApp atau email yang kamu isi.</p>
    <p class="receipt-code"><span class="block text-[12px] font-sans font-bold tracking-normal">Kode pengajuan</span>{{ $inquiry['code'] }}</p>
    <a href="{{ $again }}" class="inline-flex min-h-11 items-center text-sm font-bold underline underline-offset-4">Kirim pengajuan lain</a>
</div>
