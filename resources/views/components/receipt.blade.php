{{-- Tanda terima setelah formulir publik terkirim. $receipt berisi code dan name. --}}
@props([
    'receipt',
    'again',
    'heading' => 'h2',
    'message' => 'Pengajuanmu sudah masuk ke tim Nabe. Kami akan membalas lewat WhatsApp atau email yang kamu isi.',
    'codeLabel' => 'Kode pengajuan',
    'againLabel' => 'Kirim pengajuan lain',
])

<div class="receipt" role="status">
    <{{ $heading }}>TERIMA KASIH, {{ Str::upper(Str::before($receipt['name'], ' ')) }}.</{{ $heading }}>
    <p class="mt-4 max-w-md leading-relaxed">{{ $message }}</p>
    <p class="receipt-code"><span class="block text-[12px] font-sans font-bold tracking-normal">{{ $codeLabel }}</span>{{ $receipt['code'] }}</p>
    <a href="{{ $again }}" class="inline-flex min-h-11 items-center text-sm font-bold underline underline-offset-4">{{ $againLabel }}</a>
</div>
