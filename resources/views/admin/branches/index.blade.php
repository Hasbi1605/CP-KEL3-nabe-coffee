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

        @if ($branches->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                <p class="text-[15px] font-bold text-ink">Belum ada cabang.</p>
                <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Silakan tambah cabang baru. Menu, kuota, dan promo baru bisa dibuat setelah ada cabang.</p>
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
                                <td class="whitespace-nowrap px-4 py-3">{{ substr((string) $branch->opens_at, 0, 5) }}–{{ substr((string) $branch->closes_at, 0, 5) }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($branch->admin_whatsapp)
                                        {{ $branch->admin_whatsapp }}
                                    @else
                                        <x-badge variant="grey">Belum diisi</x-badge>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-2 py-1">
                                    <a href="{{ route('admin.branches.show', $branch) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 font-bold text-primary underline hover:text-primary-dark">Lihat<span class="sr-only"> {{ $branch->name }}</span></a>
                                    <a href="{{ route('admin.branches.edit', $branch) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 font-bold text-primary underline hover:text-primary-dark">Ubah<span class="sr-only"> {{ $branch->name }}</span></a>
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
