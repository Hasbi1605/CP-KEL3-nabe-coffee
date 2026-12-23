/** Poster di halaman Proposal ikut terisi saat formulir diketik. */
const poster = document.querySelector('[data-poster]');
const skies = ['--color-primary', '--color-primary-dark', '--color-red', '--color-sage-ink', '--color-gold-ink', '--color-charcoal'];
const written = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long' });

if (poster) {
    const targets = new Map([...poster.querySelectorAll('[data-poster-text]')].map(node => [node.dataset.posterText, node]));
    const samples = new Map([...targets].map(([key, node]) => [key, node.textContent]));

    // Huruf mengecil mengikuti kata terpanjang dan panjang keseluruhan supaya judul tetap muat.
    function fit() {
        const title = targets.get('event_name').textContent;
        const longest = Math.max(...title.split(/\s+/).map(word => word.length));
        poster.style.setProperty('--fit', Math.max(8, Math.min(25, 190 / longest, 125 / Math.sqrt(title.length))).toFixed(1));
    }

    function valueOf(field) {
        if (field.type === 'radio') return field.checked ? field.parentElement.textContent.trim() : null;
        if (field.type === 'date') return field.value ? written.format(new Date(field.value + 'T00:00')) : '';
        return field.value.trim();
    }

    function draw(field) {
        const key = field.dataset.posterFrom;
        const node = targets.get(key);
        const value = valueOf(field);
        if (!node || value === null) return;
        node.textContent = value ? value + (node.dataset.suffix ?? '') : samples.get(key);

        if (key === 'event_name') fit();
        if (field.type === 'radio' && key === 'category') {
            const options = [...document.querySelectorAll('[data-poster-from="category"]')];
            poster.style.setProperty('--sky', `var(${skies[options.indexOf(field) % skies.length]})`);
        }
        // Matahari makin tinggi seiring formulir terisi.
        const fields = document.querySelectorAll('input[data-poster-from]');
        const filled = new Set([...fields].filter(item => (item.type === 'radio' ? item.checked : item.value)).map(item => item.name));
        poster.style.setProperty('--set', 50 - filled.size * 8 + '%');
    }

    fit();
    // Setelah terkirim formulirnya hilang dan matahari terbit penuh.
    if (document.querySelector('.receipt')) poster.style.setProperty('--set', '0%');
    document.querySelectorAll('[data-poster-from]').forEach(field => {
        field.addEventListener('input', () => draw(field));
        draw(field);
    });
}
