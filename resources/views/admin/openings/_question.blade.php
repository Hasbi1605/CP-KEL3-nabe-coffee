{{-- Satu kartu pertanyaan. Parameter: $key (unik per kartu), $question, $index (null untuk template) --}}
@php
    $options = $question['options'] ?? [];
    $box = 'w-full rounded-[5px] border border-line bg-white px-3 py-2.5 text-sm text-ink';
    $move = 'grid size-10 cursor-pointer place-items-center rounded-[5px] border border-line bg-white text-ink hover:border-primary hover:text-primary disabled:cursor-default disabled:opacity-35';
@endphp
<li data-question class="rounded-[5px] border border-line bg-white p-4">
    <input type="hidden" name="questions[{{ $key }}][id]" value="{{ $question['id'] ?? $key }}">
    <div class="flex items-center justify-between gap-3">
        <p data-number class="text-[12px] font-bold text-muted">Pertanyaan</p>
        <div class="flex gap-1.5">
            <button type="button" data-move="-1" aria-label="Naikkan pertanyaan" class="{{ $move }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 7-7 7 7M12 5v14" /></svg></button>
            <button type="button" data-move="1" aria-label="Turunkan pertanyaan" class="{{ $move }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 12-7 7-7-7M12 19V5" /></svg></button>
            <button type="button" data-remove aria-label="Hapus pertanyaan" class="{{ $move }} text-blush-ink! hover:border-red!"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
        </div>
    </div>
    <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_190px]">
        <div>
            <label for="label-{{ $key }}" class="sr-only">Isi pertanyaan</label>
            <input type="text" id="label-{{ $key }}" data-label name="questions[{{ $key }}][label]" value="{{ $question['label'] ?? '' }}" maxlength="200" required placeholder="Tulis pertanyaan" class="{{ $box }}">
        </div>
        <div>
            <label for="type-{{ $key }}" class="sr-only">Jenis jawaban</label>
            <select id="type-{{ $key }}" data-type name="questions[{{ $key }}][type]" class="{{ $box }}">
                @foreach (App\Enums\QuestionType::cases() as $type)
                    <option value="{{ $type->value }}" @selected(($question['type'] ?? '') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div data-options class="mt-3">
        <label for="options-{{ $key }}" class="mb-1 block text-[13px] font-bold text-ink">Pilihan jawaban, satu per baris</label>
        <textarea id="options-{{ $key }}" name="questions[{{ $key }}][options]" rows="4" class="{{ $box }}">{{ is_array($options) ? implode("\n", $options) : $options }}</textarea>
    </div>
    @if ($index !== null)
        @foreach (['label', 'type', 'options', 'options.*'] as $part)
            @error("questions.$index.$part")<p class="mt-2 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
        @endforeach
    @endif
    <label class="mt-3 inline-flex min-h-10 cursor-pointer items-center gap-2 text-sm text-ink">
        <input type="checkbox" name="questions[{{ $key }}][required]" value="1" @checked($question['required'] ?? false) class="size-4 rounded border-line text-primary">
        Wajib dijawab
    </label>
</li>
