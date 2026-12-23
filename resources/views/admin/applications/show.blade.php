@extends('layouts.admin')

@section('title', 'Lamaran '.$application->name)
@section('page_title', 'Karier')

@php
    $greeting = 'Halo '.$application->name.', kami dari Nabe Coffee. Terima kasih sudah melamar sebagai '.$application->opening->title.' ('.$application->code.').';
@endphp

@section('content')
    <div class="w-full">
        <a href="{{ route('admin.applications.index') }}" class="inline-flex min-h-11 items-center text-[13px] font-bold text-primary hover:underline">Kembali ke daftar</a>
        <div class="mb-6 mt-2 flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-bold text-ink [overflow-wrap:anywhere]">{{ $application->name }}</h2>
            <x-badge :variant="$application->status->badge()">{{ $application->status->label() }}</x-badge>
            <p class="w-full text-[13px] text-muted">{{ $application->opening->title }}, {{ $application->opening->placeName() }}. Masuk {{ $application->created_at->translatedFormat('d F Y H:i') }}. Kode {{ $application->code }}.</p>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[1.6fr_1fr]">
            <div class="rounded-[5px] border border-line bg-white p-5">
                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div class="min-w-0"><dt class="text-[12px] text-muted">WhatsApp</dt><dd class="font-bold text-ink">{{ $application->whatsapp }}</dd></div>
                    <div class="min-w-0"><dt class="text-[12px] text-muted">Email</dt><dd class="font-bold text-ink [overflow-wrap:anywhere]">{{ $application->email }}</dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-3">
                    <x-button :href="route('admin.applications.cv', $application)" class="min-h-11">Unduh CV</x-button>
                    <x-button variant="outline" :href="App\Services\WhatsApp\WaMeLink::url($application->whatsapp, $greeting)" target="_blank" rel="noopener" class="min-h-11">Hubungi di WhatsApp</x-button>
                </div>
                @if ($application->answers)
                    <dl class="mt-6 grid gap-5 border-t border-line pt-5 text-sm">
                        @foreach ($application->answers as $item)
                            @php($answer = $item['answer'])
                            <div>
                                <dt class="text-[13px] text-muted">{{ $item['label'] }}</dt>
                                <dd class="mt-0.5 max-w-prose whitespace-pre-line font-bold leading-relaxed text-ink [overflow-wrap:anywhere]">@if (blank($answer))<span class="font-normal text-muted">Tidak dijawab</span>@elseif (is_array($answer)){{ implode(', ', $answer) }}@elseif ($item['type'] === 'date'){{ Illuminate\Support\Carbon::parse($answer)->translatedFormat('j F Y') }}@else{{ $answer }}@endif</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>

            <form method="POST" action="{{ route('admin.applications.update', $application) }}" data-submit-guard class="grid gap-4 rounded-[5px] border border-line bg-white p-5">
                @csrf
                @method('PATCH')
                <div>
                    <label for="status" class="mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink">Status</label>
                    <select id="status" name="status" class="min-h-11 w-full rounded-[5px] border border-line bg-white px-3 text-sm text-ink">
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}" @selected(old('status', $application->status->value) === $option->value)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-textarea name="note" label="Catatan tim" :value="$application->note" maxlength="2000" rows="5" hint="Hanya terlihat di halaman admin." />
                <x-button type="submit" class="min-h-11" data-loading-text="Menyimpan…">Simpan</x-button>
            </form>
        </div>

        @can('delete', $application)
            @include('admin.partials.delete-zone', [
                'title' => 'Hapus lamaran',
                'explanation' => 'Data pelamar dan CV ikut terhapus permanen.',
                'action' => route('admin.applications.destroy', $application),
                'confirm' => 'Hapus lamaran '.$application->name.'? Tindakan ini tidak dapat dibatalkan.',
                'buttonLabel' => 'Hapus Lamaran',
            ])
        @endcan
    </div>
@endsection
