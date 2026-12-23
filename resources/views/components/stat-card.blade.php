@props(['label', 'value', 'detail' => null, 'href' => null])

@php($tag = $href ? 'a' : 'article')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'stat-card block rounded-[5px] border border-line bg-white p-[22px]']) }}>
    <span class="block text-[14px] text-muted">{{ $label }}</span>
    <strong class="mt-2 block font-display text-5xl font-bold leading-none text-ink">{{ $value }}</strong>
    @if ($detail)
        <small class="mt-2 block text-[13px] text-muted">{{ $detail }}</small>
    @endif
</{{ $tag }}>
