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
import './charms';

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
    const names = all('.branch-names > button');
    if (!names.length) return;
    gsap.from(names, {
        xPercent: -18, opacity: 0, duration: 0.8, ease: 'power3.out', stagger: 0.09, clearProps: 'all',
        scrollTrigger: { trigger: '.branch-names', start: 'top 80%', once: true },
    });

    // Foto miring mengikuti kursor.
    media.add(mouse, () => {
        const stop = new AbortController();
        all('[data-tilt]').forEach(photo => {
            photo.addEventListener('pointermove', event => {
                const box = photo.getBoundingClientRect();
                photo.style.setProperty('--ry', ((event.clientX - box.left) / box.width - 0.5) * 9 + 'deg');
                photo.style.setProperty('--rx', (0.5 - (event.clientY - box.top) / box.height) * 7 + 'deg');
            }, { signal: stop.signal });
            photo.addEventListener('pointerleave', () => {
                photo.style.removeProperty('--rx');
                photo.style.removeProperty('--ry');
            }, { signal: stop.signal });
        });
        return () => stop.abort();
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

hero();
document.fonts.ready.then(() => {
    [story, branches, drinks, gallery].forEach(start => start());
    ScrollTrigger.refresh();
    // Pengukuran di atas menghentikan gulir otomatis ke jangkar, mis. dari /menu ke /#outlet.
    document.getElementById(location.hash.slice(1))?.scrollIntoView({ behavior: 'instant' });
});
