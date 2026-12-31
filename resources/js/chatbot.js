const widget = document.querySelector('[data-chatbot-widget]');

if (widget instanceof HTMLElement) {
    const endpoint = widget.dataset.endpoint || '/chatbot/message';
    const launcher = document.querySelector('#nabe-chatbot-launcher');
    const launcherLabel = widget.querySelector('[data-chatbot-launcher-label]');
    const panel = document.querySelector('#nabe-chatbot-panel');
    const closeButton = document.querySelector('#nabe-chatbot-close');
    const messagesBox = document.querySelector('#nabe-chatbot-messages');
    const loadingBox = document.querySelector('#nabe-chatbot-loading');
    const errorBox = document.querySelector('#nabe-chatbot-error');
    const errorText = document.querySelector('#nabe-chatbot-error-text');
    const retryButton = document.querySelector('#nabe-chatbot-retry');
    const errorDismiss = document.querySelector('#nabe-chatbot-error-dismiss');
    const branchSelect = document.querySelector('#nabe-chatbot-branch');
    const branchNow = widget.querySelector('[data-chatbot-branch-now]');
    const form = document.querySelector('#nabe-chatbot-form');
    const input = document.querySelector('#nabe-chatbot-input');
    const submitButton = document.querySelector('#nabe-chatbot-submit');
    const quickPromptButtons = widget.querySelectorAll('[data-chatbot-prompt]');

    const mobile = matchMedia('(max-width: 63.999rem)');
    const toggle = document.querySelector('#mobile-nav-toggle');
    function positionLauncher() {
        if (mobile.matches && toggle) toggle.before(launcher);
        else widget.append(launcher);
        requestAnimationFrame(() => measureBuddies?.());
    }
    positionLauncher();
    mobile.addEventListener('change', positionLauncher);

    // Keep the composer above the software keyboard, including iOS viewport panning.
    function fitPanel() {
        fitting = 0;
        const viewport = window.visualViewport;
        if (!viewport || !isOpen) return;
        widget.style.setProperty('--chat-height', Math.round(viewport.height) + 'px');
        widget.style.setProperty('--keyboard', Math.round(Math.max(0, innerHeight - viewport.height - viewport.offsetTop)) + 'px');
        // Saat keyboard terbuka, topik cepat cukup satu baris supaya percakapan tetap terlihat.
        widget.classList.toggle('is-typing', mobile.matches && viewport.scale === 1 && innerHeight - viewport.height > 150);
    }
    let fitting = 0;
    const queueFit = () => { fitting ||= requestAnimationFrame(fitPanel); };
    window.visualViewport?.addEventListener('resize', queueFit);
    window.visualViewport?.addEventListener('scroll', queueFit);

    let isOpen = false;
    let moving;
    let isLoading = false;

    // Buddy menyapa sekali per kunjungan, lalu diam.
    let greeting;
    try {
        if (!sessionStorage.buddyGreeted) {
            greeting = setTimeout(() => {
                launcher.classList.add('is-greeting');
                sessionStorage.buddyGreeted = '1';
            }, 6000);
        }
    } catch {}

    // Matanya melirik kursor tanpa mengukur layout di setiap gerakan mouse/gulir.
    const launcherBuddy = launcher?.querySelector('.buddy');
    const panelBuddy = panel?.querySelector('.buddy');
    const activeBuddy = () => (isOpen ? panelBuddy : launcherBuddy);
    const buddyCenters = new Map();
    let lastScroll = 0;

    function measureBuddies() {
        [launcherBuddy, panelBuddy].forEach(buddy => {
            if (!buddy) return;
            const box = buddy.getBoundingClientRect();
            if (box.width > 0 && box.height > 0) {
                buddyCenters.set(buddy, { x: box.left + box.width / 2, y: box.top + box.height / 2 });
            }
        });
    }

    if (matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)').matches) {
        let lookFrame = 0;
        let pointerX = 0;
        let pointerY = 0;
        let lastPointer = '';
        let resizeFrame = 0;

        requestAnimationFrame(measureBuddies);
        addEventListener('resize', () => {
            resizeFrame ||= requestAnimationFrame(() => {
                resizeFrame = 0;
                measureBuddies();
            });
        }, { passive: true });
        ['scroll', 'wheel'].forEach(type => addEventListener(type, () => {
            lastScroll = performance.now();
        }, { passive: true }));

        function updateLook() {
            lookFrame = 0;
            const buddy = activeBuddy();
            if (!buddy) return;
            const center = buddyCenters.get(buddy);
            if (!center) return;
            const dx = pointerX - center.x;
            const dy = pointerY - center.y;
            const reach = Math.max(1, Math.hypot(dx, dy) / 3);
            const lookX = (dx / reach).toFixed(2) + 'px';
            const lookY = (dy / reach * 0.7).toFixed(2) + 'px';
            if (buddy.dataset.lookX !== lookX) {
                buddy.dataset.lookX = lookX;
                buddy.style.setProperty('--look-x', lookX);
            }
            if (buddy.dataset.lookY !== lookY) {
                buddy.dataset.lookY = lookY;
                buddy.style.setProperty('--look-y', lookY);
            }
        }

        addEventListener('pointermove', event => {
            if (performance.now() - lastScroll < 150) return;
            const at = `${event.clientX},${event.clientY}`;
            if (at === lastPointer) return;
            lastPointer = at;
            pointerX = event.clientX;
            pointerY = event.clientY;
            lookFrame ||= requestAnimationFrame(updateLook);
        }, { passive: true });
    }

    // Kedipan dipicu sesekali hanya pada maskot yang sedang terlihat.
    setInterval(() => {
        if (document.hidden) return;
        const buddy = activeBuddy();
        if (!buddy) return;
        buddy.classList.add('is-blinking');
        setTimeout(() => buddy.classList.remove('is-blinking'), 300);
    }, 4600);

    const badgeClasses = {
        Terlaris: 'bg-gold text-gold-ink',
        Promo: 'bg-blush text-blush-ink',
    };

    function prefersReducedMotion() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function scrollMessagesToBottom(smooth = true) {
        if (!messagesBox) return;
        messagesBox.scrollTo({
            top: messagesBox.scrollHeight,
            behavior: !smooth || prefersReducedMotion() ? 'instant' : 'smooth',
        });
    }

    function showError(message, retry = null) {
        if (!errorBox || !errorText) return;
        retryButton.hidden = !retry;
        retryButton.onclick = retry;
        errorText.textContent = message;
        errorBox.classList.remove('hidden');
        errorBox.classList.add('flex');
    }

    function clearError() {
        if (!errorBox || !errorText) return;
        retryButton.onclick = null;
        errorText.textContent = '';
        errorBox.classList.add('hidden');
        errorBox.classList.remove('flex');
    }

    function setLoadingState(loading) {
        isLoading = loading;
        if (loadingBox) {
            if (loading) messagesBox.append(loadingBox);
            loadingBox.classList.toggle('hidden', !loading);
            if (loading) scrollMessagesToBottom();
        }
        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = loading;
        }
        quickPromptButtons.forEach((button) => {
            if (button instanceof HTMLButtonElement) {
                button.disabled = loading;
            }
        });
    }

    function setOpenState(open, restoreFocus = false) {
        isOpen = open;
        if (!panel || !launcher) return;

        panel.inert = !open;
        // Tinggi panel baru dikembalikan setelah selesai menutup, supaya tidak meloncat.
        clearTimeout(moving);
        const branch = document.querySelector('#input-branch-id, #branch_id');
        if (open && branch && !branchSelect.dataset.manual) branchSelect.value = branch.value;
        branchNow.textContent = branchSelect.selectedOptions[0]?.text ?? '';
        widget.classList.add('is-moving');
        moving = setTimeout(() => {
            if (open) {
                widget.classList.remove('is-moving');
                measureBuddies();
                return;
            }
            widget.style.removeProperty('--keyboard');
            widget.classList.remove('is-typing');
            measureBuddies();
        }, open ? 420 : 300);
        panel.setAttribute('aria-hidden', String(!open));
        launcher.setAttribute('aria-expanded', String(open));

        if (launcherLabel) {
            launcherLabel.textContent = open ? 'Tutup chat' : 'Hai, Nabe di sini!';
            clearTimeout(greeting);
            launcher.classList.remove('is-greeting');
        }

        if (open) {
            fitPanel();
            scrollMessagesToBottom(false);
            // Di layar sentuh keyboard baru muncul saat kolomnya disentuh, bukan di tengah panel membuka.
            (matchMedia('(hover: hover) and (pointer: fine)').matches ? input : panel)?.focus({ preventScroll: true });
        } else if (restoreFocus && launcher instanceof HTMLElement) {
            launcher.focus({ preventScroll: true });
        }
    }

    function appendUserMessage(text) {
        if (!messagesBox) return;

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble-user';

        const paragraph = document.createElement('p');
        paragraph.textContent = text;
        bubble.appendChild(paragraph);

        messagesBox.appendChild(bubble);
        // Topik cepat mengecil jadi satu baris setelah percakapan dimulai.
        widget.classList.add('is-chatting');
        scrollMessagesToBottom();
    }

    function sanitizeUrl(rawUrl) {
        if (typeof rawUrl !== 'string' || rawUrl.trim() === '') return null;
        try {
            const parsed = new URL(rawUrl, window.location.origin);
            if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
                return null;
            }
            return {
                href: parsed.href,
                external: parsed.origin !== window.location.origin,
            };
        } catch {
            return null;
        }
    }

    function appendBotMessage(payload) {
        if (!messagesBox) return;

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble-bot';

        const paragraph = document.createElement('p');
        paragraph.textContent = payload.reply || 'Maaf, belum ada jawaban yang dapat ditampilkan.';
        bubble.appendChild(paragraph);

        if (Array.isArray(payload.items) && payload.items.length > 0) {
            const list = document.createElement('div');
            list.className = 'space-y-2';

            payload.items.slice(0, 6).forEach((item) => {
                const card = document.createElement('div');
                card.className = 'chat-card';

                const headerRow = document.createElement('div');
                headerRow.className = 'flex items-start justify-between gap-2';

                const title = document.createElement('strong');
                title.className = 'text-[14px] font-bold text-ink';
                title.textContent = item.title || '';
                headerRow.appendChild(title);

                if (Array.isArray(item.badges) && item.badges.length > 0) {
                    const badgeWrap = document.createElement('div');
                    badgeWrap.className = 'flex flex-wrap gap-1 shrink-0';

                    item.badges.forEach((badgeLabel) => {
                        const badge = document.createElement('span');
                        const colorClass = badgeClasses[badgeLabel] || 'bg-sky text-primary-dark';
                        badge.className = `rounded-[4px] px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider ${colorClass}`;
                        badge.textContent = badgeLabel;
                        badgeWrap.appendChild(badge);
                    });

                    headerRow.appendChild(badgeWrap);
                }

                card.appendChild(headerRow);

                if (item.meta) {
                    const meta = document.createElement('p');
                    meta.className = 'mt-0.5 text-[13px] leading-snug text-muted';
                    meta.textContent = item.meta;
                    card.appendChild(meta);
                }

                const safeItemUrl = sanitizeUrl(item.url);
                if (safeItemUrl) {
                    const link = document.createElement('a');
                    link.href = safeItemUrl.href;
                    link.className = 'mt-1.5 inline-block text-[13px] font-bold text-primary hover:underline';
                    link.textContent = 'Lihat detail';
                    if (safeItemUrl.external) {
                        link.target = '_blank';
                        link.rel = 'noopener noreferrer';
                    }
                    card.appendChild(link);
                }

                list.appendChild(card);
            });

            bubble.appendChild(list);
        }

        if (Array.isArray(payload.actions) && payload.actions.length > 0) {
            const actionWrap = document.createElement('div');
            actionWrap.className = 'flex flex-wrap gap-2 pt-1';

            payload.actions.forEach((action) => {
                const safeActionUrl = sanitizeUrl(action.url);
                if (!safeActionUrl || !action.label) return;
                const actionLink = document.createElement('a');
                actionLink.href = safeActionUrl.href;
                actionLink.className = 'inline-flex min-h-10 items-center rounded-full bg-lime px-4 text-[13px] font-bold text-primary-dark hover:brightness-95';
                actionLink.textContent = action.label;
                if (safeActionUrl.external) {
                    actionLink.target = '_blank';
                    actionLink.rel = 'noopener noreferrer';
                }
                actionWrap.appendChild(actionLink);
            });

            bubble.appendChild(actionWrap);
        }

        messagesBox.appendChild(bubble);
        scrollMessagesToBottom();
    }

    function sendMessage(rawText) {
        const message = rawText.trim();
        if (isLoading) return;

        if (!message) {
            showError('Tulis pertanyaan terlebih dahulu sebelum mengirim.');
            if (input instanceof HTMLElement) {
                input.focus({ preventScroll: true });
            }
            return;
        }

        clearError();
        appendUserMessage(message);

        if (input instanceof HTMLInputElement) {
            input.value = '';
        }

        const branchId = branchSelect.value ? Number(branchSelect.value) : null;
        requestReply({ message, branch_id: branchId });
    }

    async function requestReply(payload) {
        if (isLoading) return;
        setLoadingState(true);
        const retry = () => {
            clearError();
            input.focus({ preventScroll: true });
            requestReply(payload);
        };
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });

            const data = await response.json().catch(() => null);

            if (!response.ok || !data) {
                const validationMessage = data?.errors?.message?.[0]
                    || data?.message
                    || (response.status === 429
                        ? 'Terlalu banyak permintaan. Tunggu sebentar sebelum mengirim pertanyaan lagi.'
                        : 'Maaf, asisten sedang mengalami kendala memproses pertanyaanmu. Silakan coba lagi.');
                showError(validationMessage, retry);
                return;
            }

            appendBotMessage(data);
        } catch {
            showError('Koneksi gagal. Periksa jaringanmu lalu coba kirim pertanyaan lagi.', retry);
        } finally {
            setLoadingState(false);
        }
    }

    branchSelect?.addEventListener('change', () => branchSelect.dataset.manual = 'true');
    toggle?.addEventListener('click', () => {
        if (isOpen) setOpenState(false);
    });

    launcher?.addEventListener('click', () => {
        setOpenState(!isOpen, isOpen);
    });

    closeButton?.addEventListener('click', () => {
        setOpenState(false, true);
    });

    errorDismiss?.addEventListener('click', clearError);

    quickPromptButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const prompt = button.getAttribute('data-chatbot-prompt') || '';
            if (prompt) {
                sendMessage(prompt);
            }
        });
    });

    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        const text = input instanceof HTMLInputElement ? input.value : '';
        sendMessage(text);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen) {
            setOpenState(false, true);
        }
    });
}
