@extends('layouts.admin')

@section('title', 'Ubah Lowongan')
@section('page_title', 'Karier')
@section('inline_errors', '1')

@section('content')
    <div class="w-full">
        <a href="{{ route('admin.openings.index') }}" class="inline-flex min-h-11 items-center text-[13px] font-bold text-primary hover:underline">Kembali ke daftar</a>
        <div class="mb-5 mt-2 flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-bold text-ink [overflow-wrap:anywhere]">{{ $opening->title }}</h2>
            <x-badge :variant="$opening->status->badge()">{{ $opening->status->label() }}</x-badge>
            @if ($opening->isAccepting())
                <a href="{{ route('career.show', $opening) }}" target="_blank" rel="noopener" class="text-[13px] font-bold text-primary hover:underline">Lihat di website</a>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.openings.update', $opening) }}" data-submit-guard>
            @csrf
            @method('PUT')
            @include('admin.openings._form')
        </form>

        @if ($opening->applications_count === 0)
            @include('admin.partials.delete-zone', [
                'title' => 'Hapus lowongan',
                'explanation' => 'Hanya lowongan yang belum punya pelamar yang bisa dihapus.',
                'action' => route('admin.openings.destroy', $opening),
                'confirm' => 'Hapus lowongan '.$opening->title.'? Tindakan ini tidak dapat dibatalkan.',
                'buttonLabel' => 'Hapus Lowongan',
            ])
        @endif
    </div>
@endsection
