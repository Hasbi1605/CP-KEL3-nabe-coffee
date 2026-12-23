<nav aria-label="Karier" class="mb-5 flex gap-6 border-b border-line">
    @foreach (['admin.openings.index' => 'Lowongan', 'admin.applications.index' => 'Lamaran'] as $route => $tab)
        @php($current = request()->routeIs($route))
        <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif
           @class(['-mb-px inline-flex min-h-11 items-center border-b-2 text-sm font-bold', 'border-primary text-primary' => $current, 'border-transparent text-muted hover:text-ink' => ! $current])>{{ $tab }}</a>
    @endforeach
</nav>
