/** Isi paket di formulir promo: baris bertambah saat dibutuhkan, dan harga normalnya dihitung langsung. */
const offer = document.querySelector('[data-promo-offer]');
const rows = [...offer.querySelectorAll('[data-promo-item]')];
const add = offer.querySelector('[data-add-promo-item]');
const normal = offer.querySelector('[data-promo-normal]');
const price = offer.querySelector('[name="price"]');
const rupiah = value => 'Rp' + value.toLocaleString('id-ID');
const menuOf = row => row.querySelector('select');
const branch = offer.form.elements.branch_id;
// Harga di cabang promo; untuk semua cabang dipakai yang termurah.
const priceOf = ({ dataset }) => Number(JSON.parse(dataset.prices || '{}')[branch.value] ?? dataset.price ?? 0);

let shown = Math.max(2, rows.findLastIndex(row => menuOf(row).value) + 1);

function refresh() {
    rows.forEach((row, index) => { row.hidden = index >= shown; });
    add.hidden = shown >= rows.length;
    const total = rows.reduce((sum, row) => sum + priceOf(menuOf(row).selectedOptions[0]) * Number(row.querySelector('input').value), 0);
    const saved = total - Number(price.value);
    normal.textContent = total === 0 ? '' : `Harga normal ${rupiah(total)}.` + (price.value && saved > 0 ? ` Pelanggan hemat ${rupiah(saved)}.` : '');
}

add.addEventListener('click', () => {
    shown++;
    refresh();
    menuOf(rows[shown - 1]).focus();
});
offer.addEventListener('input', refresh);
branch.addEventListener('change', refresh);
refresh();
