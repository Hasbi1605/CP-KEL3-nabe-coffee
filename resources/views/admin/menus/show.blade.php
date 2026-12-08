@extends('layouts.admin')

@section('title', 'Detail Menu')
@section('page_title', 'Detail Menu')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.menus.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke Daftar</a>

        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="eyebrow mb-1 text-muted">Data master · Menu</p>
                <h2 class="text-2xl font-bold text-ink">{{ $menu->name }}</h2>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @if ($menu->is_available)
                        <x-badge variant="sage">Tersedia</x-badge>
                    @else
                        <x-badge variant="grey">Tidak tersedia</x-badge>
                    @endif
                    @if ($menu->is_best_seller)
                        <x-badge variant="terlaris">Terlaris</x-badge>
                    @endif
                </div>
            </div>
            <x-button variant="primary" :href="route('admin.menus.edit', $menu)" class="min-h-11 w-full sm:w-auto">Ubah Menu</x-button>
        </div>

        <div class="grid gap-5 rounded-[5px] border border-line bg-white p-5 sm:grid-cols-[12rem_1fr]">
            <div>
                @if ($menu->photo)
                    <img src="{{ asset('storage/' . $menu->photo) }}" alt="Foto {{ $menu->name }}" class="aspect-square w-full max-w-xs rounded-[5px] border border-line object-cover">
                @else
                    <div class="flex aspect-square w-full max-w-xs flex-col items-center justify-center rounded-[5px] border border-dashed border-line bg-cream text-center">
                        <span class="text-4xl font-bold uppercase text-muted" aria-hidden="true">{{ mb_substr($menu->name, 0, 1) }}</span>
                        <span class="mt-1 text-[12px] text-muted">Belum ada foto</span>
                    </div>
                @endif
            </div>

            <dl class="grid content-start gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Cabang</dt>
                    <dd class="mt-1 text-ink"><a href="{{ route('admin.branches.show', $menu->branch) }}" class="font-bold text-primary underline hover:text-primary-dark">{{ $menu->branch->name }}</a></dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Kategori</dt>
                    <dd class="mt-1 text-ink">{{ \App\Models\Menu::CATEGORY_LABELS[$menu->category] ?? $menu->category }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Harga</dt>
                    <dd class="mt-1 font-bold tabular-nums text-ink">Rp{{ number_format($menu->price, 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Tag</dt>
                    <dd class="mt-1 text-ink">{{ is_array($menu->tags) ? (implode(', ', $menu->tags) ?: '-') : ($menu->tags ?? '-') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Terlaris</dt>
                    <dd class="mt-1 text-ink">{{ $menu->is_best_seller ? 'Ya' : 'Tidak' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Tersedia</dt>
                    <dd class="mt-1 text-ink">{{ $menu->is_available ? 'Ya' : 'Tidak' }}</dd>
                </div>
            </dl>
        </div>

        @include('admin.partials.delete-zone', [
            'title' => 'Hapus menu',
            'explanation' => 'Menu yang dihapus tidak dapat dikembalikan dan fotonya ikut terhapus. Penghapusan otomatis ditolak bila menu masih dipakai pada item reservasi. Bila menu hanya sedang habis, cukup matikan status Tersedia lewat tombol Ubah Menu.',
            'action' => route('admin.menus.destroy', $menu),
            'confirm' => 'Hapus menu ini? Foto menu juga akan dihapus. Penghapusan ditolak bila menu masih dipakai pada item reservasi.',
            'buttonLabel' => 'Hapus Menu',
        ])
    </div>
@endsection
