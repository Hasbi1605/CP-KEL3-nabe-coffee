// Perlindungan form admin & utilitas UX admin (Issue #67 & #69).
//
// 1. Form `data-submit-guard`: mencegah klik ganda saat submit, menampilkan
//    `data-loading-text`, memulihkan tombol saat back-navigation (bfcache),
//    dan memfokuskan field `[aria-invalid="true"]` pertama saat gagal validasi.
// 2. Pengaturan pembayaran `[data-payment-settings-form]`: menyembunyikan dan
//    menonaktifkan field DP yang tidak dipilih serta memperbarui simulasi DP.
// 3. Penghitung karakter `[data-char-counter]`: menampilkan jumlah karakter saat ini.
// 4. Pratinjau file gambar `[data-image-preview]`: menampilkan thumbnail file terpilih.

const SUBMIT_SELECTOR = 'button[type="submit"], input[type="submit"]';
const IDR_FORMATTER = new Intl.NumberFormat('id-ID');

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

    if (event.defaultPrevented) {
        return;
    }

    const confirmMessage = form.getAttribute('data-confirm');
    if (confirmMessage && !window.confirm(confirmMessage)) {
        event.preventDefault();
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

function initPaymentSettingsForm() {
    const form = document.querySelector('[data-payment-settings-form]');

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const requiredCheckbox = form.querySelector('[data-dp-required]');
    const typeSelect = form.querySelector('[data-dp-type]');
    const percentWrapper = form.querySelector('[data-dp-field="percent"]');
    const fixedWrapper = form.querySelector('[data-dp-field="fixed"]');
    const percentInput = form.querySelector('[data-dp-percent]');
    const fixedInput = form.querySelector('[data-dp-fixed]');
    const sampleTotalInput = form.querySelector('[data-dp-preview-total]');
    const previewOutput = form.querySelector('[data-dp-preview-output]');
    const previewDetail = form.querySelector('[data-dp-preview-detail]');

    const render = () => {
        const dpType = typeSelect instanceof HTMLSelectElement ? typeSelect.value : 'percent';
        const isPercent = dpType === 'percent';

        percentWrapper?.classList.toggle('hidden', !isPercent);
        fixedWrapper?.classList.toggle('hidden', isPercent);

        if (percentInput instanceof HTMLInputElement) {
            percentInput.disabled = !isPercent;
        }
        if (fixedInput instanceof HTMLInputElement) {
            fixedInput.disabled = isPercent;
        }

        const isRequired = requiredCheckbox instanceof HTMLInputElement ? requiredCheckbox.checked : false;
        const sampleTotal = Math.max(0, Number(sampleTotalInput instanceof HTMLInputElement ? sampleTotalInput.value : 100000) || 0);
        const percentVal = Math.min(100, Math.max(0, Number(percentInput instanceof HTMLInputElement ? percentInput.value : 0) || 0));
        const fixedVal = Math.max(0, Number(fixedInput instanceof HTMLInputElement ? fixedInput.value : 0) || 0);

        const rawDp = isPercent ? Math.round((sampleTotal * percentVal) / 100) : fixedVal;
        const appliedDp = isRequired ? Math.min(sampleTotal, rawDp) : 0;

        if (previewOutput) {
            previewOutput.textContent = `Rp${IDR_FORMATTER.format(appliedDp)}`;
        }

        if (previewDetail) {
            if (!isRequired) {
                previewDetail.textContent = `DP tidak diwajibkan (acuan awal Rp0 untuk total contoh Rp${IDR_FORMATTER.format(sampleTotal)}).`;
            } else if (isPercent) {
                previewDetail.textContent = `Berlaku: ${percentVal}% dari total contoh Rp${IDR_FORMATTER.format(sampleTotal)}.`;
            } else {
                previewDetail.textContent = `Berlaku: Nominal tetap Rp${IDR_FORMATTER.format(fixedVal)} untuk total contoh Rp${IDR_FORMATTER.format(sampleTotal)}.`;
            }
        }
    };

    [requiredCheckbox, typeSelect, percentInput, fixedInput, sampleTotalInput].forEach((el) => {
        el?.addEventListener('input', render);
        el?.addEventListener('change', render);
    });

    render();
}

function initCharCounters() {
    document.querySelectorAll('[data-char-counter]').forEach((counter) => {
        const targetId = counter.getAttribute('data-char-counter');
        const target = targetId ? document.getElementById(targetId) : null;

        if (!(target instanceof HTMLInputElement) && !(target instanceof HTMLTextAreaElement)) {
            return;
        }

        const maxLength = target.getAttribute('maxlength');
        const update = () => {
            const count = target.value.length;
            counter.textContent = maxLength ? `${count} / ${maxLength} karakter` : `${count} karakter`;
        };

        target.addEventListener('input', update);
        update();
    });
}

function initImagePreviews() {
    document.querySelectorAll('input[type="file"][data-image-preview]').forEach((input) => {
        const key = input.getAttribute('data-image-preview');
        const wrapper = key ? document.querySelector(`[data-image-preview-wrapper="${key}"]`) : null;
        const img = key ? document.querySelector(`[data-image-preview-img="${key}"]`) : null;
        const label = key ? document.querySelector(`[data-image-preview-label="${key}"]`) : null;

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (!file || !(img instanceof HTMLImageElement)) {
                return;
            }

            img.src = URL.createObjectURL(file);
            wrapper?.classList.remove('hidden');
            if (label) {
                label.textContent = `File baru dipilih: ${file.name}`;
            }
        });
    });
}

initPaymentSettingsForm();
initCharCounters();
initImagePreviews();
