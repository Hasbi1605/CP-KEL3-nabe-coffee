import './bootstrap';
import './chatbot';
import './admin-form-guard';
import './public-nav-active';

const menuCards = document.querySelectorAll('[data-menu-card]');
const searchInput = document.querySelector('#menu-search');
const priceFilter = document.querySelector('#menu-price-filter');
const emptyState = document.querySelector('#menu-empty-state');
const detailModal = document.querySelector('#menu-detail-modal');

function filterMenus() {
    const searchTerm = searchInput?.value.toLowerCase().trim() ?? '';
    const maximumPrice = (priceFilter?.value ?? '').trim();
    const hasPriceLimit = maximumPrice !== '' && maximumPrice !== 'all' && Number.isFinite(Number(maximumPrice));
    let visibleMenus = 0;

    menuCards.forEach((card) => {
        const matchesSearch = card.textContent.toLowerCase().includes(searchTerm);
        const matchesPrice = !hasPriceLimit || Number(card.dataset.price) <= Number(maximumPrice);
        const isVisible = matchesSearch && matchesPrice;

        card.classList.toggle('hidden', !isVisible);
        visibleMenus += Number(isVisible);
    });

    emptyState?.classList.toggle('hidden', visibleMenus !== 0);
}

searchInput?.addEventListener('input', filterMenus);
priceFilter?.addEventListener('change', filterMenus);

document.querySelectorAll('[data-menu-detail]').forEach((button) => {
    button.addEventListener('click', () => {
        if (!(button instanceof HTMLElement) || !detailModal) return;

        const imageUrl = button.dataset.image || '';
        const modalImage = document.querySelector('#menu-modal-image');
        const modalImageFallback = document.querySelector('#menu-modal-image-fallback');

        if (modalImage) {
            if (imageUrl !== '') {
                modalImage.setAttribute('src', imageUrl);
                modalImage.alt = button.dataset.name || '';
                modalImage.classList.remove('hidden');
            } else {
                modalImage.removeAttribute('src');
                modalImage.alt = '';
                modalImage.classList.add('hidden');
            }
        }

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
    });
});

document.querySelector('[data-modal-close]')?.addEventListener('click', () => detailModal?.close());

detailModal?.addEventListener('click', (event) => {
    if (event.target === detailModal) detailModal.close();
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') detailModal?.close();
});
