@extends('layouts.admin')

@section('title', 'Daftar Kuota')
@section('page_title', 'Daftar Kuota')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="eyebrow mb-1 text-muted">Data master · Kuota</p>
                <p class="max-w-prose text-[13px] leading-relaxed text-muted">Atur sesi reservasi per cabang: tanggal, jam, kapasitas, dan perkiraan walk-in.</p>
            </div>
            <x-button variant="primary" :href="route('admin.capacity-slots.create')" class="min-h-11 w-full sm:w-auto">+ Tambah Kuota</x-button>
        </div>

        @if ($slots->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                <p class="text-[15px] font-bold text-ink">Belum ada kuota.</p>
                <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Silakan tambah kuota baru. Pelanggan baru bisa memilih jam reservasi setelah kuota sesi dibuat.</p>
                <x-button variant="primary" :href="route('admin.capacity-slots.create')" class="mt-5 min-h-11">Tambah Kuota</x-button>
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar kuota sesi reservasi</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-4 py-3">Cabang</th>
                            <th scope="col" class="px-4 py-3">Tanggal</th>
                            <th scope="col" class="px-4 py-3">Jam</th>
                            <th scope="col" class="px-4 py-3 text-right">Kapasitas Maksimal</th>
                            <th scope="col" class="px-4 py-3 text-right">Estimasi Walk-in</th>
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            @php($slotLabel = $slot->branch->name.' '.$slot->date->format('d-m-Y').' '.substr((string) $slot->start_time, 0, 5))
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <th scope="row" class="whitespace-nowrap px-4 py-3 text-left font-bold text-ink">{{ $slot->branch->name }}</th>
                                <td class="whitespace-nowrap px-4 py-3">{{ $slot->date->format('d-m-Y') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ substr((string) $slot->start_time, 0, 5) }}–{{ substr((string) $slot->end_time, 0, 5) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $slot->max_quota }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $slot->estimated_walk_in }}</td>
                                <td class="whitespace-nowrap px-2 py-1">
                                    <a href="{{ route('admin.capacity-slots.show', $slot) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 font-bold text-primary underline hover:text-primary-dark">Lihat<span class="sr-only"> kuota {{ $slotLabel }}</span></a>
                                    <a href="{{ route('admin.capacity-slots.edit', $slot) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 font-bold text-primary underline hover:text-primary-dark">Ubah<span class="sr-only"> kuota {{ $slotLabel }}</span></a>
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
