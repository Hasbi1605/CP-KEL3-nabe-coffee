<div
    class="chat-widget is-moving fixed bottom-4 right-4 sm:bottom-6 sm:right-6 z-40 flex flex-col items-end gap-3"
    data-chatbot-widget
    data-endpoint="{{ route('chatbot.message') }}"
>
    {{-- Panel Percakapan Chatbot --}}
    <section
        id="nabe-chatbot-panel"
        class="chat-panel"
        aria-label="Chat Nabe Buddy"
        tabindex="-1"
        aria-hidden="true" inert
    >
        <header class="chat-head">
            <x-nabe-buddy class="w-14 self-end" />
            <div class="min-w-0 flex-1 py-3.5">
                <strong class="block font-display text-[26px] font-bold uppercase leading-none">Nabe Buddy</strong>
                <label for="nabe-chatbot-branch" class="sr-only">Cabang acuan chatbot</label>
                <select id="nabe-chatbot-branch" aria-label="Cabang chatbot" class="chat-branch">
                    @if ($branches->isEmpty())
                        <option value="">Data cabang belum tersedia</option>
                    @else
                        <option value="">Semua cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    @endif
                </select>
                {{-- Pengganti <select> selama panel bergerak di HP, lihat chat.css. --}}
                <span data-chatbot-branch-now class="chat-branch-now" aria-hidden="true"></span>
            </div>
            <button
                type="button"
                id="nabe-chatbot-close"
                aria-label="Tutup chatbot"
                class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </header>

        {{-- Daftar Pesan --}}
        <div
            id="nabe-chatbot-messages"
            class="chat-messages"
            role="log"
            aria-live="polite"
            aria-atomic="false"
        >
            <div class="chat-hello">
                <p class="font-display text-[42px] font-bold uppercase leading-[.92] text-primary">Halo!<br>Mau ngopi di mana?</p>
                <p class="mt-3 text-[15px] leading-relaxed text-ink">Tanya menu, promo, jam buka, atau cara reservasi. Aku bantu carikan.</p>
            </div>
            {{-- Dipindah ke bawah pesan terakhir selama jawaban disiapkan --}}
            <div id="nabe-chatbot-loading" class="chat-typing hidden">
                <span class="chat-loading-dot" aria-hidden="true"></span>
                <span class="chat-loading-dot" aria-hidden="true"></span>
                <span class="chat-loading-dot" aria-hidden="true"></span>
                <span class="sr-only">Nabe Buddy sedang menyiapkan jawaban…</span>
            </div>
        </div>

        <div
            id="nabe-chatbot-error"
            class="hidden items-center justify-between gap-2 border-t border-red/30 bg-blush/60 px-4 py-2 text-[11px] text-blush-ink"
            role="alert"
        >
            <span id="nabe-chatbot-error-text" class="min-w-0 wrap-anywhere"></span>
            <button type="button" id="nabe-chatbot-retry" hidden class="min-h-11 shrink-0 cursor-pointer px-1 font-bold underline">Coba lagi</button>
            <button
                type="button"
                id="nabe-chatbot-error-dismiss"
                aria-label="Tutup pesan kendala"
                class="shrink-0 font-bold underline cursor-pointer"
            >
                Tutup
            </button>
        </div>

        {{-- Topik Cepat --}}
        <div class="chat-prompts" aria-label="Pertanyaan cepat">
            @foreach ([
                'Rekomendasi menu',
                'Promo hari ini',
                'Jam & lokasi',
                'Cara reservasi',
                'Cek status',
            ] as $prompt)
                <button
                    type="button"
                    data-chatbot-prompt="{{ $prompt }}"
                >
                    {{ $prompt }}
                </button>
            @endforeach
            <a
                href="{{ route('menu.index') }}"
            >
                Katalog menu ↗
            </a>
            <a
                href="{{ url('/#outlet') }}"
            >
                Info cabang ↗
            </a>
        </div>

        {{-- Form Input Pesan --}}
        <form id="nabe-chatbot-form" class="chat-form" novalidate>
            <input
                type="text"
                id="nabe-chatbot-input"
                aria-label="Pesan chatbot"
                placeholder="Tanya Nabe Buddy…"
                maxlength="500"
                autocomplete="off"
                class="min-w-0 flex-1 bg-transparent py-2 pl-5 text-base text-ink placeholder:text-muted"
            />
            <button
                type="submit"
                id="nabe-chatbot-submit"
                aria-label="Kirim pesan"
                class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 10.5L12 3m0 0l7.5 7.5M12 3v18" />
                </svg>
            </button>
        </form>
    </section>

    {{-- Tombol Pil Mengambang ("Hai, Nabe di sini!") --}}
    <button
        type="button"
        id="nabe-chatbot-launcher"
        aria-expanded="false"
        aria-controls="nabe-chatbot-panel"
        class="chat-launcher"
    >
        <x-nabe-buddy />
        <span data-chatbot-launcher-label class="max-lg:sr-only">Hai, Nabe di sini!</span>
    </button>
</div>
