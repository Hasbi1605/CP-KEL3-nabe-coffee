/** Kalender Nabe untuk kolom tanggal di halaman publik. Input aslinya tetap menyimpan nilai dan aturannya,
 *  jadi tanpa JavaScript formulir kembali memakai kalender bawaan browser. */
const say = options => new Intl.DateTimeFormat('id-ID', options);
const title = say({ month: 'long', year: 'numeric' });
const short = say({ weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
const full = say({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
const iso = date => [date.getFullYear(), date.getMonth() + 1, date.getDate()].map(part => String(part).padStart(2, '0')).join('-');
const parse = value => {
    const [year, month, day] = value.split('-').map(Number);
    return year ? new Date(year, month - 1, day) : null;
};
const make = (tag, className, props = {}) => Object.assign(document.createElement(tag), { className }, props);

function enhance(input) {
    const label = input.labels[0]?.textContent.replace('*', '').trim() ?? 'Tanggal';
    const opener = make('button', 'date-open', { type: 'button' });
    const text = make('span', '');
    const panel = make('div', 'calendar', { popover: 'auto' });
    const heading = make('strong', '', { ariaLive: 'polite' });
    const back = make('button', 'round-btn', { type: 'button', textContent: '←', ariaLabel: 'Bulan sebelumnya' });
    const next = make('button', 'round-btn', { type: 'button', textContent: '→', ariaLabel: 'Bulan berikutnya' });
    const grid = make('div', 'calendar-days');
    const head = make('div', 'calendar-head');
    const week = make('div', 'calendar-week', { ariaHidden: 'true' });
    let cursor;

    opener.append(text);
    opener.setAttribute('aria-haspopup', 'dialog');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'Pilih ' + label.toLowerCase());
    week.append(...['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map(day => make('span', '', { textContent: day })));
    head.append(back, heading, next);
    panel.append(head, week, grid);
    input.classList.add('date-native');
    input.tabIndex = -1;
    input.after(opener, panel);

    const allowed = date => (!input.min || iso(date) >= input.min) && (!input.max || iso(date) <= input.max);

    function sync() {
        const date = parse(input.value);
        text.textContent = date ? short.format(date) : 'Pilih tanggal';
        opener.classList.toggle('is-empty', !date);
        opener.setAttribute('aria-label', label + ', ' + (date ? full.format(date) : 'belum dipilih'));
    }

    function draw(focus = false) {
        const [year, month] = [cursor.getFullYear(), cursor.getMonth()];
        const today = iso(new Date());
        heading.textContent = title.format(cursor);
        back.disabled = !allowed(new Date(year, month, 0));
        next.disabled = !allowed(new Date(year, month + 1, 1));
        const days = Array.from({ length: new Date(year, month + 1, 0).getDate() }, (_, index) => {
            const date = new Date(year, month, index + 1);
            const day = make('button', '', { type: 'button', textContent: index + 1, disabled: !allowed(date), tabIndex: index + 1 === cursor.getDate() ? 0 : -1 });
            day.dataset.date = iso(date);
            day.setAttribute('aria-label', full.format(date));
            day.setAttribute('aria-pressed', day.dataset.date === input.value);
            if (day.dataset.date === today) day.setAttribute('aria-current', 'date');
            return day;
        });
        days[0].style.gridColumnStart = (new Date(year, month, 1).getDay() + 6) % 7 + 1;
        grid.replaceChildren(...days);
        if (focus) grid.querySelector('[tabindex="0"]').focus();
    }

    /** Pindah ke tanggal lain, tetapi tidak pernah keluar dari rentang yang boleh dipilih. */
    function go(date, focus) {
        const [min, max] = [parse(input.min), parse(input.max)];
        cursor = min && date < min ? min : max && date > max ? max : date;
        draw(focus);
    }
    const sameDay = (months, date = cursor) => {
        const last = new Date(date.getFullYear(), date.getMonth() + months + 1, 0).getDate();
        return new Date(date.getFullYear(), date.getMonth() + months, Math.min(date.getDate(), last));
    };

    // Sebagai pasangan resmi panelnya, klik kedua di tombol ini menutup kalender lewat browser.
    opener.popoverTargetElement = panel;
    opener.addEventListener('click', event => {
        if (panel.matches(':popover-open')) return;
        event.preventDefault();
        go(parse(input.value) ?? new Date());
        panel.showPopover();
        // Posisi dihitung terhadap halaman supaya kalender ikut bergulir bersama kolomnya.
        const box = opener.getBoundingClientRect();
        const room = innerHeight - box.bottom > panel.offsetHeight + 16 || box.top < panel.offsetHeight + 90;
        panel.style.top = scrollY + (room ? box.bottom + 8 : box.top - panel.offsetHeight - 8) + 'px';
        // Rata kiri dengan tombolnya, atau rata kanan bila akan keluar dari kartu formulirnya.
        const edge = Math.min(input.closest('.resv-card, form').getBoundingClientRect().right, document.documentElement.clientWidth - 12);
        panel.style.left = Math.max(12, box.left + panel.offsetWidth > edge ? Math.min(box.right, edge) - panel.offsetWidth : box.left) + 'px';
        grid.querySelector('[tabindex="0"]').focus({ preventScroll: true });
        panel.scrollIntoView({ block: 'nearest' });
    });
    back.addEventListener('click', () => go(sameDay(-1)));
    next.addEventListener('click', () => go(sameDay(1)));
    grid.addEventListener('click', event => {
        const day = event.target.closest('button');
        if (!day) return;
        input.value = day.dataset.date;
        panel.hidePopover();
        opener.focus();
        ['input', 'change'].forEach(name => input.dispatchEvent(new Event(name, { bubbles: true })));
    });
    grid.addEventListener('keydown', event => {
        const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
        const jump = { PageUp: -1, PageDown: 1 }[event.key];
        if (!step && !jump) return;
        event.preventDefault();
        go(step ? new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + step) : sameDay(jump), true);
    });

    // Label dan pesan "wajib diisi" mengarah ke input aslinya; teruskan ke tombol yang terlihat.
    input.addEventListener('focus', () => opener.focus());
    input.addEventListener('change', sync);
    document.addEventListener('reservation:date', sync);
    sync();
}

document.querySelectorAll('input[type="date"]').forEach(enhance);
