// Perlindungan form admin data master (Issue #67).
//
// Form yang diberi atribut `data-submit-guard`:
// - Tombol submit dikunci setelah form terkirim, jadi klik ganda tidak
//   membuat data dobel. Teks tombol diganti dengan `data-loading-text`.
// - Bila konfirmasi (onsubmit="return confirm(...)") dibatalkan, form tidak
//   dikunci karena event sudah di-preventDefault oleh handler inline.
// - Saat halaman dibuka lagi lewat tombol Back (bfcache), tombol dipulihkan.
// - Saat halaman memuat error validasi, fokus pindah ke field pertama yang
//   bermasalah agar pengguna keyboard/pembaca layar langsung tahu.

const SUBMIT_SELECTOR = 'button[type="submit"], input[type="submit"]';

function lockForm(form) {
    form.dataset.submitting = 'true';
    form.setAttribute('aria-busy', 'true');

    form.querySelectorAll(SUBMIT_SELECTOR).forEach((button) => {
        if (button.dataset.loadingText && button.tagName === 'BUTTON') {
            button.dataset.originalText = button.textContent;
            button.textContent = button.dataset.loadingText;
        }
        button.disabled = true;
    });
}

function unlockForm(form) {
    delete form.dataset.submitting;
    form.removeAttribute('aria-busy');

    form.querySelectorAll(SUBMIT_SELECTOR).forEach((button) => {
        if (button.dataset.originalText !== undefined) {
            button.textContent = button.dataset.originalText;
            delete button.dataset.originalText;
        }
        button.disabled = false;
    });
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-submit-guard')) {
        return;
    }

    // Konfirmasi dibatalkan oleh handler lain: biarkan form tetap aktif.
    if (event.defaultPrevented) {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    lockForm(form);
});

window.addEventListener('pageshow', (event) => {
    if (!event.persisted) {
        return;
    }

    document.querySelectorAll('form[data-submit-guard][data-submitting="true"]').forEach(unlockForm);
});

const firstInvalidField = document.querySelector('form[data-submit-guard] [aria-invalid="true"]');

if (firstInvalidField instanceof HTMLElement) {
    firstInvalidField.focus();
}
