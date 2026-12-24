/**
 * Footer yang hidup: jam, langit, dan status buka cabang mengikuti waktu Jogja.
 * Menggeser kursor atau jari di atas tulisan nabe memajukan harinya, dari pagi
 * sampai pagi berikutnya.
 */
const footer = document.querySelector('[data-site-footer]');
const dawn = footer.querySelector('[data-footer-dawn]');
const clock = footer.querySelector('[data-footer-clock]');
const summary = footer.querySelector('[data-footer-open]');
const branches = [...footer.querySelectorAll('[data-footer-branch]')].map(node => {
    const [opens, closes] = node.dataset.footerBranch.split(',').map(Number);
    return { node, state: node.querySelector('.footer-state'), opens, closes, closed: 'footerClosed' in node.dataset };
});
const DAWN = 5 * 60;
const DUSK = 18 * 60 + 15;
const DAY = 24 * 60;
const jogja = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });

function now() {
    const [hour, minute] = jogja.format(new Date()).split(':').map(Number);
    return hour * 60 + minute;
}

function show(minutes) {
    const since = (minutes - DAWN + DAY) % DAY;
    const daylight = DUSK - DAWN;
    const part = since < daylight ? since / daylight : (since - daylight) / (DAY - daylight);
    dawn.style.setProperty('--day', (since / DAY).toFixed(4));
    dawn.style.setProperty('--lift', Math.sin(part * Math.PI).toFixed(3));
    footer.dataset.sky = minutes < DAWN || minutes >= DUSK ? 'malam' : minutes < 600 ? 'pagi' : minutes < 930 ? 'siang' : 'sore';
    clock.textContent = [Math.floor(minutes / 60), minutes % 60].map(value => String(value).padStart(2, '0')).join('.');

    let open = 0;
    branches.forEach(branch => {
        const isOpen = !branch.closed && ((minutes >= branch.opens && minutes < branch.closes) || minutes + DAY < branch.closes);
        open += isOpen;
        branch.node.classList.toggle('is-open', isOpen);
        branch.state.textContent = isOpen ? 'Buka' : 'Tutup';
    });
    if (!branches.length) return;
    summary.textContent = open === 0 ? 'Semua cabang tutup.' : open === branches.length ? 'Semua cabang buka.' : open + ' cabang buka.';
}

let playing = false;
function scrub(event) {
    const box = dawn.getBoundingClientRect();
    const share = Math.max(0, Math.min(0.999, (event.clientX - box.left) / box.width));
    playing = true;
    show(Math.floor((DAWN + share * DAY) / 10) * 10 % DAY);
}
function rest() {
    playing = false;
    show(now());
}

dawn.addEventListener('pointermove', scrub);
dawn.addEventListener('pointerdown', scrub);
dawn.addEventListener('pointerleave', rest);
dawn.addEventListener('pointercancel', rest);
setInterval(() => playing || show(now()), 20000);
show(now());

new IntersectionObserver(([entry], observer) => {
    if (!entry.isIntersecting) return;
    observer.disconnect();
    dawn.classList.add('is-risen', 'is-rising');
    setTimeout(() => dawn.classList.remove('is-rising'), 1300);
}, { threshold: 0.25 }).observe(dawn);
