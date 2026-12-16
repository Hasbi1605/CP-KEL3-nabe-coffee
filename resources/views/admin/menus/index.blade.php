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

        <form method="GET" action="{{ route('admin.menus.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            <div>
                <label for="branch_id" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua cabang</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="category" class="mb-1 block text-[13px] font-bold text-ink">Kategori</label>
                <select id="category" name="category" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua kategori</option>
                    @foreach (\App\Models\Menu::CATEGORIES as $cat)
                        <option value="{{ $cat }}" @selected($category === $cat)>{{ \App\Models\Menu::CATEGORY_LABELS[$cat] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="is_available" class="mb-1 block text-[13px] font-bold text-ink">Ketersediaan</label>
                <select id="is_available" name="is_available" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua status</option>
                    <option value="1" @selected($available === '1')>Tersedia</option>
                    <option value="0" @selected($available === '0')>Tidak tersedia</option>
                </select>
            </div>
            <div class="min-w-48 flex-1">
                <label for="search" class="mb-1 block text-[13px] font-bold text-ink">Cari nama menu</label>
                <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Nama menu..." class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
            <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
            @if ($hasFilter)
                <a href="{{ route('admin.menus.index') }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        @if ($menus->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                @if ($hasFilter)
                    <p class="text-[15px] font-bold text-ink">Tidak ada menu yang cocok dengan filter.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Coba filter lain atau <a href="{{ route('admin.menus.index') }}" class="font-bold text-primary underline">reset filter</a>.</p>
                @else
                    <p class="text-[15px] font-bold text-ink">Belum ada menu.</p>
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">Silakan tambah menu baru agar tampil di katalog dan bisa dipilih saat pre-order.</p>
                @endif
                <x-button variant="primary" :href="route('admin.menus.create')" class="mt-5 min-h-11">Tambah Menu</x-button>
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="admin-records w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar menu Nabe Coffee</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Menu</th>
                            <th scope="col" class="hidden px-4 py-3 lg:table-cell">Cabang</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Kategori</th>
                            <th scope="col" class="px-3 py-2.5 text-right lg:px-4 lg:py-3">Harga</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Status</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($menus as $menu)
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <th scope="row" class="px-3 py-2.5 text-left font-normal lg:px-4 lg:py-3">
                                    <div class="flex min-w-36 items-center gap-3 lg:min-w-48">
                                        @if ($menu->photoUrl())
                                            <img src="{{ $menu->photoUrl() }}" alt="" width="44" height="44" decoding="async" class="h-11 w-11 flex-shrink-0 rounded-[5px] border border-line bg-white object-contain p-0.5">
                                        @else
                                            <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-[5px] border border-line bg-cream text-[15px] font-bold uppercase text-muted" aria-hidden="true">{{ mb_substr($menu->name, 0, 1) }}</span>
                                        @endif
                                        <div>
                                            <span class="font-bold text-ink">{{ $menu->name }}</span>
                                            <span class="mt-0.5 block text-[11px] text-muted lg:hidden">{{ $menu->branch->name }}</span>
                                        </div>
                                    </div>
                                </th>
                                <td class="hidden whitespace-nowrap px-4 py-3 lg:table-cell">{{ $menu->branch->name }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">{{ \App\Models\Menu::CATEGORY_LABELS[$menu->category] ?? $menu->category }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums lg:px-4 lg:py-3">Rp{{ number_format($menu->price, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 lg:px-4 lg:py-3">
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
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <a href="{{ route('admin.menus.show', $menu) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-ink hover:border-primary hover:text-primary">Lihat<span class="sr-only"> {{ $menu->name }}</span></a>
                                        <a href="{{ route('admin.menus.edit', $menu) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-primary hover:border-primary hover:bg-sky/30">Ubah<span class="sr-only"> {{ $menu->name }}</span></a>
                                        @if (! $menu->reservation_items_exists)
                                            <form method="POST" action="{{ route('admin.menus.destroy', $menu) }}" class="inline" data-submit-guard data-confirm="Hapus menu {{ $menu->name }} dari cabang {{ $menu->branch->name }}? Foto menu juga akan dihapus dan tindakan ini tidak dapat dibatalkan.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" data-loading-text="Menghapus…" aria-label="Hapus menu {{ $menu->name }} dari cabang {{ $menu->branch->name }} beserta fotonya" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-red/35 bg-blush/80 px-2.5 text-[12px] font-bold text-blush-ink hover:border-red hover:bg-red hover:text-white">Hapus</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.menus.toggle-availability', $menu) }}" class="inline" data-submit-guard>
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" data-loading-text="Menyimpan…" title="Tidak dapat dihapus karena tercatat di pre-order" aria-label="{{ $menu->is_available ? 'Nonaktifkan' : 'Aktifkan' }} menu {{ $menu->name }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-primary/40 bg-sky/40 px-2.5 text-[12px] font-bold text-primary-dark hover:bg-primary hover:text-white">{{ $menu->is_available ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                            </form>
                                        @endif
                                    </div>
                                    @if ($menu->reservation_items_exists)
                                        <span class="mt-1 block text-[11px] leading-snug text-muted">Tidak dapat dihapus karena tercatat di pre-order.</span>
                                    @endif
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
