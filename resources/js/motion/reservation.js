/** Lapisan sentuhan untuk formulir reservasi: tiket yang terisi, deret tanggal, dan kerumunan tamu.
 *  Aturan formulirnya sendiri ada di resources/views/reservations/partials/script.blade.php. */
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const $ = id => document.getElementById(id);
const make = (tag, className, text) => {
    const node = document.createElement(tag);
    node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
};
const button = (className, text) => Object.assign(make('button', className, text), { type: 'button' });
const pop = node => !calm && node.animate(
    [{ scale: .82, opacity: .3 }, { scale: 1.05, opacity: 1, offset: .6 }, { scale: 1 }],
    { duration: 380, easing: 'cubic-bezier(.3, 1.2, .4, 1)' },
);

const ticket = $('trip-ticket');
const dateInput = $('input-reservation-date');
const guestsInput = $('input-guests');
const slotGrid = $('slot-grid');

/* ---------- Tiket ---------- */
const navSummary = $('step-nav-summary');
const facts = ['summary-branch-name', 'summary-datetime', 'summary-guests', 'summary-pathway'].map($);

function refreshFacts() {
    facts.forEach(fact => fact.classList.toggle('is-empty', fact.textContent.trim().startsWith('Belum')));
    const [branch, time, guests] = facts;
    navSummary.replaceChildren(
        make('b', '', branch.classList.contains('is-empty') ? '' : branch.textContent.replace(/^Nabe Coffee\s*/i, '')),
        make('span', '', [time, guests].filter(fact => !fact.classList.contains('is-empty')).map(fact => fact.textContent.trim()).join(', ')),
    );
}

facts.forEach(fact => {
    let last = fact.textContent.trim();
    new MutationObserver(() => {
        const now = fact.textContent.trim();
        if (now === last) return;
        last = now;
        refreshFacts();
        pop(fact);
    }).observe(fact, { childList: true, characterData: true, subtree: true });
});
refreshFacts();

function showPhoto() {
    const src = document.querySelector('.branch-choice-btn[aria-pressed="true"]')?.dataset.branchPhoto;
    const photo = $('trip-photo');
    if (!src || photo.getAttribute('src') === src) return;
    photo.src = src;
    photo.hidden = false;
    if (!calm) photo.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], { duration: 620, easing: 'cubic-bezier(.25, 1.15, .4, 1)' });
}

/* ---------- Pre-order: menu melompat ke tiket ---------- */
const picks = $('summary-picks');

function refreshPicks() {
    const picked = [...document.querySelectorAll('.preorder-row.is-picked')];
    picks.replaceChildren(...picked.slice(0, 5).map(row => {
        const item = make('span', 'trip-pick');
        const photo = row.querySelector('img');
        if (photo) item.append(Object.assign(new Image(), { src: photo.src, alt: '' }));
        const total = [...row.querySelectorAll('[data-qty-display]')].reduce((sum, node) => sum + Number(node.textContent), 0);
        item.append(make('b', '', String(total)));
        return item;
    }));
    if (picked.length > 5) picks.append(make('span', 'trip-pick is-more', '+' + (picked.length - 5)));
}

function fly(from) {
    const photo = from.closest('.preorder-row').querySelector('.preorder-thumb');
    if (calm || !photo) return;
    const start = photo.getBoundingClientRect();
    const box = [picks, ticket, navSummary].map(node => node.getBoundingClientRect())
        .find(rect => rect.width && rect.top >= 0 && rect.top < innerHeight) ?? navSummary.getBoundingClientRect();
    const ghost = Object.assign(photo.cloneNode(), { className: 'fly-ghost' });
    Object.assign(ghost.style, { left: start.left + 'px', top: start.top + 'px', width: start.width + 'px', height: start.height + 'px' });
    document.body.append(ghost);
    const x = box.left + 30 - start.left;
    const y = box.top + 20 - start.top;
    ghost.animate([
        { transform: 'none' },
        { transform: `translate(${x * .5}px, ${Math.min(0, y) - 90}px) scale(1.5) rotate(-14deg)`, offset: .45 },
        { transform: `translate(${x}px, ${y}px) scale(.5) rotate(8deg)`, opacity: .4 },
    ], { duration: 620, easing: 'cubic-bezier(.45, 0, .4, 1)' }).finished.finally(() => {
        ghost.remove();
        if (picks.lastElementChild) pop(picks);
    });
}

document.addEventListener('reservation:picks', refreshPicks);
$('preorder-menu-list').addEventListener('click', event => {
    const plus = event.target.closest('[data-qty-plus]');
    if (plus) fly(plus);
});
refreshPicks();

/* ---------- Pre-order: tombol kategori menempel di bawah header ---------- */
const tabs = $('preorder-category-filter');
const bar = tabs.parentElement;
let barEdge;
let barObserver;
function watchPreorderBar() {
    if (!bar.offsetHeight) return;
    const top = parseFloat(getComputedStyle(bar).top) + 1;
    if (top === barEdge && barObserver) return;
    barEdge = top;
    barObserver?.disconnect();
    barObserver = new IntersectionObserver(([entry]) => {
        bar.classList.toggle('is-stuck', entry.boundingClientRect.top <= barEdge && entry.boundingClientRect.height > 0);
    }, { rootMargin: `${-barEdge}px 0px 0px`, threshold: 1 });
    barObserver.observe(bar);
}
new ResizeObserver(watchPreorderBar).observe(bar);
addEventListener('resize', watchPreorderBar, { passive: true });
watchPreorderBar();
tabs.addEventListener('click', event => {
    const chip = event.target.closest('button');
    if (!chip) return;
    chip.scrollIntoView({ block: 'nearest', inline: 'center', behavior: calm ? 'instant' : 'smooth' });
    // Dari tengah daftar, pilihan baru selalu dimulai dari menu pertamanya.
    if (bar.classList.contains('is-stuck')) scrollBy({ top: $('preorder-menu-list').getBoundingClientRect().top - bar.getBoundingClientRect().bottom, behavior: 'instant' });
});

/* ---------- Tanggal: cukup diketuk ---------- */
const strip = $('date-strip');
const iso = date => [date.getFullYear(), date.getMonth() + 1, date.getDate()].map(part => String(part).padStart(2, '0')).join('-');
const say = options => new Intl.DateTimeFormat('id-ID', options);
const names = { day: say({ weekday: 'short' }), month: say({ month: 'short' }), full: say({ weekday: 'long', day: 'numeric', month: 'long' }) };

const [year, month, day] = dateInput.min.split('-').map(Number);
for (let offset = 0; offset < 14; offset++) {
    const date = new Date(year, month - 1, day + offset);
    const tile = button('date-tile');
    tile.dataset.date = iso(date);
    tile.setAttribute('aria-label', names.full.format(date));
    tile.append(
        make('small', '', offset === 0 ? 'Hari ini' : offset === 1 ? 'Besok' : names.day.format(date)),
        make('b', '', date.getDate()),
        make('small', '', names.month.format(date)),
    );
    strip.append(tile);
}
strip.hidden = false;

function syncDate(center = true) {
    strip.querySelectorAll('.date-tile').forEach(tile => {
        const on = tile.dataset.date === dateInput.value;
        tile.setAttribute('aria-pressed', on);
        if (on && center) strip.scrollTo({ left: tile.offsetLeft - strip.clientWidth / 2 + tile.offsetWidth / 2, behavior: calm ? 'instant' : 'smooth' });
    });
}

strip.addEventListener('click', event => {
    const tile = event.target.closest('.date-tile');
    if (!tile || tile.dataset.date === dateInput.value) return;
    dateInput.value = tile.dataset.date;
    dateInput.dispatchEvent(new Event('change', { bubbles: true }));
});

// Jam muncul berurutan hanya saat daftarnya memang baru, bukan setiap kali satu jam diketuk.
let freshTimer;
function freshSlots() {
    slotGrid.classList.add('is-fresh');
    clearTimeout(freshTimer);
    freshTimer = setTimeout(() => slotGrid.classList.remove('is-fresh'), 1600);
}
dateInput.addEventListener('change', () => { syncDate(); freshSlots(); });
document.addEventListener('reservation:date', () => { syncDate(); freshSlots(); showPhoto(); });
$('branch-choices-list')?.addEventListener('click', event => {
    if (!event.target.closest('.branch-choice-btn')) return;
    showPhoto();
    freshSlots();
});
syncDate();

/* ---------- Tamu: tiap orang satu kubah kecil ---------- */
const crowd = $('guest-crowd');
const chips = $('guest-chips');
const CROWD_MAX = 24;

function drawCrowd() {
    const total = Number(guestsInput.value) || 1;
    const shown = Math.min(total, CROWD_MAX);
    while (crowd.querySelectorAll('i').length > shown) crowd.querySelector('i:last-of-type').remove();
    while (crowd.querySelectorAll('i').length < shown) crowd.insertBefore(make('i', ''), crowd.querySelector('b'));
    crowd.querySelector('b')?.remove();
    if (total > shown) crowd.append(make('b', '', '+' + (total - shown)));
    chips.querySelectorAll('button').forEach(chip => chip.setAttribute('aria-pressed', Number(chip.dataset.guests) === total));
}

[2, 4, 6, 10, 20].forEach(count => {
    const chip = button('chip', count);
    chip.append(make('span', '', ' orang'));
    chip.dataset.guests = count;
    chips.append(chip);
});
chips.hidden = false;
chips.addEventListener('click', event => {
    const wanted = Number(event.target.closest('button')?.dataset.guests);
    if (!wanted || wanted === Number(guestsInput.value)) return;
    // Lewat tombol yang sudah ada supaya kuota dan ringkasan dihitung di satu tempat saja.
    const up = wanted > Number(guestsInput.value);
    guestsInput.value = wanted + (up ? -1 : 1);
    $(up ? 'btn-guests-plus' : 'btn-guests-minus').click();
});
new MutationObserver(drawCrowd).observe($('guests-display'), { childList: true });
drawCrowd();

/* ---------- Tujuan kunjungan ---------- */
const purpose = document.querySelector('[name="event_purpose"]');
const purposeChips = $('purpose-chips');
const syncPurpose = () => purposeChips.querySelectorAll('button').forEach(chip => chip.setAttribute('aria-pressed', chip.textContent === purpose.value.trim()));
['Nongkrong', 'Kerja bareng', 'Meeting', 'Ulang tahun', 'Acara komunitas'].forEach(label => purposeChips.append(button('chip', label)));
purposeChips.hidden = false;
purposeChips.addEventListener('click', event => {
    const chip = event.target.closest('button');
    if (!chip) return;
    purpose.value = purpose.value.trim() === chip.textContent ? '' : chip.textContent;
    syncPurpose();
});
purpose.addEventListener('input', syncPurpose);
syncPurpose();

document.querySelector('[data-open-chat]').addEventListener('click', () => document.querySelector('.chat-launcher')?.click());
