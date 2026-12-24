/** Cek status: tiket contoh yang ikut terisi saat kode diketik, dan pilihan jadwal baru per tanggal. */
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const parts = { day: { weekday: 'short' }, date: { day: 'numeric' }, month: { month: 'short' }, full: { weekday: 'long', day: 'numeric', month: 'long' } };
const say = Object.fromEntries(Object.entries(parts).map(([key, options]) => [key, new Intl.DateTimeFormat('id-ID', options)]));
const make = (tag, props = {}, ...children) => {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
};

/* ---------- Pencarian ---------- */
const sample = document.querySelector('[data-lookup-ticket]');
if (sample) {
    const code = document.querySelector('[name="reservation_code"]');
    const phone = document.querySelector('[name="phone"]');
    const shown = sample.querySelector('[data-lookup-code]');
    const when = sample.querySelector('[data-lookup-date]');

    const draw = () => {
        const text = code.value.trim();
        shown.textContent = text || shown.dataset.sample;
        shown.classList.toggle('is-sample', !text);
        const match = text.match(/(\d{4})(\d{2})(\d{2})/);
        const date = match && new Date(match[1], match[2] - 1, match[3]);
        when.textContent = date && date.getMonth() === match[2] - 1 ? say.full.format(date) : '';
        // Matahari di tiket makin tinggi seiring isian lengkap.
        const filled = Math.min(1, text.length / shown.dataset.sample.length) * .6 + Math.min(1, phone.value.trim().length / 11) * .4;
        sample.style.setProperty('--set', 62 - filled * 40 + '%');
    };

    code.addEventListener('input', () => {
        const caret = code.selectionStart;
        code.value = code.value.toUpperCase();
        code.setSelectionRange(caret, caret);
        draw();
    });
    phone.addEventListener('input', draw);
    draw();
}

/* ---------- Jadwal baru: tanggal dulu, lalu jam ---------- */
const select = document.getElementById('capacity_slot_id');
const picker = document.getElementById('slot-picker');
const slots = [...(select?.options ?? [])].filter(option => option.dataset.date);

if (picker && slots.length) {
    const dates = make('div', { className: 'date-strip' });
    const times = make('div', { className: 'slot-grid' });
    dates.setAttribute('role', 'group');
    dates.setAttribute('aria-label', 'Pilih tanggal baru');
    times.setAttribute('role', 'group');
    times.setAttribute('aria-label', 'Pilih jam baru');

    const pressed = (box, value) => box.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', button.value === value));

    function showTimes(date) {
        pressed(dates, date);
        times.replaceChildren(...slots.filter(slot => slot.dataset.date === date).map(slot => {
            const usable = !slot.disabled && slot.dataset.enough === '1';
            return make('button', { type: 'button', value: slot.value, disabled: !usable, className: 'slot-choice-btn' },
                make('strong', { textContent: slot.dataset.time.split('–')[0] }),
                make('small', { textContent: slot.disabled ? 'Jadwalmu sekarang' : usable ? `Sisa ${slot.dataset.left} kursi` : slot.dataset.closed === '1' ? 'Tutup' : 'Tidak cukup' }));
        }));
        pressed(times, select.value);
    }

    [...new Set(slots.map(slot => slot.dataset.date))].forEach(value => {
        const date = new Date(value + 'T00:00');
        const tile = make('button', { type: 'button', className: 'date-tile', value },
            make('small', { textContent: say.day.format(date) }), make('b', { textContent: say.date.format(date) }), make('small', { textContent: say.month.format(date) }));
        tile.setAttribute('aria-label', say.full.format(date));
        dates.append(tile);
    });

    dates.addEventListener('click', event => {
        const tile = event.target.closest('button');
        if (!tile) return;
        select.value = '';
        showTimes(tile.value);
        if (!calm) times.animate([{ opacity: 0, translate: '0 10px' }, { opacity: 1, translate: '0 0' }], { duration: 260, easing: 'ease-out' });
    });
    times.addEventListener('click', event => {
        const slot = event.target.closest('button');
        if (!slot) return;
        select.value = slot.value;
        pressed(times, slot.value);
    });

    picker.append(dates, times);
    picker.hidden = false;
    select.classList.add('sr-only');
    document.querySelector('label[for="capacity_slot_id"]').classList.add('sr-only');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    showTimes((select.selectedOptions[0]?.dataset.date) || slots.find(slot => !slot.disabled && slot.dataset.enough === '1')?.dataset.date || slots[0].dataset.date);
}
