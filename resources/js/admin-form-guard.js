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

// Alasan penolakan untuk pelanggan: ketik sendiri atau pakai kalimat siap pakai.
function reasonField() {
    const box = Object.assign(document.createElement('div'), { className: 'ask-reason' });
    const label = Object.assign(document.createElement('label'), { htmlFor: 'ask-reason', textContent: 'Alasan untuk pelanggan' });
    const input = Object.assign(document.createElement('textarea'), { id: 'ask-reason', rows: 2, maxLength: 200, required: true });
    box.append(label, input, ...['Tempat sudah penuh', 'Cabang tutup di hari itu', 'Nomor tidak bisa dihubungi'].map((words) => {
        const pick = Object.assign(document.createElement('button'), { type: 'button', className: 'act', textContent: words });
        pick.addEventListener('click', () => { input.value = words; });
        return pick;
    }));
    return { box, input };
}

// Dialog konfirmasi yang menyebut datanya, pengganti kotak bawaan peramban.
function askFirst(form, message) {
    const danger = form.hasAttribute('data-danger') || form.querySelector('[name="_method"]')?.value === 'DELETE';
    const dialog = document.createElement('dialog');
    dialog.className = 'ask';
    dialog.setAttribute('aria-labelledby', 'ask-message');
    const text = Object.assign(document.createElement('p'), { id: 'ask-message', textContent: message });
    const cancel = Object.assign(document.createElement('button'), { type: 'button', className: 'act', textContent: 'Kembali' });
    const confirm = Object.assign(document.createElement('button'), {
        type: 'button',
        className: danger ? 'act act-danger' : 'act act-main',
        textContent: form.dataset.confirmLabel || (danger ? 'Hapus' : 'Lanjutkan'),
    });
    const row = document.createElement('div');
    row.append(cancel, confirm);
    const reason = form.hasAttribute('data-ask-reason') ? reasonField() : null;
    dialog.append(text, ...(reason ? [reason.box] : []), row);
    document.body.append(dialog);

    return new Promise((resolve) => {
        cancel.addEventListener('click', () => dialog.close());
        confirm.addEventListener('click', () => {
            if (reason && !reason.input.reportValidity()) return;
            if (reason) form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'reason', value: reason.input.value.trim() }));
            dialog.close('yes');
        });
        dialog.addEventListener('click', (event) => event.target === dialog && dialog.close());
        dialog.addEventListener('close', () => {
            dialog.remove();
            resolve(dialog.returnValue === 'yes');
        });
        dialog.showModal();
        (reason?.input ?? (danger ? cancel : confirm)).focus();
    });
}

// Formulir yang fotonya masih diperkecil.
const shrinking = new WeakMap();

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-submit-guard')) {
        return;
    }

    if (event.defaultPrevented) {
        return;
    }

    // Tombol simpan yang ditekan terlalu cepat menunggu dulu, supaya foto aslinya tidak ikut terkirim.
    if (shrinking.has(form)) {
        event.preventDefault();
        if (form.dataset.submitting === 'true') return;
        lockForm(form);
        shrinking.get(form).then(() => {
            unlockForm(form);
            form.requestSubmit(event.submitter);
        });
        return;
    }

    const confirmMessage = form.getAttribute('data-confirm');
    if (confirmMessage && !form.dataset.confirmed) {
        event.preventDefault();
        askFirst(form, confirmMessage).then((yes) => {
            if (!yes) return;
            form.dataset.confirmed = 'true';
            form.requestSubmit(event.submitter);
        });
        return;
    }
    delete form.dataset.confirmed;

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    if (form.hasAttribute('data-keep-scroll')) {
        sessionStorage.setItem('admin-scroll', JSON.stringify([location.href, scrollY]));
    }

    lockForm(form);
});

if (document.body.classList.contains('admin-app')) {
    // Setelah menekan tombol di tengah daftar, halaman kembali ke posisi yang sama.
    const [url, top] = JSON.parse(sessionStorage.getItem('admin-scroll') ?? '[]');
    sessionStorage.removeItem('admin-scroll');
    if (url === location.href && !document.querySelector('main [role="alert"]')) scrollTo({ top, behavior: 'instant' });

    // Pilihan saringan langsung diterapkan; tombol Tampilkan tetap dipakai untuk pencarian.
    document.querySelectorAll('main form[method="GET" i]').forEach((filter) => filter.addEventListener('change', (event) => {
        if (event.target.matches('select') || (event.target.type === 'date' && event.target.value >= '2000')) filter.requestSubmit();
    }));

    // Di HP deretan tab bisa digeser; tab yang aktif harus langsung terlihat.
    const activeTab = document.querySelector('.tabs [aria-current]');
    activeTab?.parentElement.scrollTo({ left: activeTab.offsetLeft - 24, behavior: 'instant' });

    document.querySelectorAll('[data-toast]').forEach((toast) => setTimeout(() => toast.classList.add('is-leaving'), 6000));
}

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

// Foto dari HP sering di atas 2 MB. Diperkecil di sini supaya tidak ditolak; server tetap mengubahnya ke WebP.
async function shrinkPhoto(input, file) {
    if (file.size < 500 * 1024) return;
    try {
        const photo = await createImageBitmap(file);
        const scale = Math.min(1, 1600 / Math.max(photo.width, photo.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(photo.width * scale);
        canvas.height = Math.round(photo.height * scale);
        canvas.getContext('2d').drawImage(photo, 0, 0, canvas.width, canvas.height);
        photo.close();
        const encode = (type, quality) => new Promise(resolve => canvas.toBlob(resolve, type, quality));
        let small = await encode('image/webp', 0.9);
        // Safari belum bisa menulis WebP dan diam-diam memberi PNG.
        if (small?.type !== 'image/webp' && file.type === 'image/jpeg') small = await encode('image/jpeg', 0.88);
        if (!small || small.size >= file.size || input.files[0] !== file) return;
        const picked = new DataTransfer();
        picked.items.add(new File([small], file.name.replace(/\.\w+$/, '') + '.' + small.type.split('/')[1], { type: small.type }));
        input.files = picked.files;
    } catch {
        // Foto dikirim apa adanya bila browser tidak bisa membukanya.
    }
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

            const work = shrinkPhoto(input, file).finally(() => {
                if (shrinking.get(input.form) === work) shrinking.delete(input.form);
            });
            shrinking.set(input.form, work);
            img.src = URL.createObjectURL(file);
            wrapper?.classList.remove('hidden');
            if (label) {
                label.textContent = `File baru dipilih: ${file.name}`;
            }
        });
    });
}

// Keterangan yang ditulis untuk menu lama tidak boleh menempel ke menu yang baru dipilih.
document.querySelectorAll('select[data-clears]').forEach((select) => select.addEventListener('change', () => {
    const target = document.getElementById(select.dataset.clears);
    if (target) target.value = '';
}));

initPaymentSettingsForm();
initCharCounters();
initImagePreviews();
