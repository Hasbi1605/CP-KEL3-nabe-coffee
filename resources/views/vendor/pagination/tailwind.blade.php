@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-between gap-4">
        <div class="flex flex-1 justify-between sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="relative inline-flex cursor-default items-center rounded-[5px] border border-line bg-cream px-4 py-2 text-[13px] font-medium leading-5 text-muted">
                    Sebelumnya
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="relative inline-flex items-center rounded-[5px] border border-line bg-white px-4 py-2 text-[13px] font-bold leading-5 text-ink transition hover:border-primary hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    Sebelumnya
                </a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="relative ml-3 inline-flex items-center rounded-[5px] border border-line bg-white px-4 py-2 text-[13px] font-bold leading-5 text-ink transition hover:border-primary hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    Berikutnya
                </a>
            @else
                <span class="relative ml-3 inline-flex cursor-default items-center rounded-[5px] border border-line bg-cream px-4 py-2 text-[13px] font-medium leading-5 text-muted">
                    Berikutnya
                </span>
            @endif
        </div>

        <div class="hidden sm:flex sm:flex-1 sm:flex-wrap sm:items-center sm:justify-between sm:gap-3">
            <div>
                <p class="text-[13px] leading-5 text-muted">
                    Menampilkan
                    @if ($paginator->firstItem())
                        <span class="font-bold text-ink">{{ $paginator->firstItem() }}</span>
                        sampai
                        <span class="font-bold text-ink">{{ $paginator->lastItem() }}</span>
                    @else
                        {{ $paginator->count() }}
                    @endif
                    dari
                    <span class="font-bold text-ink">{{ $paginator->total() }}</span>
                    hasil
                </p>
            </div>

            <div>
                <span class="relative z-0 inline-flex rounded-[5px] shadow-xs">
                    {{-- Tombol Halaman Sebelumnya --}}
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" aria-label="Sebelumnya">
                            <span class="relative inline-flex cursor-default items-center rounded-l-[5px] border border-line bg-cream px-2.5 py-2 text-[13px] font-medium leading-5 text-muted" aria-hidden="true">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="relative inline-flex items-center rounded-l-[5px] border border-line bg-white px-2.5 py-2 text-[13px] font-medium leading-5 text-ink transition hover:bg-cream hover:text-primary focus:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" aria-label="Sebelumnya">
                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @endif

                    {{-- Nomor Halaman --}}
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span aria-disabled="true">
                                <span class="relative -ml-px inline-flex cursor-default items-center border border-line bg-white px-3.5 py-2 text-[13px] font-medium leading-5 text-muted">{{ $element }}</span>
                            </span>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page">
                                        <span class="relative -ml-px inline-flex cursor-default items-center border border-primary bg-primary px-3.5 py-2 text-[13px] font-bold leading-5 text-white">{{ $page }}</span>
                                    </span>
                                @else
                                    <a href="{{ $url }}" class="relative -ml-px inline-flex items-center border border-line bg-white px-3.5 py-2 text-[13px] font-medium leading-5 text-ink transition hover:bg-cream hover:text-primary focus:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" aria-label="Ke halaman {{ $page }}">
                                        {{ $page }}
                                    </a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Tombol Halaman Berikutnya --}}
                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="relative -ml-px inline-flex items-center rounded-r-[5px] border border-line bg-white px-2.5 py-2 text-[13px] font-medium leading-5 text-ink transition hover:bg-cream hover:text-primary focus:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" aria-label="Berikutnya">
                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @else
                        <span aria-disabled="true" aria-label="Berikutnya">
                            <span class="relative -ml-px inline-flex cursor-default items-center rounded-r-[5px] border border-line bg-cream px-2.5 py-2 text-[13px] font-medium leading-5 text-muted" aria-hidden="true">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @endif
                </span>
            </div>
        </div>
    </nav>
@endif
