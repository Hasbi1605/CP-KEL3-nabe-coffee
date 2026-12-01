<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('reservation-form');
    if (!form) return;

    const slotsEndpoint = @json($slotsEndpoint);
    const stepHeadings = @json($stepHeadings);
    let currentStep = @json($initialStep);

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
    const alternativesList = document.getElementById('slot-alternatives-list');

    const stepEyebrow = document.getElementById('step-eyebrow');
    const stepHeading = document.getElementById('step-heading');
    const prevBtn = document.getElementById('btn-step-prev');
    const nextBtn = document.getElementById('btn-step-next');
    const nextBtnLabel = document.getElementById('btn-step-next-label');
    const submitBtn = document.getElementById('btn-submit-reservation');
    const clientError = document.getElementById('client-step-error');

    const summaryBranchName = document.getElementById('summary-branch-name');
    const summaryBranchAddress = document.getElementById('summary-branch-address');
    const summaryDatetime = document.getElementById('summary-datetime');
    const summaryGuests = document.getElementById('summary-guests');
    const summaryPathway = document.getElementById('summary-pathway');
    const preorderPlaceholder = document.getElementById('preorder-placeholder');

    function showError(message) {
        if (!clientError) return;
        if (message) {
            clientError.textContent = message;
            clientError.classList.remove('hidden');
        } else {
            clientError.textContent = '';
            clientError.classList.add('hidden');
        }
    }

    function updateStepView(step) {
        currentStep = step;
        showError('');

        document.querySelectorAll('[data-step-panel]').forEach(function (panel) {
            const panelStep = Number(panel.getAttribute('data-step-panel'));
            panel.classList.toggle('hidden', panelStep !== currentStep);
        });

        document.querySelectorAll('[data-progress-step]').forEach(function (btn) {
            const btnStep = Number(btn.getAttribute('data-progress-step'));
            const active = currentStep >= btnStep;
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

        if (stepEyebrow) stepEyebrow.textContent = 'LANGKAH ' + currentStep + ' DARI 6';
        if (stepHeading) stepHeading.textContent = stepHeadings[currentStep] || '';

        if (prevBtn) prevBtn.classList.toggle('invisible', currentStep <= 1);
        if (nextBtn) nextBtn.classList.toggle('hidden', currentStep >= 5);
        if (submitBtn) submitBtn.classList.toggle('hidden', currentStep < 5);
        if (nextBtnLabel) nextBtnLabel.textContent = currentStep === 3 ? 'Lanjut / lewati' : 'Lanjut';
    }

    function updateSummary() {
        const dateVal = dateInput ? dateInput.value : '';
        const timeVal = (timeInput ? timeInput.value : '').replace(':', '.');
        const guestsVal = Number(guestsInput ? guestsInput.value : 1);

        if (summaryDatetime) {
            summaryDatetime.textContent = (dateVal || 'Pilih tanggal') + ' · ' + (timeVal || 'Pilih jam');
        }
        if (summaryGuests) {
            summaryGuests.textContent = guestsVal + ' tamu';
        }
        if (largeGroupNotice) {
            largeGroupNotice.classList.toggle('hidden', guestsVal < 10);
        }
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
                refreshSlots();
            });
        });
    }

    function renderAlternatives(isFull, alternatives) {
        if (!alternativesContainer || !alternativesList) return;
        alternativesContainer.classList.toggle('hidden', !isFull);
        if (!isFull) return;

        alternativesList.innerHTML = '';
        if (!Array.isArray(alternatives) || alternatives.length === 0) {
            const p = document.createElement('p');
            p.className = 'text-[12px] text-ink';
            p.textContent = 'Slot yang dipilih tidak mencukupi untuk jumlah tamu saat ini. Silakan pilih jam lain yang tersedia atau hubungi admin cabang untuk penyesuaian rombongan.';
            alternativesList.appendChild(p);
            return;
        }

        alternatives.forEach(function (alt) {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-3 rounded-[5px] border border-line bg-white p-3';

            const info = document.createElement('div');
            const title = document.createElement('strong');
            title.className = 'block text-[13px] text-ink';
            title.textContent = alt.title || 'Alternatif tersedia';
            const meta = document.createElement('small');
            meta.className = 'block text-[11px] text-muted';
            meta.textContent = (alt.branch_name || '') + ' · ' + (alt.label || alt.time || '') + ' · tersisa ' + (alt.remaining ?? 0) + ' kursi';
            info.appendChild(title);
            info.appendChild(meta);

            const pickBtn = document.createElement('button');
            pickBtn.type = 'button';
            pickBtn.className = 'px-3 py-1.5 rounded-[4px] bg-primary text-white text-[11px] font-bold cursor-pointer';
            pickBtn.textContent = 'Pilih';
            pickBtn.addEventListener('click', function () {
                if (alt.branch_id) {
                    selectBranch(alt.branch_id, alt.branch_name);
                }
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

    function refreshSlots() {
        if (!branchInput || !dateInput || !guestsInput || !slotGrid) return;
        const branchId = branchInput.value;
        const dateVal = dateInput.value;
        const guestsVal = guestsInput.value;
        const selectedTime = timeInput ? timeInput.value : '';

        if (!branchId || !dateVal) return;

        if (slotsLoading) slotsLoading.classList.remove('hidden');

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
                if (!data || !Array.isArray(data.slots)) return;

                if (data.slots.length === 0) {
                    slotGrid.innerHTML = '';
                    slotGrid.classList.add('hidden');
                    if (slotsEmptyMessage) slotsEmptyMessage.classList.remove('hidden');
                    if (timeInput) timeInput.value = '';
                    updateSummary();
                    renderAlternatives(false, []);
                    return;
                }

                if (slotsEmptyMessage) slotsEmptyMessage.classList.add('hidden');
                slotGrid.classList.remove('hidden');
                slotGrid.innerHTML = '';
                data.slots.forEach(function (slot) {
                    const isSelected = (timeInput && timeInput.value === slot.time);
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('data-slot-time', slot.time);
                    btn.setAttribute('data-slot-available', slot.is_available ? '1' : '0');
                    btn.className = 'slot-choice-btn p-3.5 rounded-[5px] border text-left transition-colors cursor-pointer ' +
                        (isSelected ? 'border-primary bg-sky/30' : 'border-line bg-white hover:border-primary/50');

                    const strong = document.createElement('strong');
                    strong.className = 'block text-[15px] font-bold text-ink';
                    strong.textContent = slot.label;

                    const small = document.createElement('small');
                    small.className = 'block text-[11px] text-muted mt-0.5';
                    small.textContent = slot.density + ' · tersisa ' + slot.remaining + ' kursi';

                    const bar = document.createElement('span');
                    bar.className = 'block h-1.5 w-full rounded-full mt-2 ' + (slot.is_available ? 'bg-primary' : 'bg-red');

                    btn.appendChild(strong);
                    btn.appendChild(small);
                    btn.appendChild(bar);
                    slotGrid.appendChild(btn);
                });

                bindSlotButtons();
                renderAlternatives(Boolean(data.is_full), data.alternatives || []);
            })
            .finally(function () {
                if (slotsLoading) slotsLoading.classList.add('hidden');
            });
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
            const radio = other.querySelector('[data-branch-radio]');
            if (radio) radio.textContent = selected ? '◉' : '○';
        });

        const name = matchedBtn ? matchedBtn.getAttribute('data-branch-name') : fallbackName;
        const address = matchedBtn ? matchedBtn.getAttribute('data-branch-address') : null;
        if (summaryBranchName && name) summaryBranchName.textContent = name;
        if (summaryBranchAddress && address !== null) summaryBranchAddress.textContent = address;
    }

    document.querySelectorAll('[data-branch-choice]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = btn.getAttribute('data-branch-choice');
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
            refreshSlots();
        });
    }

    if (plusBtn) {
        plusBtn.addEventListener('click', function () {
            const nextVal = Math.min(200, Number(guestsInput.value || 1) + 1);
            guestsInput.value = String(nextVal);
            if (guestsDisplay) guestsDisplay.textContent = nextVal + ' orang';
            updateSummary();
            refreshSlots();
        });
    }

    if (dateInput) {
        dateInput.addEventListener('change', function () {
            updateSummary();
            refreshSlots();
        });
    }

    document.querySelectorAll('input[name="preorder_pathway"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            const isPreorder = radio.value === 'preorder';
            if (preorderPlaceholder) preorderPlaceholder.classList.toggle('hidden', !isPreorder);
            if (summaryPathway) {
                summaryPathway.textContent = isPreorder ? 'Pre-Order Menu (5.1)' : 'Order Langsung di Outlet';
            }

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
                showError('Slot jam yang dipilih sudah penuh atau sisa kuota tidak mencukupi. Silakan pilih jam atau cabang lain yang tersedia.');
                return false;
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
                updateStepView(currentStep + 1);
            }
        });
    }

    document.querySelectorAll('[data-progress-step]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetStep = Number(btn.getAttribute('data-progress-step'));
            if (targetStep >= 1 && targetStep <= 5) {
                if (targetStep > currentStep && !validateStep(currentStep)) return;
                updateStepView(targetStep);
            }
        });
    });

    bindSlotButtons();
    updateSummary();
});
</script>
