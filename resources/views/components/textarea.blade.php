@props(['name', 'label', 'value' => null, 'required' => false, 'rows' => 4, 'hint' => null])

<div>
    <label for="{{ $name }}" class="mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink">
        {{ $label }} @if ($required)<span class="text-red">*</span>@endif
    </label>
    <textarea name="{{ $name }}" id="{{ $name }}" rows="{{ $rows }}" @required($required) @error($name) aria-invalid="true" @enderror
        {{ $attributes->class(['w-full rounded-[5px] border bg-white px-4 py-3 text-[14px] leading-relaxed text-ink placeholder:text-muted/60 focus:border-primary focus:ring-1 focus:ring-primary', 'border-red' => $errors->has($name), 'border-line' => ! $errors->has($name)]) }}>{{ old($name, $value) }}</textarea>
    @if ($hint)<p class="mt-1.5 text-[12px] text-muted">{{ $hint }}</p>@endif
    @error($name)<p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
</div>
