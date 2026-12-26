{{-- Satu baris antrean di dashboard: siapa, kapan, di mana, dan tombol keputusannya. --}}
@php($time = $reservation->capacitySlot ? str_replace(':', '.', substr((string) $reservation->capacitySlot->start_time, 0, 5)) : '-')
<div class="queue-row">
    <div class="queue-when">
        @if ($today ?? false)
            <b>{{ $time }}</b>
        @else
            <b>{{ $reservation->reservation_date->translatedFormat('j M') }}</b>
            <span>{{ $time }}</span>
        @endif
    </div>
    <div class="min-w-0">
        <a href="{{ route('admin.reservations.show', $reservation) }}" class="font-bold text-ink hover:underline">{{ $reservation->contactName() }}</a>
        <p class="text-[14px] text-muted">
            {{ $reservation->guest_count }} orang, {{ \Illuminate\Support\Str::after($reservation->branch->name, 'Nabe Coffee ') }}
        </p>
        @if ($reservation->is_large_group)
            <x-badge variant="priority" class="mt-1 whitespace-nowrap">Prioritas tinggi</x-badge>
        @endif
    </div>
    <div class="queue-actions">@include('admin.reservations._actions')</div>
</div>
