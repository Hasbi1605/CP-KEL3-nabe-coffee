@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@php
    $role = $role ?? 'owner';
    $stats = $stats ?? [];
    $branchRows = $branchRows ?? [];
    $hasReservations = $hasReservations ?? false;
    $statLinks = [
        route('admin.reservations.index'),
        route('admin.reservations.index', ['tab' => 'todo']),
        route('admin.reservations.index', ['date' => 'all']),
        $role === 'owner' ? route('admin.analytics') : null,
    ];
    $greeting = match (true) {
        now()->hour < 11 => 'Selamat pagi',
        now()->hour < 15 => 'Selamat siang',
        now()->hour < 18 => 'Selamat sore',
        default => 'Selamat malam',
    };
@endphp

@section('content')
    <div class="mb-5 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <h2 class="text-3xl text-ink sm:text-4xl">{{ $greeting }}, {{ \Illuminate\Support\Str::before($userName, ' ') }}</h2>
        <span class="text-[15px] text-muted">{{ now()->translatedFormat('l, j F Y') }}</span>
    </div>

    @if ($runningOut->isNotEmpty())
        <div class="mb-5 rounded-[5px] border border-gold bg-white px-4 py-3 text-[14px] text-ink" role="alert">
            <p class="font-bold">Kuota hampir habis. Pelanggan tidak bisa reservasi sesudah tanggal terakhir.</p>
            <ul class="mt-1">
                @foreach ($runningOut as $branch)
                    <li class="flex flex-wrap items-center gap-x-3">
                        <span>{{ $branch->name }}: {{ $branch->last_slot_date ? 'kuota terakhir '.\Carbon\Carbon::parse($branch->last_slot_date)->translatedFormat('j M Y') : 'belum ada kuota' }}</span>
                        <a href="{{ route('admin.capacity-slots.index', ['extend' => $branch->id]) }}#perpanjang" class="inline-block py-1.5 font-bold text-primary underline">Perpanjang<span class="sr-only"> kuota {{ $branch->name }}</span></a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <x-stat-card :label="$stat['label']" :value="$stat['value']" :detail="$stat['detail']" :href="$statLinks[$loop->index] ?? null" />
        @endforeach
    </div>

    <div class="mt-5 grid items-start gap-5 xl:grid-cols-[1.35fr_1fr]">
        <section class="panel">
            <div class="panel-head">
                <h3>Perlu dikonfirmasi</h3>
                @if ($todo->isNotEmpty())
                    <a href="{{ route('admin.reservations.index', ['tab' => 'todo']) }}">Lihat semua</a>
                @endif
            </div>
            @forelse ($todo as $reservation)
                @include('admin.reservations._queue-row')
            @empty
                <p class="panel-empty">Semua reservasi mendatang sudah ditangani.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-head">
                <h3>Datang hari ini</h3>
                <a href="{{ route('admin.reservations.index') }}">Buka daftar</a>
            </div>
            @forelse ($todayVisits as $reservation)
                @include('admin.reservations._queue-row', ['today' => true])
            @empty
                <p class="panel-empty">Belum ada tamu terkonfirmasi untuk hari ini.</p>
            @endforelse
        </section>
    </div>

    <section class="panel mt-5">
        <div class="panel-head"><h3>Ringkasan cabang</h3></div>
        @if (! empty($branchRows) && ! $hasReservations)
            <p class="border-b border-line bg-cream px-[22px] py-3 text-[14px] text-muted">
                Belum ada data reservasi pada database untuk ditampilkan.
            </p>
        @endif
        <div class="overflow-x-auto" tabindex="0" aria-label="Tabel ringkasan cabang, dapat digeser ke samping">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="text-[13px] text-muted">
                        <th scope="col" class="px-3 py-3 sm:px-[22px] font-bold">Cabang</th>
                        <th scope="col" class="px-3 py-3 sm:px-[22px] text-right font-bold">Hari ini</th>
                        <th scope="col" class="px-3 py-3 sm:px-[22px] text-right font-bold">7 hari</th>
                        <th scope="col" class="px-3 py-3 sm:px-[22px] text-right font-bold">30 hari</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($branchRows as $row)
                        <tr class="border-t border-line">
                            <th scope="row" class="px-3 py-3 sm:px-[22px] font-bold text-ink">{{ $row['name'] }}</th>
                            <td class="px-3 py-3 sm:px-[22px] text-right tabular-nums">{{ $row['today'] }}</td>
                            <td class="px-3 py-3 sm:px-[22px] text-right tabular-nums">{{ $row['week'] }}</td>
                            <td class="px-3 py-3 sm:px-[22px] text-right tabular-nums">{{ $row['month'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-[22px] py-8 text-center text-muted">Belum ada data cabang.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
