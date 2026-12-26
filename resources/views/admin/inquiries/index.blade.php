@extends('layouts.admin')

{{-- Admin Cabang hanya menerima proposal, jadi halamannya tidak menyebut Partnership. --}}
@section('title', count($types) > 1 ? 'Kerja Sama' : 'Proposal')
@section('page_title', count($types) > 1 ? 'Kerja Sama' : 'Proposal')

@section('content')
    <div class="w-full">
        <h2 class="text-2xl font-bold text-ink">Pengajuan Masuk</h2>
        <p class="mt-1 max-w-prose text-[13px] leading-relaxed text-muted">Kiriman dari halaman {{ count($types) > 1 ? 'Partnership dan Proposal' : 'Proposal' }} di website.</p>

        @if (count($types) > 1)
            <nav aria-label="Jenis pengajuan" class="mt-5 flex gap-6 border-b border-line">
                @foreach ($types as $tab)
                    <a href="{{ route('admin.inquiries.index', ['type' => $tab->value]) }}" @if ($tab === $type) aria-current="page" @endif
                       @class(['-mb-px inline-flex min-h-11 items-center gap-2 border-b-2 text-sm font-bold', 'border-primary text-primary' => $tab === $type, 'border-transparent text-muted hover:text-ink' => $tab !== $type])>
                        {{ $tab->label() }}
                        @if ($newCounts[$tab->value] ?? 0)
                            <span class="grid h-5 min-w-5 place-items-center rounded-full bg-red px-1.5 text-[11px] text-white">{{ $newCounts[$tab->value] }}<span class="sr-only"> baru</span></span>
                        @endif
                    </a>
                @endforeach
            </nav>
        @endif

        <form method="GET" action="{{ route('admin.inquiries.index') }}" class="my-5 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            <input type="hidden" name="type" value="{{ $type->value }}">
            <div>
                <label for="status" class="mb-1 block text-[13px] font-bold text-ink">Status</label>
                <select id="status" name="status" class="h-[38px] rounded-[5px] border border-line bg-white px-3 text-sm text-ink">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}" @selected($option === $status)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <x-button type="submit" class="h-[38px] py-0!">Terapkan</x-button>
        </form>

        <div class="overflow-x-auto rounded-[5px] border border-line bg-white">
            <table class="admin-records w-full text-left text-[13px]">
                <thead>
                    <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                        <th class="px-4 py-3">Masuk</th>
                        <th class="px-4 py-3">Pengirim</th>
                        <th class="px-4 py-3">{{ $type === App\Enums\InquiryType::Proposal ? 'Acara' : 'Jenis' }}</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($inquiries as $inquiry)
                        <tr class="border-b border-line/60">
                            <td class="whitespace-nowrap px-4 py-3">{{ $inquiry->created_at->translatedFormat('d M Y') }}<span class="block text-muted">{{ $inquiry->code }}</span></td>
                            <td class="px-4 py-3"><span class="font-bold text-ink">{{ $inquiry->organization }}</span><span class="block text-muted">{{ $inquiry->name }}</span></td>
                            <td class="px-4 py-3">
                                @if ($inquiry->event_name)
                                    <span class="font-bold text-ink">{{ $inquiry->event_name }}</span>
                                    <span class="block text-muted">{{ $inquiry->event_date?->translatedFormat('d M Y') }}, {{ $inquiry->guests }} orang, {{ $inquiry->branch?->name ?? 'cabang dihapus' }}</span>
                                @else
                                    {{ $inquiry->category }}
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-badge :variant="$inquiry->status->badge()">{{ $inquiry->status->label() }}</x-badge></td>
                            <td class="px-4 py-2.5"><a href="{{ route('admin.inquiries.show', $inquiry) }}" aria-label="Buka pengajuan {{ $inquiry->code }}" class="inline-flex min-h-10 items-center justify-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-ink hover:border-primary hover:text-primary md:h-8 md:min-h-0">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-muted">{{ $status ? 'Tidak ada pengajuan dengan status ini.' : 'Belum ada pengajuan masuk.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-6">{{ $inquiries->links() }}</div>
    </div>
@endsection
