@extends('layouts.admin')

@section('title', 'Daftar Kuota')
@section('page_title', 'Daftar Kuota')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="max-w-prose text-[13px] leading-relaxed text-muted">Atur sesi reservasi per cabang: tanggal, jam, kapasitas, dan perkiraan walk-in.</p>
            </div>
            <div class="flex w-full flex-col gap-2 sm:w-auto sm:shrink-0 sm:flex-row">
                <x-button variant="outline" :href="route('admin.closures.index')" class="min-h-11 w-full sm:w-auto">Tutup cabang</x-button>
                <x-button variant="primary" :href="route('admin.capacity-slots.create')" class="min-h-11 w-full sm:w-auto">+ Tambah Kuota</x-button>
            </div>
        </div>

        <details id="perpanjang" class="mb-4 rounded-[5px] border border-line bg-white px-4" @if (request()->has('extend') || $errors->hasAny(['branch_id', 'until'])) open @endif>
            <summary class="cursor-pointer py-3 text-[14px] font-bold text-primary">Perpanjang kuota</summary>
            <p class="max-w-prose text-[13px] leading-relaxed text-muted">Menyalin sesi dari hari yang sama pada minggu terakhir, mulai sesudah tanggal kuota terakhir. Kuota yang sudah ada tidak diubah.</p>
            <form method="POST" action="{{ route('admin.capacity-slots.extend') }}" class="flex flex-wrap items-end gap-3 py-3" data-submit-guard>
                @csrf
                <div class="w-full sm:w-auto">
                    <label for="extend_branch" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                    <select id="extend_branch" name="branch_id" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                        <option value="">Semua cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) old('branch_id', request()->integer('extend')) === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="w-full sm:w-auto">
                    <label for="extend_until" class="mb-1 block text-[13px] font-bold text-ink">Sampai tanggal</label>
                    <input type="date" id="extend_until" name="until" required min="{{ today()->toDateString() }}" max="{{ $maxExtendDate }}" value="{{ old('until', $maxExtendDate) }}" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                </div>
                <button type="submit" class="act act-main w-full sm:w-auto" data-loading-text="Menyalin…">Perpanjang</button>
            </form>
        </details>

        <form method="GET" action="{{ route('admin.capacity-slots.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            <div>
                <label for="branch_id" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="date_from" class="mb-1 block text-[13px] font-bold text-ink">Dari tanggal</label>
                <input type="date" id="date_from" name="date_from" value="{{ $dateFrom }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
            <div>
                <label for="date_to" class="mb-1 block text-[13px] font-bold text-ink">Sampai tanggal</label>
                <input type="date" id="date_to" name="date_to" value="{{ $dateTo }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
            <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
            @if ($hasFilter)
                <a href="{{ route('admin.capacity-slots.index') }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        @if ($upcomingOnly)
            <p class="mb-3 text-[14px] text-muted">Menampilkan kuota mulai hari ini. <a href="{{ route('admin.capacity-slots.index', array_filter(['past' => 1, 'branch_id' => $branchId])) }}" class="font-bold text-primary underline">Tampilkan juga yang sudah lewat</a></p>
        @endif

        @if ($slots->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                @if ($hasFilter)
                    <p class="text-[15px] font-bold text-ink">Tidak ada kuota yang cocok dengan filter.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Coba filter lain atau <a href="{{ route('admin.capacity-slots.index') }}" class="font-bold text-primary underline">reset filter</a>.</p>
                @else
                    <p class="text-[15px] font-bold text-ink">Belum ada kuota.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Silakan tambah kuota baru. Pelanggan baru bisa memilih jam reservasi setelah kuota sesi dibuat.</p>
                @endif
                <x-button variant="primary" :href="route('admin.capacity-slots.create')" class="mt-5 min-h-11">Tambah Kuota</x-button>
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="admin-records w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar kuota sesi reservasi</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-3 py-2.5">Cabang</th>
                            <th scope="col" class="px-2.5 py-2.5">Tanggal</th>
                            <th scope="col" class="hidden px-2.5 py-2.5 xl:table-cell">Jam</th>
                            <th scope="col" class="hidden whitespace-nowrap px-2 py-2.5 text-right xl:table-cell">Kapasitas</th>
                            <th scope="col" class="hidden whitespace-nowrap px-2 py-2.5 text-right xl:table-cell">Walk-in</th>
                            <th scope="col" class="hidden whitespace-nowrap px-2 py-2.5 text-right xl:table-cell">Booked</th>
                            <th scope="col" class="whitespace-nowrap px-2.5 py-2.5 text-right">Sisa Kuota</th>
                            <th scope="col" class="px-2.5 py-2.5">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            @php($slotLabel = $slot->branch->name.' '.$slot->date->format('d-m-Y').' '.substr((string) $slot->start_time, 0, 5))
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <th scope="row" class="px-3 py-2.5 text-left font-bold text-ink"><a href="{{ route('admin.capacity-slots.show', $slot) }}" class="hover:underline">{{ $slot->branch->name }}<span class="sr-only">, lihat kuota {{ $slotLabel }}</span></a></th>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <span>{{ $slot->date->translatedFormat('D') }}, {{ $slot->date->format('d-m-Y') }}</span>
                                    <span class="mt-0.5 block tabular-nums text-[11px] text-muted xl:hidden">{{ substr((string) $slot->start_time, 0, 5) }}–{{ substr((string) $slot->end_time, 0, 5) }}</span>
                                </td>
                                <td class="hidden whitespace-nowrap px-3 py-2.5 tabular-nums xl:table-cell">{{ substr((string) $slot->start_time, 0, 5) }}–{{ substr((string) $slot->end_time, 0, 5) }}</td>
                                <td class="hidden whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums xl:table-cell">{{ $slot->max_quota }}</td>
                                <td class="hidden whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums xl:table-cell">{{ $slot->estimated_walk_in }}</td>
                                @php($quotaRow = $quota[$slot->id] ?? null)
                                <td class="hidden whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums xl:table-cell">{{ $quotaRow['booked_guests'] ?? '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">
                                    @if ($quotaRow)
                                        <span class="font-bold">Sisa {{ $quotaRow['remaining_quota'] }} / {{ $slot->max_quota }}</span>
                                        @if ($quotaRow['is_closed'])
                                            <x-badge variant="grey">Tutup</x-badge>
                                        @elseif ($quotaRow['is_available'])
                                            <x-badge variant="sage">Tersedia</x-badge>
                                        @else
                                            <x-badge variant="gagal">Penuh</x-badge>
                                        @endif
                                        <span class="mt-0.5 block text-[11px] font-normal text-muted xl:hidden">Walk-in {{ $slot->estimated_walk_in }} · Terbooked {{ $quotaRow['booked_guests'] }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <div class="flex flex-wrap items-center gap-1.5 md:flex-nowrap">
                                        @if ((int) $slot->reservations_count > 0)
                                            <a href="{{ route('admin.reservations.index', ['date' => $slot->date->format('Y-m-d'), 'branch_id' => $slot->branch_id, 'capacity_slot_id' => $slot->id]) }}" class="act">{{ $slot->reservations_count }} reservasi<span class="sr-only"> kuota {{ $slotLabel }}</span></a>
                                        @endif
                                        <a href="{{ route('admin.capacity-slots.edit', $slot) }}" class="act">Ubah<span class="sr-only"> kuota {{ $slotLabel }}</span></a>
                                        @if ((int) $slot->reservations_count === 0)
                                            <form method="POST" action="{{ route('admin.capacity-slots.destroy', $slot) }}" class="inline" data-submit-guard data-confirm="Hapus kuota {{ $slot->branch->name }} tanggal {{ $slot->date->format('d-m-Y') }} pukul {{ substr((string) $slot->start_time, 0, 5) }}–{{ substr((string) $slot->end_time, 0, 5) }}? Tindakan ini tidak dapat dibatalkan.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" data-loading-text="Menghapus…" aria-label="Hapus kuota {{ $slotLabel }}" class="act act-quiet">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $slots->links() }}</div>
        @endif
    </div>
@endsection
