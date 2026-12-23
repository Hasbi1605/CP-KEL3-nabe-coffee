@extends('layouts.admin')

@section('title', 'Tambah Lowongan')
@section('page_title', 'Karier')
@section('inline_errors', '1')

@section('content')
    <div class="w-full">
        <a href="{{ route('admin.openings.index') }}" class="inline-flex min-h-11 items-center text-[13px] font-bold text-primary hover:underline">Kembali ke daftar</a>
        <h2 class="mt-2 text-2xl font-bold text-ink">Tambah Lowongan</h2>

        <div class="my-5 flex flex-wrap items-end gap-x-6 gap-y-4 rounded-[5px] border border-line bg-white p-4">
            <div>
                <p class="mb-2 text-[13px] font-bold text-ink">Mulai dari template</p>
                <div class="flex flex-wrap gap-2">
                    @foreach (['' => 'Kosong'] + $templates as $key => $name)
                        @php($active = ! $copy && $template === $key)
                        <a href="{{ route('admin.openings.create', array_filter(['template' => $key])) }}" @if ($active) aria-current="true" @endif
                           @class(['inline-flex min-h-10 items-center rounded-[5px] border px-3 text-[13px] font-bold', 'border-primary bg-primary text-white' => $active, 'border-line text-ink hover:border-primary' => ! $active])>{{ $name }}</a>
                    @endforeach
                </div>
            </div>
            @if ($previous->isNotEmpty())
                <form method="GET" action="{{ route('admin.openings.create') }}" class="flex min-w-0 flex-wrap items-end gap-2">
                    <div class="min-w-0">
                        <label for="copy" class="mb-2 block text-[13px] font-bold text-ink">Atau salin lowongan lama</label>
                        <select id="copy" name="copy" class="min-h-10 max-w-full rounded-[5px] border border-line bg-white px-3 text-sm text-ink">
                            @foreach ($previous as $item)
                                <option value="{{ $item->id }}" @selected($copy === $item->id)>{{ $item->title }}, {{ $item->placeName() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-button type="submit" variant="outline" class="min-h-10 py-0!">Salin</x-button>
                </form>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.openings.store') }}" data-submit-guard>
            @csrf
            @include('admin.openings._form')
        </form>
    </div>
@endsection
