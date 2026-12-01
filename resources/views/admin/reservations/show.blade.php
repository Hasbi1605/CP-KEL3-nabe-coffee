@extends('layouts.admin')

@section('title', 'Detail Reservasi')
@section('page_title', 'Detail Reservasi')

@section('content')
    <a href="{{ route('admin.reservations.index', ['date' => $reservation->reservation_date->format('Y-m-d')]) }}" class="mb-4 inline-block font-bold text-primary hover:underline">&larr; Kembali ke daftar</a>

    <div class="mb-4 rounded-[5px] border border-line bg-white p-5">
        <dl class="grid gap-3 sm:grid-cols-2">
            <div>
                <dt class="text-[13px] font-bold text-muted">Kode Reservasi</dt>
                <dd class="font-bold">{{ $reservation->reservation_code }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Pelanggan</dt>
                <dd class="font-bold">{{ $reservation->customer->name }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Nomor HP</dt>
                <dd>{{ $reservation->customer->phone }}</dd>
            </div>
            @if ($reservation->customer->email)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Email</dt>
                    <dd>{{ $reservation->customer->email }}</dd>
                </div>
            @endif
            <div>
                <dt class="text-[13px] font-bold text-muted">Cabang</dt>
                <dd>
                    {{ $reservation->branch->name }}
                    @if ($quotaFull)
                        <x-badge variant="gagal">Kuota penuh</x-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Tanggal</dt>
                <dd>{{ $reservation->reservation_date->translatedFormat('d F Y') }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Jam</dt>
                <dd>{{ $reservation->capacitySlot ? substr($reservation->capacitySlot->start_time, 0, 5).'–'.substr($reservation->capacitySlot->end_time, 0, 5) : '-' }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Jumlah tamu</dt>
                <dd>
                    {{ $reservation->guest_count }} orang
                    @if ($reservation->is_large_group)
                        <x-badge variant="primary">Prioritas tinggi</x-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Status</dt>
                <dd><x-badge :variant="$reservation->status->value">{{ $reservation->status->label() }}</x-badge></dd>
            </div>
            @if ($reservation->notes)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Catatan</dt>
                    <dd>{{ $reservation->notes }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="rounded-[5px] border border-line bg-white p-5">
        <h2 class="mb-3 text-xl font-bold">Kelola status</h2>

        <div class="mb-4 flex flex-wrap gap-2">
            @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Confirmed))
                <form method="POST" action="{{ route('admin.reservations.accept', $reservation) }}" onsubmit="return confirm('Konfirmasi reservasi ini?')">
                    @csrf
                    <button type="submit" class="rounded-[5px] bg-primary px-4 py-2 text-[13px] font-bold text-white hover:brightness-95">Terima</button>
                </form>
            @endif
            @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Completed))
                <form method="POST" action="{{ route('admin.reservations.check-in', $reservation) }}" onsubmit="return confirm('Tandai reservasi ini sudah check-in?')">
                    @csrf
                    <button type="submit" class="rounded-[5px] bg-charcoal px-4 py-2 text-[13px] font-bold text-white hover:brightness-95">Check-in</button>
                </form>
            @endif
            @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled))
                <form method="POST" action="{{ route('admin.reservations.reject', $reservation) }}" onsubmit="return confirm('Batalkan reservasi ini?')">
                    @csrf
                    <button type="submit" class="rounded-[5px] bg-red px-4 py-2 text-[13px] font-bold text-white hover:brightness-95">Tolak</button>
                </form>
            @endif
        </div>

        @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Rescheduled))
            <form method="POST" action="{{ route('admin.reservations.reschedule', $reservation) }}" class="flex flex-wrap items-end gap-3 border-t border-line pt-4">
                @csrf
                <div>
                    <label for="reservation_date" class="mb-1 block text-[13px] font-bold text-ink">Tanggal baru</label>
                    <input type="date" id="reservation_date" name="reservation_date" value="{{ $reservation->reservation_date->format('Y-m-d') }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="reservation_time" class="mb-1 block text-[13px] font-bold text-ink">Jam baru</label>
                    <input type="time" id="reservation_time" name="reservation_time" value="{{ $reservation->capacitySlot ? substr($reservation->capacitySlot->start_time, 0, 5) : '' }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                </div>
                <button type="submit" class="rounded-[5px] border border-primary bg-transparent px-4 py-2 text-[13px] font-bold text-primary hover:bg-primary/5">Jadwal Ulang</button>
            </form>
            <p class="mt-2 text-[13px] text-muted">Jadwal ulang memindahkan reservasi ke slot kuota yang tersedia pada tanggal dan jam tersebut di cabang ini.</p>
        @endif

        @if (! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Confirmed) && ! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Completed) && ! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled) && ! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Rescheduled))
            <p class="text-muted">Reservasi ini sudah {{ $reservation->status->label() }} dan tidak bisa diubah lagi.</p>
        @endif
    </div>
@endsection
