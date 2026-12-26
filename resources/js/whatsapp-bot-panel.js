// Panel Bot WhatsApp (7.3): memantau status selama bot belum terhubung dan menampilkan QR saat diminta.
const panel = document.querySelector('[data-wa-bot-panel]');
const waiting = ['connecting', 'disconnected', 'awaiting_qr'];

if (panel && waiting.includes(panel.dataset.state)) {
    const find = (name) => panel.querySelector(`[data-wa-${name}]`);
    const badge = find('badge');
    const badgeShape = 'rounded-[4px] px-2.5 py-1 text-[12px] font-bold';
    const message = find('message');
    const qrBox = find('qr');
    const qrImage = find('qr-image');
    const actions = find('actions');
    const intervalMs = 4000;
    const maxPolls = 45; // 3 menit

    let qrOpen = false;
    let polls = 0;
    let timer = null;
    let busy = false;

    const say = (text) => {
        message.textContent = text || '';
        message.classList.toggle('hidden', !text);
    };

    const stop = () => {
        clearInterval(timer);
        timer = null;
    };

    const start = () => {
        stop();
        polls = 0;
        timer = setInterval(poll, intervalMs);
        poll();
    };

    const setQr = (open) => {
        qrOpen = open;
        qrImage.textContent = 'Memuat QR…';
        qrBox.classList.toggle('hidden', !open);
        actions.classList.toggle('hidden', open);
    };

    // QR hanya dipantau saat dibuka; status lain dipantau sampai berubah.
    const closeQr = () => {
        setQr(false);
        if (panel.dataset.state === 'awaiting_qr') stop();
    };

    function apply(data) {
        // Tombol untuk status akhir (terhubung, keluar, bentrok) dirender server.
        if (!waiting.includes(data.state)) {
            stop();
            location.replace(location.pathname);
            return;
        }

        panel.dataset.state = data.state;
        badge.textContent = data.label;
        badge.className = `${badgeShape} ${data.badge}`;
        say(data.message);
        panel.querySelectorAll('[data-wa-when]').forEach((item) => {
            item.classList.toggle('hidden', !item.dataset.waWhen.split(' ').includes(data.state));
        });

        if (!qrOpen) {
            if (data.state === 'awaiting_qr') stop();
        } else if (data.qrSvg) {
            qrImage.innerHTML = data.qrSvg; // SVG buatan server sendiri, bukan isi dari luar.
        } else {
            qrImage.textContent = 'Memuat QR…';
        }
    }

    async function poll() {
        if (busy || document.hidden) return;

        if (polls >= maxPolls) {
            stop();
            if (qrOpen) {
                closeQr();
                say('QR ditutup setelah 3 menit.');
            }
            return;
        }

        busy = true;
        polls += 1;
        try {
            const response = await fetch(`${panel.dataset.pollUrl}${qrOpen ? '?with_qr=1' : ''}`, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (response.redirected || response.status === 401) location.reload();
            else if (response.ok) apply(await response.json());
        } catch {
            // Koneksi internet putus sebentar; dicoba lagi pada putaran berikutnya.
        } finally {
            busy = false;
        }
    }

    find('qr-open').addEventListener('click', () => {
        setQr(true);
        start();
    });
    find('qr-close').addEventListener('click', closeQr);
    document.addEventListener('visibilitychange', () => timer && poll());

    if (panel.dataset.showQr === '1') setQr(true);
    if (qrOpen || panel.dataset.state !== 'awaiting_qr') start();
}

// Konfirmasi menyebut grup yang dipilih.
const groupForm = document.querySelector('[data-wa-group-form]');

if (groupForm) {
    const select = groupForm.elements.admin_group_jid;
    const describe = () => {
        const name = select.selectedOptions[0]?.textContent.trim();
        groupForm.dataset.confirm = select.value
            ? `Pakai ${name}? Semua anggotanya bisa menjalankan perintah admin.`
            : 'Lepas grup admin? Notifikasi dan perintah WhatsApp berhenti.';
        groupForm.dataset.confirmLabel = select.value ? 'Pakai grup' : 'Lepas grup';
    };
    select.addEventListener('change', describe);
    describe();
}
