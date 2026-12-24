/**
 * Gantungan akrilik 3D di bagian "Kapan mampir?".
 *
 * Benda jatuh, memantul, saling dorong, bisa dilempar, dan berputar sesuai arah
 * lemparannya. Perhitungannya berhenti begitu semua benda diam atau keluar layar.
 *
 * Jatuhnya dihitung lebih dulu lalu diputar sebagai animasi browser. Bagian ini jatuh tepat saat
 * halaman digulir, jadi menghitung dan menggambar ulang tiap bingkai membuat gulirannya tersendat.
 */
const board = document.querySelector('.charm-board');
const row = board?.querySelector('.charm-row');
const GRAVITY = 2600;
const STEP = 1 / 120;
const STATE = ['x', 'y', 'vx', 'vy', 'z', 'vz', 'spin', 'vspin', 'tip', 'vtip'];

if (row) {
    let width;
    let floor;
    let size;
    let visible = false;
    let frame = 0;
    let last = 0;
    let calm = 0;
    let gaze = 0;
    let front = 1;
    let fall = null;
    let fallen = false;

    const charms = [...row.querySelectorAll('[data-charm]')].map((node, index) => {
        const shadow = document.createElement('span');
        shadow.className = 'charm-shadow';
        row.prepend(shadow);
        return {
            node, shadow, index,
            body: node.querySelector('.charm-body'),
            faces: node.querySelectorAll('.charm-front, .charm-back'),
            light: '',
            radius: Number(node.dataset.radius),
            foot: Number(node.dataset.foot),
            x: 0, y: 0, vx: 0, vy: 0,
            lean: [-9, 7, 5, -6, 10, -4][index % 6],
            // Sedikit menyerong saat diam supaya ketebalannya terlihat.
            yaw: [-26, 24, 30, -22, 26, -30][index % 6],
            z: 0, vz: 0, spin: 0, vspin: 0, tip: 0, vtip: 0,
            hold: null, resting: false,
        };
    });

    function measure() {
        const oldFloor = floor;
        land();
        width = board.clientWidth;
        floor = board.clientHeight - 26;
        size = charms[0].node.offsetWidth;
        if (oldFloor) charms.forEach(charm => {
            charm.x = Math.min(charm.x, width - size / 2);
            charm.y += floor - oldFloor;
        });
        if (fallen) wake(); else rehearse();
    }

    function drop() {
        charms.forEach((charm, index) => {
            const slot = (index + 0.5) / charms.length;
            charm.x = width * (0.08 + slot * 0.84);
            charm.y = -size * (0.7 + index % 3 * 0.9);
            charm.vx = (Math.random() - 0.5) * 260;
            charm.vspin = (Math.random() - 0.5) * 900;
            charm.vtip = (Math.random() - 0.5) * 500;
            charm.z = (Math.random() - 0.5) * 120;
            charm.vy = charm.vz = charm.spin = charm.tip = 0;
        });
    }

    /** Hitung seluruh jatuhnya sampai diam, lalu siapkan sebagai animasi yang tinggal diputar. */
    function rehearse() {
        drop();
        const frames = [];
        for (let still = 0; still < 0.2 && frames.length < 300; still = moving() ? 0 : still + STEP * 2) {
            frames.push(charms.map(charm => ({ ...pose(charm), state: STATE.map(key => charm[key]) })));
            step();
            step();
        }
        const timing = { duration: (frames.length - 1) * STEP * 2000, fill: 'both' };
        fall = {
            frames,
            animations: charms.flatMap((charm, index) => {
                const poses = frames.map(frame => frame[index]);
                shade(charm);
                return [
                    charm.node.animate({ transform: poses.map(item => item.node) }, timing),
                    charm.body.animate({ transform: poses.map(item => item.body) }, timing),
                    charm.shadow.animate({ transform: poses.map(item => item.shadow), opacity: poses.map(item => item.dark) }, timing),
                ];
            }),
        };
        fall.animations.forEach(animation => animation.pause());
        fall.animations[0].onfinish = land;
    }

    /** Serahkan benda dari animasi ke perhitungan langsung, persis di posisi yang sedang terlihat. */
    function land() {
        if (!fall) return;
        const { frames, animations } = fall;
        fall = null;
        const now = Math.round((animations[0].currentTime ?? 0) / (STEP * 2000));
        charms.forEach((charm, index) => {
            STATE.forEach((key, slot) => { charm[key] = frames[Math.min(now, frames.length - 1)][index].state[slot]; });
        });
        draw();
        animations.forEach(animation => animation.cancel());
        if (fallen) wake();
    }

    function step() {
        charms.forEach(charm => {
            if (charm.hold) {
                charm.vx = (charm.hold.x - charm.x) * 16;
                charm.vy = (charm.hold.y - charm.y) * 16;
            } else {
                charm.vy += GRAVITY * STEP;
            }
            charm.x += charm.vx * STEP;
            charm.y += charm.vy * STEP;

            const base = floor - charm.foot * size;
            charm.resting = !charm.hold && charm.y >= base - 1;
            if (charm.y > base) {
                charm.y = base;
                if (!charm.hold) {
                    // Pantulan kecil diredam habis supaya benda benar-benar berhenti.
                    charm.vy = charm.vy > 130 ? charm.vy * -0.42 : 0;
                    charm.vx *= 0.97;
                }
            }
            const side = charm.radius * size + 14;
            if (charm.x < side || charm.x > width - side) {
                charm.x = Math.max(side, Math.min(width - side, charm.x));
                charm.vx *= -0.55;
            }

            // Seperti boneka tegak: miring karena gerakan, lalu kembali berdiri.
            const sway = Math.max(-38, Math.min(38, charm.vx * 0.045));
            charm.vz += ((charm.lean + sway - charm.z) * 70 - charm.vz * 7) * STEP;
            charm.z += charm.vz * STEP;

            if (charm.hold) charm.vspin += (charm.vx * 0.55 - charm.vspin) * 0.04;
            const face = Math.round(charm.spin / 360) * 360 + (charm.hover ? charm.hover.x : charm.yaw + gaze);
            const settle = Math.abs(charm.vspin) < 420 && !charm.hold ? 46 : 0;
            charm.vspin += ((face - charm.spin) * settle - charm.vspin * (settle ? 7 : 0.9)) * STEP;
            charm.spin += charm.vspin * STEP;

            const pitch = (charm.hover?.y ?? 0) - Math.max(-30, Math.min(30, charm.hold ? charm.vy * 0.03 : 0));
            const flat = Math.round(charm.tip / 360) * 360 + pitch;
            charm.vtip += ((flat - charm.tip) * 60 - charm.vtip * 7) * STEP;
            charm.tip += charm.vtip * STEP;
        });

        for (let i = 0; i < charms.length; i++) {
            for (let j = i + 1; j < charms.length; j++) {
                const [a, b] = [charms[i], charms[j]];
                const dx = b.x - a.x;
                const dy = b.y - a.y;
                const reach = (a.radius + b.radius) * size;
                const distance = Math.hypot(dx, dy) || 1;
                if (distance >= reach) continue;
                const [nx, ny] = [dx / distance, dy / distance];
                const [wa, wb] = [a.hold ? 0 : 1, b.hold ? 0 : 1];
                const push = (reach - distance) / (wa + wb || 1) * 0.6;
                a.x -= nx * push * wa; a.y -= ny * push * wa;
                b.x += nx * push * wb; b.y += ny * push * wb;
                const speed = (b.vx - a.vx) * nx + (b.vy - a.vy) * ny;
                if (speed >= 0) continue;
                const impulse = speed * 1.35 / (wa + wb || 1);
                a.vx += impulse * nx * wa; a.vy += impulse * ny * wa;
                b.vx -= impulse * nx * wb; b.vy -= impulse * ny * wb;
                if (speed < -200) {
                    a.vspin -= speed * 0.35 * wa;
                    b.vspin += speed * 0.35 * wb;
                }
            }
        }
    }

    function pose(charm) {
        const height = Math.max(0, floor - charm.foot * size - charm.y) / size;
        return {
            node: `translate3d(${(charm.x - size / 2).toFixed(2)}px, ${(charm.y - size / 2).toFixed(2)}px, 0) rotate(${charm.z.toFixed(2)}deg)`,
            body: `rotateX(${charm.tip.toFixed(2)}deg) rotateY(${charm.spin.toFixed(2)}deg)`,
            shadow: `translate(${(charm.x - size / 2).toFixed(2)}px, ${floor - size * 0.065}px) scale(${Math.max(0.35, 1 - height * 0.22).toFixed(3)})`,
            dark: Math.max(0.08, 0.6 - height * 0.28).toFixed(3),
        };
    }

    /** Cahaya hanya dipasang di dua sisinya, bukan diwariskan ke semua lapisan tebalnya. */
    function shade(charm) {
        const light = (1 - Math.sin(charm.spin * Math.PI / 180) * 0.16).toFixed(2);
        if (light === charm.light) return;
        charm.light = light;
        charm.faces.forEach(face => { face.style.filter = `brightness(${light})`; });
    }

    function draw() {
        charms.forEach(charm => {
            const next = pose(charm);
            charm.node.style.transform = next.node;
            charm.body.style.transform = next.body;
            charm.shadow.style.transform = next.shadow;
            charm.shadow.style.opacity = next.dark;
            shade(charm);
        });
    }

    function moving() {
        return charms.some(charm => charm.hold || Math.abs(charm.vx) > 4 || Math.abs(charm.vy) > 26
            || Math.abs(charm.vspin) > 2 || Math.abs(charm.vtip) > 2 || Math.abs(charm.vz) > 2);
    }

    function tick(now) {
        const passed = Math.min(0.034, (now - last) / 1000);
        last = now;
        for (let time = 0; time < passed; time += STEP) step();
        draw();
        calm = moving() ? 0 : calm + passed;
        frame = visible && calm < 0.5 ? requestAnimationFrame(tick) : 0;
    }

    function wake() {
        calm = 0;
        if (frame || fall || !visible) return;
        last = performance.now();
        frame = requestAnimationFrame(tick);
    }

    charms.forEach(charm => {
        const local = event => {
            const box = board.getBoundingClientRect();
            return { x: event.clientX - box.left, y: event.clientY - box.top };
        };
        charm.node.addEventListener('pointerdown', event => {
            land();
            const point = local(event);
            charm.node.setPointerCapture(event.pointerId);
            charm.grab = { x: point.x - charm.x, y: point.y - charm.y, fromX: event.clientX, fromY: event.clientY };
            charm.hold = { x: charm.x, y: charm.y };
            charm.hover = null;
            charm.node.style.zIndex = ++front;
            charm.node.classList.add('is-held');
            wake();
        });
        charm.node.addEventListener('pointermove', event => {
            const point = local(event);
            if (charm.hold) {
                charm.hold = { x: point.x - charm.grab.x, y: point.y - charm.grab.y };
            } else if (event.pointerType === 'mouse') {
                charm.hover = { x: (point.x - charm.x) / size * 80, y: (charm.y - point.y) / size * 80 };
            }
            wake();
        });
        charm.node.addEventListener('pointerleave', () => {
            charm.hover = null;
            wake();
        });
        const release = event => {
            if (!charm.hold) return;
            charm.hold = null;
            charm.node.classList.remove('is-held');
            const tapped = event.type === 'pointerup'
                && Math.hypot(event.clientX - charm.grab.fromX, event.clientY - charm.grab.fromY) < 6;
            if (tapped) {
                charm.vy = -1050;
                charm.vspin = 1150;
            }
            charm.vx = Math.max(-2600, Math.min(2600, charm.vx));
            charm.vy = Math.max(-2200, Math.min(2200, charm.vy));
            wake();
        };
        charm.node.addEventListener('pointerup', release);
        charm.node.addEventListener('pointercancel', release);
    });

    // Semua benda ikut menoleh ke arah kursor.
    board.addEventListener('pointermove', event => {
        if (event.pointerType !== 'mouse') return;
        gaze = (event.clientX / innerWidth - 0.5) * 44;
        wake();
    });

    row.classList.add('is-live');
    new ResizeObserver(measure).observe(board);
    new IntersectionObserver(([entry]) => {
        // Mulai jatuh setelah lantainya hampir terlihat, bukan saat bagian ini baru mengintip.
        visible = entry.isIntersecting && (fallen || entry.intersectionRatio > 0.45);
        if (!visible) return;
        if (!fallen) fall?.animations.forEach(animation => animation.play());
        fallen = true;
        wake();
    }, { threshold: [0, 0.46] }).observe(board);
}
