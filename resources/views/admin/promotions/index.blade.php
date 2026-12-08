@extends('layouts.admin')

@section('title', 'CMS Promo — Nabe Coffee')
@section('page_title', 'CMS Promo')

@section('content')
    <div class="w-full py-8">
        <span class="eyebrow text-muted mb-2">CMS PROMO</span>
        <h2 class="text-ink text-4xl font-display font-bold uppercase leading-none mb-3">DAFTAR PROMO.</h2>
        <p class="text-muted text-[13px] leading-relaxed mb-6">Kelola promo yang tampil di katalog dan halaman utama. Promo tanpa cabang berlaku untuk semua cabang.</p>

        @if (session('status'))
            <div class="mb-6 p-4 rounded-[5px] bg-sage border border-sage-ink/20 text-sage-ink text-[13px]" role="status">{{ session('status') }}</div>
        @endif

        <p class="mb-6">
            <a href="{{ route('admin.promotions.create') }}" class="font-bold text-primary underline">+ Tambah promo</a>
            <span class="text-muted mx-2">·</span>
            <a href="{{ route('admin.homepage-content.edit') }}" class="font-bold text-primary underline">Teks info outlet &amp; promo</a>
        </p>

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
            <button type="submit" class="rounded-[5px] bg-primary px-4 py-2 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
            @if ($hasFilter)
                <a href="{{ route('admin.promotions.index') }}" class="inline-flex min-h-11 items-center px-2 font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        <div class="bg-white border border-line rounded-[5px] overflow-x-auto">
            <table class="w-full text-left text-[13px]">
                <thead>
                    <tr class="border-b border-line text-muted uppercase text-[11px] tracking-wider">
                        <th class="px-4 py-3">Judul</th>
                        <th class="px-4 py-3">Cabang</th>
                        <th class="px-4 py-3">Periode</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($promotions as $promotion)
                        <tr class="border-b border-line/60">
                            <td class="px-4 py-3 font-bold text-ink">{{ $promotion->title }}</td>
                            <td class="px-4 py-3">{{ $promotion->branch?->name ?? 'Semua cabang' }}</td>
                            <td class="px-4 py-3">{{ $promotion->starts_at->format('d M Y H:i') }} – {{ $promotion->ends_at->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.promotions.show', $promotion) }}" class="text-primary font-bold underline">Lihat</a>
                                <a href="{{ route('admin.promotions.edit', $promotion) }}" class="text-primary font-bold underline ml-2">Ubah</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-muted">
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
