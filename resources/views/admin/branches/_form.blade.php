{{--
    Form cabang yang dipakai bersama oleh create dan edit (Issue #67).
    Nama field, aturan wajib, dan format jam (H:i) sama seperti sebelumnya;
    yang berubah hanya tampilan, petunjuk, dan error per field.
--}}
@php
    $branch = $branch ?? null;
    $labelClass = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
    $controlClass = 'w-full rounded-[5px] border bg-white px-4 py-3 text-[14px] text-ink transition-colors duration-150 placeholder:text-muted/60 focus:ring-1';
    $stateClass = fn (string $field): string => $errors->has($field)
        ? 'border-red focus:border-red focus:ring-red'
        : 'border-line hover:border-primary/60 focus:border-primary focus:ring-primary';
    $hintClass = 'mt-1.5 text-[12px] leading-relaxed text-muted';
@endphp

<div class="space-y-5 rounded-[5px] border border-line bg-white p-5">
    <div>
        <label for="name" class="{{ $labelClass }}">Nama Cabang <span class="text-red" aria-hidden="true">*</span></label>
        <input type="text" id="name" name="name" value="{{ old('name', $branch?->name) }}" required maxlength="255"
            placeholder="Contoh: Nabe Coffee Demangan"
            class="{{ $controlClass }} {{ $stateClass('name') }}"
            @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        @include('admin.partials.field-error', ['errorKey' => 'name', 'errorId' => 'name-error'])
    </div>

    <div>
        <label for="address" class="{{ $labelClass }}">Alamat (opsional)</label>
        <textarea id="address" name="address" rows="3" maxlength="500"
            class="{{ $controlClass }} {{ $stateClass('address') }}"
            @error('address') aria-invalid="true" aria-describedby="address-error" @enderror>{{ old('address', $branch?->address) }}</textarea>
        @include('admin.partials.field-error', ['errorKey' => 'address', 'errorId' => 'address-error'])
    </div>

    <fieldset>
        <legend class="{{ $labelClass }}">Jam Operasional <span class="text-red" aria-hidden="true">*</span></legend>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="opens_at" class="mb-1 block text-[12px] font-bold text-muted">Jam Buka</label>
                <input type="time" id="opens_at" name="opens_at" value="{{ substr((string) old('opens_at', $branch?->opens_at), 0, 5) }}" required
                    class="{{ $controlClass }} {{ $stateClass('opens_at') }}"
                    @error('opens_at') aria-invalid="true" aria-describedby="opens_at-error" @enderror>
                @include('admin.partials.field-error', ['errorKey' => 'opens_at', 'errorId' => 'opens_at-error'])
            </div>
            <div>
                <label for="closes_at" class="mb-1 block text-[12px] font-bold text-muted">Jam Tutup</label>
                <input type="time" id="closes_at" name="closes_at" value="{{ substr((string) old('closes_at', $branch?->closes_at), 0, 5) }}" required
                    class="{{ $controlClass }} {{ $stateClass('closes_at') }}"
                    @error('closes_at') aria-invalid="true" aria-describedby="closes_at-error" @enderror>
                @include('admin.partials.field-error', ['errorKey' => 'closes_at', 'errorId' => 'closes_at-error'])
            </div>
        </div>
    </fieldset>

    <div>
        <label for="photo" class="{{ $labelClass }}">Foto Cabang (opsional)</label>
        <div class="mb-3 @if (! $branch?->imageUrl()) hidden @endif" data-image-preview-wrapper="branch-photo">
            <img
                @if ($branch?->imageUrl()) src="{{ $branch->imageUrl() }}" @endif
                alt="{{ $branch?->imageUrl() ? 'Foto saat ini: '.$branch->name : 'Pratinjau foto cabang' }}"
                data-image-preview-img="branch-photo"
                class="h-auto max-h-44 w-auto max-w-full rounded-[5px] border border-line"
                loading="lazy"
            >
            <p class="mt-1.5 text-[12px] text-muted" data-image-preview-label="branch-photo">{{ $branch?->imageUrl() ? 'Foto saat ini. Unggah file baru untuk menggantinya.' : 'Pratinjau foto yang dipilih.' }}</p>
        </div>
        <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp"
            data-image-preview="branch-photo"
            class="{{ $controlClass }} {{ $stateClass('photo') }} file:mr-3 file:cursor-pointer file:rounded-[5px] file:border-0 file:bg-cream file:px-3 file:py-1.5 file:text-[12px] file:font-bold file:text-primary"
            aria-describedby="photo-hint @error('photo') photo-error @enderror"
            @error('photo') aria-invalid="true" @enderror>
        <p id="photo-hint" class="{{ $hintClass }}">JPG, PNG, atau WebP. Foto mendatar tampil paling pas di beranda.</p>
        @include('admin.partials.field-error', ['errorKey' => 'photo', 'errorId' => 'photo-error'])
        @if ($branch?->imageUrl())
            <label class="mt-2 inline-flex min-h-11 cursor-pointer items-center gap-3 text-[14px] text-ink">
                <input type="checkbox" name="remove_photo" value="1" class="h-5 w-5 cursor-pointer rounded border-line accent-primary" @checked(old('remove_photo'))>
                Hapus foto ini
            </label>
        @endif
    </div>

    <div class="border-t border-line pt-5">
        <p class="eyebrow mb-1 text-muted">Kontak &amp; notifikasi (opsional)</p>
        <p class="text-[13px] leading-relaxed text-muted">Boleh dikosongkan dan dilengkapi nanti.</p>
    </div>

    <div>
        <label for="admin_whatsapp" class="{{ $labelClass }}">Nomor WhatsApp Admin (opsional)</label>
        <input type="tel" id="admin_whatsapp" name="admin_whatsapp" value="{{ old('admin_whatsapp', $branch?->admin_whatsapp) }}" maxlength="20" inputmode="tel" autocomplete="off"
            placeholder="6281234567890"
            class="{{ $controlClass }} {{ $stateClass('admin_whatsapp') }}"
            aria-describedby="admin_whatsapp-hint @error('admin_whatsapp') admin_whatsapp-error @enderror"
            @error('admin_whatsapp') aria-invalid="true" @enderror>
        <p id="admin_whatsapp-hint" class="{{ $hintClass }}">Awali dengan kode negara 62, tanpa tanda +, spasi, atau tanda hubung. Maksimal 20 karakter.</p>
        @include('admin.partials.field-error', ['errorKey' => 'admin_whatsapp', 'errorId' => 'admin_whatsapp-error'])
    </div>

    <div>
        <label for="telegram_chat_id" class="{{ $labelClass }}">ID Chat Telegram (opsional)</label>
        <input type="text" id="telegram_chat_id" name="telegram_chat_id" value="{{ old('telegram_chat_id', $branch?->telegram_chat_id) }}" maxlength="255" autocomplete="off"
            placeholder="-1001234567890"
            class="{{ $controlClass }} {{ $stateClass('telegram_chat_id') }}"
            aria-describedby="telegram_chat_id-hint @error('telegram_chat_id') telegram_chat_id-error @enderror"
            @error('telegram_chat_id') aria-invalid="true" @enderror>
        <p id="telegram_chat_id-hint" class="{{ $hintClass }}">Angka ID chat atau grup Telegram admin cabang untuk notifikasi bot. ID grup biasanya diawali tanda minus.</p>
        @include('admin.partials.field-error', ['errorKey' => 'telegram_chat_id', 'errorId' => 'telegram_chat_id-error'])
    </div>

    <div>
        <label for="pic_email" class="{{ $labelClass }}">Email Penanggung Jawab (opsional)</label>
        <input type="email" id="pic_email" name="pic_email" value="{{ old('pic_email', $branch?->pic_email) }}" maxlength="255" autocomplete="off"
            placeholder="nama@contoh.com"
            class="{{ $controlClass }} {{ $stateClass('pic_email') }}"
            @error('pic_email') aria-invalid="true" aria-describedby="pic_email-error" @enderror>
        @include('admin.partials.field-error', ['errorKey' => 'pic_email', 'errorId' => 'pic_email-error'])
    </div>

    <div>
        <label for="maps_url" class="{{ $labelClass }}">Tautan Google Maps (opsional)</label>
        <input type="url" id="maps_url" name="maps_url" value="{{ old('maps_url', $branch?->maps_url) }}" maxlength="1000" autocomplete="off"
            placeholder="https://maps.app.goo.gl/…"
            class="{{ $controlClass }} {{ $stateClass('maps_url') }}"
            aria-describedby="maps_url-hint @error('maps_url') maps_url-error @enderror"
            @error('maps_url') aria-invalid="true" @enderror>
        <p id="maps_url-hint" class="{{ $hintClass }}">Buka lokasi di Google Maps, pilih Bagikan, lalu Salin link. Tautan harus diawali https://.</p>
        @include('admin.partials.field-error', ['errorKey' => 'maps_url', 'errorId' => 'maps_url-error'])
    </div>

    @include('admin.partials.form-actions')
</div>
