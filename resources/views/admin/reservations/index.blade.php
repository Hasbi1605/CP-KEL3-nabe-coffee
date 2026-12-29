@extends('layouts.admin')

@section('title', 'Daftar Reservasi')
@section('page_title', 'Daftar Reservasi')

@section('content')
    @php
        $keep = array_filter(['branch_id' => $branchId, 'search' => $search !== '' ? $search : null], fn ($v) => $v !== null);
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $counts = ['todo' => $todoCount, 'unfinished' => $unfinishedCount];
        $tabs = [
            ['Hari ini', ['date' => $today], ! $todo && $date === $today],
            ['Besok', ['date' => $tomorrow], ! $todo && $date === $tomorrow],
            ['Perlu dikonfirmasi', ['tab' => 'todo'], $todo],
            ['Belum beres', ['tab' => 'unfinished'], $unfinished],
            ['Semua tanggal', ['date' => 'all'], ! $todo && ! $unfinished && $date === null],
        ];
    @endphp
    <nav class="tabs" aria-label="Pilihan daftar reservasi">
        @foreach ($tabs as [$label, $query, $active])
            <a href="{{ route('admin.reservations.index', $query + $keep) }}" @if ($active) aria-current="page" @endif>{{ $label }}@if (($counts[$query['tab'] ?? ''] ?? 0) > 0)<span class="nav-count">{{ $counts[$query['tab']] }}</span>@endif</a>
        @endforeach
    </nav>

    <h2 class="mb-3 text-2xl font-bold">
        @if ($todo)
            Menunggu keputusanmu
        @elseif ($unfinished)
            Sudah lewat atau uangnya belum diurus
        @elseif ($date !== null)
            Reservasi {{ \Carbon\Carbon::parse($date)->translatedFormat('l, d F Y') }}
        @else
            Semua Tanggal Reservasi
        @endif
    </h2>

    <form method="GET" action="{{ route('admin.reservations.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
        @if ($selectedSlot)
            <input type="hidden" name="capacity_slot_id" value="{{ $selectedSlot->id }}" data-slot-date="{{ $selectedSlot->date->toDateString() }}">
        @endif
        @if ($todo || $unfinished)
            <input type="hidden" name="tab" value="{{ $todo ? 'todo' : 'unfinished' }}">
        @else
            <div>
                <label for="date" class="mb-1 block text-[13px] font-bold text-ink">Tanggal</label>
                <input type="date" id="date" name="date" value="{{ $date ?? '' }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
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
        @unless ($todo || $unfinished)
        <div>
            <label for="status" class="mb-1 block text-[13px] font-bold text-ink">Status</label>
            <select id="status" name="status" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                <option value="">Semua status</option>
                @foreach (\App\Enums\ReservationStatus::cases() as $statusCase)
                    <option value="{{ $statusCase->value }}" @selected(($statusFilter ?? null) === $statusCase->value)>{{ $statusCase->label() }}</option>
                @endforeach
            </select>
        </div>
        @endunless
        <div class="min-w-56 flex-1 max-md:basis-full!">
            <label for="search" class="mb-1 block text-[13px] font-bold text-ink">Cari reservasi</label>
            <input type="search" id="search" name="search" value="{{ $search ?? '' }}" placeholder="Kode, nama, acara, atau HP" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
        </div>
        <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
        @if ($hasFilter ?? false)
            <a href="{{ route('admin.reservations.index', $todo || $unfinished ? ['tab' => $todo ? 'todo' : 'unfinished'] : ($date !== null ? ['date' => $date] : [])) }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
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
        <div class="empty-note">
            <p>{{ match (true) {
                $todo => 'Semua reservasi mendatang sudah ditangani.',
                $unfinished => 'Semua reservasi yang lewat sudah dicatat hasilnya.',
                $date !== null => 'Belum ada reservasi pada tanggal ini.',
                default => 'Belum ada reservasi yang cocok dengan filter.',
            } }}</p>
            @if (! $todo && ! $unfinished && $todoCount > 0)
                <a href="{{ route('admin.reservations.index', ['tab' => 'todo'] + $keep) }}">Lihat {{ $todoCount }} reservasi yang perlu dikonfirmasi</a>
            @endif
        </div>
    @else
        @php
            $cancelableCount = $reservations->getCollection()->filter(
                fn ($item) => $item->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled)
            )->count();
        @endphp

        <details class="mb-4 rounded-[5px] border border-line bg-white p-3.5 text-[13px]" @if ($errors->hasAny(['mode', 'ids', 'since_minutes', 'reason'])) open @endif>
            <summary class="cursor-pointer font-bold text-ink select-none">
                Pembatalan massal &amp; pembersihan lonjakan spam
            </summary>
            <div class="mt-3 grid gap-4 border-t border-line pt-3 lg:grid-cols-2">
                @if ($cancelableCount > 0)
                    <form id="bulk-cancel-selected-form" method="POST" action="{{ route('admin.reservations.bulk-cancel') }}" class="space-y-2.5 rounded-[5px] border border-line bg-soft p-3.5" onsubmit="return confirm('Batalkan semua reservasi yang dicentang? Kuota akan langsung dilepaskan.');">
                        @csrf
                        <input type="hidden" name="mode" value="selected">
                        <p class="font-bold text-ink">1. Batalkan reservasi yang dicentang</p>
                        <p class="text-[12px] text-muted">Centang baris di tabel bawah lalu masukkan alasan pembatalan.</p>
                        <div>
                            <label for="bulk-selected-reason" class="mb-1 block text-[12px] font-bold text-ink">Alasan pembatalan</label>
                            <input type="text" id="bulk-selected-reason" name="reason" required minlength="5" maxlength="300" placeholder="Mis. terdeteksi spam / dibatalkan bersama" value="{{ old('mode') === 'selected' ? old('reason') : '' }}" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-[13px] text-ink">
                        </div>
                        <label class="inline-flex items-center gap-2 text-[12px] text-ink">
                            <input type="checkbox" name="notify_customers" value="1" checked class="rounded-[3px] border-line text-primary">
                            <span>Kirim email pemberitahuan ke pelanggan (hapus centang bila ini spam)</span>
                        </label>
                        <div>
                            <button type="submit" class="inline-flex h-[36px] items-center rounded-[5px] bg-red px-3.5 text-[12px] font-bold text-white hover:brightness-95 cursor-pointer">Batalkan yang dipilih</button>
                        </div>
                    </form>
                @endif

                <form method="POST" action="{{ route('admin.reservations.bulk-cancel') }}" class="space-y-2.5 rounded-[5px] border border-line bg-soft p-3.5" onsubmit="return confirm('Batalkan semua reservasi Pending tanpa pembayaran dalam rentang waktu ini?');">
                    @csrf
                    <input type="hidden" name="mode" value="recent_pending">
                    @if ($branchId !== null)
                        <input type="hidden" name="branch_id" value="{{ $branchId }}">
                    @endif
                    <p class="font-bold text-ink">{{ $cancelableCount > 0 ? '2. ' : '' }}Bersihkan lonjakan Pending terbaru</p>
                    <p class="text-[12px] text-muted">Hanya membatalkan reservasi berstatus <strong>Pending</strong> yang belum mencatat pembayaran{{ $branchId !== null ? ' pada cabang terpilih' : '' }} tanpa mengirim email massal.</p>
                    <div class="grid gap-2.5 sm:grid-cols-[auto_1fr]">
                        <div>
                            <label for="bulk-since-minutes" class="mb-1 block text-[12px] font-bold text-ink">Masuk dalam</label>
                            <select id="bulk-since-minutes" name="since_minutes" class="rounded-[5px] border border-line bg-white px-3 py-2 text-[13px] text-ink">
                                <option value="15">15 menit terakhir</option>
                                <option value="30">30 menit terakhir</option>
                                <option value="60" selected>60 menit terakhir</option>
                                <option value="180">3 jam terakhir</option>
                                <option value="720">12 jam terakhir</option>
                            </select>
                        </div>
                        <div>
                            <label for="bulk-burst-reason" class="mb-1 block text-[12px] font-bold text-ink">Alasan pembatalan</label>
                            <input type="text" id="bulk-burst-reason" name="reason" required minlength="5" maxlength="300" value="{{ old('mode') === 'recent_pending' ? old('reason') : 'Pembersihan lonjakan reservasi tidak valid.' }}" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-[13px] text-ink">
                        </div>
                    </div>
                    <div>
                        <button type="submit" class="inline-flex h-[36px] items-center rounded-[5px] bg-red px-3.5 text-[12px] font-bold text-white hover:brightness-95 cursor-pointer">Bersihkan Pending terbaru</button>
                    </div>
                </form>
            </div>
            @if ($errors->hasAny(['mode', 'ids', 'since_minutes', 'reason']))
                <p class="mt-2.5 text-[12px] font-medium text-red" role="alert">{{ $errors->first() }}</p>
            @endif
        </details>

        <div class="overflow-x-auto rounded-[5px] border border-line bg-white">
        <table class="admin-records w-full text-[13px]">
            <thead>
                <tr class="border-b border-line text-left text-[11px] uppercase tracking-wider text-muted">
                    @if ($cancelableCount > 0)
                        <th class="w-9 px-2.5 py-2">
                            <input type="checkbox" id="bulk-select-all" aria-label="Pilih semua reservasi di halaman ini" class="rounded-[3px] border-line text-primary">
                        </th>
                    @endif
                    <th class="px-3 py-2">Pelanggan</th>
                    <th class="px-3 py-2">Jadwal</th>
                    <th class="px-3 py-2">Status dan pembayaran</th>
                    <th class="px-3 py-2">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reservations as $reservation)
                    @php
                        $canBulkCancel = $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled);
                    @endphp
                    <tr class="border-b border-line last:border-b-0">
                        @if ($cancelableCount > 0)
                            <td class="px-2.5 py-2.5 align-top">
                                @if ($canBulkCancel)
                                    <input
                                        type="checkbox"
                                        form="bulk-cancel-selected-form"
                                        name="ids[]"
                                        value="{{ $reservation->id }}"
                                        data-bulk-checkbox
                                        aria-label="Pilih {{ $reservation->reservation_code }}"
                                        class="mt-1 rounded-[3px] border-line text-primary"
                                    >
                                @endif
                            </td>
                        @endif
                        <td class="px-2.5 py-2.5">
                            <span class="font-bold">{{ $reservation->contactName() }}</span>
                            <span class="block text-[12px] text-muted">{{ $reservation->customer->phone }}</span>
                            <a href="{{ route('admin.reservations.show', $reservation) }}" class="whitespace-nowrap text-[12px] font-medium hover:underline">{{ $reservation->reservation_code }}</a>
                            @if ($reservation->inquiry)
                                <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[12px]">
                                    <x-badge variant="sky">Proposal</x-badge>
                                    <span class="min-w-0 [overflow-wrap:anywhere]">{{ $reservation->inquiry->organization }}, {{ $reservation->event_purpose }}</span>
                                </span>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5">
                            <span class="whitespace-nowrap tabular-nums">@if ($date === null){{ $reservation->reservation_date?->translatedFormat('d M Y') ?? '-' }}, @endif{{ $reservation->capacitySlot ? substr($reservation->capacitySlot->start_time, 0, 5) : '-' }}</span>
                            <span class="block text-[12px] text-muted">{{ Str::after($reservation->branch->name, 'Nabe Coffee ') }}, {{ $reservation->guest_count }} orang</span>
                            @if ($reservation->is_large_group)
                                <x-badge variant="priority" class="mt-1 whitespace-nowrap">Prioritas tinggi</x-badge>
                            @endif
                            @if ($slotFlag = $slotFlags[$reservation->capacity_slot_id] ?? null)
                                <x-badge variant="gagal" class="mt-1 whitespace-nowrap">{{ $slotFlag }}</x-badge>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5">
                            <x-badge :variant="$reservation->status->value" class="whitespace-nowrap">{{ $reservation->statusLabel() }}</x-badge>
                            @if ($reservation->hasUnsettledMoney())
                                <x-badge variant="gagal" class="whitespace-nowrap">Uang belum diurus</x-badge>
                            @endif
                            @if ($reservation->status !== \App\Enums\ReservationStatus::Canceled)
                                <span class="mt-1 block text-[13px]">Pembayaran: {{ $reservation->payment?->status->label() ?? 'Belum tercatat' }}</span>
                            @endif
                            @if ($reservation->items_count > 0)
                                <span class="block text-[12px] text-muted">Pre-order {{ $reservation->items_count }} menu</span>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5">
                            <div class="flex flex-wrap items-center gap-1.5 xl:flex-nowrap">
                                @include('admin.reservations._actions')
                                <a href="{{ route('admin.reservations.show', $reservation) }}" class="act">Lihat</a>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        <div class="mt-4">{{ $reservations->links() }}</div>
        @if ($cancelableCount > 0)
            <script>
                document.getElementById('bulk-select-all')?.addEventListener('change', (event) => {
                    document.querySelectorAll('[data-bulk-checkbox]').forEach((box) => {
                        box.checked = event.target.checked;
                    });
                });
            </script>
        @endif
    @endif
@endsection
