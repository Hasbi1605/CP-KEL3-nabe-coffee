@extends('layouts.admin')

@section('title', 'Daftar Menu')
@section('page_title', 'Daftar Menu')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="eyebrow mb-1 text-muted">Data master · Menu</p>
                <p class="max-w-prose text-[13px] leading-relaxed text-muted">Kelola menu tiap cabang, harga, foto, dan status ketersediaannya.</p>
            </div>
            <x-button variant="primary" :href="route('admin.menus.create')" class="min-h-11 w-full sm:w-auto">+ Tambah Menu</x-button>
        </div>

        @if ($menus->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                <p class="text-[15px] font-bold text-ink">Belum ada menu.</p>
                <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Silakan tambah menu baru agar tampil di katalog dan bisa dipilih saat pre-order.</p>
                <x-button variant="primary" :href="route('admin.menus.create')" class="mt-5 min-h-11">Tambah Menu</x-button>
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar menu Nabe Coffee</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-4 py-3">Menu</th>
                            <th scope="col" class="px-4 py-3">Cabang</th>
                            <th scope="col" class="px-4 py-3">Kategori</th>
                            <th scope="col" class="px-4 py-3 text-right">Harga</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($menus as $menu)
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <th scope="row" class="px-4 py-3 text-left font-normal">
                                    <div class="flex min-w-48 items-center gap-3">
                                        @if ($menu->photo)
                                            <img src="{{ asset('storage/' . $menu->photo) }}" alt="" class="h-11 w-11 flex-shrink-0 rounded-[5px] border border-line object-cover" loading="lazy">
                                        @else
                                            <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-[5px] border border-line bg-cream text-[15px] font-bold uppercase text-muted" aria-hidden="true">{{ mb_substr($menu->name, 0, 1) }}</span>
                                        @endif
                                        <span class="font-bold text-ink">{{ $menu->name }}</span>
                                    </div>
                                </th>
                                <td class="whitespace-nowrap px-4 py-3">{{ $menu->branch->name }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ \App\Models\Menu::CATEGORY_LABELS[$menu->category] ?? $menu->category }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">Rp{{ number_format($menu->price, 0, ',', '.') }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1.5">
                                        @if ($menu->is_available)
                                            <x-badge variant="sage">Tersedia</x-badge>
                                        @else
                                            <x-badge variant="grey">Tidak tersedia</x-badge>
                                        @endif
                                        @if ($menu->is_best_seller)
                                            <x-badge variant="terlaris">Terlaris</x-badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-2 py-1">
                                    <a href="{{ route('admin.menus.show', $menu) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 font-bold text-primary underline hover:text-primary-dark">Lihat<span class="sr-only"> {{ $menu->name }}</span></a>
                                    <a href="{{ route('admin.menus.edit', $menu) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center px-2 font-bold text-primary underline hover:text-primary-dark">Ubah<span class="sr-only"> {{ $menu->name }}</span></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $menus->links() }}</div>
        @endif
    </div>
@endsection
