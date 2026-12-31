/**
 * Katalog menu: menyaring tanpa memuat ulang halaman, kartu bergeser ke tempat
 * barunya, dan foto kartu membesar menjadi foto detail.
 */
const filters = document.querySelector('#menu-filters');
const results = document.querySelector('#menu-results');
const detailModal = document.querySelector('#menu-detail-modal');
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const cards = () => [...results.querySelectorAll('[data-menu-card]')];
const photoOf = card => card.querySelector('.menu-photo');
const onScreen = box => box.bottom > -200 && box.top < innerHeight + 200;

/** Foto terbit dari bawah panggungnya (menganimasikan pembungkus .menu-float agar drop-shadow tidak dihitung ulang). */
function riseIn(card, delay = 0) {
    if (calm.matches) return;
    (card.querySelector('.menu-float') ?? photoOf(card))?.animate(
        [{ transform: 'translateY(40%)', opacity: 0 }, { opacity: 1, offset: .35 }, { transform: 'none' }],
        { duration: 560, delay, easing: 'cubic-bezier(.2, .8, .2, 1)', fill: 'backwards' },
    );
}

// Foto disiapkan bertahap (2 per bingkai) jauh sebelum kartunya masuk layar supaya tidak memicu burst decode.
const decodeQueue = [];
let decoding = false;
function drainDecode() {
    if (decoding) return;
    decoding = true;
    const step = () => {
        const batch = [];
        while (batch.length < 2 && decodeQueue.length) {
            const photo = decodeQueue.shift();
            if (photo.isConnected) batch.push(photo);
        }
        if (!batch.length) {
            decoding = false;
            return;
        }
        Promise.allSettled(batch.map(photo => {
            photo.loading = 'eager';
            return photo.decode();
        })).then(() => requestAnimationFrame(step));
    };
    requestAnimationFrame(step);
}
const ahead = new IntersectionObserver(entries => {
    let added = false;
    entries.forEach(({ isIntersecting, target }) => {
        if (!isIntersecting) return;
        ahead.unobserve(target);
        decodeQueue.push(target);
        added = true;
    });
    if (added) drainDecode();
}, { rootMargin: '1600px 0px' });
const prepare = () => results.querySelectorAll('.menu-photo').forEach(photo => ahead.observe(photo));

/** Baris yang masuk layar muncul berurutan dari kiri. Yang sudah pernah tampil tidak diulang. */
const arrivals = new IntersectionObserver(entries => {
    const rows = new Map();
    const fresh = entries.filter(entry => entry.isIntersecting);
    if (!fresh.length) return;
    fresh.forEach(({ target, boundingClientRect: box }) => {
        arrivals.unobserve(target);
        // Kartu yang terlewati karena halaman melompat jauh langsung ditampilkan tanpa memaksa layout ulang.
        if (box.bottom < 0) {
            target.classList.remove('is-waiting');
            return;
        }
        const row = Math.round(box.top);
        const order = rows.get(row) ?? 0;
        rows.set(row, order + 1);
        target.style.setProperty('--wait', order * 70 + 'ms');
        target.classList.replace('is-waiting', 'is-arriving');
    });
}, { rootMargin: '99999px 0px -90px 0px' });

function hideBelow() {
    if (calm.matches) return;
    const below = [...results.querySelectorAll('.menu-card, .menu-group')].filter(node => node.getBoundingClientRect().top > innerHeight);
    below.forEach(node => {
        node.classList.add('is-waiting');
        arrivals.observe(node);
    });
}

if (results) {
    prepare();
    hideBelow();

    // Bilah kategori diawasi browser sendiri, jadi letaknya tidak perlu diukur di setiap guliran.
    const bar = document.querySelector('.menu-bar');
    let edge;
    let sticking;
    const watchBar = () => {
        const top = parseFloat(getComputedStyle(bar).top) + 1;
        if (top === edge) return;
        edge = top;
        sticking?.disconnect();
        sticking = new IntersectionObserver(([entry]) => {
            bar.classList.toggle('is-stuck', entry.boundingClientRect.top <= edge);
        }, { rootMargin: `${-edge}px 0px 0px`, threshold: 1 });
        sticking.observe(bar);
    };
    watchBar();
    addEventListener('resize', watchBar, { passive: true });

    // Selama digulir, kartu yang kebetulan lewat di bawah kursor tidak ikut bergerak.
    let pointer = '';
    addEventListener('scroll', () => {
        if (!results.classList.contains('is-gliding')) results.classList.add('is-gliding');
    }, { passive: true });
    addEventListener('pointermove', event => {
        // Browser mengirim pointermove palsu saat halaman bergeser; posisinya di layar tetap sama.
        const at = event.clientX + ',' + event.clientY;
        if (at !== pointer) results.classList.remove('is-gliding');
        pointer = at;
    }, { passive: true });
}

/** Kartu yang tetap ada bergeser ke tempat barunya, yang baru muncul terbit dari panggung. */
function swapResults(html) {
    const before = new Map(cards().map(card => [card.dataset.menuCard, card.getBoundingClientRect()]));
    results.innerHTML = html;
    prepare();
    if (calm.matches) return;
    let fresh = 0;
    cards().forEach(card => {
        const now = card.getBoundingClientRect();
        if (!onScreen(now)) return;
        const old = before.get(card.dataset.menuCard);
        if (!old || !onScreen(old)) return riseIn(card, fresh++ * 45);
        const [x, y] = [old.left - now.left, old.top - now.top];
        if (x || y) card.animate([{ transform: `translate(${x}px, ${y}px)` }, { transform: 'none' }], { duration: 460, easing: 'cubic-bezier(.3, 1.1, .4, 1)' });
    });
    hideBelow();
}

if (filters && results) {
    const categories = document.querySelectorAll('[data-category-filter]');
    const count = document.querySelector('#menu-count');
    let timer;
    let request;

    function filterMenus(delay = 0) {
        clearTimeout(timer);
        request?.abort();
        const url = new URL(filters.action);
        for (const [name, value] of new FormData(filters)) {
            if (value.trim()) url.searchParams.set(name, value.trim());
        }

        categories.forEach(link => {
            const target = new URL(url);
            const category = link.dataset.categoryFilter;
            if (category) target.searchParams.set('category', category);
            else target.searchParams.delete('category');
            link.href = target.href;
            if (category === filters.elements.category.value) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });

        results.setAttribute('aria-busy', 'true');
        results.inert = true;
        timer = setTimeout(async () => {
            request = new AbortController();
            const { signal } = request;
            try {
                // Reuse Blade's filtered cards, including exact tag and branch matching.
                const response = await fetch(url, { signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok || response.redirected) throw new Error();
                const html = await response.text();
                if (signal.aborted) return;
                swapResults(html);
                results.inert = false;
                count.textContent = results.querySelectorAll('[data-menu-card]').length + ' menu ditemukan';
                history.replaceState(null, '', url);
            } catch {
                if (!signal.aborted) {
                    results.replaceChildren();
                    count.textContent = 'Gagal memuat menu. Coba terapkan filter lagi.';
                }
            } finally {
                if (!signal.aborted) results.removeAttribute('aria-busy');
            }
        }, delay);
    }

    filters.elements.search.addEventListener('input', () => filterMenus(250));
    filters.querySelectorAll('select').forEach(select => select.addEventListener('change', () => filterMenus()));
    filters.addEventListener('submit', event => {
        event.preventDefault();
        filterMenus();
    });
    categories.forEach(link => link.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        filters.elements.category.value = link.dataset.categoryFilter;
        filterMenus();
    }));
}

let current;

function fillDetail(button) {
    current = button;
    document.querySelector('#menu-modal-branches').textContent = button.dataset.branches;
    const imageUrl = button.dataset.image || '';
    const modalImage = document.querySelector('#menu-modal-image');
    const modalImageFallback = document.querySelector('#menu-modal-image-fallback');

    if (modalImage) {
        if (imageUrl !== '') {
            // Foto dari kartu sudah ada di layar; versi besarnya menggantikan begitu selesai diunduh.
            const shown = photoOf(button.closest('[data-menu-card]'));
            modalImage.src = (shown?.complete && shown.currentSrc) || imageUrl;
            if (modalImage.src !== imageUrl) {
                const full = new Image();
                full.src = imageUrl;
                full.decode().then(() => { if (current === button) modalImage.src = imageUrl; }).catch(() => {});
            }
            modalImage.alt = button.dataset.name || '';
            modalImage.classList.toggle('is-cutout', button.dataset.cutout === '1');
            modalImage.classList.remove('hidden');
        } else {
            modalImage.removeAttribute('src');
            modalImage.alt = '';
            modalImage.classList.add('hidden');
        }
    }

    document.querySelector('[data-modal-stage]')?.classList.toggle('hidden', imageUrl === '');
    if (modalImageFallback) {
        modalImageFallback.classList.toggle('hidden', imageUrl !== '');
        modalImageFallback.classList.toggle('grid', imageUrl === '');
    }
    document.querySelector('#menu-modal-category').textContent = button.dataset.category || '';
    document.querySelector('#menu-modal-name').textContent = button.dataset.name || '';
    document.querySelector('#menu-modal-description').textContent = button.dataset.description || '';
    const prices = button.closest('[data-menu-card]').querySelector('.price-options').cloneNode(true);
    prices.className = 'price-options';
    document.querySelector('#menu-modal-price').replaceChildren(prices);

    const reserveLink = document.querySelector('#menu-modal-reserve-link');
    if (reserveLink && reserveLink.dataset.baseUrl) {
        const branchId = button.dataset.branchId || '';
        reserveLink.setAttribute(
            'href',
            branchId !== ''
                ? `${reserveLink.dataset.baseUrl}?branch=${encodeURIComponent(branchId)}`
                : reserveLink.dataset.baseUrl
        );
    }

    const badges = document.querySelector('#menu-modal-badges');
    badges.replaceChildren();

    if (button.dataset.bestSeller) {
        badges.insertAdjacentHTML('beforeend', '<span class="rounded bg-gold px-2.5 py-1 text-[10px] font-bold tracking-wider text-gold-ink">Terlaris</span>');
    }

    detailModal.scrollTop = 0;
}

/** Kotak gambar yang benar-benar terlihat: foto memakai object-fit contain di dalam bingkai berjarak. */
function drawnBox(photo) {
    const box = photo.getBoundingClientRect();
    const style = getComputedStyle(photo);
    const [top, right, bottom, left] = ['Top', 'Right', 'Bottom', 'Left'].map(side => parseFloat(style['padding' + side]));
    const [width, height] = [box.width - left - right, box.height - top - bottom];
    const scale = Math.min(width / photo.naturalWidth, height / photo.naturalHeight);
    const [w, h] = [photo.naturalWidth * scale, photo.naturalHeight * scale];
    const down = parseFloat(style.objectPosition.split(' ')[1]) / 100;
    return { left: box.left + left + (width - w) / 2, top: box.top + top + (height - h) * down, width: w, height: h };
}

/** Salinan foto terbang antara kartu dan jendela detail. Aslinya disembunyikan selama terbang. */
function fly(card, opening, timing) {
    const small = photoOf(card);
    const large = document.querySelector('#menu-modal-image');
    if (!HTMLElement.prototype.showPopover || !small?.naturalWidth || !large.naturalWidth) return;
    if (![small, large].every(photo => onScreen(photo.getBoundingClientRect()))) return;
    const [near, far] = [drawnBox(large), drawnBox(small)];
    const ghost = Object.assign(document.createElement('img'), { src: small.currentSrc, alt: '', popover: 'manual', className: 'menu-ghost' });
    Object.assign(ghost.style, { left: near.left + 'px', top: near.top + 'px', width: near.width + 'px', height: near.height + 'px' });
    ghost.classList.toggle('is-cutout', large.classList.contains('is-cutout'));
    document.body.append(ghost);
    ghost.showPopover();
    small.style.visibility = large.style.visibility = 'hidden';
    const away = { transform: `translate(${far.left - near.left}px, ${far.top - near.top}px) scale(${far.width / near.width})` };
    const flight = ghost.animate(opening ? [away, { transform: 'none' }] : [{ transform: 'none' }, away], timing);
    return () => {
        flight.cancel();
        ghost.remove();
        small.style.visibility = large.style.visibility = '';
    };
}

/* Hanya transform dan opacity yang bergerak. Pekerjaan berat (membuka dan menutup dialog, yang membuat
   browser menghitung ulang seluruh halaman) dilakukan sebelum atau sesudah gerakan, tidak pernah di tengahnya. */
const away = () => (matchMedia('(max-width: 47.99rem)').matches
    ? { transform: 'translateY(100%)' }
    : { transform: 'translateY(28px) scale(.97)', opacity: 0 });
let moving = false;

async function slide(opening) {
    const timing = opening
        ? { duration: 380, easing: 'cubic-bezier(.2, .9, .25, 1)', fill: 'both' }
        : { duration: 260, easing: 'cubic-bezier(.4, 0, .6, 1)', fill: 'both' };
    const land = current?.isConnected && fly(current.closest('[data-menu-card]'), opening, { ...timing, duration: timing.duration + 40 });
    const sheet = detailModal.animate(opening ? [away(), { transform: 'none' }] : [{ transform: 'none' }, away()], timing);
    detailModal.classList.toggle('is-closing', !opening);
    moving = true;
    await sheet.finished;
    if (!opening) detailModal.close();
    await new Promise(resolve => setTimeout(resolve, 40));
    land?.();
    sheet.cancel();
    detailModal.classList.remove('is-closing');
    moving = false;
}

results.addEventListener('click', event => {
    const button = event.target.closest('[data-menu-detail]');
    if (!button || moving || results.hasAttribute('aria-busy')) return;
    fillDetail(button);
    detailModal.showModal();
    detailModal.scrollTop = 0;
    if (!calm.matches) slide(true);
});

function closeDetail() {
    if (moving) return;
    if (calm.matches) detailModal.close();
    else slide(false);
}

function stepDetail(direction) {
    const all = [...results.querySelectorAll('[data-menu-detail]')];
    if (all.length < 2) return;
    fillDetail(all[(all.indexOf(current) + direction + all.length) % all.length]);
    if (calm.matches) return;
    document.querySelector('#menu-modal-image').animate(
        [{ transform: `translateX(${direction * 46}%) rotate(${direction * 7}deg)`, opacity: 0 }, { transform: 'none', opacity: 1 }],
        { duration: 420, easing: 'cubic-bezier(.25, 1.2, .4, 1)' },
    );
}

detailModal.querySelectorAll('[data-modal-step]').forEach(button => {
    button.addEventListener('click', () => stepDetail(Number(button.dataset.modalStep)));
});
detailModal.addEventListener('keydown', event => {
    const direction = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
    if (direction) stepDetail(direction);
});
detailModal.addEventListener('cancel', event => {
    event.preventDefault();
    closeDetail();
});
// Fokus kembali ke menu yang terakhir dilihat, bukan ke yang pertama dibuka.
detailModal.addEventListener('close', () => current?.isConnected && current.focus({ preventScroll: onScreen(current.getBoundingClientRect()) }));


detailModal.querySelector('[data-modal-close]').addEventListener('click', closeDetail);
detailModal.addEventListener('click', event => {
    if (event.target === detailModal) closeDetail();
});
