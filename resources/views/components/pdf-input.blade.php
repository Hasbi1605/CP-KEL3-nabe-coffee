@props(['name', 'label', 'required' => false])

<div>
    <label for="{{ $name }}" class="mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink">
        {{ $label }} @if ($required)<span class="text-red">*</span>@endif
    </label>
    <input type="file" name="{{ $name }}" id="{{ $name }}" accept="application/pdf,.pdf" @required($required) data-max-mb="2" aria-describedby="{{ $name }}-hint"
           class="w-full rounded-[5px] border border-dashed border-line bg-cream px-4 py-3 text-[13px] text-ink file:mr-4 file:cursor-pointer file:rounded-full file:border-0 file:bg-primary file:px-4 file:py-2 file:text-[12px] file:font-bold file:text-white">
    <p id="{{ $name }}-hint" class="mt-1.5 text-[12px] text-muted">PDF, maksimal 2 MB.</p>
    @error($name)<p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
</div>
