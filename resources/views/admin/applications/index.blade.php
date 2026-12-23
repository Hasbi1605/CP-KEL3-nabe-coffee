@extends('layouts.admin')

@section('title', 'Lamaran')
@section('page_title', 'Karier')

@section('content')
    <div class="w-full">
        @include('admin.openings._tabs')
        <form method="GET" action="{{ route('admin.applications.index') }}" class="mb-5 flex flex-wrap items-end gap-3">
            <div class="min-w-0">
                <label for="opening" class="mb-1 block text-[13px] font-bold text-ink">Lowongan</label>
                <select id="opening" name="opening" class="h-[38px] max-w-full rounded-[5px] border border-line bg-white px-3 text-sm text-ink">
                    <option value="">Semua lowongan</option>
                    @foreach ($openings as $item)
                        <option value="{{ $item->id }}" @selected($openingId === $item->id)>{{ $item->title }}, {{ $item->placeName() }}</option>
                    @endforeach
                </select>
            </div>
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

        <div class="overflow-x-auto rounded-[5px] border border-line bg-white">
            <table class="admin-records w-full text-left text-[13px]">
                <thead>
                    <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                        <th class="px-4 py-3">Masuk</th>
                        <th class="px-4 py-3">Pelamar</th>
                        <th class="px-4 py-3">Posisi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($applications as $application)
                        <tr class="border-b border-line/60">
                            <td class="whitespace-nowrap px-4 py-3">{{ $application->created_at->translatedFormat('d M Y') }}<span class="block text-muted">{{ $application->code }}</span></td>
                            <td class="px-4 py-3"><span class="font-bold text-ink">{{ $application->name }}</span><span class="block text-muted">{{ $application->whatsapp }}</span></td>
                            <td class="px-4 py-3">{{ $application->opening->title }}<span class="block text-muted">{{ $application->opening->placeName() }}</span></td>
                            <td class="px-4 py-3"><x-badge :variant="$application->status->badge()">{{ $application->status->label() }}</x-badge></td>
                            <td class="px-4 py-2.5"><a href="{{ route('admin.applications.show', $application) }}" aria-label="Buka lamaran {{ $application->name }}" class="inline-flex min-h-10 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-ink hover:border-primary hover:text-primary md:h-8 md:min-h-0">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-muted">{{ $status || $openingId ? 'Tidak ada lamaran yang cocok dengan filter.' : 'Belum ada lamaran masuk.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-6">{{ $applications->links() }}</div>
    </div>
@endsection
