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

/** Foto terbit dari bawah panggungnya. */
function riseIn(card, delay = 0) {
    if (calm.matches) return;
    photoOf(card)?.animate(
        [{ transform: 'translateY(40%)', opacity: 0 }, { opacity: 1, offset: .35 }, { transform: 'none' }],
        { duration: 560, delay, easing: 'cubic-bezier(.2, .8, .2, 1)', fill: 'backwards' },
    );
}

// Foto disiapkan jauh sebelum kartunya masuk layar supaya tidak muncul mendadak saat digulir.
const ahead = new IntersectionObserver(entries => entries.filter(entry => entry.isIntersecting).forEach(({ target }) => {
    ahead.unobserve(target);
    target.loading = 'eager';
    target.decode().catch(() => {});
}), { rootMargin: '1600px 0px' });
const prepare = () => results.querySelectorAll('.menu-photo').forEach(photo => ahead.observe(photo));

/** Baris yang masuk layar muncul berurutan dari kiri. Yang sudah pernah tampil tidak diulang. */
const arrivals = new IntersectionObserver(entries => {
    const rows = new Map();
    const fresh = entries.filter(entry => entry.isIntersecting);
    fresh.forEach(({ target, boundingClientRect: box }) => {
        const row = Math.round(box.top);
        const order = rows.get(row) ?? 0;
        rows.set(row, order + 1);
        arrivals.unobserve(target);
        target.style.setProperty('--wait', order * 80 + 'ms');
        target.classList.add('is-arriving');
        target.classList.remove('is-waiting');
        setTimeout(() => target.classList.remove('is-arriving'), 1300 + order * 80);
    });
    // Kartu yang terlewati karena halaman melompat jauh langsung ditampilkan.
    if (fresh.length) results.querySelectorAll('.is-waiting').forEach(card => {
        if (card.getBoundingClientRect().bottom < 0) {
            arrivals.unobserve(card);
            card.classList.remove('is-waiting');
        }
    });
}, { rootMargin: '0px 0px -5% 0px' });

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

    // Selama digulir, kartu yang kebetulan lewat di bawah kursor tidak ikut bergerak.
    const bar = document.querySelector('.menu-bar');
    let pointer = '';
    const onScroll = () => {
        results.classList.add('is-gliding');
        bar.classList.toggle('is-stuck', bar.getBoundingClientRect().top <= parseFloat(getComputedStyle(bar).top) + 1);
    };
    addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    results.classList.remove('is-gliding');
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
    const variant = button.dataset.variant || '';
    document.querySelector('#menu-modal-description').textContent = variant
        ? `${button.dataset.description || ''} Pilihan varian: ${variant}.`
        : (button.dataset.description || '');
    document.querySelector('#menu-modal-price').textContent = button.dataset.price || '';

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

    if (button.dataset.promo) {
        badges.insertAdjacentHTML('beforeend', '<span class="rounded bg-blush px-2.5 py-1 text-[10px] font-bold tracking-wider text-blush-ink">Promo</span>');
    }

    detailModal.scrollTop = 0;
}

/** Memindahkan foto antara kartu dan jendela detail. Browser lama langsung membuka tanpa gerakan. */
async function morph(button, change) {
    const small = photoOf(button.closest('[data-menu-card]'));
    const large = document.querySelector('#menu-modal-image');
    if (!document.startViewTransition || calm.matches || !small || !onScreen(small.getBoundingClientRect())) return change();
    const [from, to] = detailModal.open ? [large, small] : [small, large];
    from.style.viewTransitionName = 'menu-photo';
    const transition = document.startViewTransition(async () => {
        from.style.viewTransitionName = '';
        change();
        to.style.viewTransitionName = 'menu-photo';
        await to.decode?.().catch(() => {});
    });
    await transition.finished;
    to.style.viewTransitionName = '';
}

results.addEventListener('click', event => {
    const button = event.target.closest('[data-menu-detail]');
    if (!button || results.hasAttribute('aria-busy')) return;
    morph(button, () => {
        fillDetail(button);
        detailModal.showModal();
    });
});

function closeDetail() {
    if (current?.isConnected) morph(current, () => detailModal.close());
    else detailModal.close();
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
