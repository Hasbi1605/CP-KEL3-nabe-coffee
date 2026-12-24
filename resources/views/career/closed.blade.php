@extends('layouts.app')

@section('title', $opening->title.' sudah ditutup — Career Nabe Coffee')

@section('content')
    <section class="home-section">
        <h1 class="section-title [overflow-wrap:anywhere]">LOWONGAN SUDAH DITUTUP.</h1>
        <p class="mt-6 max-w-xl text-lg leading-relaxed text-muted [overflow-wrap:anywhere]">Posisi {{ $opening->title }} sudah tidak menerima lamaran. Terima kasih sudah mampir.</p>

        @if ($others->isNotEmpty())
            <h2 class="mt-10 text-3xl">YANG MASIH DIBUKA</h2>
            <ul class="mt-4 max-w-2xl border-t border-line">
                @foreach ($others as $other)
                    <li class="border-b border-line">
                        <a href="{{ route('career.show', $other) }}" class="flex min-h-14 flex-wrap items-center justify-between gap-x-4 py-3 hover:text-primary">
                            <strong class="text-lg [overflow-wrap:anywhere]">{{ $other->title }}</strong>
                            <span class="text-sm text-muted">{{ $other->type }}, {{ $other->placeName() }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-4 text-muted">Belum ada lowongan lain saat ini.</p>
        @endif

        <x-button :href="route('career.index').'#lowongan'" class="mt-8 rounded-full! px-9! py-4!">Ke halaman Career</x-button>
    </section>
@endsection
