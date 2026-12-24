/** Tombol yang menambah judul bagian ke penjelasan lowongan. */
const adder = document.querySelector('[data-section-adder]');
const field = document.querySelector('#description');
const buttons = adder.querySelectorAll('[data-add-section]');

// Bagian yang sudah ada di penjelasan tidak ditawarkan dua kali.
function refresh() {
    const lines = field.value.split('\n').map(line => line.trim().replace(/\s*:$/, '').toLowerCase());
    buttons.forEach(button => { button.disabled = lines.includes(button.dataset.addSection.toLowerCase()); });
}

buttons.forEach(button => button.addEventListener('click', () => {
    const before = field.value.trimEnd();
    field.value = `${before}${before ? '\n\n' : ''}${button.dataset.addSection}\n- `;
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.focus();
    field.setSelectionRange(field.value.length, field.value.length);
    field.scrollTop = field.scrollHeight;
}));

field.addEventListener('input', refresh);
refresh();
adder.hidden = false;
