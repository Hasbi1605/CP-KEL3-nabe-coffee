{{-- Status lamaran atau pengajuan yang sudah terverifikasi. --}}
@php($state = $submission->status)
<div id="submission-result" tabindex="-1" role="region" aria-label="Hasil cek status" class="status-result">
    <div class="ticket is-printed">
        <div class="ticket-top">
            <div class="flex flex-wrap items-center gap-x-4">
                <strong id="ticket-code" class="ticket-code">{{ $submission->code }}</strong>
                <button type="button" id="copy-code" class="hidden min-h-11 cursor-pointer text-[14px] font-bold underline underline-offset-4" aria-live="polite">Salin kode</button>
            </div>
            <p class="ticket-when [overflow-wrap:anywhere]">{{ $summary['title'] }}</p>
            <p class="ticket-where [overflow-wrap:anywhere]">{{ $summary['where'] }}</p>
            @if ($state->publicStamp())
                <span class="ticket-stamp" data-status="{{ $state->value === 'new' ? 'pending' : $state->value }}">{{ $state->publicStamp() }}</span>
            @endif
        </div>
        <div class="ticket-tear" aria-hidden="true"></div>
        <div class="ticket-body space-y-7">
            <h2 class="font-sans normal-case tracking-normal text-[24px] font-bold text-ink [overflow-wrap:anywhere]">Hai, {{ $submission->name }}.</h2>
            <div class="rounded-2xl bg-soft p-4 text-ink" role="status">
                <p class="text-[17px] font-bold">{{ $state->publicLabel() }}</p>
                <p class="mt-1 text-[15px]">{{ $state->publicNext() }}</p>
            </div>
            <dl class="ticket-facts border-t border-line pt-6">
                @foreach ($summary['facts'] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </div>
    </div>

    <div class="status-side">
        <div class="status-links">
            @if ($submission instanceof \App\Models\JobApplication)
                <a href="{{ route('career.index') }}#lowongan">Lihat lowongan lain</a>
            @endif
            <a href="https://www.instagram.com/nabecoffee.id/" target="_blank" rel="noopener noreferrer">Tanya kami di Instagram <span aria-hidden="true">&nearr;</span></a>
            <form method="POST" action="{{ route('reservation.status.reset') }}">
                @csrf
                <button type="submit">Cek kode lain</button>
            </form>
        </div>
    </div>
</div>
