@extends('layouts.admin')

@section('title', 'Lowongan')
@section('page_title', 'Karier')

@php($action = 'inline-flex min-h-10 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-ink hover:border-primary hover:text-primary md:h-8 md:min-h-0')

@section('content')
    <div class="w-full">
        @include('admin.openings._tabs')
        <div class="flex flex-wrap items-end justify-between gap-4">
            <form method="GET" action="{{ route('admin.openings.index') }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="status" class="mb-1 block text-[13px] font-bold text-ink">Status</label>
                    <select id="status" name="status" class="h-[38px] rounded-[5px] border border-line bg-white px-3 text-sm text-ink">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}" @selected($option === $status)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-button type="submit" variant="outline" class="h-[38px] py-0!">Terapkan</x-button>
            </form>
            <x-button :href="route('admin.openings.create')" class="min-h-11">+ Tambah Lowongan</x-button>
        </div>

        <div class="mt-5 overflow-x-auto rounded-[5px] border border-line bg-white">
            <table class="admin-records w-full text-left text-[13px]">
                <thead>
                    <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                        <th class="px-4 py-3">Posisi</th>
                        <th class="px-4 py-3">Cabang</th>
                        <th class="px-4 py-3">Tutup</th>
                        <th class="px-4 py-3">Pelamar</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($openings as $opening)
                        <tr class="border-b border-line/60">
                            <td class="px-4 py-3"><span class="font-bold text-ink">{{ $opening->title }}</span><span class="block text-muted">{{ $opening->type }}</span></td>
                            <td class="px-4 py-3">{{ $opening->placeName() }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $opening->closes_at?->translatedFormat('d M Y') ?? 'Tanpa batas' }}</td>
                            <td class="px-4 py-3">
                                {{ $opening->applications_count }} orang
                                @if ($opening->new_applications_count)<span class="font-bold text-red">({{ $opening->new_applications_count }} baru)</span>@endif
                            </td>
                            <td class="px-4 py-3">
                                <x-badge :variant="$opening->status->badge()">{{ $opening->status->label() }}</x-badge>
                                @if ($opening->status === App\Enums\JobStatus::Open && ! $opening->isAccepting())<span class="mt-1 block text-[12px] text-red">Tanggal tutup sudah lewat</span>@endif
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="flex flex-wrap gap-1.5">
                                    <a href="{{ route('admin.openings.edit', $opening) }}" aria-label="Ubah lowongan {{ $opening->title }}" class="{{ $action }}">Ubah</a>
                                    <a href="{{ route('admin.applications.index', ['opening' => $opening->id]) }}" aria-label="Lihat pelamar {{ $opening->title }}" class="{{ $action }}">Pelamar</a>
                                    <a href="{{ route('admin.openings.create', ['copy' => $opening->id]) }}" aria-label="Salin lowongan {{ $opening->title }}" class="{{ $action }}">Salin</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-muted">{{ $status ? 'Tidak ada lowongan dengan status ini.' : 'Belum ada lowongan. Mulai dari tombol Tambah Lowongan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-6">{{ $openings->links() }}</div>
    </div>
@endsection
