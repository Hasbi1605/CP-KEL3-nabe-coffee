/** Penyusun formulir lamaran: tambah, hapus, urutkan, dan ganti jenis pertanyaan. */
const builder = document.querySelector('[data-question-builder]');
const list = builder.querySelector('[data-questions]');
const template = builder.querySelector('template');
const empty = builder.querySelector('[data-questions-empty]');
const addButtons = builder.querySelectorAll('[data-add-question]');
const withOptions = ['choice', 'checks'];
const limit = 20;

function refresh() {
    const items = [...list.children];
    empty.hidden = items.length > 0;
    addButtons.forEach(button => { button.disabled = items.length >= limit; });
    items.forEach((item, index) => {
        item.querySelector('[data-number]').textContent = `Pertanyaan ${index + 1}`;
        item.querySelector('[data-move="-1"]').disabled = index === 0;
        item.querySelector('[data-move="1"]').disabled = index === items.length - 1;
        const options = item.querySelector('[data-options]');
        options.hidden = !withOptions.includes(item.querySelector('[data-type]').value);
        options.querySelector('textarea').required = !options.hidden;
    });
}

addButtons.forEach(button => button.addEventListener('click', () => {
    const key = 'q' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    const holder = document.createElement('ul');
    holder.innerHTML = template.innerHTML.replaceAll('__KEY__', key);
    const item = holder.firstElementChild;
    item.querySelector('[data-type]').value = button.dataset.addQuestion;
    list.append(item);
    refresh();
    item.querySelector('[data-label]').focus();
}));

list.addEventListener('change', event => event.target.matches('[data-type]') && refresh());
list.addEventListener('click', event => {
    const button = event.target.closest('button');
    const item = button?.closest('[data-question]');
    if (!item) return;

    if (button.dataset.move) {
        if (button.dataset.move === '1') item.nextElementSibling?.after(item);
        else item.previousElementSibling?.before(item);
        refresh();
        // Fokus tetap di tombol yang sama; pindah ke pasangannya bila sudah di ujung.
        (button.disabled ? item.querySelector('[data-move]:not(:disabled)') : button)?.focus();
        return;
    }

    const next = item.nextElementSibling ?? item.previousElementSibling;
    item.remove();
    refresh();
    (next?.querySelector('[data-label]') ?? addButtons[0]).focus();
});

refresh();
