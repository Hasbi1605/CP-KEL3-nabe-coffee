{{--
    Form kuota yang dipakai bersama oleh create dan edit (Issue #67).
    Nama field dan aturan wajib sama seperti sebelumnya; yang berubah hanya
    tampilan, petunjuk, dan error per field. Validasi tetap di server.
--}}
@php
    $slot = $slot ?? null;
    $labelClass = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
    $controlClass = 'w-full rounded-[5px] border bg-white px-4 py-3 text-[14px] text-ink transition-colors duration-150 placeholder:text-muted/60 focus:ring-1';
    $stateClass = fn (string $field): string => $errors->has($field)
        ? 'border-red focus:border-red focus:ring-red'
        : 'border-line hover:border-primary/60 focus:border-primary focus:ring-primary';
    $hintClass = 'mt-1.5 text-[12px] leading-relaxed text-muted';
@endphp

<div class="space-y-5 rounded-[5px] border border-line bg-white p-5">
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div>
            <label for="branch_id" class="{{ $labelClass }}">Cabang <span class="text-red" aria-hidden="true">*</span></label>
            <select id="branch_id" name="branch_id" required
                class="{{ $controlClass }} {{ $stateClass('branch_id') }}"
                @error('branch_id') aria-invalid="true" aria-describedby="branch_id-error" @enderror>
                @unless ($slot)
                    <option value="">-- Pilih Cabang --</option>
                @endunless
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected(old('branch_id', $slot?->branch_id) == $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
            @include('admin.partials.field-error', ['errorKey' => 'branch_id', 'errorId' => 'branch_id-error'])
        </div>

        <div>
            <label for="date" class="{{ $labelClass }}">Tanggal <span class="text-red" aria-hidden="true">*</span></label>
            <input type="date" id="date" name="date" value="{{ old('date', $slot?->date?->format('Y-m-d')) }}" required
                class="{{ $controlClass }} {{ $stateClass('date') }}"
                @error('date') aria-invalid="true" aria-describedby="date-error" @enderror>
            @include('admin.partials.field-error', ['errorKey' => 'date', 'errorId' => 'date-error'])
        </div>
    </div>

    <fieldset>
        <legend class="{{ $labelClass }}">Jam Sesi <span class="text-red" aria-hidden="true">*</span></legend>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="start_time" class="mb-1 block text-[12px] font-bold text-muted">Jam Mulai</label>
                <input type="time" id="start_time" name="start_time" value="{{ substr((string) old('start_time', $slot?->start_time), 0, 5) }}" required
                    class="{{ $controlClass }} {{ $stateClass('start_time') }}"
                    aria-describedby="slot-time-hint @error('start_time') start_time-error @enderror"
                    @error('start_time') aria-invalid="true" @enderror>
                @include('admin.partials.field-error', ['errorKey' => 'start_time', 'errorId' => 'start_time-error'])
            </div>
            <div>
                <label for="end_time" class="mb-1 block text-[12px] font-bold text-muted">Jam Selesai</label>
                <input type="time" id="end_time" name="end_time" value="{{ substr((string) old('end_time', $slot?->end_time), 0, 5) }}" required
                    class="{{ $controlClass }} {{ $stateClass('end_time') }}"
                    aria-describedby="slot-time-hint @error('end_time') end_time-error @enderror"
                    @error('end_time') aria-invalid="true" @enderror>
                @include('admin.partials.field-error', ['errorKey' => 'end_time', 'errorId' => 'end_time-error'])
            </div>
        </div>
        <p id="slot-time-hint" class="{{ $hintClass }}">Jam selesai harus setelah jam mulai. Kombinasi cabang, tanggal, jam mulai, dan jam selesai tidak boleh sama dengan kuota lain.</p>
    </fieldset>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div>
            <label for="max_quota" class="{{ $labelClass }}">Kapasitas Maksimal <span class="text-red" aria-hidden="true">*</span></label>
            <input type="number" id="max_quota" name="max_quota" value="{{ old('max_quota', $slot?->max_quota) }}" min="1" step="1" required inputmode="numeric"
                class="{{ $controlClass }} {{ $stateClass('max_quota') }}"
                aria-describedby="max_quota-hint @error('max_quota') max_quota-error @enderror"
                @error('max_quota') aria-invalid="true" @enderror>
            <p id="max_quota-hint" class="{{ $hintClass }}">Jumlah kursi/tamu maksimal pada sesi ini, minimal 1.</p>
            @include('admin.partials.field-error', ['errorKey' => 'max_quota', 'errorId' => 'max_quota-error'])
        </div>

        <div>
            <label for="estimated_walk_in" class="{{ $labelClass }}">Estimasi Walk-in</label>
            <input type="number" id="estimated_walk_in" name="estimated_walk_in" value="{{ old('estimated_walk_in', $slot?->estimated_walk_in ?? 0) }}" min="0" step="1" inputmode="numeric"
                class="{{ $controlClass }} {{ $stateClass('estimated_walk_in') }}"
                aria-describedby="estimated_walk_in-hint @error('estimated_walk_in') estimated_walk_in-error @enderror"
                @error('estimated_walk_in') aria-invalid="true" @enderror>
            <p id="estimated_walk_in-hint" class="{{ $hintClass }}">Perkiraan tamu yang datang langsung. Angka ini mengurangi sisa kuota yang bisa direservasi online. Isi 0 bila tidak ada.</p>
            @include('admin.partials.field-error', ['errorKey' => 'estimated_walk_in', 'errorId' => 'estimated_walk_in-error'])
        </div>
    </div>

    @unless ($slot)
        <div class="rounded-2xl bg-soft p-4">
            <label for="repeat_until" class="{{ $labelClass }}">Ulangi setiap hari sampai</label>
            <input type="date" id="repeat_until" name="repeat_until" value="{{ old('repeat_until') }}"
                class="{{ $controlClass }} {{ $stateClass('repeat_until') }}"
                aria-describedby="repeat_until-hint @error('repeat_until') repeat_until-error @enderror"
                @error('repeat_until') aria-invalid="true" @enderror>
            <p id="repeat_until-hint" class="{{ $hintClass }}">Kosongkan untuk satu hari saja. Paling lama tiga bulan, dan tanggal yang sudah punya sesi ini dilewati.</p>
            @include('admin.partials.field-error', ['errorKey' => 'repeat_until', 'errorId' => 'repeat_until-error'])
        </div>
    @endunless

    @include('admin.partials.form-actions')
</div>
