@extends('layouts.admin')

@section('title', 'Detail Kuota')
@section('page_title', 'Detail Kuota')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.capacity-slots.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke Daftar</a>

        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold text-ink">{{ $slot->branch->name }}</h2>
                <p class="mt-1 text-[13px] text-muted">{{ $slot->date->format('d-m-Y') }}, {{ substr((string) $slot->start_time, 0, 5) }}–{{ substr((string) $slot->end_time, 0, 5) }}</p>
            </div>
            <x-button variant="primary" :href="route('admin.capacity-slots.edit', $slot)" class="min-h-11 w-full sm:w-auto">Ubah Kuota</x-button>
        </div>

        <div class="rounded-[5px] border border-line bg-white p-5">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Cabang</dt>
                    <dd class="mt-1 text-ink">{{ $slot->branch->name }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Tanggal</dt>
                    <dd class="mt-1 text-ink">{{ $slot->date->format('d-m-Y') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Jam</dt>
                    <dd class="mt-1 tabular-nums text-ink">{{ substr((string) $slot->start_time, 0, 5) }}–{{ substr((string) $slot->end_time, 0, 5) }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Kapasitas Maksimal</dt>
                    <dd class="mt-1 font-bold tabular-nums text-ink">{{ $slot->max_quota }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Estimasi Walk-in</dt>
                    <dd class="mt-1 tabular-nums text-ink">{{ $slot->estimated_walk_in }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Tamu Terbooked</dt>
                    <dd class="mt-1 tabular-nums text-ink">{{ $quota['booked_guests'] }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Sisa Kuota</dt>
                    <dd class="mt-1 font-bold tabular-nums text-ink">Sisa {{ $quota['remaining_quota'] }} / {{ $slot->max_quota }}
                        @if ($quota['is_closed'])
                            <x-badge variant="grey">Tutup</x-badge>
                        @elseif ($quota['is_available'])
                            <x-badge variant="sage">Tersedia</x-badge>
                        @else
                            <x-badge variant="gagal">Penuh</x-badge>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Reservasi Terkait</dt>
                    <dd class="mt-1">
                        <a href="{{ route('admin.reservations.index', ['date' => $slot->date->format('Y-m-d'), 'branch_id' => $slot->branch_id, 'capacity_slot_id' => $slot->id]) }}" class="inline-flex min-h-11 items-center font-bold text-primary underline hover:text-primary-dark">Lihat reservasi slot ini</a>
                    </dd>
                </div>
            </dl>
        </div>

        @if ($slot->reservations_count > 0)
            <p class="mt-6 rounded-[5px] bg-soft p-4 text-[13px] text-ink">
                <strong>Terkunci · {{ $slot->reservations_count }} reservasi.</strong>
                Kamu masih bisa menyesuaikan kapasitas dan estimasi walk-in.
            </p>
        @else
            @include('admin.partials.delete-zone', [
                'title' => 'Hapus kuota',
                'explanation' => 'Kuota yang dihapus tidak dapat dikembalikan. Penghapusan otomatis ditolak bila kuota masih memiliki reservasi.',
                'action' => route('admin.capacity-slots.destroy', $slot),
                'confirm' => 'Hapus kuota ini? Kuota yang dihapus tidak dapat dikembalikan. Penghapusan ditolak bila kuota masih memiliki reservasi.',
                'buttonLabel' => 'Hapus Kuota',
            ])
        @endif
    </div>
@endsection
