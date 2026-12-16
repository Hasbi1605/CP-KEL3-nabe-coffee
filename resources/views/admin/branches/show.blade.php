@extends('layouts.admin')

@section('title', 'Detail Cabang')
@section('page_title', 'Detail Cabang')

@section('content')
    <div class="w-full max-w-3xl">
        <a href="{{ route('admin.branches.index') }}" class="mb-4 inline-flex min-h-11 items-center font-bold text-primary hover:underline">&larr; Kembali ke Daftar</a>

        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="eyebrow mb-1 text-muted">Data master · Cabang</p>
                <h2 class="text-2xl font-bold text-ink">{{ $branch->name }}</h2>
            </div>
            <x-button variant="primary" :href="route('admin.branches.edit', $branch)" class="min-h-11 w-full sm:w-auto">Ubah Cabang</x-button>
        </div>

        <div class="rounded-[5px] border border-line bg-white p-5">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Foto Cabang</dt>
                    <dd class="mt-1">
                        @if ($branch->imageUrl())
                            <img
                                src="{{ $branch->imageUrl() }}"
                                alt="Foto tampak luar {{ $branch->name }}"
                                class="h-48 w-full rounded-[5px] border border-line object-cover"
                                loading="lazy"
                            >
                        @else
                            <x-badge variant="grey">Belum ada foto</x-badge>
                        @endif
                    </dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Alamat</dt>
                    <dd class="mt-1 text-ink">{{ $branch->address ?: '-' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Jam Operasional</dt>
                    @php
                        $openTime = substr((string) $branch->opens_at, 0, 5);
                        $closeTime = substr((string) $branch->closes_at, 0, 5);
                        $closeTime = $closeTime === '23:59' ? '00:00' : $closeTime;
                    @endphp
                    <dd class="mt-1 text-ink">{{ $openTime }}–{{ $closeTime }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">WhatsApp Admin</dt>
                    <dd class="mt-1 text-ink">
                        @if ($branch->admin_whatsapp)
                            {{ $branch->admin_whatsapp }}
                        @else
                            <x-badge variant="grey">Belum diisi</x-badge>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">ID Chat Telegram</dt>
                    <dd class="mt-1 break-all text-ink">{{ $branch->telegram_chat_id ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Email Penanggung Jawab</dt>
                    <dd class="mt-1 break-all text-ink">{{ $branch->pic_email ?? '-' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-muted">Google Maps</dt>
                    <dd class="mt-1">
                        @if ($branch->maps_url)
                            <a href="{{ $branch->maps_url }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center font-bold text-primary underline hover:text-primary-dark">Lihat di Google Maps<span class="sr-only"> (membuka tab baru)</span></a>
                        @else
                            -
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        <div class="mt-6 rounded-[5px] border border-line bg-white p-5">
            <h3 class="text-[11px] font-bold uppercase tracking-wider text-muted">Ringkasan relasi</h3>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <a href="{{ route('admin.menus.index', ['branch_id' => $branch->id]) }}" class="rounded-[5px] border border-line p-4 hover:bg-cream">
                    <span class="block text-2xl font-bold text-ink">{{ $branch->menus_count }}</span>
                    <span class="mt-1 block text-[12px] text-muted">Menu</span>
                </a>
                <a href="{{ route('admin.capacity-slots.index', ['branch_id' => $branch->id]) }}" class="rounded-[5px] border border-line p-4 hover:bg-cream">
                    <span class="block text-2xl font-bold text-ink">{{ $branch->capacity_slots_count }}</span>
                    <span class="mt-1 block text-[12px] text-muted">Slot Kuota</span>
                </a>
                <a href="{{ route('admin.promotions.index', ['branch_id' => $branch->id]) }}" class="rounded-[5px] border border-line p-4 hover:bg-cream">
                    <span class="block text-2xl font-bold text-ink">{{ $branch->promotions_count }}</span>
                    <span class="mt-1 block text-[12px] text-muted">Promo</span>
                </a>
                <a href="{{ route('admin.reservations.index', ['branch_id' => $branch->id, 'date' => '']) }}" class="rounded-[5px] border border-line p-4 hover:bg-cream">
                    <span class="block text-2xl font-bold text-ink">{{ $branch->reservations_count }}</span>
                    <span class="mt-1 block text-[12px] text-muted">Reservasi</span>
                </a>
                <a href="{{ route('admin.users.index', ['branch_id' => $branch->id]) }}" class="rounded-[5px] border border-line p-4 hover:bg-cream">
                    <span class="block text-2xl font-bold text-ink">{{ $branch->users_count }}</span>
                    <span class="mt-1 block text-[12px] text-muted">Akun Pengguna</span>
                </a>
            </div>
        </div>

        @include('admin.partials.delete-zone', [
            'title' => 'Hapus cabang',
            'explanation' => 'Cabang yang dihapus tidak dapat dikembalikan. Penghapusan otomatis ditolak bila cabang masih memiliki menu, kuota, promo, reservasi, atau akun pengguna. Pindahkan atau hapus data tersebut terlebih dahulu.',
            'action' => route('admin.branches.destroy', $branch),
            'confirm' => 'Hapus cabang ini? Cabang yang dihapus tidak dapat dikembalikan. Penghapusan ditolak bila cabang masih memiliki menu, kuota, promo, reservasi, atau akun pengguna.',
            'buttonLabel' => 'Hapus Cabang',
        ])
    </div>
@endsection
