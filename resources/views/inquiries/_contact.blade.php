{{-- Isian yang sama di Partnership dan Proposal. Parameter: $organizationLabel --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-input name="name" label="Nama kamu" required maxlength="120" autocomplete="name" />
    <x-input name="organization" :label="$organizationLabel" required maxlength="150" autocomplete="organization" data-poster-from="organization" />
    <x-input name="whatsapp" type="tel" label="Nomor WhatsApp" required placeholder="08xxxxxxxxxx" autocomplete="tel" />
    <x-input name="email" type="email" label="Email" required maxlength="150" autocomplete="email" />
</div>
<div class="sr-only" aria-hidden="true">
    <label for="website">Kosongkan kolom ini</label>
    <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
</div>
