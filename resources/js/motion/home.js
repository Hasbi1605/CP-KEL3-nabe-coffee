/**
 * Cerita beranda "dari pagi sampai malam" (tugas 8.1).
 *
 * Berkas ini hanya dimuat di beranda dan hanya tanpa prefers-reduced-motion.
 * Semua keadaan awal dipasang dari sini, jadi tanpa JavaScript isi halaman
 * tetap tampil lengkap.
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { SplitText } from 'gsap/SplitText';

gsap.registerPlugin(ScrollTrigger, SplitText);

const all = selector => gsap.utils.toArray(selector);
const media = gsap.matchMedia();
const mouse = '(hover: hover) and (pointer: fine)';

function hero() {
    const stage = document.querySelector('.hero-stage');
    const sun = stage.querySelector('.hero-sun');
    const clock = sun.querySelector('span');
    const [opens, closes] = [stage.dataset.opens, stage.dataset.closes].map(Number);

    function setTime(progress) {
        const width = stage.clientWidth;
        const x = width * (0.1 + progress * 0.8);
        const [horizon, height] = width < 768 ? [0.43, 0.25] : [0.5, 0.32];
        const y = stage.clientHeight * (horizon - Math.sin(progress * Math.PI) * height);
        const minutes = Math.round((opens + progress * (closes - opens)) / 10) * 10;
        stage.style.setProperty('--time', progress.toFixed(4));
        sun.style.transform = `translate(${x}px, ${y}px)`;
        clock.textContent = [Math.floor(minutes / 60) % 24, minutes % 60]
            .map(part => String(part).padStart(2, '0')).join('.');
    }

    ScrollTrigger.create({
        trigger: '.home-hero', start: 'top top', end: 'bottom bottom', scrub: 0.6,
        animation: gsap.to({ value: 0 }, {
            value: 1, ease: 'none',
            onUpdate() { setTime(this.targets()[0].value); },
        }),
        onRefresh: self => setTime(self.progress),
    });
}

function story() {
    all('[data-rise]').forEach(title => {
        SplitText.create(title, {
            type: 'lines,chars', mask: 'lines', autoSplit: true,
            onSplit: split => gsap.from(split.chars, {
                yPercent: 110, rotate: 8, duration: 0.8, ease: 'power4.out', stagger: 0.018,
                scrollTrigger: { trigger: title, start: 'top 85%', once: true },
            }),
        });
    });

    const text = document.querySelector('[data-light]');
    SplitText.create(text, {
        type: 'words', autoSplit: true,
        onSplit: () => gsap.fromTo(text.querySelectorAll('div, img'),
            { opacity: 0.13 },
            {
                opacity: 1, stagger: 0.5, ease: 'none',
                scrollTrigger: { trigger: text, start: 'top 80%', end: 'bottom 50%', scrub: 0.4 },
            }),
    });

    all('.arch').forEach(arch => {
        gsap.from(arch, {
            clipPath: 'inset(100% 0% 0% 0%)', duration: 1.2, ease: 'power4.inOut',
            scrollTrigger: { trigger: arch.parentElement, start: 'top 80%', once: true },
        });
        gsap.fromTo(arch.querySelector('img'), { yPercent: -9 }, {
            yPercent: 9, ease: 'none', scrollTrigger: { trigger: arch.parentElement, scrub: true },
        });
    });

    // Tepi bagian berikutnya terbit sebagai kubah, lalu mendatar saat digulir.
    all('.dome-edge').forEach(edge => gsap.fromTo(edge, { scaleY: 1 }, {
        scaleY: 0, ease: 'none',
        scrollTrigger: { trigger: edge, start: 'top bottom', end: 'top 15%', scrub: true },
    }));
}

function branches() {
    const cards = all('.branch-photo');
    if (!cards.length) return;
    gsap.from(cards, {
        y: 260, rotate: index => (index - 1.5) * 14, scale: 0.7, opacity: 0,
        duration: 0.9, ease: 'back.out(1.5)', stagger: 0.12, clearProps: 'transform,opacity',
        scrollTrigger: { trigger: cards[0].parentElement, start: 'top 82%', once: true },
    });
}

function drinks() {
    const section = document.querySelector('#signature');
    if (!section) return;
    const items = all('.drink');
    gsap.from('.drink-cup', {
        yPercent: 70, scale: 0.6, opacity: 0, duration: 1, ease: 'back.out(1.6)',
        stagger: { each: 0.12, from: 'center' },
        scrollTrigger: { trigger: '.drink-row', start: 'top 72%', once: true },
    });
    gsap.from('.drink-dome', {
        scaleY: 0, duration: 0.8, ease: 'power3.out', stagger: { each: 0.12, from: 'center' },
        scrollTrigger: { trigger: '.drink-row', start: 'top 78%', once: true },
    });

    media.add(mouse, () => {
        const lens = section.querySelector('.lens');
        const glass = lens.querySelector('.lens-glass');
        const [name, price] = lens.querySelectorAll('[data-lens]');
        const moveX = gsap.quickTo(lens, 'x', { duration: 0.35, ease: 'power3' });
        const moveY = gsap.quickTo(lens, 'y', { duration: 0.35, ease: 'power3' });
        const zoom = 1.7;

        const cleanups = items.map(item => {
            const cup = item.querySelector('.drink-stage');
            const image = cup.querySelector('img');
            const enter = event => {
                const box = section.getBoundingClientRect();
                glass.style.backgroundImage = `url("${image.currentSrc || image.src}")`;
                name.textContent = item.dataset.name;
                price.textContent = item.dataset.price;
                section.dataset.flavor = item.dataset.flavor;
                if (!gsap.getProperty(lens, 'scale')) {
                    gsap.set(lens, { x: event.clientX - box.left, y: event.clientY - box.top });
                }
                gsap.to(lens, { scale: 1, duration: 0.45, ease: 'back.out(1.8)', overwrite: 'auto' });
            };
            const move = event => {
                const box = section.getBoundingClientRect();
                const photo = image.getBoundingClientRect();
                const radius = glass.offsetWidth / 2;
                moveX(event.clientX - box.left);
                moveY(event.clientY - box.top);
                glass.style.backgroundSize = `${photo.width * zoom}px ${photo.height * zoom}px`;
                glass.style.backgroundPosition = `${radius - (event.clientX - photo.left) * zoom}px ${radius - (event.clientY - photo.top) * zoom}px`;
            };
            const leave = () => {
                gsap.to(lens, { scale: 0, duration: 0.25, ease: 'power2.in', overwrite: 'auto' });
                delete section.dataset.flavor;
            };
            const stop = new AbortController();
            cup.addEventListener('pointerenter', enter, { signal: stop.signal });
            cup.addEventListener('pointermove', move, { signal: stop.signal });
            cup.addEventListener('pointerleave', leave, { signal: stop.signal });
            return () => stop.abort();
        });
        gsap.set(lens, { scale: 0, autoAlpha: 1 });
        return () => cleanups.forEach(cleanup => cleanup());
    });
}

function gallery() {
    all('.gallery-column').forEach((column, index) => {
        const shift = [70, -60, 110, -30][index];
        gsap.fromTo(column, { y: shift }, {
            y: -shift, ease: 'none', scrollTrigger: { trigger: '#gallery', scrub: 0.5 },
        });
    });
}

function stickers() {
    const board = document.querySelector('.sticker-board');
    let top = 1;
    all('[data-sticker]').forEach((sticker, index) => {
        const tilt = Number(gsap.getProperty(sticker, 'rotate'));
        gsap.from(sticker, {
            scale: 2.2, opacity: 0, rotate: tilt + 40, duration: 0.45, ease: 'power3.in', delay: index * 0.13,
            scrollTrigger: { trigger: board, start: 'top 60%', once: true },
        });

        let grab;
        sticker.addEventListener('pointerdown', event => {
            sticker.setPointerCapture(event.pointerId);
            grab = {
                x: event.clientX - gsap.getProperty(sticker, 'x'),
                y: event.clientY - gsap.getProperty(sticker, 'y'),
                last: event.clientX,
            };
            sticker.style.zIndex = ++top;
            sticker.classList.add('is-held');
            gsap.to(sticker, { scale: 1.12, duration: 0.25, ease: 'power2.out' });
        });
        sticker.addEventListener('pointermove', event => {
            if (!grab) return;
            const sway = gsap.utils.clamp(-22, 22, (event.clientX - grab.last) * 1.6);
            grab.last = event.clientX;
            gsap.set(sticker, { x: event.clientX - grab.x, y: event.clientY - grab.y });
            gsap.to(sticker, { rotate: tilt + sway, duration: 0.3 });
        });
        const drop = () => {
            if (!grab) return;
            grab = null;
            sticker.classList.remove('is-held');
            // Kembalikan ke papan kalau dilepas di luar tepinya.
            const area = board.getBoundingClientRect();
            const box = sticker.getBoundingClientRect();
            const [x, y] = [box.left + box.width / 2, box.top + box.height / 2];
            gsap.to(sticker, {
                x: '+=' + (gsap.utils.clamp(area.left, area.right, x) - x),
                y: '+=' + (gsap.utils.clamp(area.top, area.bottom, y) - y),
                scale: 1, rotate: tilt + gsap.utils.random(-10, 10), duration: 0.35, ease: 'back.out(2.5)',
            });
        };
        sticker.addEventListener('pointerup', drop);
        sticker.addEventListener('pointercancel', drop);
    });
}

hero();
document.fonts.ready.then(() => {
    [story, branches, drinks, gallery, stickers].forEach(start => start());
    ScrollTrigger.refresh();
    // Pengukuran di atas menghentikan gulir otomatis ke jangkar, mis. dari /menu ke /#outlet.
    document.getElementById(location.hash.slice(1))?.scrollIntoView({ behavior: 'instant' });
});
