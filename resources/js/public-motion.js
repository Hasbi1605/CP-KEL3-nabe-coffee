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
                ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: buttons.length - 1,
            }[event.key];
            if (target === undefined) return;
            event.preventDefault();
            const next = (target + buttons.length) % buttons.length;
            select(next);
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
    function positionHeader() {
        header.classList.toggle('is-scrolled', scrollY > 0);
        if (!backdrop.classList.contains('hidden')) {
            drawer.style.top = header.getBoundingClientRect().bottom + 'px';
        }
    }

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
        positionHeader();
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
    addEventListener('scroll', positionHeader, { passive: true });
    positionHeader();
}

if ('IntersectionObserver' in window) {
    const reveal = new IntersectionObserver(entries => {
        for (const { target, isIntersecting } of entries) {
            if (!isIntersecting) continue;
            reveal.unobserve(target);
            if (reducedMotion.matches) continue;
            const from = target.dataset.reveal === 'strip' ? 'translateX(-16px)' : 'translateY(16px)';
            target.animate?.([{ opacity: 0.5, transform: from }, { opacity: 1, transform: 'none' }],
                { duration: 540, easing: 'cubic-bezier(.22,1,.36,1)' });
        }
    });
    document.querySelectorAll('[data-reveal]').forEach(node => reveal.observe(node));

    const picture = document.querySelector('[data-parallax]');
    if (picture) {
        let frame;
        let visible = true;
        function move() {
            frame = null;
            picture.style.transform = 'translateY(' + Math.min(32, scrollY * 0.045) + 'px)';
        }
        function schedule() {
            frame ??= requestAnimationFrame(move);
        }
        function sync() {
            const paused = reducedMotion.matches || !visible;
            picture.querySelector('img').style.animationPlayState = paused ? 'paused' : 'running';
            if (paused) {
                removeEventListener('scroll', schedule);
                cancelAnimationFrame(frame);
                frame = null;
                picture.style.transform = '';
            } else {
                addEventListener('scroll', schedule, { passive: true });
                schedule();
            }
        }
        new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            sync();
        }).observe(picture.parentElement);
        reducedMotion.addEventListener('change', sync);
    }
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
    selectBranch(0);
}

document.querySelectorAll('[data-day-switch]').forEach(group => {
    const day = group.parentElement.querySelector('.day-photo');
    const night = group.parentElement.querySelector('img:first-child');
    bindChoices(group, index => {
        day.classList.toggle('opacity-0', index !== 0);
        day.setAttribute('aria-hidden', String(index !== 0));
        night.setAttribute('aria-hidden', String(index === 0));
        group.querySelectorAll('button').forEach((button, offset) => {
            button.setAttribute('aria-pressed', String(index === offset));
        });
    });
});

document.querySelectorAll('[data-promo-offset]').forEach(button => {
    const list = document.querySelector('.promo-scroll');
    button.hidden = false;
    button.addEventListener('click', () => {
        const distance = list.children[1].offsetLeft - list.children[0].offsetLeft;
        list.scrollBy({ left: Number(button.dataset.promoOffset) * distance, behavior: reducedMotion.matches ? 'instant' : 'smooth' });
    });
});
