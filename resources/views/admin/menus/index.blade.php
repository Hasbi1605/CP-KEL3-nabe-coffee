@extends('layouts.admin')

@section('title', 'Daftar Menu')
@section('page_title', 'Daftar Menu')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="max-w-prose text-[13px] leading-relaxed text-muted">{{ $canManage ? 'Kelola menu tiap cabang, harga, foto, dan status ketersediaannya.' : 'Matikan menu yang sedang habis di cabangmu, nyalakan lagi kalau sudah ada.' }}</p>
            </div>
            @if ($canManage)
                <x-button variant="primary" :href="route('admin.menus.create')" class="min-h-11 w-full sm:w-auto">+ Tambah Menu</x-button>
            @endif
        </div>

        <form method="GET" action="{{ route('admin.menus.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            @if ($canManage)
                <div>
                    <label for="branch_id" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                    <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="category" class="mb-1 block text-[13px] font-bold text-ink">Kategori</label>
                <select id="category" name="category" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua</option>
                    @foreach (\App\Models\Menu::CATEGORIES as $cat)
                        <option value="{{ $cat }}" @selected($category === $cat)>{{ \App\Models\Menu::CATEGORY_LABELS[$cat] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="is_available" class="mb-1 block text-[13px] font-bold text-ink">Ketersediaan</label>
                <select id="is_available" name="is_available" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua</option>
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
                    <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">{{ $canManage ? 'Silakan tambah menu baru agar tampil di katalog dan bisa dipilih saat pre-order.' : 'Minta owner menambahkan menu untuk cabangmu.' }}</p>
                @endif
                @if ($canManage)
                    <x-button variant="primary" :href="route('admin.menus.create')" class="mt-5 min-h-11">Tambah Menu</x-button>
                @endif
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="admin-records w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar menu Nabe Coffee</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Menu</th>
                            @if ($canManage)
                                <th scope="col" class="hidden px-4 py-3 xl:table-cell">Cabang</th>
                            @endif
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Kategori</th>
                            <th scope="col" class="px-3 py-2.5 text-right lg:px-4 lg:py-3">Harga</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Status</th>
                            @if ($canManage)
                                <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Aksi</th>
                            @endif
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
                                            @if ($canManage)
                                                <a href="{{ route('admin.menus.show', $menu) }}" class="font-bold text-ink hover:underline">{{ $menu->name }}</a>
                                            @else
                                                <span class="font-bold text-ink">{{ $menu->name }}</span>
                                            @endif
                                            @if ($canManage)
                                                <span class="mt-0.5 block text-[11px] text-muted xl:hidden">{{ $menu->branch->name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </th>
                                @if ($canManage)
                                    <td class="hidden whitespace-nowrap px-4 py-3 xl:table-cell">{{ $menu->branch->name }}</td>
                                @endif
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">{{ \App\Models\Menu::CATEGORY_LABELS[$menu->category] ?? $menu->category }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums lg:px-4 lg:py-3">Rp{{ number_format($menu->price, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 lg:px-4 lg:py-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('admin.menus.toggle-availability', $menu) }}" data-submit-guard data-keep-scroll>
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" role="switch" aria-checked="{{ $menu->is_available ? 'true' : 'false' }}" class="switch"><span class="sr-only">{{ $menu->name }}, {{ $menu->branch->name }}: </span>{{ $menu->is_available ? 'Tersedia' : 'Tidak tersedia' }}</button>
                                        </form>
                                        @if ($menu->is_best_seller)
                                            <x-badge variant="terlaris">Terlaris</x-badge>
                                        @endif
                                    </div>
                                </td>
                                @if ($canManage)
                                    <td class="whitespace-nowrap px-3 py-2.5 lg:px-4">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <a href="{{ route('admin.menus.edit', $menu) }}" class="act">Ubah<span class="sr-only"> {{ $menu->name }}</span></a>
                                            @if (! $menu->reservation_items_exists)
                                                <form method="POST" action="{{ route('admin.menus.destroy', $menu) }}" class="inline" data-submit-guard data-confirm="Hapus menu {{ $menu->name }} dari cabang {{ $menu->branch->name }}? Foto menu juga akan dihapus dan tindakan ini tidak dapat dibatalkan.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" data-loading-text="Menghapus…" aria-label="Hapus menu {{ $menu->name }} dari cabang {{ $menu->branch->name }} beserta fotonya" class="act act-quiet">Hapus</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $menus->links() }}</div>
        @endif
    </div>
@endsection
