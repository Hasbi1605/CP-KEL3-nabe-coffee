<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('reservation-form');
    if (!form) return;

    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const slotsEndpoint = @json($slotsEndpoint);
    const stepHeadings = @json($stepHeadings);
    const menusByBranch = @json($menusByBranch ?? []);
    const assetBaseUrl = @json(rtrim(asset(''), '/').'/');
    let currentStep = @json($initialStep);
    // Progressive stepper locking (issue #104): langkah terjauh yang sudah
    // dicapai pembeli. Hanya bertambah lewat tombol "Lanjut" yang lolos
    // validateStep(); card stepper di atas nilai ini terkunci.
    let maxReachedStep = currentStep;
    let currentPreorderBranchId = @json((string) ($initialBranchId ?? ''));
    let preorderQuantities = @json($initialPreorderItems ?? []);
    const initialAlternatives = @json($initialAlternatives ?? []);
    const requestedPromo = @json($requestedPromo ?? null);

    const branchInput = document.getElementById('input-branch-id');
    const dateInput = document.getElementById('input-reservation-date');
    const timeInput = document.getElementById('input-reservation-time');
    const guestsInput = document.getElementById('input-guests');
    const guestsDisplay = document.getElementById('guests-display');
    const largeGroupNotice = document.getElementById('large-group-notice');
    const slotGrid = document.getElementById('slot-grid');
    const slotsEmptyMessage = document.getElementById('slots-empty-message');
    const slotsLoading = document.getElementById('slots-loading-indicator');
    const alternativesContainer = document.getElementById('slot-alternatives-container');
    const alternativesHeading = document.getElementById('slot-alternatives-heading');
    const alternativesList = document.getElementById('slot-alternatives-list');

    const stepEyebrow = document.getElementById('step-eyebrow');
    const stepHeading = document.getElementById('step-heading');
    const prevBtn = document.getElementById('btn-step-prev');
    const nextBtn = document.getElementById('btn-step-next');
    const nextBtnWrap = document.getElementById('btn-step-next-wrap');
    const nextBtnLabel = document.getElementById('btn-step-next-label');
    const submitBtnWrap = document.getElementById('btn-submit-reservation-wrap');
    const clientError = document.getElementById('client-step-error');

    const summaryBranchName = document.getElementById('summary-branch-name');
    const summaryBranchAddress = document.getElementById('summary-branch-address');
    const summaryDatetime = document.getElementById('summary-datetime');
    const summaryGuests = document.getElementById('summary-guests');
    const summaryPathway = document.getElementById('summary-pathway');
    const summaryPreorderBox = document.getElementById('summary-preorder-box');
    const summaryPreorderCount = document.getElementById('summary-preorder-count');
    const summaryPreorderTotal = document.getElementById('summary-preorder-total');
    const preorderCatalogPanel = document.getElementById('preorder-catalog-panel');
    const preorderBranchLabel = document.getElementById('preorder-branch-label');
    const preorderCatalogLink = document.getElementById('preorder-catalog-link');
    const preorderMenuList = document.getElementById('preorder-menu-list');
    const preorderEmptyMessage = document.getElementById('preorder-empty-message');
    const preorderItemCount = document.getElementById('preorder-item-count');
    const preorderTotalDisplay = document.getElementById('preorder-total-display');

    function formatRupiah(amount) {
        return 'Rp' + Number(amount || 0).toLocaleString('id-ID');
    }

    // 2026-12-26 menjadi "Sab, 26 Des" di tiket dan daftar alternatif.
    const shortDate = new Intl.DateTimeFormat('id-ID', { weekday: 'short', day: 'numeric', month: 'short' });
    function formatDate(value) {
        return value ? shortDate.format(new Date(value + 'T00:00')) : '';
    }

    function currentPathway() {
        const checked = document.querySelector('input[name="preorder_pathway"]:checked');
        // '' berarti pembeli belum memilih jalur (issue #104) — tidak ada
        // default "outlet" yang terpilih diam-diam.
        return checked ? checked.value : '';
    }

    function visitMoment() {
        return dateInput && dateInput.value ? dateInput.value + 'T' + (timeInput && timeInput.value || '00:00') : '';
    }

    // Sebelum tanggal dipilih, promo dinilai dari waktu sekarang.
    const pageOpenedAt = @json(now()->format('Y-m-d\TH:i'));
    function coversVisit(promo) {
        const at = visitMoment() || pageOpenedAt;
        return promo.from <= at && promo.until >= at;
    }

    // Diskon terbesar yang berlaku pada waktu kunjungan. Hitungannya sama dengan PromotionService.
    function salePrice(menu, price) {
        return price - (menu.discounts || []).filter(coversVisit).reduce((best, discount) =>
            Math.max(best, Math.min(price, discount.type === 'percent' ? Math.round(price * discount.value / 100) : discount.value)), 0);
    }

    // Bentuknya sama dengan komponen price.
    function paintPrice(node, menu) {
        const price = Number(node.dataset.price);
        const sale = salePrice(menu, price);
        const add = (tag, text, className) => node.appendChild(Object.assign(document.createElement(tag), { textContent: text, className: className || '' }));
        node.replaceChildren();
        if (sale < price) {
            add('span', 'Harga normal ', 'sr-only');
            add('s', formatRupiah(price));
            node.append(' ');
            add('span', 'Harga promo ', 'sr-only');
        }
        add('span', formatRupiah(sale));
    }

    // Paket di luar tanggal kunjungan disembunyikan dan dikeluarkan dari pesanan.
    function applyVisitPromos() {
        const at = visitMoment();
        const branchMenus = menusByBranch[String(currentPreorderBranchId)] || [];
        const expired = branchMenus.filter(menu => menu.bundle && menu.until < at);
        const hidden = branchMenus.filter(menu => menu.bundle && !coversVisit(menu));
        const note = document.getElementById('preorder-expired-note');
        note.hidden = expired.length === 0;
        note.textContent = expired.map(menu => menu.name + ' hanya berlaku untuk kunjungan sampai ' + formatDate(menu.until.slice(0, 10)) + '.').join(' ');
        preorderCategoryChips.querySelector('[data-preorder-category="Promo"]').hidden = !branchMenus.some(menu => menu.bundle && coversVisit(menu));

        branchMenus.forEach(function (menu) {
            const row = preorderMenuList.querySelector('[data-preorder-item-row="' + menu.id + '"]');
            if (!row) return;
            const isHidden = hidden.includes(menu);
            if (isHidden) preorderQuantities[menu.id] = 0;
            row.toggleAttribute('data-expired', isHidden);
            row.querySelectorAll('[data-price]').forEach(node => paintPrice(node, menu));
        });
        filterPreorderRows();
        recalculatePreorderSummary();
    }

    // Setiap pilihan yang bisa dipesan dari satu menu. Kuncinya ID menu, atau "ID:pilihan" kalau ada beberapa ukuran.
    function orderUnits(menu) {
        const options = menu.price_options || [];
        return options.length > 1
            ? options.map(option => ({ key: menu.id + ':' + option.label, label: option.label, base: option.price, price: salePrice(menu, Number(option.price)) }))
            : [{ key: String(menu.id), label: '', price: salePrice(menu, Number(menu.price || 0)) }];
    }

    function quantityOf(key) {
        return Math.max(0, Number(preorderQuantities[key] || 0));
    }

    function recalculatePreorderSummary() {
        const branchMenus = menusByBranch[String(currentPreorderBranchId)] || [];
        let totalCount = 0;
        let totalAmount = 0;

        branchMenus.forEach(function (menu) {
            const row = preorderMenuList
                ? preorderMenuList.querySelector('[data-preorder-item-row="' + menu.id + '"]')
                : null;
            const steppers = row ? [...row.querySelectorAll('[data-stepper]')] : [];
            let picked = 0;
            let subtotal = 0;

            orderUnits(menu).forEach(function (unit) {
                const qty = quantityOf(unit.key);
                picked += qty;
                subtotal += qty * unit.price;
                const stepper = steppers.find(node => node.dataset.stepper === unit.key);
                if (!stepper) return;
                stepper.querySelector('[data-qty-input]').value = String(qty);
                stepper.querySelector('[data-qty-display]').textContent = String(qty);
                stepper.classList.toggle('is-on', qty > 0);
            });
            totalCount += picked;
            totalAmount += subtotal;

            if (row) {
                row.classList.toggle('is-picked', picked > 0);
                const subEl = row.querySelector('[data-item-subtotal]');
                if (subEl) {
                    subEl.textContent = formatRupiah(subtotal);
                    subEl.classList.toggle('hidden', picked <= 0);
                }
            }
        });

        if (preorderItemCount) preorderItemCount.textContent = totalCount + ' item';
        if (preorderTotalDisplay) preorderTotalDisplay.textContent = formatRupiah(totalAmount);

        const isPreorder = currentPathway() === 'preorder';
        if (summaryPreorderBox) {
            summaryPreorderBox.classList.toggle('hidden', !isPreorder || totalCount <= 0);
        }
        if (summaryPreorderCount) summaryPreorderCount.textContent = totalCount + ' item';
        if (summaryPreorderTotal) {
            const total = formatRupiah(totalAmount);
            if (summaryPreorderTotal.textContent.trim() !== total && !reducedMotion.matches) {
                summaryPreorderTotal.animate?.([{ opacity: .45 }, { opacity: 1 }], { duration: 180 });
            }
            summaryPreorderTotal.textContent = total;
        }
        document.dispatchEvent(new CustomEvent('reservation:picks'));
    }

    function bindPreorderRowButtons() {
        if (!preorderMenuList) return;
        [['data-qty-minus', -1], ['data-qty-plus', 1]].forEach(function ([attribute, change]) {
            preorderMenuList.querySelectorAll('[' + attribute + ']').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const key = btn.getAttribute(attribute);
                    preorderQuantities[key] = Math.min(100, Math.max(0, quantityOf(key) + change));
                    recalculatePreorderSummary();
                });
            });
        });

        // Menu dengan beberapa ukuran membuka pilihannya di baris yang sama.
        preorderMenuList.querySelectorAll('[data-options-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const open = btn.closest('.preorder-row').classList.toggle('is-open');
                btn.setAttribute('aria-expanded', String(open));
            });
        });
    }

    function buildStepper(key, name) {
        const stepper = document.createElement('div');
        stepper.className = 'preorder-stepper';
        stepper.setAttribute('data-stepper', key);

        const button = function (attribute, label, text) {
            const node = document.createElement('button');
            node.type = 'button';
            node.setAttribute(attribute, key);
            node.setAttribute('aria-label', label + ' ' + name);
            node.className = 'size-11 round-btn';
            node.textContent = text;
            return node;
        };
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'preorder_items[' + key + ']';
        input.value = '0';
        input.setAttribute('data-qty-input', key);
        const display = document.createElement('b');
        display.setAttribute('data-qty-display', key);
        display.className = 'min-w-[20px] text-center text-[13px] font-bold text-ink';
        display.textContent = '0';

        stepper.append(button('data-qty-minus', 'Kurangi', '−'), input, display, button('data-qty-plus', 'Tambah', '+'));
        return stepper;
    }

    function renderPreorderCatalog(branchId, branchName) {
        const nextBranchId = String(branchId || '');
        if (preorderBranchLabel && branchName) {
            preorderBranchLabel.textContent = branchName;
        }
        if (preorderCatalogLink) {
            const baseUrl = preorderCatalogLink.getAttribute('data-base-url') || '/menu';
            preorderCatalogLink.href = nextBranchId ? baseUrl + '?branch_id=' + encodeURIComponent(nextBranchId) : baseUrl;
        }

        if (nextBranchId === currentPreorderBranchId) {
            recalculatePreorderSummary();
            return;
        }

        currentPreorderBranchId = nextBranchId;
        preorderQuantities = {};

        if (!preorderMenuList) return;
        const menus = menusByBranch[nextBranchId] || [];
        if (menus.some(menu => menu.id === requestedPromo)) preorderQuantities[requestedPromo] = 1;
        preorderMenuList.innerHTML = '';

        if (preorderEmptyMessage) {
            preorderEmptyMessage.classList.toggle('hidden', menus.length > 0);
        }

        document.getElementById('preorder-promo-note').classList.toggle('hidden', !menus.some(menu => menu.promo));

        menus.forEach(function (menu, index) {
            if (index === 0 || menus[index - 1].category !== menu.category) {
                const group = document.createElement('h3');
                group.className = 'preorder-group';
                group.setAttribute('data-preorder-group', String(menu.category));
                group.textContent = String(menu.category);
                preorderMenuList.appendChild(group);
            }

            const row = document.createElement('div');
            row.setAttribute('data-preorder-item-row', String(menu.id));
            row.setAttribute('data-menu-price', String(menu.price));
            row.setAttribute('data-menu-name', String(menu.name));
            row.setAttribute('data-menu-category', String(menu.category || ''));
            row.className = 'preorder-row';

            const left = document.createElement('div');
            left.className = 'flex items-center gap-3 min-w-0';

            let thumb;
            const resolvedImageUrl = menu.thumb_url || menu.image_url || (menu.image ? assetBaseUrl + String(menu.image).replace(/^\/+/, '') : '');
            if (resolvedImageUrl) {
                const img = document.createElement('img');
                img.src = resolvedImageUrl;
                img.alt = String(menu.name);
                img.loading = 'lazy';
                img.className = 'preorder-thumb w-14 h-14 rounded-[5px] bg-white object-contain p-1 shrink-0';
                thumb = img;
            } else {
                thumb = document.createElement('div');
                thumb.className = 'w-14 h-14 rounded-[5px] bg-soft shrink-0 grid place-items-center';
                thumb.setAttribute('aria-hidden', 'true');
                const logo = document.createElement('img');
                logo.src = assetBaseUrl + 'images/brand/logo-nabe-160.png';
                logo.alt = '';
                logo.className = 'h-6 w-auto opacity-70';
                thumb.appendChild(logo);
            }

            const meta = document.createElement('div');
            meta.className = 'min-w-0';

            const title = document.createElement('strong');
            title.className = 'block text-[15px] text-ink leading-tight';
            title.textContent = String(menu.name) + ' ';
            if (menu.best_seller) {
                const best = document.createElement('span');
                best.className = 'ml-1 inline-block rounded-[4px] bg-gold px-2 py-0.5 text-[11px] font-bold text-gold-ink';
                best.textContent = 'Terlaris';
                title.appendChild(best);
            }

            // Bentuknya sama dengan komponen price-options.
            const options = menu.price_options || [];
            const price = document.createElement(options.length > 1 ? 'dl' : 'p');
            price.className = 'price-options mt-1';
            const addText = (parent, tag, text) => {
                const node = document.createElement(tag);
                node.textContent = text;
                parent.appendChild(node);
                return node;
            };
            if (options.length > 1) {
                options.forEach(option => {
                    const pair = addText(price, 'div', '');
                    addText(pair, 'dt', option.label);
                    addText(addText(pair, 'dd', ''), 'span', '').dataset.price = option.price;
                });
            } else {
                addText(addText(price, 'b', ''), 'span', '').dataset.price = menu.price;
                if (menu.variant) price.append(' ' + menu.variant);
            }

            meta.appendChild(title);
            meta.appendChild(price);
            left.appendChild(thumb);
            left.appendChild(meta);

            row.appendChild(left);
            const units = orderUnits(menu);
            if (units.length > 1) {
                const toggle = document.createElement('button');
                toggle.type = 'button';
                toggle.className = 'size-11 round-btn';
                toggle.setAttribute('data-options-toggle', '');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', 'Pilihan ' + menu.name);
                toggle.textContent = '+';
                const list = document.createElement('ul');
                list.className = 'preorder-options';
                units.forEach(function (unit) {
                    const line = document.createElement('li');
                    addText(line, 'span', unit.label);
                    addText(addText(line, 'b', ''), 'span', '').dataset.price = unit.base;
                    line.appendChild(buildStepper(unit.key, menu.name + ' ' + unit.label));
                    list.appendChild(line);
                });
                row.append(toggle, list);
            } else {
                const right = document.createElement('div');
                right.className = 'preorder-qty';
                const sub = addText(right, 'span', formatRupiah(0));
                sub.setAttribute('data-item-subtotal', '');
                sub.className = 'text-[12px] font-semibold text-ink hidden';
                right.appendChild(buildStepper(units[0].key, String(menu.name)));
                row.appendChild(right);
            }
            preorderMenuList.appendChild(row);
        });

        bindPreorderRowButtons();
        applyVisitPromos();
    }

    function focusStep(element) {
        element.focus({ preventScroll: true });
        element.scrollIntoView({ behavior: reducedMotion.matches ? 'instant' : 'smooth', block: 'start' });
    }

    const errors = document.getElementById('reservation-errors');
    if (errors) focusStep(errors);

    function showError(message) {
        if (!clientError) return;
        if (message) {
            clientError.textContent = message;
            clientError.classList.remove('hidden');
            focusStep(clientError);
        } else {
            clientError.textContent = '';
            clientError.classList.add('hidden');
        }
    }

    function updateStepView(step) {
        const previous = currentStep;
        currentStep = step;
        showError('');

        document.querySelectorAll('[data-step-panel]').forEach(function (panel) {
            const panelStep = Number(panel.getAttribute('data-step-panel'));
            panel.classList.toggle('hidden', panelStep !== currentStep);
            if (panelStep === currentStep && previous !== step) {
                panel.dataset.direction = step > previous ? 'forward' : 'back';
            }
        });

        document.querySelectorAll('[data-progress-step]').forEach(function (btn) {
            const btnStep = Number(btn.getAttribute('data-progress-step'));
            const active = currentStep >= btnStep;
            if (btnStep === currentStep) btn.setAttribute('aria-current', 'step');
            else btn.removeAttribute('aria-current');
            // Langkah yang belum dicapai dan Step 6 (Tiket) sebelum tiket
            // terbentuk terkunci: tidak bisa diklik untuk melompat.
            const locked = btnStep > maxReachedStep || btnStep >= 6;
            btn.disabled = locked;
            if (locked) {
                btn.setAttribute('aria-disabled', 'true');
            } else {
                btn.removeAttribute('aria-disabled');
            }
            btn.classList.toggle('opacity-60', locked);
            btn.classList.toggle('cursor-not-allowed', locked);
            btn.classList.toggle('cursor-pointer', !locked);
            btn.classList.toggle('border-primary', active);
            btn.classList.toggle('bg-primary', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('border-line', !active);
            btn.classList.toggle('bg-white', !active);
            btn.classList.toggle('text-muted', !active);

            const badge = btn.querySelector('[data-progress-badge]');
            if (badge) {
                badge.classList.toggle('bg-lime', active);
                badge.classList.toggle('text-primary-dark', active);
                badge.classList.toggle('bg-soft', !active);
                badge.classList.toggle('text-ink', !active);
            }
        });

        if (stepEyebrow) stepEyebrow.textContent = 'Langkah ' + currentStep + ' dari 6';
        if (stepHeading) stepHeading.textContent = stepHeadings[currentStep] || '';

        if (prevBtn) prevBtn.classList.toggle('invisible', currentStep <= 1);
        if (nextBtnWrap) nextBtnWrap.classList.toggle('hidden', currentStep >= 5);
        if (submitBtnWrap) submitBtnWrap.classList.toggle('hidden', currentStep < 5);
        if (nextBtnLabel) nextBtnLabel.textContent = 'Lanjut';
        if (stepHeading && previous !== currentStep) focusStep(stepHeading);
    }

    function updateSummary() {
        const dateVal = dateInput ? dateInput.value : '';
        const timeVal = (timeInput ? timeInput.value : '').replace(':', '.');
        const guestsVal = Number(guestsInput ? guestsInput.value : 1);

        if (summaryDatetime) {
            // Placeholder netral sampai pembeli benar-benar mengklik jam
            // kunjungan (issue #104), bukan jadwal yang terisi sendiri.
            summaryDatetime.textContent = timeVal
                ? (formatDate(dateVal) || 'Pilih tanggal') + ' · ' + timeVal
                : 'Belum dipilih';
        }
        if (summaryGuests) {
            summaryGuests.textContent = guestsVal + ' tamu';
        }
        if (largeGroupNotice) {
            largeGroupNotice.classList.toggle('hidden', guestsVal < 10);
        }
        applyVisitPromos();
    }

    function bindSlotButtons() {
        if (!slotGrid) return;
        slotGrid.querySelectorAll('[data-slot-time]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const chosenTime = btn.getAttribute('data-slot-time');
                if (timeInput) timeInput.value = chosenTime;

                slotGrid.querySelectorAll('[data-slot-time]').forEach(function (other) {
                    const selected = other.getAttribute('data-slot-time') === chosenTime;
                    other.classList.toggle('border-primary', selected);
                    other.classList.toggle('bg-sky/30', selected);
                    other.classList.toggle('border-line', !selected);
                    other.classList.toggle('bg-white', !selected);
                });

                updateSummary();
                if (btn.getAttribute('data-slot-available') === '0') {
                    refreshSlots();
                } else {
                    // Batalkan permintaan alternatif lama bila sebelumnya sempat memilih slot penuh.
                    ++slotsRequestSeq;
                    if (slotsLoading) slotsLoading.classList.add('hidden');
                    slotGrid.removeAttribute('aria-busy');
                    showError('');
                    renderAlternatives(false, []);
                }
            });
        });
    }

    function renderAlternatives(isFull, alternatives, isElapsedEmpty, isClosed) {
        if (!alternativesContainer || !alternativesList) return;
        const hasAlternatives = Array.isArray(alternatives) && alternatives.length > 0;
        const shouldShow = Boolean(isFull) || (Boolean(isElapsedEmpty) && hasAlternatives);
        alternativesContainer.classList.toggle('hidden', !shouldShow);
        if (!shouldShow) return;

        if (alternativesHeading) {
            alternativesHeading.textContent = isElapsedEmpty
                ? 'Slot hari ini sudah lewat — pilih jadwal berikutnya'
                : (isClosed ? 'Cabang tutup, ini pilihan lain' : 'Slot penuh — alternatif untukmu');
        }

        alternativesList.innerHTML = '';
        if (!hasAlternatives) {
            const p = document.createElement('p');
            p.className = 'text-[12px] text-ink';
            p.textContent = isClosed
                ? 'Silakan pilih jadwal atau cabang lain.'
                : 'Slot yang dipilih tidak mencukupi untuk jumlah tamu saat ini. Silakan pilih jam lain yang tersedia atau hubungi admin cabang untuk penyesuaian rombongan.';
            alternativesList.appendChild(p);
            return;
        }

        alternatives.forEach(function (alt) {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-3 rounded-2xl bg-white p-3.5';

            const info = document.createElement('div');
            const title = document.createElement('strong');
            title.className = 'block text-[14px] text-ink';
            title.textContent = alt.title || 'Alternatif tersedia';
            const meta = document.createElement('small');
            meta.className = 'block text-[13px] text-muted';
            const datePart = alt.date ? formatDate(alt.date) + ' · ' : '';
            meta.textContent = (alt.branch_name || '') + ' · ' + datePart + (alt.label || alt.time || '') + ' · tersisa ' + (alt.remaining ?? 0) + ' kursi';
            info.appendChild(title);
            info.appendChild(meta);

            const pickBtn = document.createElement('button');
            pickBtn.type = 'button';
            pickBtn.className = 'min-h-11 shrink-0 px-5 rounded-full bg-primary text-white text-[13px] font-bold cursor-pointer';
            pickBtn.textContent = 'Pilih';
            pickBtn.addEventListener('click', function () {
                if (alt.branch_id) {
                    selectBranch(alt.branch_id, alt.branch_name);
                }
                if (alt.date && dateInput) dateInput.value = alt.date;
                document.dispatchEvent(new CustomEvent('reservation:date'));
                if (alt.time && timeInput) timeInput.value = alt.time;
                showError('');
                updateSummary();
                refreshSlots();
            });

            row.appendChild(info);
            row.appendChild(pickBtn);
            alternativesList.appendChild(row);
        });
    }

    let slotsRequestSeq = 0;

    function refreshSlots() {
        if (!branchInput || !dateInput || !guestsInput || !slotGrid) return;
        const branchId = branchInput.value;
        const dateVal = dateInput.value;
        const guestsVal = guestsInput.value;
        const selectedTime = timeInput ? timeInput.value : '';

        if (!branchId || !dateVal) return;

        const requestSeq = ++slotsRequestSeq;
        if (slotsLoading) slotsLoading.classList.remove('hidden');
        slotGrid.setAttribute('aria-busy', 'true');
        if (slotsEmptyMessage && !slotGrid.childElementCount) {
            slotsEmptyMessage.textContent = 'Mencari jam kunjungan yang tersedia…';
        }

        const params = new URLSearchParams({
            branch_id: branchId,
            date: dateVal,
            guests: guestsVal,
            selected_time: selectedTime,
        });

        fetch(slotsEndpoint + '?' + params.toString(), {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (data) {
                if (requestSeq !== slotsRequestSeq) return;
                if (!data || !Array.isArray(data.slots)) throw new Error();

                if (data.slots.length === 0) {
                    slotGrid.innerHTML = '';
                    slotGrid.classList.add('hidden');
                    if (slotsEmptyMessage) {
                        slotsEmptyMessage.textContent = 'Belum ada slot tersedia untuk tanggal ini. Silakan pilih tanggal atau cabang lain.';
                        slotsEmptyMessage.classList.remove('hidden');
                    }
                    if (timeInput) timeInput.value = '';
                    updateSummary();
                    const upcomingAlternatives = Array.isArray(data.alternatives) ? data.alternatives : [];
                    renderAlternatives(false, upcomingAlternatives, true);
                    return;
                }

                // Jam kunjungan tidak pernah dipilihkan otomatis (issue #104):
                // daftar slot hanya dimuat, pembeli wajib mengklik salah satu
                // tombol jam. Jam lama yang tidak ada lagi di daftar (mis.
                // setelah ganti cabang/tanggal) dibersihkan, bukan diganti
                // diam-diam ke slot lain.
                let activeSlot = selectedTime
                    ? (data.slots.find(function (slot) { return slot.time === selectedTime; }) || null)
                    : null;
                if (selectedTime && !activeSlot && timeInput) {
                    timeInput.value = '';
                    updateSummary();
                }

                const activeTime = timeInput ? timeInput.value : '';

                if (slotsEmptyMessage) slotsEmptyMessage.classList.add('hidden');
                slotGrid.classList.remove('hidden');
                slotGrid.innerHTML = '';
                data.slots.forEach(function (slot) {
                    const isSelected = activeTime === slot.time;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('data-slot-time', slot.time);
                    btn.setAttribute('data-slot-available', slot.is_available ? '1' : '0');
                    btn.setAttribute('data-slot-closed', slot.is_closed ? '1' : '0');
                    btn.className = 'slot-choice-btn p-3.5 rounded-[5px] border text-left transition-colors cursor-pointer ' +
                        (isSelected ? 'border-primary bg-sky/30' : 'border-line bg-white hover:border-primary/50');

                    const strong = document.createElement('strong');
                    strong.className = 'block text-[15px] font-bold text-ink';
                    strong.textContent = slot.label;

                    const small = document.createElement('small');
                    small.className = 'block text-[12px] text-muted mt-0.5';
                    small.textContent = slot.is_closed ? 'Tutup' : slot.density + ' · tersisa ' + slot.remaining + ' kursi';

                    const bar = document.createElement('span');
                    bar.className = 'block size-2 rounded-full mt-2 ' + (slot.is_available ? 'bg-primary' : 'bg-red');

                    btn.appendChild(strong);
                    btn.appendChild(small);
                    btn.appendChild(bar);
                    slotGrid.appendChild(btn);
                });

                bindSlotButtons();
                // Alternatif ditampilkan untuk jam pilihan pembeli yang penuh,
                // atau bila seluruh slot pada tanggal ini penuh (is_full dari
                // server) agar pembeli tetap punya jalan keluar (PR #99).
                const effectiveIsFull = activeSlot ? !activeSlot.is_available : Boolean(data.is_full);
                renderAlternatives(effectiveIsFull, effectiveIsFull ? (data.alternatives || []) : [], false,
                    activeSlot ? activeSlot.is_closed : data.slots.every(function (slot) { return slot.is_closed; }));
            })
            .catch(function () {
                if (requestSeq !== slotsRequestSeq) return;
                slotGrid.replaceChildren();
                slotsEmptyMessage?.classList.add('hidden');
                if (timeInput) timeInput.value = '';
                updateSummary();
                showError('Kuota belum bisa dimuat. Coba pilih ulang tanggal kunjungan.');
            })
            .finally(function () {
                if (requestSeq === slotsRequestSeq && slotsLoading) {
                    slotsLoading.classList.add('hidden');
                    slotGrid.removeAttribute('aria-busy');
                }
            });
    }

    // Ketukan beruntun pada jumlah tamu cukup memicu satu pemeriksaan kuota.
    let slotsTimer;
    function refreshSlotsSoon() {
        if (branchInput?.value && dateInput?.value) slotGrid?.setAttribute('aria-busy', 'true');
        clearTimeout(slotsTimer);
        slotsTimer = setTimeout(refreshSlots, 300);
    }

    function selectBranch(branchId, fallbackName) {
        const id = String(branchId);
        if (branchInput) branchInput.value = id;

        let matchedBtn = null;
        document.querySelectorAll('[data-branch-choice]').forEach(function (other) {
            const selected = other.getAttribute('data-branch-choice') === id;
            if (selected) matchedBtn = other;
            other.classList.toggle('border-primary', selected);
            other.classList.toggle('bg-sky/30', selected);
            other.classList.toggle('border-line', !selected);
            other.classList.toggle('bg-white', !selected);
            other.setAttribute('aria-pressed', selected ? 'true' : 'false');
            const radioDot = other.querySelector('[data-branch-radio-dot]');
            if (radioDot) radioDot.classList.toggle('hidden', !selected);
        });

        const name = matchedBtn ? matchedBtn.getAttribute('data-branch-name') : fallbackName;
        const address = matchedBtn ? matchedBtn.getAttribute('data-branch-address') : null;
        if (summaryBranchName && name) summaryBranchName.textContent = name;
        if (summaryBranchAddress && address !== null) summaryBranchAddress.textContent = address;
        renderPreorderCatalog(id, name);
    }

    document.querySelectorAll('[data-branch-choice]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = btn.getAttribute('data-branch-choice');
            // Ganti cabang membatalkan jam yang sudah dipilih: daftar slot
            // cabang baru dimuat tanpa mengaktifkan jam apa pun (issue #104).
            if (branchInput && branchInput.value !== id && timeInput) {
                timeInput.value = '';
                updateSummary();
            }
            selectBranch(id);
            refreshSlots();
        });
    });

    const minusBtn = document.getElementById('btn-guests-minus');
    const plusBtn = document.getElementById('btn-guests-plus');

    if (minusBtn) {
        minusBtn.addEventListener('click', function () {
            const nextVal = Math.max(1, Number(guestsInput.value || 1) - 1);
            guestsInput.value = String(nextVal);
            if (guestsDisplay) guestsDisplay.textContent = nextVal + ' orang';
            updateSummary();
            refreshSlotsSoon();
        });
    }

    if (plusBtn) {
        plusBtn.addEventListener('click', function () {
            const nextVal = Math.min(200, Number(guestsInput.value || 1) + 1);
            guestsInput.value = String(nextVal);
            if (guestsDisplay) guestsDisplay.textContent = nextVal + ' orang';
            updateSummary();
            refreshSlotsSoon();
        });
    }

    if (dateInput) {
        dateInput.addEventListener('change', function () {
            // Ganti tanggal membatalkan jam yang sudah dipilih; slot tanggal
            // baru dimuat tanpa jam aktif sampai pembeli mengkliknya lagi.
            if (timeInput) timeInput.value = '';
            updateSummary();
            refreshSlots();
        });
    }

    const preorderSearchInput = document.getElementById('preorder-menu-search');
    const preorderCategoryChips = document.getElementById('preorder-category-filter');
    let preorderCategory = '';

    function filterPreorderRows() {
        if (!preorderMenuList) return;
        const term = (preorderSearchInput ? preorderSearchInput.value : '').toLowerCase().trim();
        const cat = preorderCategory;

        const rows = preorderMenuList.querySelectorAll('[data-preorder-item-row]');
        let matches = 0;
        const shownGroups = new Set();
        rows.forEach(function (row) {
            const name = (row.getAttribute('data-menu-name') || '').toLowerCase();
            const rowCat = row.getAttribute('data-menu-category') || '';
            const visible = !row.hasAttribute('data-expired') && (!term || name.includes(term)) && (!cat || rowCat === cat);
            row.classList.toggle('hidden', !visible);
            if (visible) {
                matches++;
                shownGroups.add(rowCat);
            }
        });
        preorderMenuList.querySelectorAll('[data-preorder-group]').forEach(function (group) {
            group.classList.toggle('hidden', !shownGroups.has(group.getAttribute('data-preorder-group')));
        });
        document.getElementById('preorder-no-results').classList.toggle('hidden', rows.length === 0 || matches > 0);
    }

    if (preorderSearchInput) preorderSearchInput.addEventListener('input', filterPreorderRows);

    function setPreorderCategory(category) {
        preorderCategory = category;
        preorderCategoryChips.querySelectorAll('button').forEach(function (chip) {
            chip.setAttribute('aria-pressed', String(chip.dataset.preorderCategory === category));
        });
        filterPreorderRows();
    }

    preorderCategoryChips.addEventListener('click', function (event) {
        const chip = event.target.closest('button');
        if (chip) setPreorderCategory(chip.dataset.preorderCategory);
    });
    setPreorderCategory('');

    document.getElementById('preorder-reset-search').addEventListener('click', () => {
        preorderSearchInput.value = '';
        setPreorderCategory('');
        preorderSearchInput.focus();
    });

    const paymentScheme = document.getElementById('input-payment-scheme');
    let preorderScheme = currentPathway() === 'outlet' ? 'dp' : paymentScheme.value;
    paymentScheme.addEventListener('change', () => {
        if (currentPathway() === 'preorder') preorderScheme = paymentScheme.value;
    });

    document.querySelectorAll('input[name="preorder_pathway"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            const isPreorder = radio.value === 'preorder';
            if (preorderCatalogPanel) preorderCatalogPanel.classList.toggle('hidden', !isPreorder);
            if (summaryPathway) {
                summaryPathway.textContent = isPreorder ? 'Pre-Order Menu' : 'Order Langsung di Outlet';
            }

            for (const option of paymentScheme.options) {
                option.disabled = option.value === 'outlet'
                    ? isPreorder && paymentScheme.dataset.dpRequired === '1'
                    : !isPreorder;
            }
            paymentScheme.value = isPreorder ? preorderScheme : 'outlet';
            document.getElementById('outlet-guidance').hidden = isPreorder;
            document.getElementById('preorder-guidance').hidden = !isPreorder;

            recalculatePreorderSummary();

            document.querySelectorAll('[data-pathway-card]').forEach(function (card) {
                const active = card.getAttribute('data-pathway-card') === radio.value;
                card.classList.toggle('border-primary', active);
                card.classList.toggle('bg-sky/30', active);
                card.classList.toggle('border-line', !active);
                card.classList.toggle('bg-white', !active);
            });
        });
    });

    function validateStep(step) {
        if (step === 1 && (!branchInput || !branchInput.value)) {
            showError('Silakan pilih cabang tujuan terlebih dahulu.');
            return false;
        }
        if (step === 2) {
            if (!dateInput || !dateInput.value) {
                showError('Tanggal kunjungan wajib diisi.');
                return false;
            }
            if (slotGrid?.hasAttribute('aria-busy')) {
                showError('Tunggu sebentar, kuota sedang diperiksa.');
                return false;
            }
            const availableSlotsCount = slotGrid ? slotGrid.querySelectorAll('[data-slot-time]').length : 0;
            if (availableSlotsCount === 0) {
                showError('Belum ada slot tersedia untuk tanggal ini. Silakan pilih tanggal atau cabang lain.');
                return false;
            }
            if (!timeInput || !timeInput.value) {
                showError('Silakan pilih jam kunjungan.');
                return false;
            }
            const selectedSlotBtn = slotGrid.querySelector('[data-slot-time="' + timeInput.value + '"]');
            if (!selectedSlotBtn) {
                showError('Silakan pilih jam kunjungan yang tersedia.');
                return false;
            }
            if (selectedSlotBtn.getAttribute('data-slot-available') === '0') {
                showError(selectedSlotBtn.getAttribute('data-slot-closed') === '1'
                    ? 'Cabang tutup pada jadwal itu. Silakan pilih jadwal atau cabang lain.'
                    : 'Slot jam yang dipilih sudah penuh atau sisa kuota tidak mencukupi. Silakan pilih jam atau cabang lain yang tersedia.');
                return false;
            }
        }
        if (step === 3) {
            const pathway = currentPathway();
            if (pathway === '') {
                showError('Silakan pilih jalur menu terlebih dahulu: Pre-Order Menu atau Order Langsung di Outlet.');
                return false;
            }
            if (pathway === 'preorder') {
                const branchMenus = menusByBranch[String(currentPreorderBranchId)] || [];
                if (branchMenus.length > 0) {
                    const selectedQty = branchMenus.reduce(function (sum, menu) {
                        return sum + orderUnits(menu).reduce((count, unit) => count + quantityOf(unit.key), 0);
                    }, 0);
                    if (selectedQty <= 0) {
                        showError('Pilih minimal 1 menu untuk pre-order, atau pilih opsi Order Langsung di Outlet.');
                        return false;
                    }
                }
            }
        }
        return true;
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', function () {
            if (currentStep > 1) {
                updateStepView(currentStep - 1);
            }
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function () {
            if (!validateStep(currentStep)) return;
            if (currentStep < 5) {
                // Satu-satunya jalan membuka langkah berikutnya: tombol
                // "Lanjut" yang lolos validasi langkah saat ini.
                maxReachedStep = Math.max(maxReachedStep, currentStep + 1);
                updateStepView(currentStep + 1);
            }
        });
    }

    document.querySelectorAll('[data-progress-step]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetStep = Number(btn.getAttribute('data-progress-step'));
            // Card stepper hanya boleh menuju langkah yang sudah pernah
            // dicapai; langkah di atas maxReachedStep terkunci (tombolnya
            // juga disabled, ini penjaga kedua).
            if (targetStep < 1 || targetStep > 5 || targetStep > maxReachedStep) {
                return;
            }
            // Maju kembali ke langkah yang sudah dibuka tetap memvalidasi
            // ulang langkah antara, mis. setelah pembeli mengubah cabang
            // atau tanggal sehingga jam terpilih batal.
            if (targetStep > currentStep) {
                for (let step = currentStep; step < targetStep; step++) {
                    if (!validateStep(step)) return;
                }
            }
            updateStepView(targetStep);
        });
    });

    // Satu klik satu reservasi. Kuota diperiksa sekali lagi sebelum dikirim, supaya jam yang
    // keburu penuh ketahuan di sini dan isian pembeli tidak hilang.
    const submitBtn = document.getElementById('btn-submit-reservation');
    const submitLabel = submitBtn?.querySelector('span');
    const submitText = submitLabel?.textContent;
    let submitting = false;

    function setSubmitting(value) {
        submitting = value;
        if (!submitBtn) return;
        submitBtn.disabled = value;
        submitBtn.classList.toggle('opacity-60', value);
        submitLabel.textContent = value ? 'Mengirim…' : submitText;
    }

    async function chosenSlotIsOpen() {
        const params = new URLSearchParams({
            branch_id: branchInput.value,
            date: dateInput.value,
            guests: guestsInput.value,
            selected_time: timeInput.value,
        });
        try {
            const response = await fetch(slotsEndpoint + '?' + params, {
                headers: { 'Accept': 'application/json' },
                signal: AbortSignal.timeout?.(5000),
            });
            const data = response.ok ? await response.json() : null;
            const slot = data?.slots?.find(item => item.time === timeInput.value);
            return !data || Boolean(slot?.is_available);
        } catch {
            // Server tetap memeriksa kuota saat menyimpan.
            return true;
        }
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (submitting) return;
        // Enter di langkah awal berarti lanjut, bukan mengirim.
        if (currentStep < 5) {
            nextBtn?.click();
            return;
        }
        setSubmitting(true);

        if (await chosenSlotIsOpen()) {
            form.submit();
            return;
        }

        setSubmitting(false);
        updateStepView(2);
        refreshSlots();
        showError('Jam ' + timeInput.value.replace(':', '.') + ' baru saja penuh. Pilih jam lain, isianmu yang lain tetap tersimpan.');
    });

    // Tombol kembali di browser memunculkan halaman lama dengan tombol yang masih terkunci.
    window.addEventListener('pageshow', event => { if (event.persisted) setSubmitting(false); });

    bindSlotButtons();
    bindPreorderRowButtons();
    updateSummary();
    updateStepView(currentStep);
    if (Array.isArray(initialAlternatives) && initialAlternatives.length > 0) {
        renderAlternatives(false, initialAlternatives, true);
    } else if (errors && currentStep === 2 && timeInput?.value) {
        // Ditolak server karena penuh: tampilkan pilihan jam dan cabang lain.
        refreshSlots();
    }
});
</script>
