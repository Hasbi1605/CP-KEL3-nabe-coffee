{{--
    Area hapus yang seragam di halaman detail data master (Issue #67).
    Penjaga penghapusan di server (PR #61) tetap berlaku: bila data masih
    dipakai, server menolak dan pesan alasannya tampil di atas halaman.
    Parameter:
      - $title       : judul area, mis. 'Hapus cabang'
      - $explanation : penjelasan singkat kapan penghapusan ditolak
      - $action      : URL route destroy
      - $confirm     : teks konfirmasi browser (jangan diubah tanpa alasan)
      - $buttonLabel : label tombol, mis. 'Hapus Cabang'
--}}
<section aria-labelledby="delete-zone-title" class="mt-6 rounded-[5px] border border-red/30 bg-white p-5">
    <h2 id="delete-zone-title" class="text-[13px] font-bold uppercase tracking-wider text-blush-ink">{{ $title }}</h2>
    <p class="mt-2 max-w-prose text-[13px] leading-relaxed text-muted">{{ $explanation }}</p>
    <form action="{{ $action }}" method="POST" class="mt-4" data-submit-guard onsubmit="return confirm(@js($confirm))">
        @csrf
        @method('DELETE')
        <button type="submit" data-loading-text="Menghapus…" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-[5px] bg-red px-6 py-3 text-[13px] font-bold text-white transition-all duration-200 hover:brightness-95 focus-visible:outline-red disabled:cursor-wait disabled:opacity-70 sm:w-auto">{{ $buttonLabel }}</button>
    </form>
</section>
