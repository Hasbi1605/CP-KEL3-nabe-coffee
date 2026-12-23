@props(['name', 'label', 'value' => null, 'required' => false, 'rows' => 4, 'hint' => null, 'id' => null])

@php
    // Sama seperti x-input: answers[q1] menjadi answers.q1 untuk old() dan pesan error.
    $errorKey = trim((string) preg_replace('/\[([^\]]*)\]/', '.$1', $name), '.');
    $id ??= $name;
@endphp

<div>
    <label for="{{ $id }}" class="mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink">
        {{ $label }} @if ($required)<span class="text-red">*</span>@endif
    </label>
    <textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $rows }}" @required($required) @error($errorKey) aria-invalid="true" @enderror
        {{ $attributes->class(['w-full rounded-[5px] border bg-white px-4 py-3 text-[14px] leading-relaxed text-ink placeholder:text-muted/60 focus:border-primary focus:ring-1 focus:ring-primary', 'border-red' => $errors->has($errorKey), 'border-line' => ! $errors->has($errorKey)]) }}>{{ old($errorKey, $value) }}</textarea>
    @if ($hint)<p class="mt-1.5 text-[12px] text-muted">{{ $hint }}</p>@endif
    @error($errorKey)<p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
</div>
