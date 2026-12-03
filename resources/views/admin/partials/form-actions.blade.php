{{--
    Tombol simpan + batal untuk form data master (Issue #67).
    Tombol simpan dikunci oleh resources/js/admin-form-guard.js saat form
    dikirim, sehingga klik ganda tidak membuat data dobel.
    Parameter: $submitLabel, $cancelUrl
--}}
<div class="flex flex-col-reverse gap-3 border-t border-line pt-5 sm:flex-row sm:items-center sm:justify-end">
    <x-button variant="outline" :href="$cancelUrl" class="min-h-11 w-full sm:w-auto">Batal</x-button>
    <x-button type="submit" variant="primary" data-loading-text="Menyimpan…" class="min-h-11 w-full disabled:cursor-wait disabled:opacity-70 disabled:hover:translate-y-0 sm:w-auto">{{ $submitLabel }}</x-button>
</div>
