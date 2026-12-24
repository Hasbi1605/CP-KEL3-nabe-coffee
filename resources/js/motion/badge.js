/** Kartu nama di halaman Career: berayun saat disentuh dan ikut terisi saat nama diketik. */
const badge = document.querySelector('[data-name-badge]');

if (badge) {
    const label = badge.querySelector('[data-badge-name]');
    const sample = label.textContent;

    function swing() {
        badge.classList.remove('is-swinging');
        void badge.offsetWidth; // ulangi animasi dari awal
        badge.classList.add('is-swinging');
    }

    function write(value) {
        label.textContent = value.trim() || sample;
        const longest = Math.max(...label.textContent.split(/\s+/).map(word => word.length));
        badge.style.setProperty('--fit', Math.max(7, Math.min(17, 150 / longest, 72 / Math.sqrt(label.textContent.length))).toFixed(1));
    }

    badge.addEventListener('pointerenter', swing);
    write(label.textContent);

    const field = document.querySelector('[data-badge-from]');
    if (field) {
        if (field.value) write(field.value);
        field.addEventListener('input', () => write(field.value));
        field.addEventListener('change', swing);
    }
}

document.querySelectorAll('[data-auto-submit] input[type="radio"]').forEach(input => {
    input.addEventListener('change', () => input.form.requestSubmit());
});

// Di HP pilihan cabang satu baris; yang sedang dipilih harus tetap terlihat.
const picked = document.querySelector('.job-branches :checked')?.parentElement;
if (picked) picked.parentElement.scrollLeft = picked.offsetLeft - picked.parentElement.offsetLeft - 22;
