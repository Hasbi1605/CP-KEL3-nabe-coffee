import './chatbot';
import './public-nav-active';
import './public-motion';
import './motion/shell';

if (document.querySelector('#gallery-viewer')) {
    import('./home-gallery');
}

if (document.body.classList.contains('admin-app') || document.querySelector('form[data-submit-guard], [data-payment-settings-form], [data-char-counter], input[type="file"][data-image-preview], select[data-clears]')) {
    import('./admin-form-guard');
}

// Gerak beranda hanya diunduh di beranda dan hanya bila pengunjung tidak meminta gerakan dikurangi.
if (document.querySelector('[data-hero]') && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    import('./motion/home');
}

if (document.querySelector('[data-poster]')) {
    import('./motion/poster');
}

if (document.querySelector('[data-name-badge]')) {
    import('./motion/badge');
}

if (document.querySelector('[data-section-adder]')) {
    import('./opening-sections');
}

if (document.querySelector('[data-promo-offer]')) {
    import('./promo-offer');
}

if (document.querySelector('[data-question-builder]')) {
    import('./question-builder');
}

if (document.querySelector('[data-wa-bot-panel]')) {
    import('./whatsapp-bot-panel');
}

// Salin kata sandi sementara atau kode cadangan; bila clipboard ditolak, teksnya diseleksi.
document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    const source = document.getElementById(button.dataset.copy);
    try {
        await navigator.clipboard.writeText(source.textContent.trim());
        button.textContent = 'Tersalin';
    } catch {
        getSelection().selectAllChildren(source);
        button.textContent = 'Salin manual';
    }
}));

// Cek ukuran berkas sebelum dikirim supaya isian formulir tidak hilang karena ditolak server.
document.querySelectorAll('input[type="file"][data-max-mb]').forEach(input => input.addEventListener('change', () => {
    const tooBig = input.files[0]?.size > input.dataset.maxMb * 1024 * 1024;
    input.setCustomValidity(tooBig ? `Ukuran berkas maksimal ${input.dataset.maxMb} MB.` : '');
    if (tooBig) input.reportValidity();
}));

if (document.querySelector('[data-public-header]') && document.querySelector('input[type="date"]')) {
    import('./motion/calendar');
}

if (document.querySelector('#menu-results')) {
    import('./motion/menu');
}

if (document.querySelector('#reservation-form')) {
    import('./motion/reservation');
}

if (document.querySelector('[data-lookup-ticket], #slot-picker')) {
    import('./motion/status');
}
