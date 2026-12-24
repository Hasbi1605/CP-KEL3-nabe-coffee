{{-- Form akun dipakai bersama create dan edit. --}}
@php
    $user = $user ?? null;
    $labelClass = 'mb-2 block text-[12px] font-bold uppercase tracking-wider text-ink';
    $controlClass = 'w-full rounded-[5px] border bg-white px-4 py-3 text-[14px] text-ink focus:ring-1';
    $stateClass = fn (string $field): string => $errors->has($field)
        ? 'border-red focus:border-red focus:ring-red'
        : 'border-line focus:border-primary focus:ring-primary';
    $selectedRole = old('role', $user?->role->value ?? 'branch_admin');
    $selectedBranch = (string) old('branch_id', $user?->branch_id);
@endphp

<div class="space-y-5 rounded-[5px] border border-line bg-white p-5">
    <x-input name="name" label="Nama" :value="$user?->name" required maxlength="255" autocomplete="off" />
    <x-input name="email" type="email" label="Email" :value="$user?->email" required maxlength="255" autocomplete="off" />

    <div>
        <label for="role" class="{{ $labelClass }}">Peran <span class="text-red" aria-hidden="true">*</span></label>
        <select id="role" name="role" required class="{{ $controlClass }} {{ $stateClass('role') }}"
            @error('role') aria-invalid="true" aria-describedby="role-error" @enderror>
            <option value="branch_admin" @selected($selectedRole === 'branch_admin')>Admin Cabang</option>
            <option value="owner" @selected($selectedRole === 'owner')>Owner</option>
        </select>
        @include('admin.partials.field-error', ['errorKey' => 'role', 'errorId' => 'role-error'])
    </div>

    <div>
        <label for="branch_id" class="{{ $labelClass }}">Cabang</label>
        <select id="branch_id" name="branch_id" class="{{ $controlClass }} {{ $stateClass('branch_id') }}"
            aria-describedby="branch_id-hint @error('branch_id') branch_id-error @enderror"
            @error('branch_id') aria-invalid="true" @enderror>
            <option value="">Pilih cabang</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected($selectedBranch === (string) $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
        <p id="branch_id-hint" class="mt-1.5 text-[12px] leading-relaxed text-muted">Wajib untuk Admin Cabang. Owner memegang semua cabang.</p>
        @include('admin.partials.field-error', ['errorKey' => 'branch_id', 'errorId' => 'branch_id-error'])
    </div>

    @include('admin.partials.form-actions')
</div>
