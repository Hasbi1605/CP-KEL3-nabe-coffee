export const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

export function onSwipe(element, move) {
    let start;
    element.addEventListener('touchstart', event => {
        start = event.touches.length === 1 ? event.touches[0] : null;
    }, { passive: true });
    element.addEventListener('touchend', event => {
        if (!start) return;
        const end = event.changedTouches[0];
        const dx = end.clientX - start.clientX;
        const dy = end.clientY - start.clientY;
        start = null;
        if (Math.abs(dx) > Math.max(42, Math.abs(dy) * 1.5)) move(dx < 0 ? 1 : -1);
    });
}

export function bindChoices(group, select) {
    const buttons = [...group.querySelectorAll('button')];
    buttons.forEach((button, index) => {
        button.addEventListener('click', () => select(index));
        button.addEventListener('keydown', event => {
            const target = {
                ArrowLeft: index - 1, ArrowRight: index + 1, ArrowUp: index - 1, ArrowDown: index + 1, Home: 0, End: buttons.length - 1,
            }[event.key];
            if (target === undefined) return;
            event.preventDefault();
            const next = (target + buttons.length) % buttons.length;
            select(next, Math.sign(target - index));
            buttons[next].focus();
        });
    });
    group.hidden = false;
}

const header = document.querySelector('[data-public-header]');
if (header) {
    const toggle = document.querySelector('#mobile-nav-toggle');
    const drawer = document.querySelector('#mobile-nav-drawer');
    const backdrop = document.querySelector('#mobile-nav-backdrop');
    const placeDrawer = () => { drawer.style.top = header.getBoundingClientRect().bottom + 'px'; };

    function setDrawer(open) {
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
        document.querySelector('#hamburger-icon').classList.toggle('hidden', open);
        document.querySelector('#close-icon').classList.toggle('hidden', !open);
        drawer.classList.toggle('hidden', !open);
        drawer.classList.toggle('flex', open);
        backdrop.classList.toggle('hidden', !open);
        document.documentElement.classList.toggle('drawer-open', open);
        document.querySelectorAll('main, footer, [data-chatbot-widget]').forEach(node => node.inert = open);
        if (open) placeDrawer();
        (open ? drawer.querySelector('a') : toggle).focus({ preventScroll: true });
    }

    toggle.addEventListener('click', () => setDrawer(drawer.classList.contains('hidden')));
    backdrop.addEventListener('click', () => setDrawer(false));
    drawer.addEventListener('click', event => {
        if (event.target.closest('a')) setDrawer(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') setDrawer(false);
    });
    matchMedia('(min-width: 64rem)').addEventListener('change', () => {
        if (!drawer.classList.contains('hidden')) setDrawer(false);
    });
    // Penanda setinggi 1px di puncak halaman, supaya posisi gulir tidak perlu dibaca terus-menerus.
    const top = document.createElement('div');
    top.className = 'page-top';
    document.body.prepend(top);
    new IntersectionObserver(entries => {
        header.classList.toggle('is-scrolled', !entries.at(-1).isIntersecting);
    }).observe(top);
}

const tabs = document.querySelector('[data-branch-tabs]');
if (tabs) {
    const buttons = [...tabs.querySelectorAll('button')];
    function selectBranch(selected) {
        buttons.forEach((button, index) => {
            const active = index === selected;
            const panel = document.getElementById(button.getAttribute('aria-controls'));
            button.setAttribute('aria-selected', String(active));
            button.tabIndex = active ? 0 : -1;
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', button.id);
            panel.hidden = !active;
        });
    }
    bindChoices(tabs, selectBranch);
    // Di layar lebar cukup arahkan kursor ke nama cabangnya. Jeda singkat mencegah foto berganti saat kursor hanya lewat.
    let wait;
    buttons.forEach((button, index) => {
        button.addEventListener('pointerenter', event => {
            if (event.pointerType !== 'mouse' || button.getAttribute('aria-selected') === 'true') return;
            wait = setTimeout(() => selectBranch(index), 120);
        });
        button.addEventListener('pointerleave', () => clearTimeout(wait));
    });
    // Di HP foto ada di bawah daftar nama; bawa ke layar bersama namanya kalau belum terlihat.
    tabs.addEventListener('click', event => {
        const card = event.target.closest('button');
        const panel = card && document.getElementById(card.getAttribute('aria-controls'));
        if (!panel || panel.getBoundingClientRect().top < innerHeight * 0.55) return;
        tabs.scrollIntoView({ block: 'start', behavior: reducedMotion.matches ? 'instant' : 'smooth' });
    });
    selectBranch(0);
}

document.querySelectorAll('[data-day-switch]').forEach(group => {
    const photos = group.parentElement.querySelectorAll('img');
    bindChoices(group, index => {
        photos.forEach((photo, offset) => photo.setAttribute('aria-hidden', String(index !== offset)));
        group.querySelectorAll('button').forEach((button, offset) => {
            button.setAttribute('aria-pressed', String(index === offset));
        });
    });
});

const promos = [...document.querySelectorAll('.promo-panel')];
if (promos.length > 1) {
    const openPromo = index => promos.forEach((promo, i) => {
        promo.classList.toggle('is-open', i === index);
        promo.querySelector('button').setAttribute('aria-expanded', String(i === index));
    });
    promos.forEach((promo, index) => {
        promo.addEventListener('pointerenter', event => event.pointerType === 'mouse' && openPromo(index));
        promo.addEventListener('focusin', () => openPromo(index));
        promo.addEventListener('click', () => openPromo(index));
    });
    document.querySelectorAll('[data-promo-offset]').forEach(button => {
        button.hidden = false;
        button.addEventListener('click', () => {
            const current = promos.findIndex(promo => promo.classList.contains('is-open'));
            openPromo((current + Number(button.dataset.promoOffset) + promos.length) % promos.length);
        });
    });
}

// Peta Google berat dan menyendat gulirannya, jadi dimuat hanya saat diketuk atau kursor berhenti di atasnya.
document.querySelectorAll('[data-map]').forEach(map => {
    const button = map.querySelector('.map-open');
    let pause;
    const load = () => {
        clearTimeout(pause);
        const frame = map.querySelector('noscript');
        if (frame) map.innerHTML = frame.textContent;
    };
    button.hidden = false;
    button.addEventListener('click', load);
    button.addEventListener('pointermove', event => {
        clearTimeout(pause);
        if (event.pointerType === 'mouse') pause = setTimeout(load, 250);
    });
    button.addEventListener('pointerleave', () => clearTimeout(pause));
});
