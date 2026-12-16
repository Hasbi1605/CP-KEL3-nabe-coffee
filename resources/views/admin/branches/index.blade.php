@extends('layouts.admin')

@section('title', 'Daftar Cabang')
@section('page_title', 'Daftar Cabang')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="eyebrow mb-1 text-muted">Data master · Cabang</p>
                <p class="max-w-prose text-[13px] leading-relaxed text-muted">Kelola cabang, jam operasional, dan kontak notifikasi tiap outlet.</p>
            </div>
            <x-button variant="primary" :href="route('admin.branches.create')" class="min-h-11 w-full sm:w-auto">+ Tambah Cabang</x-button>
        </div>

        <form method="GET" action="{{ route('admin.branches.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            <div class="min-w-56 flex-1">
                <label for="search" class="mb-1 block text-[13px] font-bold text-ink">Cari nama cabang</label>
                <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Nama cabang..." class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
            <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Cari</button>
            @if ($search !== '')
                <a href="{{ route('admin.branches.index') }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        @if ($branches->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                @if ($search !== '')
                    <p class="text-[15px] font-bold text-ink">Tidak ada cabang yang cocok dengan pencarian "{{ $search }}".</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Coba kata kunci lain atau <a href="{{ route('admin.branches.index') }}" class="font-bold text-primary underline">reset filter</a>.</p>
                @else
                    <p class="text-[15px] font-bold text-ink">Belum ada cabang.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Silakan tambah cabang baru. Menu, kuota, dan promo baru bisa dibuat setelah ada cabang.</p>
                @endif
                <x-button variant="primary" :href="route('admin.branches.create')" class="mt-5 min-h-11">Tambah Cabang</x-button>
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar cabang Nabe Coffee</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">Alamat</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Jam Operasional</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">WhatsApp Admin</th>
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($branches as $branch)
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <th scope="row" class="px-4 py-3 font-bold text-ink">{{ $branch->name }}</th>
                                <td class="min-w-56 px-4 py-3 text-muted">{{ $branch->address ?: '-' }}</td>
                                @php
                                    $openTime = substr((string) $branch->opens_at, 0, 5);
                                    $closeTime = substr((string) $branch->closes_at, 0, 5);
                                    $closeTime = $closeTime === '23:59' ? '00:00' : $closeTime;
                                @endphp
                                <td class="whitespace-nowrap px-4 py-3">{{ $openTime }}–{{ $closeTime }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($branch->admin_whatsapp)
                                        {{ $branch->admin_whatsapp }}
                                    @else
                                        <x-badge variant="grey">Belum diisi</x-badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-2.5">
                                    <div class="flex items-center gap-1.5">
                                        <a href="{{ route('admin.branches.show', $branch) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-ink hover:border-primary hover:text-primary">Lihat<span class="sr-only"> {{ $branch->name }}</span></a>
                                        <a href="{{ route('admin.branches.edit', $branch) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-primary hover:border-primary hover:bg-sky/30">Ubah<span class="sr-only"> {{ $branch->name }}</span></a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $branches->links() }}</div>
        @endif
    </div>
@endsection
