@props([
    'branch' => null,
    'branches' => null,
    'index' => null,
])

@php
    $isSingle = $branch !== null;
    $items = $isSingle ? [$branch] : collect($branches ?? []);
    // Hanya pasangkan foto resmi: [siang, malam, lebar, tinggi]. Unggahan admin tetap memakai foto tunggal.
    $photoPair = fn (?string $image): ?array => match ($image) {
        'images/branches/kusumanegara.jpg' => ['kusumanegara.jpg', 'kusumanegara-night.jpg', 1600, 1067],
        'images/branches/demangan.jpg' => ['demangan-day.jpg', 'demangan.jpg', 1280, 853],
        'images/branches/soragan.jpg' => ['soragan-day.jpg', 'soragan.jpg', 1600, 1143],
        'images/branches/batikan.jpg' => ['batikan.jpg', 'batikan-night.jpg', 1600, 1280],
        default => null,
    };
@endphp

@if(!$isSingle)
    <div hidden data-branch-tabs role="tablist" aria-label="Pilih cabang Nabe" class="branch-fan">
        @foreach ($items as $item)
            @php
                $tabImage = data_get($item, 'image');
                $tabPair = $photoPair($tabImage);
                $tabUrl = \App\Models\Branch::resolveImageUrl($tabImage);
                $tabHours = \App\Models\Branch::formatOperatingHours(data_get($item, 'opens_at'), data_get($item, 'closes_at'));
            @endphp
            <button type="button" id="branch-tab-{{ $loop->index }}" role="tab" aria-controls="branch-panel-{{ $loop->index }}"
                    aria-selected="{{ $loop->first ? 'true' : 'false' }}" class="branch-photo">
                <span class="branch-print">
                    <span class="branch-view">
                        @if ($tabPair && $tabUrl)
                            <img src="{{ asset('images/branches/'.$tabPair[0]) }}" alt="" loading="lazy">
                            <img src="{{ asset('images/branches/'.$tabPair[1]) }}" alt="" loading="lazy" class="branch-night">
                        @else
                            <img src="{{ $tabUrl ?? asset('images/brand/logo-nabe-480.png') }}" alt="" loading="lazy" @class(['object-contain! p-8' => ! $tabUrl])>
                        @endif
                    </span>
                    <span class="font-hand text-2xl leading-none text-ink sm:text-3xl">{{ Str::after(data_get($item, 'name'), 'Nabe Coffee ') }}</span>
                    @if ($tabHours)<span class="mt-1 block text-xs text-muted">{{ $tabHours }} WIB</span>@endif
                </span>
            </button>
        @endforeach
    </div>
    <div {{ $attributes->merge(['class' => 'outlet-detail-grid flex flex-col gap-8 w-full']) }}>
@endif

@foreach($items as $idx => $item)
    @php
        // Normalisasi data cabang dari Array atau Eloquent Model
        $rawName = is_array($item) ? ($item['name'] ?? '') : ($item->name ?? '');
        $name = str_starts_with($rawName, 'Nabe Coffee') ? $rawName : 'Nabe Coffee ' . $rawName;
        $cleanName = trim(preg_replace('/^Nabe Coffee\s*/i', '', $name));

        $address = is_array($item) ? ($item['address'] ?? '') : ($item->address ?? '');

        // Jam operasional
        $hours = is_array($item) ? ($item['hours'] ?? null) : ($item->hours ?? null);
        if (!$hours) {
            $opensAt = is_array($item) ? ($item['opens_at'] ?? null) : ($item->opens_at ?? null);
            $closesAt = is_array($item) ? ($item['closes_at'] ?? null) : ($item->closes_at ?? null);
            if ($opensAt && $closesAt) {
                $hours = \App\Models\Branch::formatOperatingHours((string) $opensAt, (string) $closesAt);
            }
            // Tanpa opens_at/closes_at dari database, jam tidak ditebak.
        }

        // WhatsApp admin & link wa.me (HANYA dibuat jika kontak valid dikonfigurasi)
        $itemIndex = $index ?? ($idx + 1);
        $paddedIndex = str_pad((string)$itemIndex, 2, '0', STR_PAD_LEFT);

        $whatsapp = is_array($item)
            ? ($item['admin_whatsapp'] ?? $item['whatsapp'] ?? $item['phone'] ?? null)
            : ($item->admin_whatsapp ?? $item->whatsapp ?? $item->phone ?? null);

        $waUrl = null;
        if (!empty($whatsapp)) {
            $cleanWa = preg_replace('/[^0-9]/', '', (string)$whatsapp);
            if ($cleanWa !== '') {
                if (str_starts_with($cleanWa, '0')) {
                    $cleanWa = '62' . substr($cleanWa, 1);
                } elseif (!str_starts_with($cleanWa, '62')) {
                    $cleanWa = '62' . $cleanWa;
                }
                $waText = rawurlencode("Halo Nabe Coffee {$cleanName}, saya ingin menanyakan informasi tentang reservasi / outlet.");
                $waUrl = "https://wa.me/{$cleanWa}?text={$waText}";
            }
        }

        // Google Maps Query & Embed URL (tanpa API key)
        $mapsUrl = is_array($item) ? ($item['maps_url'] ?? null) : ($item->maps_url ?? null);
        $mapsQuery = is_array($item) ? ($item['maps_query'] ?? null) : ($item->maps_query ?? null);
        if (!$mapsQuery) {
            $mapsQuery = "{$name}, {$address}";
        }
        $encodedQuery = urlencode($mapsQuery);

        $mapsEmbedUrl = is_array($item) ? ($item['maps_embed_url'] ?? null) : ($item->maps_embed_url ?? null);
        if (!$mapsEmbedUrl) {
            $mapsEmbedUrl = "https://maps.google.com/maps?q={$encodedQuery}&t=&z=15&ie=UTF8&iwloc=&output=embed";
        }

        $directMapsUrl = $mapsUrl ?: "https://www.google.com/maps/search/?api=1&query={$encodedQuery}";

        // Gambar cabang: hanya foto lokal (aset repo images/... atau
        // unggahan storage/...) yang benar-benar ada, diresolusi lewat
        // Branch::resolveImageUrl(). Tanpa foto, kartu memakai wadah netral
        // berlogo Nabe — tidak ada fallback Unsplash atau foto cabang lain.
        $image = is_array($item) ? ($item['image'] ?? null) : ($item->image ?? null);
        $imageUrl = \App\Models\Branch::resolveImageUrl(is_string($image) ? $image : null);

        // Label Cabang Utama murni dari data eksplisit (tidak mengikuti posisi kartu)
        $isMain = is_array($item) ? (bool)($item['is_main'] ?? false) : (bool)($item->is_main ?? false);

        // Fasilitas hanya ditampilkan bila diberikan oleh data terverifikasi.
        // Tanpa data fasilitas, tidak ada label yang dikarang di tampilan.
        $facilities = is_array($item) ? ($item['facilities'] ?? null) : ($item->facilities ?? null);
        $facilities = is_array($facilities) ? array_values(array_filter($facilities, fn ($f) => trim((string) $f) !== '')) : [];
        $views = $photoPair(is_string($image) ? $image : null);

        $eyebrowCity = is_array($item) ? ($item['city'] ?? 'YOGYAKARTA') : ($item->city ?? 'YOGYAKARTA');
    @endphp

    @if($isSingle)
        <article {{ $attributes->class(['outlet-detail bg-white border border-line rounded-[5px] overflow-hidden shadow-xs grid grid-cols-1 lg:grid-cols-2']) }}>
    @else
        <article id="branch-panel-{{ $loop->index }}" class="outlet-detail bg-white border border-line rounded-[5px] overflow-hidden shadow-xs grid grid-cols-1 lg:grid-cols-2">
    @endif
        {{-- Kolom Kiri: Foto Cabang --}}
        <div class="relative w-full self-center bg-soft">
            @if ($imageUrl && $views)
                @php [$day, $night, $width, $height] = $views; @endphp
                <img src="{{ asset('images/branches/'.$day) }}" alt="{{ $cleanName }} pada siang hari"
                     width="{{ $width }}" height="{{ $height }}" loading="lazy" class="w-full h-auto object-cover">
                <img src="{{ asset('images/branches/'.$night) }}" alt="{{ $cleanName }} pada malam hari"
                     width="{{ $width }}" height="{{ $height }}" loading="lazy" aria-hidden="true"
                     class="night-photo absolute inset-0 size-full object-cover">
                <div hidden data-day-switch role="group" aria-label="Suasana {{ $cleanName }}" class="absolute bottom-3 left-3 flex rounded-[5px] bg-white p-1">
                    @foreach (['Siang', 'Malam'] as $period)
                        <button type="button" class="min-h-11 rounded-[4px] px-5 text-sm font-bold aria-pressed:bg-primary-dark aria-pressed:text-white"
                                aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $period }}</button>
                    @endforeach
                </div>
            @elseif ($imageUrl)
                <img src="{{ $imageUrl }}" alt="Foto Cabang {{ $cleanName }}" loading="lazy" class="w-full h-auto object-cover">
            @else
                <div class="grid aspect-3/2 place-items-center" aria-hidden="true">
                    <img
                        src="{{ asset('images/brand/logo-nabe-480.png') }}"
                        alt=""
                        class="h-16 w-auto opacity-70"
                    >
                </div>
            @endif
            @if($isMain)
                <div class="absolute top-4 left-4 bg-gold text-gold-ink text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-[4px] shadow-xs">
                    Cabang Utama
                </div>
            @endif
        </div>

        {{-- Kolom Kanan: Detail Informasi, Embed Google Maps & Tombol Aksi --}}
        <div class="p-4 sm:p-6 flex flex-col justify-center">
            <div>
                {{-- Eyebrow & Judul --}}
                <span class="text-[11px] font-bold uppercase tracking-wider text-muted block mb-1 font-sans">
                    {{ strtoupper($eyebrowCity) }} / {{ $paddedIndex }}
                </span>
                <h3 class="font-display font-bold text-3xl sm:text-4xl text-ink uppercase leading-none mb-3">
                    {{ $name }}
                </h3>

                {{-- Alamat --}}
                <div class="flex items-start gap-2.5 text-sm text-ink/85 leading-relaxed mb-2">
                    <svg class="w-4 h-4 text-primary shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                    </svg>
                    <p>{{ $address }}</p>
                </div>

                {{-- Jam Operasional --}}
                <div class="flex items-center gap-2 text-xs sm:text-sm text-muted mb-4 font-sans">
                    <svg class="w-4 h-4 text-primary shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    @if($hours)<span>{{ $hours }} WIB &middot; Setiap hari</span>@else<span>Jam operasional mengikuti informasi cabang</span>@endif
                </div>

                {{-- Fasilitas Cabang --}}
                @if($facilities !== [])
                <div class="flex flex-wrap gap-1.5 sm:gap-2 mb-2">
                    @foreach($facilities as $facility)
                        @php $isPadel = str_contains(strtolower((string)$facility), 'padel'); @endphp
                        <span class="{{ $isPadel ? 'bg-sky text-primary-dark font-bold' : 'bg-soft text-ink font-medium' }} text-[10px] uppercase tracking-wide px-2.5 py-1 rounded-[4px] border border-line">
                            {{ $facility }}
                        </span>
                    @endforeach
                </div>
                @endif

                {{-- Embed Google Maps per Cabang (tanpa API key) --}}
                <div class="relative w-full h-44 rounded-[5px] overflow-hidden border border-line bg-soft">
                    <iframe
                        title="Peta Google Maps {{ $name }}"
                        src="{{ $mapsEmbedUrl }}"
                        width="100%"
                        height="100%"
                        style="border:0;"
                        allowfullscreen=""
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        class="w-full h-full border-0"
                    ></iframe>
                </div>
            </div>

            {{-- Tombol Aksi: WhatsApp, Google Maps Direct & Reservasi --}}
            <div class="mt-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                {{-- Tombol Reservasi di Cabang Ini --}}
                @php
                    $branchId = is_array($item) ? ($item['id'] ?? null) : ($item->id ?? null);
                    $reservationUrl = $branchId
                        ? route('reservation.create', ['branch' => $branchId])
                        : route('reservation.create');
                @endphp
                <a
                    href="{{ $reservationUrl }}"
                    class="col-span-2 inline-flex items-center justify-center gap-1.5 bg-primary text-white hover:brightness-95 font-bold text-[13px] py-3 px-2 sm:px-3 rounded-[5px] transition"
                >
                    <span>Reservasi di Cabang Ini</span>
                    <span aria-hidden="true">&nearr;</span>
                </a>

                {{-- Tombol WhatsApp (wa.me) --}}
                @if($waUrl)
                    <a
                        href="{{ $waUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center justify-center gap-1 sm:gap-1.5 border border-line text-primary hover:bg-soft text-center font-bold text-xs sm:text-[13px] py-3 px-1 sm:px-3 rounded-[5px] transition"
                    >
                        <svg class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                        </svg>
                        <span>Hubungi WhatsApp</span>
                        <span class="hidden sm:inline" aria-hidden="true">&nearr;</span>
                    </a>
                @else
                    <span
                        class="inline-flex items-center justify-center gap-2 bg-soft text-muted font-bold text-[13px] py-3 px-2 sm:px-3 rounded-[5px] border border-line cursor-not-allowed select-none"
                        aria-disabled="true"
                        title="Kontak cabang"
                    >
                        <svg class="w-4 h-4 fill-current shrink-0 opacity-60" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                        </svg>
                        <span>Hubungi Cabang</span>
                    </span>
                @endif

                {{-- Tautan Langsung Google Maps --}}
                <a
                    href="{{ $directMapsUrl }}"
                    title="Peta Lokasi Google Maps"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center justify-center gap-1.5 border border-line hover:border-primary text-ink hover:text-primary font-bold text-[12px] py-3 px-2 sm:px-3 rounded-[5px] bg-white transition"
                >
                    <svg class="w-4 h-4 text-primary shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                    </svg>
                    <span>Buka Google Maps</span>
                    <span class="hidden sm:inline" aria-hidden="true">&nearr;</span>
                </a>
            </div>
        </div>
    </article>
@endforeach

@if(!$isSingle)
    </div>
@endif
