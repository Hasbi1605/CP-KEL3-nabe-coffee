/**
 * Cerita beranda "dari pagi sampai malam" (tugas 8.1).
 *
 * Berkas ini hanya dimuat di beranda dan hanya tanpa prefers-reduced-motion.
 * Semua keadaan awal dipasang dari sini, jadi tanpa JavaScript isi halaman
 * tetap tampil lengkap.
 *
 * Tidak ada yang dihitung per bingkai selama halaman digulir: gerak yang mengikuti gulir
 * dipegang CSS (home.css), dan gerak yang muncul sekali cukup dipicu dengan satu nama class.
 */
const all = (selector, root = document) => [...root.querySelectorAll(selector)];

/** Sembunyikan dulu (is-due), lalu mainkan sekali (is-in) saat tepi atasnya melewati `line` tinggi layar. */
function enter(node, line, length) {
    if (!node) return;
    node.classList.add('is-due');
    // Batas atas dibuat sangat jauh supaya bagian yang terlompati tetap dianggap sudah tampil.
    new IntersectionObserver(([entry], observer) => {
        if (!entry.isIntersecting) return;
        observer.disconnect();
        node.classList.replace('is-due', 'is-in');
        setTimeout(() => node.classList.remove('is-in'), length);
    }, { rootMargin: `99999px 0px -${100 - line}% 0px` }).observe(node);
}

/** Bungkus tiap kata dengan elemen baru. `fill` mengisi pembungkusnya. */
function wrapWords(root, className, fill) {
    const texts = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (texts.nextNode()) nodes.push(texts.currentNode);
    nodes.forEach(node => node.replaceWith(...node.data.split(/(\s+)/).filter(Boolean).map(part => {
        if (!part.trim()) return part;
        const word = document.createElement('div');
        word.className = className;
        fill(word, part);
        return word;
    })));
}

function hero() {
    const section = document.querySelector('.home-hero');
    const stage = section.querySelector('.hero-stage');
    const clock = stage.querySelector('.hero-sun span');
    const [opens, closes] = [stage.dataset.opens, stage.dataset.closes].map(Number);

    let sectionTop = 0;
    let room = 1;
    let waiting = false;

    function measureHero() {
        sectionTop = section.offsetTop;
        room = Math.max(1, section.offsetHeight - innerHeight);
    }

    function setTime() {
        waiting = false;
        const progress = Math.max(0, Math.min(1, (scrollY - sectionTop) / room));
        const minutes = Math.round((opens + progress * (closes - opens)) / 10) * 10;
        const time = [Math.floor(minutes / 60) % 24, minutes % 60].map(part => String(part).padStart(2, '0')).join('.');
        if (clock.textContent !== time) clock.textContent = time;
    }

    const onScroll = () => {
        if (waiting) return;
        waiting = true;
        requestAnimationFrame(setTime);
    };

    measureHero();
    new ResizeObserver(measureHero).observe(section);
    addEventListener('resize', measureHero, { passive: true });

    // Jamnya hanya berjalan selama hero terlihat.
    new IntersectionObserver(entries => {
        const seen = entries.at(-1).isIntersecting;
        (seen ? addEventListener : removeEventListener)('scroll', onScroll, { passive: true });
        if (seen) setTime();
    }).observe(section);
}

function story() {
    // Judul naik huruf demi huruf dari balik barisnya.
    all('[data-rise]').forEach(title => {
        let count = 0;
        title.setAttribute('aria-label', title.textContent.replace(/\s+/g, ' ').trim());
        wrapWords(title, 'rise-word', (word, text) => {
            word.setAttribute('aria-hidden', 'true');
            word.append(...[...text].map(letter => {
                const char = document.createElement('div');
                char.style.setProperty('--n', count++);
                char.textContent = letter;
                return char;
            }));
        });
        enter(title, 85, 900 + count * 18);
    });

    // Kalimat cerita menyala kata demi kata.
    const text = document.querySelector('[data-light]');
    wrapWords(text, 'light-word', (word, part) => { word.textContent = part; });
    const parts = all('.light-word, img', text);
    parts.forEach((part, index) => {
        part.style.setProperty('--from', (index / parts.length).toFixed(3));
        part.style.setProperty('--to', ((index + 1) / parts.length).toFixed(3));
    });

    all('.arch').forEach(arch => enter(arch, 80, 1300));
}

function branches() {
    const names = document.querySelector('.branch-names');
    if (!names) return;
    all('button', names).forEach((name, index) => name.style.setProperty('--n', index));
    enter(names, 80, 1300);

    // Foto miring mengikuti kursor.
    if (matchMedia('(hover: hover) and (pointer: fine)').matches) all('[data-tilt]').forEach(photo => {
        photo.addEventListener('pointermove', event => {
            const box = photo.getBoundingClientRect();
            photo.style.setProperty('--ry', ((event.clientX - box.left) / box.width - 0.5) * 9 + 'deg');
            photo.style.setProperty('--rx', (0.5 - (event.clientY - box.top) / box.height) * 7 + 'deg');
        });
        photo.addEventListener('pointerleave', () => {
            photo.style.removeProperty('--rx');
            photo.style.removeProperty('--ry');
        });
    });
}

function drinks() {
    const section = document.querySelector('#signature');
    if (!section) return;
    const items = all('.drink', section);
    items.forEach((item, index) => item.style.setProperty('--n', Math.abs(index - (items.length - 1) / 2)));
    enter(section.querySelector('.drink-row'), 75, 1600);
    if (!matchMedia('(hover: hover) and (pointer: fine)').matches) return;

    // Kaca pembesar mengikuti kursor di atas gelas.
    const lens = section.querySelector('.lens');
    const glass = lens.querySelector('.lens-glass');
    const [name, price] = lens.querySelectorAll('[data-lens]');
    const zoom = 1.7;
    items.forEach(item => {
        const cup = item.querySelector('.drink-stage');
        const image = cup.querySelector('img');
        const place = event => {
            const box = section.getBoundingClientRect();
            const photo = image.getBoundingClientRect();
            const radius = glass.offsetWidth / 2;
            lens.style.translate = `${event.clientX - box.left}px ${event.clientY - box.top}px`;
            glass.style.backgroundSize = `${photo.width * zoom}px ${photo.height * zoom}px`;
            glass.style.backgroundPosition = `${radius - (event.clientX - photo.left) * zoom}px ${radius - (event.clientY - photo.top) * zoom}px`;
        };
        cup.addEventListener('pointerenter', event => {
            glass.style.backgroundImage = `url("${image.currentSrc || image.src}")`;
            name.textContent = item.dataset.name;
            price.textContent = item.dataset.price;
            section.dataset.flavor = item.dataset.flavor;
            if (!lens.classList.contains('is-on')) {
                // Terbit di bawah kursor, bukan meluncur dari tempat terakhirnya.
                lens.style.transition = 'none';
                place(event);
                lens.getBoundingClientRect();
                lens.style.transition = '';
            }
            lens.classList.add('is-on');
        });
        cup.addEventListener('pointermove', place);
        cup.addEventListener('pointerleave', () => {
            lens.classList.remove('is-on');
            delete section.dataset.flavor;
        });
    });
}

/** Foto diunduh dan dibuka bertahap sebelum bagiannya terlihat, supaya tidak menyela gulirannya. */
function preparePhotos() {
    const narrow = matchMedia('(max-width: 47.99rem)');
    const queue = [];
    let draining = false;

    function drain() {
        if (draining) return;
        draining = true;
        const next = () => {
            const batch = queue.splice(0, 2);
            if (!batch.length) {
                draining = false;
                return;
            }
            Promise.allSettled(batch.map(photo => {
                photo.loading = 'eager';
                return photo.decode();
            })).then(() => requestAnimationFrame(next));
        };
        requestAnimationFrame(next);
    }

    const ahead = new IntersectionObserver(entries => entries.filter(entry => entry.isIntersecting).forEach(({ target }) => {
        if (target.closest('[hidden]')) return;
        if (narrow.matches && target.closest('.gallery-pair:nth-child(2)')) return;
        ahead.unobserve(target);
        all('img[loading="lazy"]', target).forEach(photo => queue.push(photo));
        drain();
    }), { rootMargin: '900px 0px' });
    all('.arch, .drink-row, .gallery-column, .branch-photo').forEach(node => ahead.observe(node));
}

/** Browser tanpa animation-timeline: posisi animasinya dihitung dari letak bagiannya di layar. */
let teardownFallback = null;
function followByHand() {
    teardownFallback?.();
    // [bagian yang dipantau, elemen yang bergerak, mulai saat tepi atasnya di …, selesai saat tepi bawahnya di …]
    const tracks = [
        ['.home-hero', '.hero-stage, .hero-stage *', 0, 1],
        ['.story-text', '.light-word, img', 0.8, 0.5],
        ['.arch', 'img', 1, 0],
        ['.dome-edge', '', 1, 0.15],
        ['#gallery', '.gallery-column', 1, 0],
    ].flatMap(([subject, moving, start, end]) => all(subject).map(node => ({
        node,
        start,
        end,
        height: node.offsetHeight,
        active: true,
        moves: node.getAnimations({ subtree: Boolean(moving) })
            .filter(move => /^(day|follow)-/.test(move.animationName))
            .map(move => {
                const style = move.effect.target.style;
                return {
                    move,
                    from: Number(style.getPropertyValue('--from') || 0),
                    to: Number(style.getPropertyValue('--to') || 1),
                };
            }),
    })));

    const resizeWatcher = new ResizeObserver(entries => {
        entries.forEach(({ target }) => {
            const track = tracks.find(item => item.node === target);
            if (track) track.height = target.offsetHeight;
        });
    });
    const viewWatcher = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            const track = tracks.find(item => item.node === entry.target);
            if (track) track.active = entry.isIntersecting;
        });
    }, { rootMargin: '250px 0px' });
    tracks.forEach(track => {
        resizeWatcher.observe(track.node);
        viewWatcher.observe(track.node);
    });

    let waiting = false;
    const update = () => {
        waiting = false;
        const activeTracks = tracks.filter(track => track.active);
        // Fase BACA penuh dulu sebelum FASE TULIS agar tidak terjadi forced reflow di tengah loop.
        const boxes = activeTracks.map(({ node }) => node.getBoundingClientRect());
        activeTracks.forEach(({ height, start, end, moves }, index) => {
            const top = boxes[index].bottom - height;
            const progress = (start * innerHeight - top) / ((start - end) * innerHeight + height);
            moves.forEach(({ move, from, to }) => {
                move.currentTime = Math.max(0, Math.min(1, (progress - from) / (to - from))) * 1000;
            });
        });
    };
    const request = () => {
        if (!waiting) requestAnimationFrame(update);
        waiting = true;
    };
    addEventListener('scroll', request, { passive: true });
    addEventListener('resize', request, { passive: true });
    update();

    teardownFallback = () => {
        resizeWatcher.disconnect();
        viewWatcher.disconnect();
        removeEventListener('scroll', request);
        removeEventListener('resize', request);
    };
}

/** Kerjakan satu per satu di sela waktu luang, supaya tidak menumpuk di gulir pertama. */
function whenIdle([task, ...rest]) {
    if (!task) return;
    (window.requestIdleCallback ?? (run => setTimeout(run, 60)))(() => {
        task();
        whenIdle(rest);
    }, { timeout: 400 });
}

const supportsTimeline = CSS.supports('animation-timeline', '--day');

/** Foto malam di hero diminta dan dibuka satu per satu di latar belakang begitu halaman selesai dimuat. */
function showNight() {
    removeEventListener('scroll', showNight);
    if (document.documentElement.classList.contains('is-loaded')) return;
    document.documentElement.classList.add('is-loaded');
    if (!supportsTimeline) followByHand();

    const later = all('.hero-later');
    (async () => {
        for (const photo of later) {
            photo.loading = 'eager';
            await photo.decode().catch(() => {});
            await new Promise(resolve => requestAnimationFrame(resolve));
        }
    })();
}

hero();
const loaded = new Promise(done => document.readyState === 'complete' ? done() : addEventListener('load', done));
loaded.then(() => {
    showNight();
    whenIdle([
        () => {
            story();
            if (!supportsTimeline) followByHand();
        },
        branches,
        drinks,
        preparePhotos,
        () => import('./charms'),
    ]);
});

// Setelah pembuka selesai, lepas lapisan .hero-intro agar tidak memegang memori GPU.
const introMoves = all('.hero-intro, .intro-cover, .intro-dome').flatMap(node => node.getAnimations().map(move => move.finished));
Promise.allSettled([loaded, ...introMoves]).then(() => {
    document.documentElement.classList.add('intro-done');
});
addEventListener('scroll', showNight, { passive: true });
