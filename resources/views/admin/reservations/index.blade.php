@extends('layouts.admin')

@section('title', 'Daftar Reservasi')
@section('page_title', 'Daftar Reservasi')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl font-bold">
            @if ($date !== null)
                Reservasi {{ \Carbon\Carbon::parse($date)->translatedFormat('d F Y') }}
            @else
                Semua Tanggal Reservasi
            @endif
        </h2>
    </div>

    <form method="GET" action="{{ route('admin.reservations.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
        @if ($selectedSlot)
            <input type="hidden" name="capacity_slot_id" value="{{ $selectedSlot->id }}" data-slot-date="{{ $selectedSlot->date->toDateString() }}">
        @endif
        <div>
            <label for="date" class="mb-1 block text-[13px] font-bold text-ink">Tanggal</label>
            <input type="date" id="date" name="date" value="{{ $date ?? '' }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
        </div>
        @if ($date !== null)
            <a href="{{ route('admin.reservations.index', array_filter(['date' => 'all', 'branch_id' => $branchId, 'status' => $statusFilter, 'search' => $search !== '' ? $search : null], fn ($v) => $v !== null)) }}" class="inline-flex h-[38px] items-center rounded-[5px] border border-line bg-cream px-3 text-[13px] font-bold text-ink hover:border-primary hover:text-primary">Semua tanggal</a>
        @else
            <a href="{{ route('admin.reservations.index', array_filter(['branch_id' => $branchId, 'status' => $statusFilter, 'search' => $search !== '' ? $search : null], fn ($v) => $v !== null)) }}" class="inline-flex h-[38px] items-center rounded-[5px] border border-primary bg-cream px-3 text-[13px] font-bold text-primary hover:bg-primary hover:text-white">Hari ini</a>
        @endif
        @if ($role === 'owner')
            <div>
                <label for="branch_id" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua cabang</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <label for="status" class="mb-1 block text-[13px] font-bold text-ink">Status</label>
            <select id="status" name="status" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                <option value="">Semua status</option>
                @foreach (\App\Enums\ReservationStatus::cases() as $statusCase)
                    <option value="{{ $statusCase->value }}" @selected(($statusFilter ?? null) === $statusCase->value)>{{ $statusCase->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-48 flex-1">
            <label for="search" class="mb-1 block text-[13px] font-bold text-ink">Cari kode / nama / HP</label>
            <input type="search" id="search" name="search" value="{{ $search ?? '' }}" placeholder="NABE-..., nama, atau nomor HP..." class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
        </div>
        <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
        @if ($hasFilter ?? false)
            <a href="{{ route('admin.reservations.index', $date !== null ? ['date' => $date] : []) }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
        @endif
    </form>

    @if ($selectedSlot)
        <script>
            document.getElementById('date').addEventListener('change', (event) => {
                const slot = event.target.form.elements.capacity_slot_id;
                slot.disabled = event.target.value !== slot.dataset.slotDate;
            });
        </script>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-x-4 rounded-[5px] bg-sky px-4 py-2 text-[13px]">
            <strong>Slot {{ $selectedSlot->branch->name }} · {{ $selectedSlot->date->translatedFormat('d M Y') }} · {{ substr($selectedSlot->start_time, 0, 5) }}–{{ substr($selectedSlot->end_time, 0, 5) }}</strong>
            <a class="inline-flex min-h-11 items-center font-bold text-primary-dark underline" href="{{ route('admin.reservations.index', ['date' => $date ?? '', 'branch_id' => $branchId, 'status' => $statusFilter, 'search' => $search !== '' ? $search : null]) }}">Tampilkan semua slot</a>
        </div>
    @endif

    @if ($reservations->isEmpty())
        <p>{{ $date !== null ? 'Belum ada reservasi pada tanggal ini.' : 'Belum ada reservasi yang cocok dengan filter.' }}</p>
    @else
        <div class="overflow-x-auto">
        <table class="admin-records w-full rounded-[5px] border border-line bg-white text-[13px]">
            <thead>
                <tr class="border-b border-line text-left text-[11px] uppercase tracking-wider text-muted">
                    <th class="px-3 py-2">Kode</th>
                    <th class="px-3 py-2">Pelanggan</th>
                    <th class="px-3 py-2">Cabang</th>
                    @if ($date === null)
                        <th class="px-3 py-2">Tanggal</th>
                    @endif
                    <th class="px-3 py-2">Jam</th>
                    <th class="px-3 py-2">Tamu</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Pembayaran</th>
                    <th class="px-3 py-2">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reservations as $reservation)
                    <tr class="border-b border-line">
                        <td class="px-2.5 py-2.5 text-[12px] font-medium">{{ $reservation->reservation_code }}</td>
                        <td class="px-2.5 py-2.5">
                            <span class="font-bold">{{ $reservation->customer->name }}</span><br>
                            <span class="text-[12px] text-muted">{{ $reservation->customer->phone }}</span>
                        </td>
                        <td class="px-2.5 py-2.5">
                            {{ $reservation->branch->name }}
                            @if ($quotaFullSlots[$reservation->capacity_slot_id] ?? false)
                                <br><x-badge variant="gagal" class="mt-1 whitespace-nowrap">Kuota penuh</x-badge>
                            @endif
                        </td>
                        @if ($date === null)
                            <td class="whitespace-nowrap px-2.5 py-2.5 text-[12px]">{{ $reservation->reservation_date?->translatedFormat('d M Y') ?? '-' }}</td>
                        @endif
                        <td class="whitespace-nowrap px-2.5 py-2.5 tabular-nums"><span class="md:hidden">Pukul </span>{{ $reservation->capacitySlot ? substr($reservation->capacitySlot->start_time, 0, 5) : '-' }}</td>
                        <td class="whitespace-nowrap px-2.5 py-2.5">
                            {{ $reservation->guest_count }} orang
                            @if ($reservation->is_large_group)
                                <br><x-badge variant="primary" class="mt-1 whitespace-nowrap">Prioritas tinggi</x-badge>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-2.5"><x-badge :variant="$reservation->status->value">{{ $reservation->status->label() }}</x-badge></td>
                        <td class="px-2.5 py-2.5">
                            @php
                                $paymentStatus = $reservation->payment?->status;
                                $paymentVariant = match ($paymentStatus) {
                                    \App\Enums\PaymentStatus::PaidInFull, \App\Enums\PaymentStatus::DownPaymentReceived => 'sage',
                                    \App\Enums\PaymentStatus::AwaitingConfirmation => 'gold',
                                    default => 'grey',
                                };
                            @endphp
                            <x-badge :variant="$paymentVariant" class="whitespace-nowrap">{{ $paymentStatus?->label() ?? 'Belum tercatat' }}</x-badge>
                            @if ($reservation->items_count > 0)
                                <span class="mt-1 block whitespace-nowrap text-[11px] font-semibold text-muted">Pre-order · {{ $reservation->items_count }} menu</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-2.5">
                            <div class="flex flex-wrap items-center gap-1.5 md:flex-nowrap">
                                <a href="{{ route('admin.reservations.show', $reservation) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-primary hover:border-primary hover:bg-sky/30">Lihat</a>
                                @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Confirmed))
                                    <form method="POST" action="{{ route('admin.reservations.accept', $reservation) }}" class="inline" data-submit-guard onsubmit="return confirm('Konfirmasi reservasi ini?')">
                                        @csrf
                                        <button type="submit" data-loading-text="Memproses..." class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] bg-primary px-3 py-1.5 text-[12px] font-bold text-white hover:brightness-95">Terima</button>
                                    </form>
                                @endif
                                @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Completed))
                                    <form method="POST" action="{{ route('admin.reservations.check-in', $reservation) }}" class="inline" data-submit-guard onsubmit="return confirm('Tandai reservasi ini sudah check-in?')">
                                        @csrf
                                        <button type="submit" data-loading-text="Memproses..." class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] bg-charcoal px-3 py-1.5 text-[12px] font-bold text-white hover:brightness-95">Check-in</button>
                                    </form>
                                @endif
                                @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled))
                                    <form method="POST" action="{{ route('admin.reservations.reject', $reservation) }}" class="inline" data-submit-guard onsubmit="return confirm('Batalkan reservasi ini?')">
                                        @csrf
                                        <button type="submit" data-loading-text="Memproses..." class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-red/40 bg-blush px-3 py-1.5 text-[12px] font-bold text-blush-ink hover:bg-red hover:text-white">Tolak</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        <div class="mt-4">{{ $reservations->links() }}</div>
    @endif
@endsection
