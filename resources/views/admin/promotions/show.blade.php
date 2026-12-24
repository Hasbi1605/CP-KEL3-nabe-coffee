@extends('layouts.admin')

@section('title', 'Detail Promo')
@section('page_title', 'Detail Promo')

@section('content')
    <div class="w-full py-8">
        <h2 class="text-ink text-4xl font-display font-bold uppercase leading-none mb-4">{{ $promotion->title }}</h2>

        @if ($promotion->banner)
            <img src="{{ asset('storage/'.$promotion->banner) }}" alt="Banner {{ $promotion->title }}" class="mb-6 w-full max-h-72 object-cover rounded-[5px] border border-line">
        @endif

        @if ($promotion->isOrderable())
            <section class="mb-6 rounded-[5px] border border-line bg-white p-5" aria-labelledby="promo-order">
                <h3 id="promo-order" class="text-xl font-bold text-ink">
                    @if ($promotion->kind === App\Enums\PromotionKind::Bundle)
                        Paket Rp{{ number_format($promotion->price, 0, ',', '.') }}
                    @else
                        {{ $promotion->discountLabel() }}
                    @endif
                </h3>
                @if ($promotion->kind === App\Enums\PromotionKind::Bundle)
                    <p class="mt-1 text-[14px] text-muted">{{ collect($promotion->items)->map(fn ($item) => $item['quantity'].'× '.App\Models\ReservationItem::labelFor($item['name'], $item['variant']))->join(' + ') }}</p>
                @endif
                <ul class="mt-4 text-[14px]">
                    @foreach ($availability as $row)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-line py-2.5">
                            <b class="min-w-0 flex-1">{{ $row['branch']->name }}</b>
                            @if ($row['available'])
                                @if ($row['normal'])<span class="text-muted">Harga normal Rp{{ number_format($row['normal'], 0, ',', '.') }}</span>@endif
                                <x-badge variant="sage">Bisa dipesan</x-badge>
                            @else
                                <span class="text-muted">{{ $row['missing'] !== [] ? implode(' dan ', $row['missing']).' tidak dijual atau sedang habis' : 'Tidak ada menu yang cocok' }}</span>
                                <x-badge variant="grey">Belum bisa</x-badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <dl class="space-y-3 text-[13px] bg-white border border-line rounded-[5px] p-5">
            <div><dt class="font-bold text-muted uppercase text-[11px] tracking-wider">Deskripsi</dt><dd>{{ $promotion->description ?? '-' }}</dd></div>
            <div><dt class="font-bold text-muted uppercase text-[11px] tracking-wider">Periode</dt><dd>{{ $promotion->starts_at->format('d M Y H:i') }} – {{ $promotion->ends_at->format('d M Y H:i') }}</dd></div>
            <div><dt class="font-bold text-muted uppercase text-[11px] tracking-wider">Cabang</dt><dd>{{ $promotion->branch?->name ?? 'Semua cabang' }}</dd></div>
            <div><dt class="font-bold text-muted uppercase text-[11px] tracking-wider">Syarat</dt><dd>{{ $promotion->terms ?? '-' }}</dd></div>
        </dl>

        <p class="mt-6 flex gap-4">
            <a href="{{ route('admin.promotions.edit', $promotion) }}" class="text-primary font-bold underline">Ubah promo</a>
            <a href="{{ route('admin.promotions.index') }}" class="text-primary font-bold underline">Kembali ke daftar</a>
        </p>

        @include('admin.partials.delete-zone', [
            'title' => 'Hapus promo',
            'explanation' => 'Promo yang dihapus tidak dapat dikembalikan. Banner promo ikut dihapus dari penyimpanan.',
            'action' => route('admin.promotions.destroy', $promotion),
            'confirm' => 'Hapus promo '.$promotion->title.'? Banner promo juga akan dihapus dan tindakan ini tidak dapat dibatalkan.',
            'buttonLabel' => 'Hapus promo',
        ])
    </div>
@endsection
