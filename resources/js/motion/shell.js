/**
 * Gerak yang dipakai semua halaman publik: penanda menu yang bergeser, teks
 * tombol yang bergulir, dan footer yang mengikuti jam di Jogja.
 * Tanpa pustaka tambahan supaya halaman lain tetap ringan.
 */
const nav = document.querySelector('[data-nav-group="desktop"]');
if (nav) {
    // Tombol "Bareng Nabe" ikut jadi tujuan penanda, isi panelnya tidak.
    const links = [...nav.querySelectorAll(':scope > a, .nav-more > button')];
    const pill = document.createElement('span');
    const PILL_PAD = 12;
    const boxes = new Map();
    let hovered = null;

    pill.className = 'nav-pill';
    pill.setAttribute('aria-hidden', 'true');
    nav.prepend(pill);

    function measurePill() {
        const navBox = nav.getBoundingClientRect();
        if (!navBox.width) return;
        links.forEach(link => {
            const box = link.getBoundingClientRect();
            boxes.set(link, {
                left: box.left - navBox.left + PILL_PAD,
                right: navBox.right - box.right + PILL_PAD,
            });
        });
        movePill();
    }

    function movePill() {
        const target = hovered ?? links.findLast(link => link.hasAttribute('aria-current'));
        links.forEach(link => link.toggleAttribute('data-on', link === target));
        const rect = target ? boxes.get(target) : null;
        pill.style.opacity = rect ? 1 : 0;
        if (!rect) return;
        pill.style.clipPath = `inset(0 ${rect.right.toFixed(1)}px 0 ${rect.left.toFixed(1)}px round 999px)`;
    }

    links.forEach(link => link.addEventListener('pointerenter', () => {
        hovered = link;
        movePill();
    }));
    nav.addEventListener('pointerleave', () => {
        hovered = null;
        movePill();
    });
    // public-nav-active.js memindahkan aria-current saat klik dan gulir.
    new MutationObserver(movePill).observe(nav, { attributeFilter: ['aria-current'], subtree: true });
    new ResizeObserver(measurePill).observe(nav);
    document.fonts?.ready.then(measurePill);
    // Letak pertamanya diukur ResizeObserver, saat browser memang sudah selesai menata halaman.
    requestAnimationFrame(() => requestAnimationFrame(() => nav.classList.add('has-pill')));

    const more = nav.querySelector('.nav-more');
    if (more) {
        const button = more.querySelector('button');
        const panel = more.querySelector('.nav-panel');
        const open = state => {
            button.setAttribute('aria-expanded', String(state));
            panel.hidden = !state;
        };
        button.addEventListener('click', event => {
            // Mouse sudah membuka panel lewat hover; klik tidak boleh langsung menutupnya.
            open(event.pointerType === 'mouse' || panel.hidden);
        });
        more.addEventListener('pointerenter', event => event.pointerType === 'mouse' && open(true));
        more.addEventListener('pointerleave', event => event.pointerType === 'mouse' && open(false));
        more.addEventListener('focusout', event => {
            if (!more.contains(event.relatedTarget)) open(false);
        });
        more.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || panel.hidden) return;
            open(false);
            button.focus();
        });
    }

    document.querySelectorAll('a.btn').forEach(button => {
        // Dua salinan teks di dalam jendela setinggi satu baris, jadi salinannya tidak pernah mengintip dari tepi tombol.
        const roll = document.createElement('span');
        const front = document.createElement('span');
        roll.className = 'btn-roll';
        front.append(...button.childNodes);
        const back = front.cloneNode(true);
        back.setAttribute('aria-hidden', 'true');
        roll.append(front, back);
        button.append(roll);
    });
}

if (document.querySelector('[data-site-footer]')) import('./footer');
