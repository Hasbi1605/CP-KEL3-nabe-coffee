/**
 * Gerak yang dipakai semua halaman publik: penanda menu yang bergeser, teks
 * tombol yang bergulir, dan footer yang tersingkap dari balik halaman.
 * Tanpa pustaka tambahan supaya halaman lain tetap ringan.
 */
const nav = document.querySelector('[data-nav-group="desktop"]');
if (nav) {
    const links = [...nav.querySelectorAll('a')];
    const pill = document.createElement('span');
    let hovered = null;

    pill.className = 'nav-pill';
    pill.setAttribute('aria-hidden', 'true');
    nav.prepend(pill);

    function movePill() {
        const target = hovered ?? nav.querySelector('[aria-current]');
        links.forEach(link => link.toggleAttribute('data-on', link === target));
        pill.style.opacity = target ? 1 : 0;
        if (!target) return;
        pill.style.width = target.offsetWidth + 'px';
        pill.style.transform = 'translateX(' + target.offsetLeft + 'px)';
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
    new ResizeObserver(movePill).observe(nav);
    document.fonts?.ready.then(movePill);
    movePill();
    requestAnimationFrame(() => nav.classList.add('has-pill'));

    document.querySelectorAll('a.btn').forEach(button => {
        const front = document.createElement('span');
        front.className = 'btn-roll';
        front.append(...button.childNodes);
        const back = front.cloneNode(true);
        back.setAttribute('aria-hidden', 'true');
        button.classList.add('has-roll');
        button.append(front, back);
    });
}

const footer = document.querySelector('[data-site-footer]');
if (footer) {
    // Footer yang lebih tinggi dari layar tidak boleh ditahan: bagian atasnya jadi tak terjangkau.
    const measure = () => footer.classList.toggle('is-revealed', footer.offsetHeight <= innerHeight);
    new ResizeObserver(measure).observe(footer);
    addEventListener('resize', measure);
    // Pada footer yang ditahan, browser mengira tautannya sudah terlihat.
    footer.addEventListener('focusin', () => {
        if (footer.classList.contains('is-revealed')) scrollTo({ top: document.documentElement.scrollHeight });
    });
    // Batas atas dilonggarkan supaya lompatan langsung ke dasar halaman tetap terbaca.
    new IntersectionObserver(([entry]) => footer.classList.toggle('is-risen', entry.isIntersecting),
        { rootMargin: '99999px 0px 0px' }).observe(document.querySelector('#contact'));
}
