@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@php
    $role = $role ?? 'owner';
    $stats = $stats ?? [];
    $branchRows = $branchRows ?? [];
    $hasReservations = $hasReservations ?? false;
@endphp

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3 rounded-[5px] border border-line bg-white p-[22px]">
        <div>
            <span class="eyebrow text-primary">Your daily overview</span>
            <h2 class="mt-2 text-4xl text-ink sm:text-5xl">Good plans start here.</h2>
            <p class="mt-2 text-muted">
                {{ $role === 'owner' ? 'Semua cabang, satu pandangan.' : 'Pantau cabangmu hari ini.' }}
            </p>
        </div>
        <span class="text-[13px] text-muted">{{ now()->translatedFormat('j F Y') }}</span>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <x-stat-card :label="$stat['label']" :value="$stat['value']" :detail="$stat['detail']" />
        @endforeach
    </div>

    <section class="mt-6 rounded-[5px] border border-line bg-white">
        <div class="flex items-center justify-between gap-3 border-b border-line px-[22px] py-4">
            <h3 class="text-xl font-bold leading-tight text-ink">Ringkasan cabang</h3>
            <span class="eyebrow text-muted">{{ $role === 'owner' ? 'Tampilan owner' : 'Cabang Anda' }}</span>
        </div>
        @if (! empty($branchRows) && ! $hasReservations)
            <p class="border-b border-line bg-cream px-[22px] py-3 text-[13px] text-muted">
                Belum ada data reservasi pada database untuk ditampilkan.
            </p>
        @endif
        <div class="overflow-x-auto" tabindex="0" aria-label="Tabel ringkasan cabang, dapat digeser ke samping">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="bg-soft text-[13px] text-muted">
                        <th scope="col" class="px-3 py-3 sm:px-[22px] font-bold">Cabang</th>
                        <th scope="col" class="px-3 py-3 sm:px-[22px] text-right font-bold">Hari ini</th>
                        <th scope="col" class="px-3 py-3 sm:px-[22px] text-right font-bold">7 hari</th>
                        <th scope="col" class="px-3 py-3 sm:px-[22px] text-right font-bold">30 hari</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($branchRows as $row)
                        <tr class="border-t border-line even:bg-cream">
                            <th scope="row" class="px-3 py-3 sm:px-[22px] font-bold text-ink">{{ $row['name'] }}</th>
                            <td class="px-3 py-3 sm:px-[22px] text-right">{{ $row['today'] }}</td>
                            <td class="px-3 py-3 sm:px-[22px] text-right">{{ $row['week'] }}</td>
                            <td class="px-3 py-3 sm:px-[22px] text-right">{{ $row['month'] }}</td>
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
