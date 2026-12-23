import './bootstrap';
import './chatbot';
import './admin-form-guard';
import './public-nav-active';
import './public-motion';
import './home-gallery';
import './motion/shell';

// GSAP hanya diunduh di beranda dan hanya bila pengunjung tidak meminta gerakan dikurangi.
if (document.querySelector('[data-hero]') && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    import('./motion/home');
}

if (document.querySelector('[data-poster]')) {
    import('./motion/poster');
}

if (document.querySelector('[data-name-badge]')) {
    import('./motion/badge');
}

if (document.querySelector('[data-question-builder]')) {
    import('./question-builder');
}

// Cek ukuran berkas sebelum dikirim supaya isian formulir tidak hilang karena ditolak server.
document.querySelectorAll('input[type="file"][data-max-mb]').forEach(input => input.addEventListener('change', () => {
    const tooBig = input.files[0]?.size > input.dataset.maxMb * 1024 * 1024;
    input.setCustomValidity(tooBig ? `Ukuran berkas maksimal ${input.dataset.maxMb} MB.` : '');
    if (tooBig) input.reportValidity();
}));

const filters = document.querySelector('#menu-filters');
const results = document.querySelector('#menu-results');
const detailModal = document.querySelector('#menu-detail-modal');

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
                results.innerHTML = html;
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

results?.addEventListener('click', event => {
    const button = event.target.closest('[data-menu-detail]');
    if (!button || !detailModal || results.hasAttribute('aria-busy')) return;
    document.querySelector('#menu-modal-branches').textContent = button.dataset.branches;
    const imageUrl = button.dataset.image || '';
    const modalImage = document.querySelector('#menu-modal-image');
    const modalImageFallback = document.querySelector('#menu-modal-image-fallback');

    if (modalImage) {
        if (imageUrl !== '') {
            modalImage.setAttribute('src', imageUrl);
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

    detailModal.showModal();
    detailModal.scrollTop = 0;
});

document.querySelector('[data-modal-close]')?.addEventListener('click', () => detailModal?.close());

detailModal?.addEventListener('click', (event) => {
    if (event.target === detailModal) detailModal.close();
});
