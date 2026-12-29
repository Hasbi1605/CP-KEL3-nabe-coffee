@extends('layouts.admin')

@section('title', 'Pengajuan '.$inquiry->code)
@section('page_title', auth()->user()->isOwner() ? 'Kerja Sama' : 'Proposal')

@php
    $details = array_filter([
        'Jenis' => $inquiry->category,
        'Cabang' => $inquiry->branch?->name,
        'Tanggal acara' => $inquiry->event_date?->translatedFormat('l, d F Y'),
        'Jumlah orang' => $inquiry->guests,
        'Kebutuhan' => implode(', ', $inquiry->facilities ?? []),
        'Nama' => $inquiry->name,
        'WhatsApp' => $inquiry->whatsapp,
        'Email' => $inquiry->email,
    ]);
@endphp

@section('content')
    <div class="w-full">
        <a href="{{ route('admin.inquiries.index', ['type' => $inquiry->type->value]) }}" class="inline-flex min-h-11 items-center text-[13px] font-bold text-primary hover:underline">Kembali ke daftar</a>
        <div class="mb-6 mt-2 flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-bold text-ink [overflow-wrap:anywhere]">{{ $inquiry->event_name ?? $inquiry->organization }}</h2>
            <x-badge :variant="$inquiry->status->badge()">{{ $inquiry->status->label() }}</x-badge>
            <p class="w-full text-[13px] text-muted">{{ $inquiry->type->label() }} dari {{ $inquiry->organization }}, masuk {{ $inquiry->created_at->translatedFormat('d F Y H:i') }}. Kode {{ $inquiry->code }}.</p>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[1.6fr_1fr]">
            <div class="rounded-[5px] border border-line bg-white p-5">
                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    @foreach ($details as $label => $value)
                        <div class="min-w-0"><dt class="text-[12px] text-muted">{{ $label }}</dt><dd class="font-bold text-ink [overflow-wrap:anywhere]">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <h3 class="mt-6 border-t border-line pt-5 text-[12px] text-muted">Pesan</h3>
                <p class="mt-1 max-w-prose whitespace-pre-line text-sm leading-relaxed text-ink [overflow-wrap:anywhere]">{{ $inquiry->message }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <x-button :href="App\Services\WhatsApp\WaMeLink::url($inquiry->whatsapp, $inquiry->whatsappMessage())" target="_blank" rel="noopener" class="min-h-11">Hubungi lewat WhatsApp</x-button>
                    @if ($inquiry->attachment)
                        <x-button variant="outline" :href="route('admin.inquiries.attachment', $inquiry)" class="min-h-11">Unduh PDF</x-button>
                    @endif
                </div>
            </div>

            <form method="POST" action="{{ route('admin.inquiries.update', $inquiry) }}" data-submit-guard class="grid gap-4 rounded-[5px] border border-line bg-white p-5">
                @csrf
                @method('PATCH')
                <div>
                    <label for="status" class="mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink">Status</label>
                    <select id="status" name="status" class="min-h-11 w-full rounded-[5px] border border-line bg-white px-3 text-sm text-ink">
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}" @selected(old('status', $inquiry->status->value) === $option->value)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-textarea name="note" label="Catatan tim" :value="$inquiry->note" maxlength="2000" rows="5" hint="Hanya terlihat di halaman admin." />
                <x-button type="submit" class="min-h-11" data-loading-text="Menyimpan…">Simpan</x-button>
            </form>
        </div>

        @if ($booked->isNotEmpty() || $sessions !== null)
            <section id="tempat-acara" class="mt-6 scroll-mt-24 rounded-[5px] border border-line bg-white p-5" aria-labelledby="event-booking-title">
                <h3 id="event-booking-title" class="text-xl font-bold text-ink">Tempat untuk acara</h3>
                @if ($booked->isNotEmpty())
                    <ul class="mt-3 grid gap-2 text-sm">
                        @foreach ($booked as $reservation)
                            <li class="flex flex-wrap items-center gap-x-4">
                                <span class="font-bold text-ink">Pukul {{ $reservation->capacitySlot?->timeLabel() ?? '-' }}, {{ $reservation->guest_count }} kursi</span>
                                <a href="{{ route('admin.reservations.show', $reservation) }}" class="inline-flex min-h-11 items-center font-bold text-primary underline">Buka reservasi {{ $reservation->reservation_code }}</a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($inquiry->status !== \App\Enums\InquiryStatus::Approved)
                        <p class="mt-3 rounded-[5px] bg-blush px-4 py-3 text-[13px] text-blush-ink">Proposal ini tidak lagi disetujui, tetapi tempatnya masih dipesan. Batalkan dari detail reservasinya bila acaranya tidak jadi.</p>
                    @endif
                @endif
                @if ($sessions?->isNotEmpty())
                    <form method="POST" action="{{ route('admin.inquiries.book', $inquiry) }}" data-submit-guard class="mt-3 grid gap-4">
                        @csrf
                        <fieldset class="grid gap-2">
                            <legend class="mb-2 text-[13px] text-muted">Pilih sesi pada {{ $inquiry->event_date->translatedFormat('l, j F Y') }}. Kursinya langsung dipotong dari kuota.</legend>
                            @foreach ($sessions as $session)
                                <label class="flex min-h-11 items-center gap-3 rounded-[5px] border border-line px-4 py-2 text-sm {{ $session['seats'] > 0 ? 'cursor-pointer' : 'text-muted' }}">
                                    <input type="checkbox" name="slots[]" value="{{ $session['slot']->id }}" class="h-4 w-4 rounded-[3px] border-line text-primary" @checked(in_array((string) $session['slot']->id, old('slots', []))) @disabled($session['seats'] < 1)>
                                    <span><b class="tabular-nums">{{ $session['slot']->timeLabel() }}</b><span class="block text-[13px] text-muted">{{ match (true) {
                                        $session['seats'] < 1 => 'Penuh',
                                        $session['seats'] < $inquiry->guests => 'Memakai semua '.$session['seats'].' kursi yang tersisa',
                                        default => $session['seats'].' dari '.$session['remaining'].' kursi yang tersisa',
                                    } }}</span></span>
                                </label>
                            @endforeach
                        </fieldset>
                        @error('slots')<p class="text-[13px] text-red" role="alert">{{ $message }}</p>@enderror
                        @if ($sessions->max('seats') > 0)
                            <x-button type="submit" class="min-h-11 w-full sm:w-auto sm:justify-self-start" data-loading-text="Memesan…">Pesan tempatnya</x-button>
                        @endif
                    </form>
                @elseif ($sessions !== null && $booked->isEmpty())
                    <p class="mt-3 text-sm text-muted">Belum ada kuota di tanggal acara ini.@if (auth()->user()->isOwner()) <a href="{{ route('admin.capacity-slots.create') }}" class="font-bold text-primary underline">Buat kuotanya</a>@else Minta Owner membuatnya.@endif</p>
                @endif
            </section>
        @endif

        @can('delete', $inquiry)
            @php $upcoming = $booked->where('status', '!=', \App\Enums\ReservationStatus::Completed)->count(); @endphp
            @include('admin.partials.delete-zone', [
                'title' => 'Hapus pengajuan',
                'explanation' => 'Data pengirim dan berkas PDF ikut terhapus permanen.'.($upcoming > 0 ? ' Reservasinya tidak ikut batal dan tetap memakai kuota. Batalkan dulu bila acaranya tidak jadi.' : ''),
                'action' => route('admin.inquiries.destroy', $inquiry),
                'confirm' => 'Hapus pengajuan '.$inquiry->code.'?'.($upcoming > 0 ? " {$upcoming} sesi yang sudah dipesan tetap memakai kuota." : '').' Tindakan ini tidak dapat dibatalkan.',
                'buttonLabel' => 'Hapus Pengajuan',
            ])
        @endcan
    </div>
@endsection
