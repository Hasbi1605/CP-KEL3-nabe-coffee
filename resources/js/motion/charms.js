/**
 * Gantungan akrilik 3D di bagian "Kapan mampir?".
 *
 * Benda jatuh, memantul, saling dorong, bisa dilempar, dan berputar sesuai arah
 * lemparannya. Seluruh sisi dan kilau tiap benda digambar sekali ke kanvas lepas
 * layar (offscreen sprite), lalu digambar di satu elemen <canvas> 2D dengan
 * proyeksi ortografik 3D. Tidak ada lapisan SVG 3D di DOM, tidak ada blend pass
 * per bingkai, dan perhitungannya berhenti total begitu semua benda diam atau
 * keluar layar.
 */
const board = document.querySelector('.charm-board');
const row = board?.querySelector('.charm-row');
const GRAVITY = 2600;
const STEP = 1 / 120;
const PAD = 16;
const VIEW = 200;
const CANVAS_UNITS = VIEW + PAD * 2;
const PIXEL_BUDGET = 1_500_000;
const EDGE_SLICES_FLAT = [-1];
const EDGE_SLICES_MILD = [-1, -0.15];
const EDGE_SLICES_STEEP = [-1, -0.35, 0.3];

const DOMES_D = 'M7 257a113 113 0 0 1 226 0Q120 282 7 257ZM127 119a113 113 0 0 1 226 0Q240 144 127 119ZM247 257a113 113 0 0 1 226 0Q360 282 247 257Z';
const CUP_BODY_D = 'M44 52h112l-13 132q-1 10-11 10H68q-10 0-11-10Z';
const CUP_FOAM_D = 'M44 56h112l-4 40q-26 17-52 2t-52 5Z';
const CUP_STRAW_D = 'M112 44 126 8';
const BUDDY_D = 'M8 146a92 92 0 0 1 184 0q0 12-12 12H20q-12 0-12-12Z';
const BUDDY_SMILE_D = 'M84 132q16 14 32 0';
const BUDDY_BACK_D = 'M62 112q12 9 24 0M114 112q12 9 24 0M88 134h24';
const BEAN_SEAM_D = 'M104 10q-34 46-4 90t-4 90';

if (row) {
    const DOMES_PATH = new Path2D(DOMES_D);
    const CUP_BODY_PATH = new Path2D(CUP_BODY_D);
    const CUP_FOAM_PATH = new Path2D(CUP_FOAM_D);
    const CUP_STRAW_PATH = new Path2D(CUP_STRAW_D);
    const BUDDY_PATH = new Path2D(BUDDY_D);
    const BUDDY_SMILE_PATH = new Path2D(BUDDY_SMILE_D);
    const BUDDY_BACK_PATH = new Path2D(BUDDY_BACK_D);
    const BEAN_SEAM_PATH = new Path2D(BEAN_SEAM_D);

    const canvas = document.createElement('canvas');
    canvas.className = 'charm-canvas';
    const ctx = canvas.getContext('2d');

    let width = 0;
    let height = 0;
    let floor = 0;
    let size = 0;
    let deep = 15;
    let dpr = 1;
    let visible = false;
    let frame = 0;
    let last = 0;
    let calm = 0;
    let settledDone = false;
    let watched = 0;
    let marks = [];
    let gaze = 0;
    let front = 1;
    let fallen = false;
    let cursor = '';
    let scrolled = 0;
    let activeCharm = null;
    let activePointerId = null;
    let shadowSprite = null;
    let sprites = new Map();
    let bakedSize = 0;
    let bakedDpr = 0;
    let bakeVersion = 0;
    let dirtyRect = null;

    const charms = [...row.querySelectorAll('[data-charm]')].map((node, index) => ({
        node,
        index,
        shape: node.dataset.shape,
        radius: Number(node.dataset.radius),
        foot: Number(node.dataset.foot),
        x: 0,
        y: 0,
        vx: 0,
        vy: 0,
        lean: [-9, 7, 5, -6, 10, -4][index % 6],
        // Sedikit menyerong saat diam supaya ketebalannya terlihat.
        yaw: [-26, 24, 30, -22, 26, -30][index % 6],
        z: 0,
        vz: 0,
        spin: 0,
        vspin: 0,
        tip: 0,
        vtip: 0,
        zIndex: index,
        hold: null,
        grab: null,
        hover: null,
        resting: false,
    }));

    function readTokens() {
        const root = getComputedStyle(document.documentElement);
        const pick = name => root.getPropertyValue(name).trim();
        return {
            primary: pick('--color-primary'),
            primaryDark: pick('--color-primary-dark'),
            ink: pick('--color-ink'),
            cream: pick('--color-cream'),
            lime: pick('--color-lime'),
            gold: pick('--color-gold'),
            goldInk: pick('--color-gold-ink'),
            red: pick('--color-red'),
            orange: pick('--color-orange'),
            fontSans: pick('--font-sans') || '"DM Sans", sans-serif',
            fontDisplay: pick('--font-display') || '"Barlow Condensed", sans-serif',
            fontHand: pick('--font-hand') || '"Caveat Brush", cursive',
        };
    }

    function addRoundedRectPath(c, x, y, w, h, r) {
        c.moveTo(x + r, y);
        c.arcTo(x + w, y, x + w, y + h, r);
        c.arcTo(x + w, y + h, x, y + h, r);
        c.arcTo(x, y + h, x, y, r);
        c.arcTo(x, y, x + w, y, r);
        c.closePath();
    }

    function traceScallop(c) {
        c.beginPath();
        c.arc(100, 100, 74, 0, Math.PI * 2);
        for (let i = 0; i < 12; i++) {
            const angle = i * Math.PI / 6;
            const cx = 100 + 71 * Math.cos(angle);
            const cy = 100 + 71 * Math.sin(angle);
            c.moveTo(cx + 25, cy);
            c.arc(cx, cy, 25, 0, Math.PI * 2);
        }
    }

    function drawOutline(c, shape, color, includeStroke) {
        c.save();
        c.fillStyle = color;
        c.strokeStyle = color;
        if (shape === 'coin') {
            c.beginPath();
            c.arc(100, 100, 96, 0, Math.PI * 2);
            c.fill();
        } else if (shape === 'cup') {
            c.fill(CUP_BODY_PATH);
            if (includeStroke) {
                c.lineWidth = 10;
                c.lineJoin = 'round';
                c.stroke(CUP_BODY_PATH);
            }
            c.beginPath();
            addRoundedRectPath(c, 32, 36, 136, 24, 12);
            c.fill();
            if (includeStroke) {
                c.lineWidth = 16;
                c.lineCap = 'round';
                c.stroke(CUP_STRAW_PATH);
            }
        } else if (shape === 'domes') {
            c.translate(4, 30);
            c.scale(0.4, 0.4);
            if (includeStroke) {
                c.lineWidth = 66;
                c.lineJoin = 'round';
                c.stroke(DOMES_PATH);
            }
            c.fill(DOMES_PATH);
        } else if (shape === 'buddy') {
            c.fill(BUDDY_PATH);
        } else if (shape === 'badge') {
            traceScallop(c);
            c.fill();
        } else if (shape === 'bean') {
            c.translate(100, 100);
            c.rotate(38 * Math.PI / 180);
            c.beginPath();
            c.ellipse(0, 0, 66, 92, 0, 0, Math.PI * 2);
            c.fill();
        }
        c.restore();
    }

    function drawRingText(c, text, radius, targetLength) {
        const chars = [...text];
        const widths = chars.map(ch => c.measureText(ch).width);
        const total = widths.reduce((sum, w) => sum + w, 0);
        const gap = (targetLength - total) / chars.length;
        let dist = 0;
        c.textAlign = 'center';
        c.textBaseline = 'alphabetic';
        for (let i = 0; i < chars.length; i++) {
            const mid = dist + widths[i] / 2;
            const angle = Math.PI + mid / radius;
            c.save();
            c.translate(100 + radius * Math.cos(angle), 100 + radius * Math.sin(angle));
            c.rotate(angle + Math.PI / 2);
            c.fillText(chars[i], 0, 0);
            c.restore();
            dist += widths[i] + gap;
        }
    }

    // Kotak batas bentuk (tanpa stroke) untuk mencocokkan radialGradient objectBoundingBox SVG.
    const SHINE_BOX = {
        coin: [4, 4, 192, 192],
        cup: [32, 8, 136, 186],
        domes: [6.8, 32.4, 186.4, 110.4],
        buddy: [8, 54, 184, 104],
        badge: [4, 4, 192, 192],
        bean: [23.1, 16.9, 153.8, 166.2],
    };

    function applyBakedShine(c, shape, pixelSize, scale) {
        // Buat topeng siluet kilau dan campurkan sekali dengan soft-light ke sprite.
        const mask = document.createElement('canvas');
        mask.width = pixelSize;
        mask.height = pixelSize;
        const m = mask.getContext('2d');
        m.scale(scale, scale);
        m.translate(PAD, PAD);
        drawOutline(m, shape, 'white', false);
        m.globalCompositeOperation = 'source-in';
        const [bx, by, bw, bh] = SHINE_BOX[shape];
        m.save();
        m.translate(bx, by);
        m.scale(bw, bh);
        const grad = m.createRadialGradient(0.32, 0.22, 0, 0.32, 0.22, 0.85);
        grad.addColorStop(0, 'rgba(255, 255, 255, 0.95)');
        grad.addColorStop(0.45, 'rgba(255, 255, 255, 0.12)');
        grad.addColorStop(1, 'rgba(0, 0, 0, 0.4)');
        m.fillStyle = grad;
        m.fillRect(0, 0, 1, 1);
        m.restore();

        c.save();
        c.setTransform(1, 0, 0, 1, 0, 0);
        c.globalCompositeOperation = 'soft-light';
        c.drawImage(mask, 0, 0);
        c.restore();
    }

    function drawFace(c, shape, side, tokens) {
        c.save();
        if (shape === 'coin') {
            c.fillStyle = tokens.lime;
            c.beginPath();
            c.arc(100, 100, 96, 0, Math.PI * 2);
            c.fill();
            c.strokeStyle = tokens.primaryDark;
            c.lineWidth = 2;
            c.beginPath();
            c.arc(100, 100, 89, 0, Math.PI * 2);
            c.stroke();
            c.fillStyle = tokens.primaryDark;
            if (side === 'front') {
                c.font = `700 14.5px ${tokens.fontSans}`;
                drawRingText(c, 'YOUR EVERYDAY HAPPY PLACE · NABE COFFEE · ', 70, 430);
                c.font = `700 44px ${tokens.fontDisplay}`;
                c.textAlign = 'center';
                c.textBaseline = 'alphabetic';
                c.fillText('GOOD', 100, 98);
                c.fillText('TIMES!', 100, 134);
            } else {
                c.translate(36, 58);
                c.scale(0.267, 0.267);
                c.fill(DOMES_PATH);
            }
        } else if (shape === 'cup') {
            c.strokeStyle = tokens.red;
            c.lineWidth = 13;
            c.lineCap = 'round';
            c.stroke(CUP_STRAW_PATH);

            c.fillStyle = tokens.orange;
            c.strokeStyle = tokens.orange;
            c.lineWidth = 7;
            c.lineJoin = 'round';
            c.fill(CUP_BODY_PATH);
            c.stroke(CUP_BODY_PATH);

            c.fillStyle = tokens.cream;
            c.fill(CUP_FOAM_PATH);

            c.fillStyle = tokens.primary;
            c.beginPath();
            addRoundedRectPath(c, 32, 36, 136, 24, 12);
            c.fill();

            c.fillStyle = tokens.primaryDark;
            if (side === 'front') {
                c.translate(64, 116);
                c.scale(0.15, 0.15);
                c.fill(DOMES_PATH);
            } else {
                c.font = `400 40px ${tokens.fontHand}`;
                c.textAlign = 'center';
                c.textBaseline = 'alphabetic';
                c.fillText('nabe', 100, 152);
            }
        } else if (shape === 'domes') {
            c.translate(4, 30);
            c.scale(0.4, 0.4);
            c.fillStyle = tokens.cream;
            c.strokeStyle = tokens.cream;
            c.lineWidth = 62;
            c.lineJoin = 'round';
            c.stroke(DOMES_PATH);
            c.fill(DOMES_PATH);
            c.fillStyle = tokens.primary;
            c.fill(DOMES_PATH);
        } else if (shape === 'buddy') {
            c.fillStyle = tokens.orange;
            c.fill(BUDDY_PATH);
            c.fillStyle = tokens.ink;
            c.strokeStyle = tokens.ink;
            c.lineWidth = 6;
            c.lineCap = 'round';
            if (side === 'front') {
                c.beginPath();
                c.ellipse(74, 112, 8, 12, 0, 0, Math.PI * 2);
                c.ellipse(126, 112, 8, 12, 0, 0, Math.PI * 2);
                c.fill();
                c.stroke(BUDDY_SMILE_PATH);
            } else {
                c.stroke(BUDDY_BACK_PATH);
            }
        } else if (shape === 'badge') {
            c.fillStyle = tokens.gold;
            traceScallop(c);
            c.fill();
            c.translate(100, 100);
            c.rotate(-6 * Math.PI / 180);
            c.translate(-100, -100);
            c.fillStyle = tokens.primaryDark;
            c.font = `400 54px ${tokens.fontHand}`;
            c.textAlign = 'center';
            c.textBaseline = 'alphabetic';
            c.fillText(side === 'front' ? 'satu' : 'boleh', 100, 98);
            c.fillText(side === 'front' ? 'lagi?' : 'dong!', 100, 140);
        } else if (shape === 'bean') {
            c.translate(100, 100);
            c.rotate(38 * Math.PI / 180);
            c.translate(-100, -100);
            c.fillStyle = tokens.goldInk;
            c.beginPath();
            c.ellipse(100, 100, 66, 92, 0, 0, Math.PI * 2);
            c.fill();
            c.strokeStyle = tokens.orange;
            c.lineWidth = 9;
            c.lineCap = 'round';
            c.stroke(BEAN_SEAM_PATH);
        }
        c.restore();
    }

    function bakeSprite(shape, kind, tokens, edgeColor, pixelSize, scale) {
        const off = document.createElement('canvas');
        off.width = pixelSize;
        off.height = pixelSize;
        const c = off.getContext('2d');
        c.scale(scale, scale);
        c.translate(PAD, PAD);
        if (kind === 'edge') {
            drawOutline(c, shape, edgeColor, true);
        } else {
            drawFace(c, shape, kind, tokens);
            applyBakedShine(c, shape, pixelSize, scale);
        }
        return off;
    }

    function bakeShadow(tokens, cssSize, ratio) {
        const w = Math.max(4, Math.ceil(cssSize * ratio));
        const h = Math.max(4, Math.ceil(cssSize * 0.13 * ratio));
        const off = document.createElement('canvas');
        off.width = w;
        off.height = h;
        const c = off.getContext('2d');
        c.save();
        c.globalAlpha = 0.75;
        c.scale(w / 2, h / 2);
        const grad = c.createRadialGradient(1, 1, 0, 1, 1, 1);
        grad.addColorStop(0, tokens.ink);
        grad.addColorStop(1, 'rgba(0, 0, 0, 0)');
        c.fillStyle = grad;
        c.fillRect(0, 0, 2, 2);
        c.restore();
        return off;
    }

    function disposeBitmaps(spriteMap, shadow) {
        const seen = new Set();
        if (shadow && typeof shadow.close === 'function') {
            seen.add(shadow);
            shadow.close();
        }
        if (spriteMap) {
            for (const set of spriteMap.values()) {
                for (const bmp of [set.edge, set.front, set.back]) {
                    if (bmp && typeof bmp.close === 'function' && !seen.has(bmp)) {
                        seen.add(bmp);
                        bmp.close();
                    }
                }
            }
        }
    }

    function bakeSprites(force = false) {
        if (!size) return;
        const ratio = dpr;
        if (!force && Math.abs(size - bakedSize) < 1 && ratio === bakedDpr && sprites.size) return;
        bakedSize = size;
        bakedDpr = ratio;
        const version = ++bakeVersion;
        const tokens = readTokens();
        const edgeMap = {
            coin: tokens.primaryDark,
            cup: tokens.primaryDark,
            domes: tokens.primary,
            buddy: tokens.red,
            badge: tokens.goldInk,
            bean: tokens.ink,
        };
        const scale = (size / VIEW) * ratio;
        const pixelSize = Math.ceil(CANVAS_UNITS * scale);
        const next = new Map();
        for (const charm of charms) {
            if (next.has(charm.shape)) continue;
            const edgeColor = edgeMap[charm.shape] || tokens.primaryDark;
            const frontSprite = bakeSprite(charm.shape, 'front', tokens, edgeColor, pixelSize, scale);
            const backSprite = (charm.shape === 'domes' || charm.shape === 'bean')
                ? frontSprite
                : bakeSprite(charm.shape, 'back', tokens, edgeColor, pixelSize, scale);
            next.set(charm.shape, {
                edge: bakeSprite(charm.shape, 'edge', tokens, edgeColor, pixelSize, scale),
                front: frontSprite,
                back: backSprite,
            });
        }
        const prevSprites = sprites;
        const prevShadow = shadowSprite;
        sprites = next;
        shadowSprite = bakeShadow(tokens, size, ratio);
        disposeBitmaps(prevSprites, prevShadow);

        // Promosikan sprite ke ImageBitmap (tekstur GPU permanen) agar drawImage tiap bingkai sangat ringan.
        if (typeof createImageBitmap === 'function') {
            const entries = [...next.entries()];
            Promise.all([
                createImageBitmap(shadowSprite).catch(() => shadowSprite),
                ...entries.flatMap(([, set]) => {
                    const sameBack = set.back === set.front;
                    return [
                        createImageBitmap(set.edge).catch(() => set.edge),
                        createImageBitmap(set.front).catch(() => set.front),
                        sameBack ? Promise.resolve(null) : createImageBitmap(set.back).catch(() => set.back),
                    ];
                }),
            ]).then(([shadowBmp, ...bmps]) => {
                if (version !== bakeVersion) {
                    const stale = new Set([shadowBmp, ...bmps]);
                    for (const bmp of stale) bmp?.close?.();
                    return;
                }
                shadowSprite = shadowBmp;
                entries.forEach(([shape], index) => {
                    const edge = bmps[index * 3];
                    const frontBmp = bmps[index * 3 + 1];
                    const backBmp = bmps[index * 3 + 2] ?? frontBmp;
                    next.set(shape, { edge, front: frontBmp, back: backBmp });
                });
                if (fallen && !frame) draw();
            });
        }
    }

    function computeCanvasDpr(cssW, cssH) {
        const nativeDpr = Math.min(window.devicePixelRatio || 1, 2);
        const cap = Math.sqrt(PIXEL_BUDGET / Math.max(1, cssW * cssH));
        return Math.max(1, Math.min(nativeDpr, Math.round(cap * 4) / 4));
    }

    function measure() {
        const nextWidth = board.clientWidth;
        const nextHeight = board.clientHeight;
        if (!nextWidth || !nextHeight) return;
        const nextDpr = computeCanvasDpr(nextWidth, nextHeight);
        if (Math.abs(nextWidth - width) < 1 && Math.abs(nextHeight - height) < 1 && nextDpr === dpr) return;

        const oldFloor = floor;
        width = nextWidth;
        height = nextHeight;
        dpr = nextDpr;
        floor = height - 26;
        // Sama persis dengan `--size: clamp(88px, 12.5vw, 190px)` di home.css tanpa perlu baca CSS.
        size = Math.max(88, Math.min(190, window.innerWidth * 0.125));
        deep = window.innerWidth <= 639 ? 11 : 15;

        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        dirtyRect = null;
        bakeSprites();

        if (oldFloor && fallen) {
            charms.forEach(charm => {
                charm.x = Math.max(charm.radius * size + 14, Math.min(width - charm.radius * size - 14, charm.x));
                charm.y += floor - oldFloor;
            });
            if (visible) wake();
            else draw();
        }
    }

    function drop() {
        charms.forEach((charm, index) => {
            const slot = (index + 0.5) / charms.length;
            charm.x = width * (0.08 + slot * 0.84);
            charm.y = -size * (0.7 + (index % 3) * 0.9);
            charm.vx = (Math.random() - 0.5) * 260;
            charm.vspin = (Math.random() - 0.5) * 900;
            charm.vtip = (Math.random() - 0.5) * 500;
            charm.z = (Math.random() - 0.5) * 120;
            charm.vy = charm.vz = charm.spin = charm.tip = 0;
        });
    }

    function step(span = STEP) {
        charms.forEach(charm => {
            if (charm.hold) {
                charm.vx = (charm.hold.x - charm.x) * 16;
                charm.vy = (charm.hold.y - charm.y) * 16;
            } else {
                charm.vy += GRAVITY * span;
            }
            charm.x += charm.vx * span;
            charm.y += charm.vy * span;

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
            charm.vz += ((charm.lean + sway - charm.z) * 70 - charm.vz * 7) * span;
            charm.z += charm.vz * span;

            if (charm.hold) charm.vspin += (charm.vx * 0.55 - charm.vspin) * 0.04;
            const face = Math.round(charm.spin / 360) * 360 + (charm.hover ? charm.hover.x : charm.yaw + gaze);
            const settle = Math.abs(charm.vspin) < 420 && !charm.hold ? 46 : 0;
            charm.vspin += ((face - charm.spin) * settle - charm.vspin * (settle ? 7 : 0.9)) * span;
            charm.spin += charm.vspin * span;

            const pitch = (charm.hover?.y ?? 0) - Math.max(-30, Math.min(30, charm.hold ? charm.vy * 0.03 : 0));
            const flatTip = Math.round(charm.tip / 360) * 360 + pitch;
            charm.vtip += ((flatTip - charm.tip) * 60 - charm.vtip * 7) * span;
            charm.tip += charm.vtip * span;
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

    const orderedCharms = [...charms];

    function draw() {
        if (!ctx || !width || !height || !sprites.size) return;

        // Bersihkan hanya area yang sebelumnya tergambar (dirty rect), bukan seluruh papan.
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        if (dirtyRect) {
            ctx.clearRect(dirtyRect.x, dirtyRect.y, dirtyRect.w, dirtyRect.h);
        } else {
            ctx.clearRect(0, 0, width, height);
        }

        const drawSize = size * (CANVAS_UNITS / VIEW);
        const halfDraw = drawSize / 2;
        const boundR = drawSize * 0.72 + deep + 4;
        const shadowH = size * 0.13;
        let minX = width;
        let minY = height;
        let maxX = 0;
        let maxY = 0;

        // 1. Gambar semua bayangan lebih dulu di lapisan dasar.
        if (shadowSprite) {
            for (const charm of charms) {
                const lift = Math.max(0, floor - charm.foot * size - charm.y) / size;
                const scale = Math.max(0.35, 1 - lift * 0.22);
                const alpha = Math.max(0.08, 0.6 - lift * 0.28);
                const sw = size * scale;
                const sh = shadowH * scale;
                const sx = charm.x - sw / 2;
                const sy = floor - sh / 2;
                ctx.globalAlpha = alpha;
                ctx.drawImage(shadowSprite, sx, sy, sw, sh);
                if (sx < minX) minX = sx;
                if (sy < minY) minY = sy;
                if (sx + sw > maxX) maxX = sx + sw;
                if (sy + sh > maxY) maxY = sy + sh;
            }
            ctx.globalAlpha = 1;
        }

        // 2. Gambar benda urut dari lapisan terbawah ke teratas dengan setTransform langsung (tanpa save/restore).
        orderedCharms.sort((a, b) => a.zIndex - b.zIndex);
        for (const charm of orderedCharms) {
            if (charm.y + boundR < 0) continue;
            const set = sprites.get(charm.shape);
            if (!set) continue;
            const spinRad = charm.spin * Math.PI / 180;
            const tipRad = charm.tip * Math.PI / 180;
            const zRad = charm.z * Math.PI / 180;
            const cosS = Math.cos(spinRad);
            const cosT = Math.cos(tipRad);
            const facingFront = cosS * cosT >= 0;
            const cosA = facingFront ? cosS : -cosS;
            const sinA = facingFront ? Math.sin(spinRad) : -Math.sin(spinRad);
            const sinT = Math.sin(tipRad);
            const cosZ = Math.cos(zRad);
            const sinZ = Math.sin(zRad);

            const pB = sinA * sinT;
            const mA = dpr * (cosZ * cosA - sinZ * pB);
            const mB = dpr * (sinZ * cosA + cosZ * pB);
            const mC = dpr * (-sinZ * cosT);
            const mD = dpr * (cosZ * cosT);
            const stepX = dpr * (cosZ * sinA + sinZ * cosA * sinT);
            const stepY = dpr * (sinZ * sinA - cosZ * cosA * sinT);
            const baseE = dpr * charm.x;
            const baseF = dpr * charm.y;

            const tiltMag = Math.max(Math.abs(sinA), Math.abs(cosA * sinT));
            const slices = tiltMag < 0.2 ? EDGE_SLICES_FLAT : tiltMag < 0.6 ? EDGE_SLICES_MILD : EDGE_SLICES_STEEP;
            for (const frac of slices) {
                const dz = deep * frac;
                ctx.setTransform(mA, mB, mC, mD, baseE + dz * stepX, baseF + dz * stepY);
                ctx.drawImage(set.edge, -halfDraw, -halfDraw, drawSize, drawSize);
            }
            ctx.setTransform(mA, mB, mC, mD, baseE + deep * stepX, baseF + deep * stepY);
            ctx.drawImage(facingFront ? set.front : set.back, -halfDraw, -halfDraw, drawSize, drawSize);

            if (charm.x - boundR < minX) minX = charm.x - boundR;
            if (charm.y - boundR < minY) minY = charm.y - boundR;
            if (charm.x + boundR > maxX) maxX = charm.x + boundR;
            if (charm.y + boundR > maxY) maxY = charm.y + boundR;
        }

        const rx = Math.max(0, Math.floor(minX) - 2);
        const ry = Math.max(0, Math.floor(minY) - 2);
        const rx2 = Math.min(width, Math.ceil(maxX) + 2);
        const ry2 = Math.min(height, Math.ceil(maxY) + 2);
        dirtyRect = rx2 > rx && ry2 > ry ? { x: rx, y: ry, w: rx2 - rx, h: ry2 - ry } : null;
    }

    /**
     * Diam berarti dua kali seperempat detik tanpa pindah yang terlihat. Kecepatan tidak bisa jadi patokan:
     * di layar HP bendanya tidak muat berjajar, jadi saling dorong terus walau tidak bergeser.
     */
    function settled(span) {
        watched += span;
        if (watched >= 0.25) {
            const now = charms.map(charm => [charm.x, charm.y, charm.z, charm.spin, charm.tip]);
            const still = marks.length && !charms.some(charm => charm.hold)
                && now.every((place, index) => place.every((value, slot) => Math.abs(value - marks[index][slot]) < 0.6));
            calm = still ? calm + 1 : 0;
            marks = now;
            watched = 0;
        }
        return calm >= 2;
    }

    function stir() {
        calm = watched = 0;
        settledDone = false;
        marks = [];
    }

    function tick(now) {
        const passed = Math.max(0, Math.min(0.034, (now - last) / 1000));
        last = now;
        // Waktunya dibagi rata, supaya jaraknya sama di layar 60 maupun 144 Hz.
        const steps = Math.max(1, Math.round(passed / STEP));
        for (let turn = 0; turn < steps; turn++) step(passed / steps);
        draw();
        const done = settled(passed);
        if (done) {
            settledDone = true;
            charms.forEach(charm => { charm.vx = charm.vy = charm.vz = charm.vspin = charm.vtip = 0; });
            frame = 0;
            return;
        }
        frame = visible ? requestAnimationFrame(tick) : 0;
    }

    function wake() {
        stir();
        if (frame || !visible) return;
        last = performance.now();
        frame = requestAnimationFrame(tick);
    }

    ['wheel', 'scroll'].forEach(type => addEventListener(type, () => {
        scrolled = performance.now();
        for (const charm of charms) charm.hover = null;
    }, { passive: true }));

    /** Kursor yang diam atau sedikit bergeser selama halaman digulir tidak membangunkan bendanya. */
    function moved(event) {
        return performance.now() - scrolled > 250 && cursor !== `${event.clientX},${event.clientY}`;
    }

    function localPoint(event) {
        const box = board.getBoundingClientRect();
        return { x: event.clientX - box.left, y: event.clientY - box.top };
    }

    function hitTest(point) {
        let hit = null;
        let topZ = -Infinity;
        for (const charm of charms) {
            const reach = charm.radius * size * 1.15;
            if (Math.hypot(point.x - charm.x, point.y - charm.y) <= reach && charm.zIndex > topZ) {
                hit = charm;
                topZ = charm.zIndex;
            }
        }
        return hit;
    }

    function startHold(charm, event) {
        activeCharm = charm;
        activePointerId = event.pointerId;
        board.setPointerCapture(event.pointerId);
        charm.hold = { x: charm.x, y: charm.y };
        charm.hover = null;
        charm.zIndex = ++front;
        board.classList.add('is-holding');
        board.classList.remove('is-over-charm');
        wake();
    }

    board.addEventListener('pointerdown', event => {
        if (!fallen || event.target.closest('a, button')) return;
        const point = localPoint(event);
        const charm = hitTest(point);
        if (!charm) return;
        charm.grab = { x: point.x - charm.x, y: point.y - charm.y, fromX: event.clientX, fromY: event.clientY };
        activeCharm = charm;
        activePointerId = event.pointerId;
        // Jari yang lewat untuk menggulir halaman tidak ikut memegang bendanya.
        if (event.pointerType !== 'touch') {
            event.preventDefault();
            startHold(charm, event);
        }
    });

    board.addEventListener('pointermove', event => {
        if (!fallen) return;
        const holding = activeCharm && activePointerId === event.pointerId;
        if (holding) {
            const point = localPoint(event);
            const charm = activeCharm;
            const dx = Math.abs(event.clientX - charm.grab.fromX);
            const dy = Math.abs(event.clientY - charm.grab.fromY);
            if (event.pointerType === 'touch' && charm.grab && !charm.hold && dx > 6 && dx > dy) {
                startHold(charm, event);
            }
            if (charm.hold) {
                charm.hold = { x: point.x - charm.grab.x, y: point.y - charm.grab.y };
                wake();
            }
            return;
        }
        if (event.pointerType !== 'mouse' || !moved(event)) return;
        cursor = `${event.clientX},${event.clientY}`;
        gaze = (event.clientX / innerWidth - 0.5) * 44;

        const overAction = Boolean(event.target.closest('a, button'));
        const point = localPoint(event);
        const hovered = overAction ? null : hitTest(point);
        board.classList.toggle('is-over-charm', Boolean(hovered));
        for (const charm of charms) {
            charm.hover = charm === hovered
                ? { x: (point.x - charm.x) / size * 80, y: (charm.y - point.y) / size * 80 }
                : null;
        }
        wake();
    });

    board.addEventListener('pointerleave', () => {
        board.classList.remove('is-over-charm');
        let changed = false;
        for (const charm of charms) {
            if (charm.hover) {
                charm.hover = null;
                changed = true;
            }
        }
        if (changed && fallen) wake();
    });

    function release(event) {
        if (!activeCharm || activePointerId !== event.pointerId) return;
        const charm = activeCharm;
        activeCharm = null;
        activePointerId = null;
        if (!charm.grab) return;
        const tapped = event.type === 'pointerup'
            && Math.hypot(event.clientX - charm.grab.fromX, event.clientY - charm.grab.fromY) < 6;
        const held = charm.hold;
        charm.grab = charm.hold = null;
        board.classList.remove('is-holding');
        if (!held && !tapped) return;
        if (tapped) {
            charm.vy = -1050;
            charm.vspin = 1150;
        }
        charm.vx = Math.max(-2600, Math.min(2600, charm.vx));
        charm.vy = Math.max(-2200, Math.min(2200, charm.vy));
        wake();
    }

    board.addEventListener('pointerup', release);
    board.addEventListener('pointercancel', release);

    row.append(canvas);
    row.classList.add('is-live');
    measure();

    // Muat ulang sprite hanya bila ada font kustom yang belum siap saat measure() pertama.
    const fontSpecs = ['700 44px "Barlow Condensed"', '700 15px "DM Sans"', '400 54px "Caveat Brush"'];
    if (document.fonts?.load && (!document.fonts.check || fontSpecs.some(spec => !document.fonts.check(spec)))) {
        Promise.allSettled(fontSpecs.map(spec => document.fonts.load(spec))).then(() => {
            bakeSprites(true);
            if (fallen) draw();
        });
    }

    new ResizeObserver(measure).observe(board);
    new IntersectionObserver(([entry]) => {
        // Mulai jatuh setelah lantainya hampir terlihat, bukan saat bagian ini baru mengintip.
        visible = entry.isIntersecting && (fallen || entry.intersectionRatio > 0.45);
        if (!visible) {
            if (frame) {
                cancelAnimationFrame(frame);
                frame = 0;
            }
            return;
        }
        if (!fallen) {
            fallen = true;
            measure();
            drop();
            wake();
            return;
        }
        if (!settledDone) wake();
    }, { threshold: [0, 0.46] }).observe(board);
}
