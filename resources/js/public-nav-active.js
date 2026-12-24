/**
 * Penanda tautan aktif navigasi publik di sisi browser (#112).
 *
 * Server (Blade) hanya tahu route: Beranda, Menu, atau Cek Status. Tautan
 * Tentang Kami (#about), Cabang (#outlet), dan Kontak (#contact) adalah
 * lompatan ke bagian halaman, dan fragment (#...) tidak pernah dikirim
 * browser ke server. Modul ini memindahkan penanda aktif (kelas + aria-current)
 * saat tautan diklik, saat hash berubah, dan saat halaman digulir (scroll-spy),
 * di navigasi desktop maupun drawer mobile. Hanya satu tautan yang aktif.
 *
 * Kelas aktif/nonaktif dibaca dari atribut data-nav-active-class dan
 * data-nav-inactive-class milik tiap grup, jadi token warna tetap
 * didefinisikan di Blade (tidak ada warna di file ini).
 */

const HASH_TO_KEY = {
    about: 'about',
    outlet: 'outlet',
    locations: 'outlet',
    contact: 'contact',
};

// Bagian yang dipantau, urut dari atas ke bawah halaman.
const SECTION_IDS = {
    about: 'about',
    outlet: 'outlet',
    contact: 'contact',
};

// Bagian dianggap "sedang dibaca" setelah tepi atasnya melewati garis ini:
// tepi bawah header + 35% sisa tinggi layar.
const ACTIVATION_RATIO = 0.35;

// Jeda tanpa scroll sebelum gulir otomatis (klik anchor) dianggap selesai.
const SETTLE_DELAY_MS = 200;

// Jarak antar pemeriksaan letak bagian selama halaman digulir.
const SPY_INTERVAL_MS = 150;

function splitClasses(value) {
    return (value ?? '').split(/\s+/).filter(Boolean);
}

function initPublicNavActive() {
    const header = document.querySelector('[data-public-header]');
    const groups = Array.from(document.querySelectorAll('[data-nav-group]'));

    if (!header || groups.length === 0) return;

    const routeKey = header.dataset.navRoute || '';
    const drawerToggle = document.getElementById('mobile-nav-toggle');
    const isHome = routeKey === 'home';
    const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

    const navLinks = groups.flatMap((group) => {
        const activeClasses = splitClasses(group.dataset.navActiveClass);
        const inactiveClasses = splitClasses(group.dataset.navInactiveClass);

        return Array.from(group.querySelectorAll('a[data-nav-key]')).map((link) => ({
            link,
            key: link.dataset.navKey,
            activeClasses,
            inactiveClasses,
        }));
    });

    const availableKeys = new Set(navLinks.map(({ key }) => key));

    // Tentang Kami & Cabang hanya ada di beranda; Kontak (footer) ada di semua halaman.
    const sections = Object.entries(SECTION_IDS)
        .filter(([key]) => availableKeys.has(key) && (isHome || key === 'contact'))
        .map(([key, id]) => ({ key, element: document.getElementById(id) }))
        .filter(({ element }) => element !== null);

    const sectionKeys = new Set(sections.map(({ key }) => key));

    let currentKey = null;
    let pinnedKey = null;
    let settling = false;
    let settleTimer = null;
    let updateQueued = false;

    function setActive(key) {
        if (key === currentKey) return;
        currentKey = key;

        navLinks.forEach(({ link, key: linkKey, activeClasses, inactiveClasses }) => {
            const isActive = key !== null && linkKey === key;

            link.classList.remove(...(isActive ? inactiveClasses : activeClasses));
            link.classList.add(...(isActive ? activeClasses : inactiveClasses));

            if (isActive) {
                // "page" untuk halaman (route), "location" untuk bagian di dalam halaman.
                link.setAttribute('aria-current', key === routeKey ? 'page' : 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    function keyFromHash(hash) {
        const key = HASH_TO_KEY[(hash || '').replace(/^#/, '')] ?? null;

        return key !== null && sectionKeys.has(key) ? key : null;
    }

    function computeScrollKey() {
        const baseKey = routeKey || null;

        if (window.scrollY <= 2) return baseKey;

        const headerBottom = Math.max(header.getBoundingClientRect().bottom, 0);
        const activationLine = headerBottom + (window.innerHeight - headerBottom) * ACTIVATION_RATIO;
        let key = baseKey;

        sections.forEach((section) => {
            const { top, bottom } = section.element.getBoundingClientRect();
            // Bagian yang sudah terlewati melepas penandanya; Kontak menandai dasar halaman.
            if (top <= activationLine && (bottom > activationLine || section.key === 'contact')) {
                key = section.key;
            }
        });

        // Footer pendek bisa tidak pernah mencapai garis aktivasi: dasar halaman = Kontak.
        const reachedBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;

        if (reachedBottom && sectionKeys.has('contact')) {
            key = 'contact';
        }

        return key;
    }

    function isDrawerOpen() {
        return drawerToggle?.getAttribute('aria-expanded') === 'true';
    }

    function updateFromScroll() {
        updateQueued = false;

        if (pinnedKey !== null || isDrawerOpen()) return;

        setActive(computeScrollKey());
    }

    function scheduleScrollUpdate() {
        if (updateQueued) return;
        updateQueued = true;
        // Mengukur letak bagian memaksa browser menata halaman, jadi cukup beberapa kali per detik.
        window.setTimeout(updateFromScroll, SPY_INTERVAL_MS);
    }

    function restartSettleTimer() {
        window.clearTimeout(settleTimer);
        settleTimer = window.setTimeout(() => {
            settling = false;
        }, SETTLE_DELAY_MS);
    }

    // Kunci penanda pada pilihan pengguna (klik / hash) selama gulir otomatis
    // berlangsung, supaya garis tidak berkedip melewati bagian di antaranya.
    function pin(key) {
        pinnedKey = key;
        settling = true;
        setActive(key);
        restartSettleTimer();
    }

    function onScroll() {
        if (settling) {
            restartSettleTimer();

            return;
        }

        if (isDrawerOpen()) return;

        // Gulir pertama setelah gulir otomatis selesai = gulir oleh pengguna.
        pinnedKey = null;
        scheduleScrollUpdate();
    }

    function isPlainLeftClick(event) {
        return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
    }

    function isSameDocument(url) {
        const normalize = (path) => path.replace(/\/+$/, '') || '/';

        return url.origin === window.location.origin
            && normalize(url.pathname) === normalize(window.location.pathname)
            && url.search === window.location.search;
    }

    navLinks.forEach(({ link, key }) => {
        link.addEventListener('click', (event) => {
            if (!isPlainLeftClick(event)) return;

            const url = new URL(link.href, window.location.href);

            if (!isSameDocument(url)) return;

            if (url.hash !== '') {
                const hashKey = keyFromHash(url.hash);

                if (hashKey !== null) pin(hashKey);

                return;
            }

            // Klik Beranda saat sudah di beranda: kembali ke atas tanpa memuat ulang.
            if (key === 'home' && isHome) {
                event.preventDefault();

                if (window.location.hash !== '') {
                    window.history.pushState(null, '', url.pathname + url.search);
                }

                pin('home');
                window.scrollTo({ top: 0, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
            }
        });
    });

    window.addEventListener('hashchange', () => {
        const hashKey = keyFromHash(window.location.hash);

        if (hashKey !== null) {
            pin(hashKey);

            return;
        }

        pinnedKey = null;
        scheduleScrollUpdate();
    });

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', scheduleScrollUpdate, { passive: true });

    // Status awal: datang dengan hash (mis. dari /menu klik Cabang -> /#outlet)
    // langsung menandai bagian tujuan; tanpa hash, ikuti posisi gulir saat ini.
    const initialHashKey = keyFromHash(window.location.hash);

    if (initialHashKey !== null) {
        pin(initialHashKey);

        // Browser bisa menggulir ke anchor setelah gambar selesai dimuat.
        window.addEventListener('load', () => {
            if (keyFromHash(window.location.hash) === initialHashKey) pin(initialHashKey);
        }, { once: true });
    } else {
        currentKey = routeKey || null;
        scheduleScrollUpdate();
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPublicNavActive);
} else {
    initPublicNavActive();
}
