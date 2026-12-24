@extends('layouts.admin')

@section('title', 'CMS Promo')
@section('page_title', 'CMS Promo')

@section('content')
    <div class="w-full">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold text-ink">Daftar Promo</h2>
                <p class="mt-1 max-w-prose text-[13px] leading-relaxed text-muted">Kelola promo yang tampil di katalog dan halaman utama. Promo tanpa cabang berlaku untuk semua cabang.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-button variant="outline" :href="route('admin.homepage-content.edit')" class="min-h-11 w-full sm:w-auto">Teks Halaman Utama</x-button>
                <x-button variant="primary" :href="route('admin.promotions.create')" class="min-h-11 w-full sm:w-auto">+ Tambah Promo</x-button>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.promotions.index') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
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
                <label for="status" class="mb-1 block text-[13px] font-bold text-ink">Status</label>
                <select id="status" name="status" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua status</option>
                    <option value="active" @selected($status === 'active')>Aktif</option>
                    <option value="upcoming" @selected($status === 'upcoming')>Akan datang</option>
                    <option value="ended" @selected($status === 'ended')>Berakhir</option>
                </select>
            </div>
            <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
            @if ($hasFilter)
                <a href="{{ route('admin.promotions.index') }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        <div class="bg-white border border-line rounded-[5px] overflow-x-auto">
            <table class="admin-records w-full text-left text-[13px]">
                <thead>
                    <tr class="border-b border-line text-muted uppercase text-[11px] tracking-wider">
                        <th class="px-4 py-3">Judul</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3">Cabang</th>
                        <th class="px-4 py-3">Periode</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($promotions as $promotion)
                        <tr class="border-b border-line/60">
                            <td class="px-4 py-3 font-bold text-ink">{{ $promotion->title }}</td>
                            <td class="px-4 py-3">{{ $promotion->kind->label() }}</td>
                            <td class="px-4 py-3">{{ $promotion->branch?->name ?? 'Semua cabang' }}</td>
                            <td class="px-4 py-3">{{ $promotion->starts_at->format('d M Y H:i') }} – {{ $promotion->ends_at->format('d M Y H:i') }}</td>
                            <td class="whitespace-nowrap px-4 py-2.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <a href="{{ route('admin.promotions.show', $promotion) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-ink hover:border-primary hover:text-primary">Lihat</a>
                                    <a href="{{ route('admin.promotions.edit', $promotion) }}" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-primary hover:border-primary hover:bg-sky/30">Ubah</a>
                                    <form method="POST" action="{{ route('admin.promotions.destroy', $promotion) }}" class="inline" data-submit-guard data-confirm="Hapus promo {{ $promotion->title }}? Banner promo juga akan dihapus dan tindakan ini tidak dapat dibatalkan.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" data-loading-text="Menghapus…" aria-label="Hapus promo {{ $promotion->title }} beserta bannernya" class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center justify-center rounded-[5px] border border-red/35 bg-blush/80 px-2.5 text-[12px] font-bold text-blush-ink hover:border-red hover:bg-red hover:text-white">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-muted">
                                @if ($hasFilter)
                                    Tidak ada promo yang cocok dengan filter.
                                @else
                                    Belum ada promo. Silakan tambahkan promo pertama.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-6">{{ $promotions->links() }}</div>
    </div>
@endsection
