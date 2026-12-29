{{-- Reservasi yang pelanggannya perlu dihubungi (menu habis, cabang tutup, atau jam buka berubah). --}}
<div class="mb-4 rounded-[5px] border border-gold bg-white px-4 py-3 text-[14px] text-ink" role="alert">
    <p class="font-bold">{{ $notice['message'] }}</p>
    <ul class="mt-1">
        @foreach ($notice['links'] as $link)
            <li><a href="{{ $link['url'] }}" class="inline-block py-1.5 font-bold text-primary underline">{{ $link['label'] }}</a></li>
        @endforeach
    </ul>
    @if ($notice['more'] > 0)
        <p class="text-muted">dan {{ $notice['more'] }} lainnya</p>
    @endif
</div>
