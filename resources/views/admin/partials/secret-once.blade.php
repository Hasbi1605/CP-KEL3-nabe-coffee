{{--
    Rahasia yang hanya tampil sekali (sandi sementara, kode cadangan).
    Parameter: $title, $note, $secret
--}}
<div class="mb-6 rounded-[5px] border border-primary bg-white p-4" role="status">
    <p class="text-[13px] font-bold wrap-anywhere text-ink">{{ $title }}</p>
    <p class="mt-1 text-[13px] leading-relaxed text-muted">{{ $note }}</p>
    <pre id="secret-once" class="mt-3 select-all whitespace-pre-wrap rounded-[5px] border border-line bg-cream px-3 py-2 font-mono text-base font-bold wrap-anywhere text-ink">{{ $secret }}</pre>
    <x-button variant="outline" data-copy="secret-once" class="mt-3 min-h-11">Salin</x-button>
</div>
