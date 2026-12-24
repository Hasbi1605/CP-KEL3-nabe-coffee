{{-- Parameter: $opening, $statuses, $branches (kosong untuk Admin Cabang) --}}
@php
    $questions = session()->hasOldInput() ? array_values((array) old('questions', [])) : $opening->questions;
    $select = 'min-h-11 w-full rounded-[5px] border border-line bg-white px-3 text-sm text-ink';
    $label = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
@endphp

<div class="grid items-start gap-6 xl:grid-cols-[1fr_1.15fr]">
    <section class="grid gap-5 rounded-[5px] border border-line bg-white p-5" aria-labelledby="opening-info">
        <h3 id="opening-info" class="text-xl font-bold text-ink">Tentang posisi</h3>
        <x-input name="title" label="Nama posisi" :value="$opening->title" required maxlength="100" />
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="type" class="{{ $label }}">Jenis kerja</label>
                <select id="type" name="type" class="{{ $select }}">
                    @foreach (App\Models\JobOpening::TYPES as $type)
                        <option @selected(old('type', $opening->type) === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            @if ($branches->isNotEmpty())
                <div>
                    <label for="branch_id" class="{{ $label }}">Cabang</label>
                    <select id="branch_id" name="branch_id" class="{{ $select }}">
                        <option value="">Semua cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) old('branch_id', $opening->branch_id) === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
        <x-input name="summary" label="Ringkasan di poster" :value="$opening->summary" required maxlength="200" />
        <x-textarea name="description" label="Penjelasan" :value="$opening->description" required maxlength="5000" rows="14" hint="Tulis judul bagian di satu baris, lalu isinya di bawahnya dengan awalan tanda hubung. Di website tampil sebagai judul dan daftar." />
        <div data-section-adder hidden>
            <p class="mb-2 text-[13px] font-bold text-ink">Tambah bagian penjelasan</p>
            <div class="flex flex-wrap gap-2">
                @foreach (['Yang akan kamu kerjakan', 'Yang kami cari', 'Jam kerja', 'Gaji', 'Yang kamu dapat'] as $heading)
                    <button type="button" data-add-section="{{ $heading }}" class="inline-flex min-h-10 cursor-pointer items-center rounded-[5px] border border-line bg-white px-3 text-[13px] font-bold text-primary hover:border-primary disabled:cursor-default disabled:opacity-40">{{ $heading }}</button>
                @endforeach
            </div>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-input name="closes_at" type="date" label="Tutup tanggal" :value="$opening->closes_at?->toDateString()" hint="Boleh dikosongkan." />
            <div>
                <label for="status" class="{{ $label }}">Status</label>
                <select id="status" name="status" class="{{ $select }}">
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(old('status', $opening->status->value) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-[12px] text-muted">Hanya yang Dibuka tampil di website.</p>
            </div>
        </div>
    </section>

    <section data-question-builder class="grid gap-4 rounded-[5px] border border-line bg-cream p-5" aria-labelledby="opening-form">
        <div>
            <h3 id="opening-form" class="text-xl font-bold text-ink">Formulir lamaran</h3>
            <p class="mt-1 text-[13px] leading-relaxed text-muted">Nama, WhatsApp, email, dan CV selalu ditanyakan. Tambahkan pertanyaan lain sesuai posisinya.</p>
        </div>
        @error('questions')<p class="text-[13px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
        <ul data-questions class="grid gap-3">
            @foreach ($questions as $index => $question)
                @include('admin.openings._question', ['key' => $index, 'index' => $index])
            @endforeach
        </ul>
        <p data-questions-empty @if (count($questions)) hidden @endif class="rounded-[5px] border border-dashed border-line px-4 py-6 text-center text-[13px] text-muted">Belum ada pertanyaan tambahan.</p>
        <div>
            <p class="mb-2 text-[13px] font-bold text-ink">Tambah pertanyaan</p>
            <div class="flex flex-wrap gap-2">
                @foreach (App\Enums\QuestionType::cases() as $type)
                    <button type="button" data-add-question="{{ $type->value }}" class="inline-flex min-h-10 cursor-pointer items-center rounded-[5px] border border-line bg-white px-3 text-[13px] font-bold text-primary hover:border-primary disabled:cursor-default disabled:opacity-40">{{ $type->label() }}</button>
                @endforeach
            </div>
        </div>
        <template>@include('admin.openings._question', ['key' => '__KEY__', 'index' => null, 'question' => []])</template>
    </section>
</div>

<div class="mt-6 flex flex-wrap gap-3">
    <x-button type="submit" class="min-h-11" data-loading-text="Menyimpan…">Simpan</x-button>
    @if ($opening->exists)
        <x-button variant="outline" :href="route('admin.openings.preview', $opening)" target="_blank" rel="noopener" class="min-h-11">Pratinjau versi tersimpan</x-button>
    @endif
</div>
