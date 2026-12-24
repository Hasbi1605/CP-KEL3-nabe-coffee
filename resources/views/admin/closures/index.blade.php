@extends('layouts.admin')

@section('title', 'Tutup Cabang')
@section('page_title', 'Tutup Cabang')

@section('content')
    @php
        $labelClass = 'mb-1 block text-[13px] font-bold text-ink';
        $controlClass = 'w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink';
    @endphp
    <div class="w-full max-w-4xl">
        <p class="mb-6 max-w-prose text-[13px] leading-relaxed text-muted">Untuk libur mendadak atau acara khusus. Pada tanggal tutup, pelanggan tidak bisa reservasi.</p>

        <form method="POST" action="{{ route('admin.closures.store') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4" data-submit-guard>
            @csrf
            @if ($canPickBranch)
                <div class="w-full sm:w-auto">
                    <label for="branch_id" class="{{ $labelClass }}">Cabang</label>
                    <select id="branch_id" name="branch_id" required class="{{ $controlClass }}">
                        <option value="">Pilih cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="w-full sm:w-auto">
                <label for="date_from" class="{{ $labelClass }}">Mulai tanggal</label>
                <input type="date" id="date_from" name="date_from" required min="{{ today()->toDateString() }}" value="{{ old('date_from') }}" class="{{ $controlClass }}">
            </div>
            <div class="w-full sm:w-auto">
                <label for="date_to" class="{{ $labelClass }}">Sampai tanggal</label>
                <input type="date" id="date_to" name="date_to" required min="{{ today()->toDateString() }}" value="{{ old('date_to') }}" aria-describedby="date_to-hint" class="{{ $controlClass }}">
            </div>
            <div class="w-full min-w-48 sm:w-auto sm:flex-1">
                <label for="reason" class="{{ $labelClass }}">Alasan (boleh kosong)</label>
                <input type="text" id="reason" name="reason" maxlength="150" value="{{ old('reason') }}" class="{{ $controlClass }}">
            </div>
            <button type="submit" class="act act-main w-full sm:w-auto" data-loading-text="Menyimpan…">Tutup cabang</button>
            <p id="date_to-hint" class="w-full text-[13px] text-muted">Untuk satu hari, isi tanggal yang sama. Paling lama {{ $maxDays }} hari.</p>
        </form>

        @if ($closures->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                <p class="text-[15px] font-bold text-ink">Tidak ada jadwal tutup.</p>
            </div>
        @else
            <div class="overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="admin-records w-full text-left text-[13px]">
                    <caption class="sr-only">Jadwal tutup cabang yang berjalan dan akan datang</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="px-3 py-2.5">Jadwal tutup</th>
                            <th scope="col" class="px-3 py-2.5">Reservasi aktif</th>
                            <th scope="col" class="px-3 py-2.5">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($closures as $closure)
                            <tr class="border-b border-line/60 align-top last:border-b-0">
                                <th scope="row" class="px-3 py-3 text-left font-normal">
                                    <span class="block font-bold text-ink">{{ $closure->branch->name }}</span>
                                    <span class="block">{{ $closure->periodLabel() }}</span>
                                    @if ($closure->reason)
                                        <span class="block break-words text-muted">{{ $closure->reason }}</span>
                                    @endif
                                </th>
                                <td class="px-3 py-3">
                                    @if ($affected[$closure->id]->isEmpty())
                                        <span class="text-muted">Tidak ada</span>
                                    @else
                                        <details>
                                            <summary class="cursor-pointer font-bold text-primary">{{ $affected[$closure->id]->count() }} reservasi</summary>
                                            @foreach ($affected[$closure->id] as $reservation)
                                                <a href="{{ route('admin.reservations.show', $reservation) }}" class="block py-1.5 text-primary underline">{{ $reservation->reservation_code }}, {{ $reservation->reservation_date->translatedFormat('j M') }}</a>
                                            @endforeach
                                        </details>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    <form method="POST" action="{{ route('admin.closures.destroy', $closure) }}" data-submit-guard data-keep-scroll data-confirm="Buka lagi {{ $closure->branch->name }} untuk {{ $closure->periodLabel() }}? Pelanggan bisa reservasi lagi." data-confirm-label="Buka lagi">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="act">Buka lagi<span class="sr-only"> {{ $closure->branch->name }}, {{ $closure->periodLabel() }}</span></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
