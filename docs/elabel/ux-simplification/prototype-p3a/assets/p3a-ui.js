/*
 * Kontroler antarmuka bersama untuk Variasi A (Satu Halaman) & Variasi B (Wizard 3 Langkah).
 * Memastikan bahasa, data, aturan validasi, dan perilaku simulasi 100% setara.
 * P3A.1: pembatalan timer simpan & snapshot validasi, lampiran sintetis saja, header mobile ringkas.
 */
(function (global) {
    'use strict';

    const DATA = global.P3A_DATA;
    const ENGINE = global.P3A_ENGINE;

    function initPrototype() {
        const root = document.querySelector('[data-p3a-mode]');
        if (!root) return;

        const mode = root.getAttribute('data-p3a-mode'); // 'single' | 'wizard'
        let state = ENGINE.createInitialState(DATA.units[0].id, DATA.roles[0].id);
        let currentStep = 1;
        let lastErrors = [];
        let pendingSubmitTimer = null;
        let submitEpoch = 0;

        // Elemen header & kontrol simulasi
        const settingsToggleBtn = document.getElementById('btnToggleSettings');
        const settingsDrawer = document.getElementById('simSettingsDrawer');
        const unitSelect = document.getElementById('simUnitSelect');
        const roleSelect = document.getElementById('simRoleSelect');
        const unitBadgeEl = document.getElementById('activeUnitBadge');
        const unitNameEl = document.getElementById('activeUnitName');
        const resetBtn = document.getElementById('btnResetSim');
        const leaveBtn = document.getElementById('btnSimLeave');
        const confirmDialog = document.getElementById('sipatConfirmDialog');

        // Elemen formulir
        const form = document.getElementById('p3aRegisterForm');
        const errorSummary = document.getElementById('formErrorSummary');
        const errorSummaryList = document.getElementById('formErrorList');
        const statusNotice = document.getElementById('formStatusNotice');
        const typeSelect = document.getElementById('archiveTypeSelect');
        const nomorInput = document.getElementById('archiveNomorDokumen');
        const tahunInput = document.getElementById('archiveTahunDokumen');
        const namaInput = document.getElementById('archiveNamaDokumen');
        const metaContainer = document.getElementById('dynamicMetadataFields');
        const metaEmptyMsg = document.getElementById('dynamicMetadataEmpty');

        // Penyimpanan fisik
        const physicalSection = document.getElementById('archivePhysicalStorageSection');
        const electronicInfoBox = document.getElementById('electronicNoBoxNotice');
        const filterRoom = document.getElementById('archiveFilterRoom');
        const filterRack = document.getElementById('archiveFilterRack');
        const filterShelf = document.getElementById('archiveFilterShelf');
        const resetFilterBtn = document.getElementById('btnResetLocationFilter');
        const simulateLostFolderBtn = document.getElementById('btnSimulateLostFolder');
        const boxSelect = document.getElementById('archiveBoxSelect');
        const folderSelect = document.getElementById('archiveFolderSelect');
        const boxEmptyNotice = document.getElementById('archiveBoxEmptyNotice');
        const boxEmptyText = document.getElementById('archiveBoxEmptyText');
        const emptyResetFilterBtn = document.getElementById('btnEmptyResetFilter');
        const openBoxesHint = document.getElementById('openBoxesPrereqHint');
        const lostFolderGate = document.getElementById('archiveLostFolderGate');
        const lostFolderCheckbox = document.getElementById('confirmContinueWithoutLostFolder');
        const locationPreviewText = document.getElementById('archiveSelectedLocationText');

        // Berkas sintetis & Akses
        const mockFileSelect = document.getElementById('archiveMockFileSelect');
        const fileReqMark = document.getElementById('archiveFileReqMark');
        const fileOptLabel = document.getElementById('archiveFileOptLabel');
        const fileHelpText = document.getElementById('help-archive-file');
        const clearFileBtn = document.getElementById('btnClearFile');
        const selectedFileChip = document.getElementById('selectedFileChip');
        const selectedFileLabel = document.getElementById('selectedFileLabel');
        const accessSelect = document.getElementById('archiveAccessLevel');
        const sensitiveNotice = document.getElementById('sensitiveAccessNotice');
        const sensitiveNoticeText = document.getElementById('sensitiveAccessNoticeText');

        // Ringkasan & Hasil
        const summaryTarget = document.getElementById('liveSummaryContent');
        const submitBtn = document.getElementById('btnSubmitSimulation');
        const successPanel = document.getElementById('simSuccessPanel');
        const successRegNo = document.getElementById('simSuccessRegNo');
        const successGuidance = document.getElementById('simSuccessGuidance');
        const successSummary = document.getElementById('simSuccessSummary');
        const successDetailBadge = document.getElementById('simSuccessDetailBadge');
        const nextInputBtn = document.getElementById('btnNextArchiveInput');
        const doubleSubmitNote = document.getElementById('doubleSubmitStatus');

        // Wizard khusus Variasi B
        const stepPanels = {
            1: document.getElementById('wizardStep1'),
            2: document.getElementById('wizardStep2'),
            3: document.getElementById('wizardStep3'),
        };
        const stepButtons = {
            1: document.getElementById('stepBtn1'),
            2: document.getElementById('stepBtn2'),
            3: document.getElementById('stepBtn3'),
        };
        const btnStep1Next = document.getElementById('btnStep1Next');
        const btnStep2Back = document.getElementById('btnStep2Back');
        const btnStep2Next = document.getElementById('btnStep2Next');
        const btnStep3Back = document.getElementById('btnStep3Back');

        function currentUnit() {
            return ENGINE.getUnit(state.unitId);
        }

        function currentRole() {
            return ENGINE.getRole(state.roleId);
        }

        function setSubmittingLock(locked) {
            state.isSubmitting = Boolean(locked);
            if (unitSelect) unitSelect.disabled = locked;
            if (roleSelect) roleSelect.disabled = locked;
            if (form) {
                const controls = form.querySelectorAll('input, select, textarea, button');
                controls.forEach(function (el) {
                    if (locked) {
                        el.setAttribute('data-pre-submit-disabled', el.disabled ? '1' : '0');
                        el.disabled = true;
                    } else if (el.hasAttribute('data-pre-submit-disabled')) {
                        const wasDisabled = el.getAttribute('data-pre-submit-disabled') === '1';
                        el.removeAttribute('data-pre-submit-disabled');
                        el.disabled = wasDisabled;
                    }
                });
            }
            if (submitBtn) {
                submitBtn.disabled = locked;
                submitBtn.textContent = locked ? 'Menyimpan simulasi...' : 'Simpan Simulasi Arsip';
            }
            // Tombol Reset selalu tetap aktif agar dapat membatalkan simulasi yang sedang berlangsung
            if (resetBtn) {
                resetBtn.disabled = false;
            }
        }

        function cancelPendingSubmit() {
            submitEpoch += 1;
            if (pendingSubmitTimer !== null) {
                global.clearTimeout(pendingSubmitTimer);
                pendingSubmitTimer = null;
            }
            setSubmittingLock(false);
        }

        function setStatusNotice(text, tone) {
            if (!statusNotice) return;
            if (!text) {
                statusNotice.className = 'alert-box d-none';
                statusNotice.textContent = '';
                return;
            }
            statusNotice.className = 'alert-box alert-' + (tone || 'info');
            statusNotice.textContent = text;
        }

        function clearErrors() {
            lastErrors = [];
            if (errorSummary) errorSummary.classList.add('d-none');
            if (errorSummaryList) errorSummaryList.innerHTML = '';
            form.querySelectorAll('.is-invalid').forEach(function (el) {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });
            form.querySelectorAll('[data-inline-error]').forEach(function (el) {
                el.textContent = '';
                el.classList.add('d-none');
            });
            if (mode === 'wizard') {
                updateWizardStepper();
            }
        }

        function renderErrors(errors, focusFirst) {
            clearErrors();
            lastErrors = errors || [];
            if (lastErrors.length === 0) return;

            if (mode === 'wizard') {
                const firstErrStep = lastErrors[0].step || 1;
                goToStep(firstErrStep, false, true);
            }

            if (errorSummary && errorSummaryList) {
                errorSummaryList.innerHTML = '';
                lastErrors.forEach(function (err) {
                    const li = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = '#' + err.fieldId;
                    link.textContent = err.message;
                    link.style.color = 'inherit';
                    link.style.fontWeight = '700';
                    link.addEventListener('click', function (ev) {
                        ev.preventDefault();
                        if (state.isSubmitting) return;
                        if (mode === 'wizard' && err.step) {
                            goToStep(err.step, false);
                        }
                        const target = document.getElementById(err.fieldId);
                        if (target) target.focus();
                    });
                    li.appendChild(link);
                    errorSummaryList.appendChild(li);
                });
                errorSummary.classList.remove('d-none');
            }

            lastErrors.forEach(function (err) {
                const field = document.getElementById(err.fieldId);
                if (field) {
                    field.classList.add('is-invalid');
                    field.setAttribute('aria-invalid', 'true');
                }
                const errBox = document.getElementById('err-' + err.fieldId);
                if (errBox) {
                    errBox.textContent = err.message;
                    errBox.classList.remove('d-none');
                }
            });

            if (mode === 'wizard') {
                updateWizardStepper();
            }

            if (focusFirst && lastErrors[0]) {
                const firstField = document.getElementById(lastErrors[0].fieldId);
                if (firstField) {
                    firstField.focus();
                    if (typeof firstField.scrollIntoView === 'function') {
                        firstField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }
            }
        }

        function populateUnitAndRoleControls() {
            if (unitSelect) {
                unitSelect.innerHTML = '';
                DATA.units.forEach(function (u) {
                    const opt = document.createElement('option');
                    opt.value = u.id;
                    opt.textContent = u.kode + ' — ' + u.nama;
                    if (u.id === state.unitId) opt.selected = true;
                    unitSelect.appendChild(opt);
                });
            }
            if (roleSelect) {
                roleSelect.innerHTML = '';
                DATA.roles.forEach(function (r) {
                    const opt = document.createElement('option');
                    opt.value = r.id;
                    opt.textContent = r.label;
                    if (r.id === state.roleId) opt.selected = true;
                    roleSelect.appendChild(opt);
                });
            }
            if (accessSelect) {
                accessSelect.innerHTML = '';
                DATA.accessLevels.forEach(function (a) {
                    const opt = document.createElement('option');
                    opt.value = a.value;
                    opt.textContent = a.label;
                    if (a.value === state.accessLevel) opt.selected = true;
                    accessSelect.appendChild(opt);
                });
            }
            if (mockFileSelect) {
                mockFileSelect.innerHTML = '';
                const emptyOpt = document.createElement('option');
                emptyOpt.value = '';
                emptyOpt.textContent = '-- Tanpa Lampiran Latihan --';
                mockFileSelect.appendChild(emptyOpt);
                DATA.mockFiles.forEach(function (f) {
                    const opt = document.createElement('option');
                    opt.value = f.id;
                    const kindLabel = f.type === 'application/pdf' ? 'PDF' : 'Gambar JPG';
                    opt.textContent = f.name + ' (' + kindLabel + ' · ' + f.sizeLabel + ')';
                    if (state.file && state.file.id === f.id) opt.selected = true;
                    mockFileSelect.appendChild(opt);
                });
            }
        }

        function renderUnitHeader() {
            const unit = currentUnit();
            if (unitBadgeEl) unitBadgeEl.textContent = unit.kode;
            if (unitNameEl) unitNameEl.textContent = unit.nama;
        }

        function populateTypeOptions() {
            const unit = currentUnit();
            if (!typeSelect) return;
            typeSelect.innerHTML = '';
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = '-- Pilih Jenis Arsip --';
            typeSelect.appendChild(emptyOpt);

            unit.types.forEach(function (t) {
                const opt = document.createElement('option');
                opt.value = t.id;
                opt.textContent = t.kode + ' — ' + t.nama;
                if (t.id === state.archiveTypeId) opt.selected = true;
                typeSelect.appendChild(opt);
            });
        }

        function renderMetadataFields() {
            if (!metaContainer) return;
            const unit = currentUnit();
            const type = ENGINE.getType(unit, state.archiveTypeId);
            metaContainer.innerHTML = '';

            if (!type || !type.schemaFields || type.schemaFields.length === 0) {
                if (metaEmptyMsg) metaEmptyMsg.classList.remove('d-none');
                return;
            }
            if (metaEmptyMsg) metaEmptyMsg.classList.add('d-none');

            type.schemaFields.forEach(function (field) {
                const wrap = document.createElement('div');
                wrap.className = field.type === 'textarea' ? 'field-group col-span-2' : 'field-group';

                const fId = 'meta-field-' + field.name;
                const val = state.metadata[field.name];

                if (field.type === 'checkbox') {
                    const lblTop = document.createElement('span');
                    lblTop.className = 'field-label';
                    lblTop.textContent = field.label;
                    wrap.appendChild(lblTop);

                    const row = document.createElement('label');
                    row.className = 'check-row';
                    row.setAttribute('for', fId);

                    const chk = document.createElement('input');
                    chk.id = fId;
                    chk.type = 'checkbox';
                    chk.checked = Boolean(val);
                    chk.addEventListener('change', function () {
                        if (state.isSubmitting) return;
                        state.metadata[field.name] = chk.checked;
                        state.isDirty = true;
                        renderSummary();
                    });

                    const spanTxt = document.createElement('span');
                    spanTxt.textContent = 'Ya, sudah terverifikasi';
                    row.appendChild(chk);
                    row.appendChild(spanTxt);
                    wrap.appendChild(row);
                } else {
                    const label = document.createElement('label');
                    label.className = 'field-label';
                    label.setAttribute('for', fId);
                    label.textContent = field.label + ' ';
                    if (field.required) {
                        const req = document.createElement('span');
                        req.className = 'req-mark';
                        req.textContent = '*';
                        label.appendChild(req);
                    } else {
                        const opt = document.createElement('span');
                        opt.className = 'opt-tag';
                        opt.textContent = '(opsional)';
                        label.appendChild(opt);
                    }
                    wrap.appendChild(label);

                    let input;
                    if (field.type === 'select') {
                        input = document.createElement('select');
                        input.className = 'form-select';
                        const ph = document.createElement('option');
                        ph.value = '';
                        ph.textContent = '-- Pilih ' + field.label + ' --';
                        input.appendChild(ph);
                        (field.options || []).forEach(function (optVal) {
                            const o = document.createElement('option');
                            o.value = optVal;
                            o.textContent = optVal;
                            if (String(val || '') === String(optVal)) o.selected = true;
                            input.appendChild(o);
                        });
                    } else if (field.type === 'textarea') {
                        input = document.createElement('textarea');
                        input.className = 'form-textarea';
                        input.value = val || '';
                        if (field.placeholder) input.placeholder = field.placeholder;
                    } else {
                        input = document.createElement('input');
                        input.className = 'form-input';
                        input.type = field.type === 'date' || field.type === 'number' ? field.type : 'text';
                        input.value = val || '';
                        if (field.placeholder) input.placeholder = field.placeholder;
                    }

                    input.id = fId;
                    if (field.required) input.required = true;
                    const errId = 'err-' + fId;
                    input.setAttribute('aria-describedby', errId);

                    const onUpdate = function () {
                        if (state.isSubmitting) return;
                        state.metadata[field.name] = input.value;
                        state.isDirty = true;
                        renderSummary();
                    };
                    input.addEventListener('input', onUpdate);
                    input.addEventListener('change', onUpdate);
                    wrap.appendChild(input);

                    const errEl = document.createElement('div');
                    errEl.id = errId;
                    errEl.className = 'field-error d-none';
                    errEl.setAttribute('data-inline-error', '1');
                    wrap.appendChild(errEl);
                }

                metaContainer.appendChild(wrap);
            });
        }

        function populateRoomFilter() {
            if (!filterRoom) return;
            const unit = currentUnit();
            filterRoom.innerHTML = '';

            const allOpt = document.createElement('option');
            allOpt.value = '';
            allOpt.textContent = 'Semua lokasi';
            filterRoom.appendChild(allOpt);

            const unplacedOpt = document.createElement('option');
            unplacedOpt.value = '__unplaced__';
            unplacedOpt.textContent = 'Belum ditempatkan di rak';
            filterRoom.appendChild(unplacedOpt);

            unit.rooms.forEach(function (r) {
                const o = document.createElement('option');
                o.value = r.id;
                o.textContent = r.kode + ' — ' + r.nama;
                filterRoom.appendChild(o);
            });
            filterRoom.value = state.filterRoom || '';
            populateRackFilter();
        }

        function populateRackFilter() {
            if (!filterRack) return;
            const unit = currentUnit();
            filterRack.innerHTML = '';

            const allOpt = document.createElement('option');
            allOpt.value = '';
            allOpt.textContent = state.filterRoom === '__unplaced__' ? 'Tidak berlaku' : 'Semua rak';
            filterRack.appendChild(allOpt);

            if (state.filterRoom === '__unplaced__') {
                filterRack.disabled = true;
                state.filterRack = '';
                populateShelfFilter();
                return;
            }

            let racks = [];
            unit.rooms.forEach(function (room) {
                if (!state.filterRoom || room.id === state.filterRoom) {
                    room.racks.forEach(function (rk) {
                        racks.push({ id: rk.id, kode: rk.kode, levels: rk.levels, roomKode: room.kode });
                    });
                }
            });

            racks.forEach(function (rk) {
                const o = document.createElement('option');
                o.value = rk.id;
                o.textContent = state.filterRoom
                    ? (rk.kode + ' (' + rk.levels + ' tingkat)')
                    : (rk.roomKode + ' / ' + rk.kode);
                filterRack.appendChild(o);
            });

            filterRack.disabled = state.medium === 'elektronik';
            const exists = racks.some(function (rk) { return rk.id === state.filterRack; });
            if (!exists) state.filterRack = '';
            filterRack.value = state.filterRack;
            populateShelfFilter();
        }

        function populateShelfFilter() {
            if (!filterShelf) return;
            const unit = currentUnit();
            filterShelf.innerHTML = '';

            const allOpt = document.createElement('option');
            allOpt.value = '';
            allOpt.textContent = 'Semua tingkat';
            filterShelf.appendChild(allOpt);

            let selectedRack = null;
            unit.rooms.forEach(function (r) {
                r.racks.forEach(function (rk) {
                    if (rk.id === state.filterRack) selectedRack = rk;
                });
            });

            if (!selectedRack || state.medium === 'elektronik') {
                filterShelf.disabled = true;
                state.filterShelf = '';
                return;
            }

            for (let i = 1; i <= selectedRack.levels; i++) {
                const o = document.createElement('option');
                o.value = String(i);
                o.textContent = 'Tingkat ' + i;
                filterShelf.appendChild(o);
            }
            filterShelf.disabled = false;
            if (Number(state.filterShelf) > selectedRack.levels) state.filterShelf = '';
            filterShelf.value = state.filterShelf;
        }

        function rebuildFolders() {
            if (!folderSelect) return;
            const unit = currentUnit();
            const box = ENGINE.findBoxInUnit(unit, state.boxId);
            const folders = ENGINE.getAvailableFolders(box, state.hiddenFolderIds);

            folderSelect.innerHTML = '';
            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = '-- Tanpa Map --';
            folderSelect.appendChild(defaultOpt);

            let matched = false;
            folders.forEach(function (f) {
                const o = document.createElement('option');
                o.value = f.id;
                o.textContent = f.label;
                if (f.id === state.folderId) {
                    o.selected = true;
                    matched = true;
                }
                folderSelect.appendChild(o);
            });

            if (!matched) {
                state.folderId = '';
                folderSelect.value = '';
            }

            if (simulateLostFolderBtn) {
                simulateLostFolderBtn.disabled = !state.folderId || state.medium === 'elektronik';
            }
            updateLocationPreview();
        }

        function rebuildBoxes() {
            if (!boxSelect) return;
            const unit = currentUnit();
            const res = ENGINE.filterBoxes(unit, state.archiveTypeId, {
                room: state.filterRoom,
                rack: state.filterRack,
                shelf: state.filterShelf,
            });

            boxSelect.innerHTML = '';
            const ph = document.createElement('option');
            ph.value = '';
            ph.textContent = state.archiveTypeId ? '-- Pilih Box Fisik --' : '-- Pilih Jenis Arsip terlebih dahulu --';
            boxSelect.appendChild(ph);

            let matched = false;
            res.filteredBoxes.forEach(function (b) {
                const o = document.createElement('option');
                o.value = b.id;
                o.textContent = b.nomorBox + ' · ' + b.locationShort;
                if (b.id === state.boxId) {
                    o.selected = true;
                    matched = true;
                }
                boxSelect.appendChild(o);
            });

            if (!matched) {
                state.boxId = '';
                state.folderId = '';
                clearLostFolderGate();
                boxSelect.value = '';
            }

            if (boxEmptyNotice && boxEmptyText) {
                if (state.medium === 'elektronik' || !res.emptyReason || res.emptyReason === 'no_type') {
                    boxEmptyNotice.classList.add('d-none');
                } else if (res.emptyReason === 'no_box_for_type') {
                    boxEmptyNotice.classList.remove('d-none');
                    boxEmptyText.textContent = 'Prasyarat belum tersedia: Jenis arsip ini belum memiliki box aktif pada unit aktif. Tambahkan box terlebih dahulu di menu Lokasi & Box (atau pilih jenis lain untuk latihan).';
                    if (emptyResetFilterBtn) emptyResetFilterBtn.classList.add('d-none');
                    if (openBoxesHint) openBoxesHint.classList.remove('d-none');
                } else if (res.emptyReason === 'filter_no_match') {
                    boxEmptyNotice.classList.remove('d-none');
                    boxEmptyText.textContent = 'Hasil pencarian filter kosong: Tidak ada box untuk jenis arsip ini pada filter lokasi yang dipilih.';
                    if (emptyResetFilterBtn) emptyResetFilterBtn.classList.remove('d-none');
                    if (openBoxesHint) openBoxesHint.classList.add('d-none');
                }
            }

            rebuildFolders();
        }

        function updateLocationPreview() {
            if (!locationPreviewText) return;
            const unit = currentUnit();
            const box = ENGINE.findBoxInUnit(unit, state.boxId);
            if (!box) {
                locationPreviewText.textContent = 'Belum memilih box fisik';
                return;
            }
            let text = box.locationPath;
            if (state.folderId) {
                const avail = ENGINE.getAvailableFolders(box, state.hiddenFolderIds);
                const folder = avail.find(function (f) { return f.id === state.folderId; });
                if (folder) text += ' → ' + folder.kode;
            }
            locationPreviewText.textContent = text;
        }

        function clearLostFolderGate() {
            state.lostFolderPending = false;
            state.lostFolderConfirmed = false;
            state.lostFolderBoxId = '';
            state.lostFolderPrevLabel = '';
            if (lostFolderGate) lostFolderGate.classList.add('d-none');
            if (lostFolderCheckbox) lostFolderCheckbox.checked = false;
        }

        function syncMediumUI() {
            const mediumInfo = ENGINE.getMediumInfo(state.medium);
            const isElektronik = !mediumInfo.needsBox;

            form.querySelectorAll('input[name="medium"]').forEach(function (radio) {
                radio.checked = radio.value === state.medium;
            });

            if (physicalSection) physicalSection.classList.toggle('d-none', isElektronik);
            if (electronicInfoBox) electronicInfoBox.classList.toggle('d-none', !isElektronik);

            if (boxSelect) {
                boxSelect.disabled = isElektronik;
                boxSelect.required = mediumInfo.needsBox;
            }
            if (folderSelect) folderSelect.disabled = isElektronik;
            if (filterRoom) filterRoom.disabled = isElektronik;
            if (resetFilterBtn) resetFilterBtn.disabled = isElektronik;

            if (isElektronik) {
                clearLostFolderGate();
            } else {
                populateRackFilter();
                rebuildBoxes();
            }

            if (mockFileSelect) mockFileSelect.required = mediumInfo.needsFile;
            if (fileReqMark) fileReqMark.classList.toggle('d-none', !mediumInfo.needsFile);
            if (fileOptLabel) fileOptLabel.classList.toggle('d-none', mediumInfo.needsFile);
            if (fileHelpText) {
                fileHelpText.textContent = mediumInfo.needsFile
                    ? 'Wajib memilih salah satu lampiran sintetis (PDF atau JPG latihan) untuk bentuk ' + mediumInfo.label + '.'
                    : 'Opsional untuk bentuk Fisik. Anda dapat memilih contoh lampiran sintetis bila diperlukan.';
            }

            renderSummary();
        }

        function syncFileUI() {
            if (mockFileSelect) {
                mockFileSelect.value = state.file ? state.file.id : '';
            }
            if (selectedFileChip && selectedFileLabel) {
                if (state.file) {
                    selectedFileChip.classList.remove('d-none');
                    selectedFileLabel.textContent = state.file.name + ' (' + state.file.sizeLabel + ')';
                } else {
                    selectedFileChip.classList.add('d-none');
                    selectedFileLabel.textContent = '';
                }
            }
            renderSummary();
        }

        function syncAccessUI() {
            const accessInfo = ENGINE.getAccessInfo(state.accessLevel);
            if (accessSelect) accessSelect.value = state.accessLevel;
            if (sensitiveNotice && sensitiveNoticeText) {
                sensitiveNotice.classList.toggle('d-none', !accessInfo.sensitive);
                sensitiveNoticeText.textContent = accessInfo.notice;
            }
            renderSummary();
        }

        function createSummaryHTML(summary, withEditButtons) {
            const wrapper = document.createElement('div');

            const makeBlock = function (title, rows, editStep, editLabel) {
                const sec = document.createElement('div');
                sec.className = 'section-block section-block-white';

                const head = document.createElement('div');
                head.className = 'section-heading';
                const titleSpan = document.createElement('span');
                titleSpan.textContent = title;
                head.appendChild(titleSpan);

                if (withEditButtons && editStep) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn btn-secondary btn-sm';
                    btn.textContent = editLabel || 'Ubah';
                    btn.setAttribute('data-jump-step', String(editStep));
                    btn.addEventListener('click', function () {
                        if (state.isSubmitting) return;
                        goToStep(editStep, true);
                    });
                    head.appendChild(btn);
                }
                sec.appendChild(head);

                const dl = document.createElement('dl');
                dl.className = 'summary-list';
                rows.forEach(function (r) {
                    const rowDiv = document.createElement('div');
                    rowDiv.className = 'summary-row';
                    const dt = document.createElement('dt');
                    dt.textContent = r.k;
                    const dd = document.createElement('dd');
                    dd.textContent = r.v;
                    if (r.mono) dd.className = 'mono';
                    rowDiv.appendChild(dt);
                    rowDiv.appendChild(dd);
                    dl.appendChild(rowDiv);
                });
                sec.appendChild(dl);
                return sec;
            };

            const identityRows = [
                { k: 'Unit Pengelola', v: summary.unitLabel },
                { k: 'Jenis Arsip', v: summary.typeLabel },
                { k: 'Bentuk Dokumen', v: summary.mediumLabel },
                { k: 'Nomor Dokumen', v: summary.nomorDokumen, mono: true },
                { k: 'Tahun Dokumen', v: summary.tahunDokumen },
                { k: 'Nama / Perihal', v: summary.namaDokumen },
            ];
            summary.metadataItems.forEach(function (m) {
                identityRows.push({ k: m.label, v: m.value });
            });
            wrapper.appendChild(makeBlock('Identitas & Informasi Khusus', identityRows, 1, 'Ubah Bagian 1'));

            const storageRows = [];
            if (summary.physical) {
                storageRows.push({ k: 'Box Fisik', v: summary.physical.boxLabel });
                storageRows.push({ k: 'Map / Folder', v: summary.physical.folderLabel });
                storageRows.push({ k: 'Jalur Lokasi', v: summary.physical.locationPath, mono: true });
            } else {
                storageRows.push({ k: 'Penyimpanan Fisik', v: 'Tidak menggunakan box (bentuk Elektronik)' });
            }
            storageRows.push({ k: 'Berkas Digital Utama', v: summary.fileLabel });
            storageRows.push({ k: 'Tingkat Akses', v: summary.accessLabel });
            wrapper.appendChild(makeBlock('Lokasi, File & Akses', storageRows, 2, 'Ubah Bagian 2'));

            if (summary.isSensitive) {
                const warn = document.createElement('div');
                warn.className = 'alert-box alert-warning mb-0';
                const t = document.createElement('div');
                t.className = 'alert-title';
                t.textContent = 'Perhatian Akses Dokumen Sensitif';
                const p = document.createElement('div');
                p.textContent = summary.sensitiveNotice;
                warn.appendChild(t);
                warn.appendChild(p);
                wrapper.appendChild(warn);
            }

            return wrapper;
        }

        function renderSummary() {
            if (!summaryTarget) return;
            const summary = ENGINE.buildSummary(state, currentUnit());
            summaryTarget.innerHTML = '';
            summaryTarget.appendChild(createSummaryHTML(summary, mode === 'wizard'));
        }

        function updateWizardStepper() {
            if (mode !== 'wizard') return;
            const errSteps = new Set(lastErrors.map(function (e) { return e.step; }));
            [1, 2, 3].forEach(function (s) {
                const btn = stepButtons[s];
                const panel = stepPanels[s];
                if (panel) panel.classList.toggle('d-none', currentStep !== s);
                if (!btn) return;
                if (currentStep === s) {
                    btn.setAttribute('aria-current', 'step');
                } else {
                    btn.removeAttribute('aria-current');
                }
                if (errSteps.has(s)) {
                    btn.setAttribute('data-state', 'error');
                } else if (s < currentStep) {
                    btn.setAttribute('data-state', 'done');
                } else {
                    btn.removeAttribute('data-state');
                }
            });
        }

        function goToStep(stepNum, focusPanelHeading, allowWhileLocked) {
            if (mode !== 'wizard') return;
            if (state.isSubmitting && !allowWhileLocked) return;
            currentStep = Math.max(1, Math.min(3, stepNum));
            updateWizardStepper();
            if (currentStep === 3) {
                renderSummary();
            }
            if (focusPanelHeading && stepPanels[currentStep]) {
                const heading = stepPanels[currentStep].querySelector('[data-step-heading]');
                if (heading) {
                    heading.focus();
                }
            }
        }

        function resetDraft(opts) {
            const options = opts || {};
            // P3A.1: selalu batalkan timer simpan tertunda dan naikkan epoch sebelum mengubah state
            cancelPendingSubmit();

            const keepUnit = options.keepUnit !== false;
            const keepRole = options.keepRole !== false;
            const keepSeq = options.keepSeq === true;
            const prevSeq = state.savedSeq;
            const nextUnitId = keepUnit ? state.unitId : (options.unitId || DATA.units[0].id);
            const nextRoleId = keepRole ? state.roleId : DATA.roles[0].id;

            state = ENGINE.createInitialState(nextUnitId, nextRoleId);
            if (keepSeq) state.savedSeq = prevSeq;
            if (options.keepTypeId) {
                const u = currentUnit();
                if (ENGINE.getType(u, options.keepTypeId)) {
                    state.archiveTypeId = options.keepTypeId;
                }
            }

            if (nomorInput) nomorInput.value = '';
            if (tahunInput) tahunInput.value = state.tahunDokumen;
            if (namaInput) namaInput.value = '';
            if (doubleSubmitNote) doubleSubmitNote.classList.add('d-none');
            if (successPanel) successPanel.classList.add('d-none');
            if (successRegNo) successRegNo.textContent = '';
            if (successGuidance) successGuidance.textContent = '';
            if (successSummary) successSummary.innerHTML = '';
            if (form) form.classList.remove('d-none');

            clearErrors();
            setStatusNotice('', 'info');
            populateUnitAndRoleControls();
            renderUnitHeader();
            populateTypeOptions();
            renderMetadataFields();
            populateRoomFilter();
            syncMediumUI();
            syncFileUI();
            syncAccessUI();

            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Simpan Simulasi Arsip';
            }

            if (mode === 'wizard') {
                goToStep(1, false, true);
            }
        }

        function handleSimulatedSubmit() {
            if (state.isSubmitting) {
                state.doubleSubmitBlockedCount += 1;
                if (doubleSubmitNote) {
                    doubleSubmitNote.classList.remove('d-none');
                    doubleSubmitNote.textContent = 'Percobaan simpan ganda dicegah (' + state.doubleSubmitBlockedCount + 'x). Mohon tunggu proses selesai.';
                }
                return;
            }

            const validation = ENGINE.validateDraft(state, currentUnit());
            if (!validation.valid) {
                renderErrors(validation.errors, true);
                return;
            }

            clearErrors();

            // P3A.1: ambil snapshot nilai tervalidasi & kunci formulir selama proses simulasi
            const myEpoch = submitEpoch + 1;
            submitEpoch = myEpoch;
            const snapshotState = ENGINE.clone(state);
            const snapshotUnit = ENGINE.clone(currentUnit());
            const snapshotRole = ENGINE.clone(currentRole());
            const nextSeq = state.savedSeq + 1;

            setSubmittingLock(true);

            pendingSubmitTimer = global.setTimeout(function () {
                pendingSubmitTimer = null;
                // Abaikan callback kedaluwarsa jika terjadi reset atau perubahan konteks
                if (myEpoch !== submitEpoch) {
                    return;
                }

                const result = ENGINE.buildSuccessResult(snapshotState, snapshotUnit, snapshotRole, nextSeq);
                state.savedSeq = nextSeq;
                state.lastResult = result;
                state.isDirty = false;
                setSubmittingLock(false);

                if (successRegNo) successRegNo.textContent = result.registerNo;
                if (successGuidance) successGuidance.textContent = result.nextGuidance;
                if (successDetailBadge) {
                    successDetailBadge.textContent = result.canOpenDetail
                        ? 'Akses Detail: Langsung Tersedia (Internal)'
                        : 'Akses Detail: Memerlukan Izin Terpisah (Tidak Dibuka Otomatis)';
                    successDetailBadge.className = result.canOpenDetail ? 'tag-badge' : 'sim-pill';
                }
                if (successSummary) {
                    successSummary.innerHTML = '';
                    successSummary.appendChild(createSummaryHTML(result.summary, false));
                }

                if (form) form.classList.add('d-none');
                if (successPanel) {
                    successPanel.classList.remove('d-none');
                    const heading = successPanel.querySelector('[data-success-heading]');
                    if (heading) heading.focus();
                }
            }, 450);
        }

        // Toggle panel pengaturan & navigasi ringkas (P3A.1)
        if (settingsToggleBtn && settingsDrawer) {
            settingsToggleBtn.addEventListener('click', function () {
                const isOpen = !settingsDrawer.classList.contains('d-none');
                settingsDrawer.classList.toggle('d-none', isOpen);
                settingsToggleBtn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
            });
        }

        // Event bindings
        if (unitSelect) {
            unitSelect.addEventListener('change', function () {
                if (state.isSubmitting) {
                    unitSelect.value = state.unitId;
                    return;
                }
                const targetUnitId = unitSelect.value;
                if (targetUnitId === state.unitId) return;
                const proceed = function () {
                    resetDraft({ keepUnit: false, unitId: targetUnitId, keepRole: true, keepSeq: true });
                    setStatusNotice('Unit simulasi diganti ke ' + currentUnit().kode + '. Seluruh draf unit sebelumnya dikosongkan agar tidak tertukar.', 'info');
                };
                if (state.isDirty) {
                    ENGINE.openConfirmDialog(confirmDialog, {
                        title: 'Ganti Unit Simulasi?',
                        body: 'Isian draf pada unit saat ini akan dihapus dan tidak dibawa ke unit baru. Lanjutkan mengganti unit?',
                        confirmText: 'Ya, Ganti Unit & Kosongkan Draf',
                        cancelText: 'Batal',
                    }).then(function (ok) {
                        if (state.isSubmitting) return;
                        if (ok) {
                            proceed();
                        } else {
                            unitSelect.value = state.unitId;
                        }
                    });
                } else {
                    proceed();
                }
            });
        }

        if (roleSelect) {
            roleSelect.addEventListener('change', function () {
                if (state.isSubmitting) {
                    roleSelect.value = state.roleId;
                    return;
                }
                state.roleId = roleSelect.value;
                setStatusNotice('Peran simulasi diubah ke: ' + currentRole().label + '.', 'info');
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                const wasSubmitting = state.isSubmitting || pendingSubmitTimer !== null;
                resetDraft({ keepUnit: true, keepRole: true, keepSeq: false });
                setStatusNotice(
                    wasSubmitting
                        ? 'Simulasi penyimpanan dibatalkan dan seluruh isian telah diatur ulang.'
                        : 'Simulasi telah diatur ulang. Seluruh isian dikosongkan.',
                    'info'
                );
            });
        }

        if (leaveBtn) {
            leaveBtn.addEventListener('click', function (ev) {
                if (!state.isDirty && !state.isSubmitting) return;
                ev.preventDefault();
                const href = leaveBtn.getAttribute('href') || 'index.html';
                ENGINE.openConfirmDialog(confirmDialog, {
                    title: 'Tinggalkan Draf Simulasi?',
                    body: 'Formulir memiliki isian yang belum disimpan. Jika Anda kembali sekarang, seluruh draf latihan akan hilang.',
                    confirmText: 'Ya, Tinggalkan Draf',
                    cancelText: 'Batal (Tetap di Formulir)',
                }).then(function (ok) {
                    if (ok) {
                        cancelPendingSubmit();
                        state.isDirty = false;
                        global.location.href = href;
                    } else {
                        setStatusNotice('Pembatalan berhasil. Seluruh isian draf Anda tetap dipertahankan.', 'success');
                    }
                });
            });
        }

        if (typeSelect) {
            typeSelect.addEventListener('change', function () {
                if (state.isSubmitting) {
                    typeSelect.value = state.archiveTypeId;
                    return;
                }
                const nextTypeId = typeSelect.value;
                const hadBox = Boolean(state.boxId);
                const applyTypeChange = function () {
                    state.archiveTypeId = nextTypeId;
                    state.metadata = {};
                    state.boxId = '';
                    state.folderId = '';
                    clearLostFolderGate();
                    state.isDirty = true;
                    renderMetadataFields();
                    rebuildBoxes();
                    renderSummary();
                    if (hadBox) {
                        setStatusNotice('Jenis arsip diubah. Isian informasi khusus diperbarui dan box yang tidak cocok dikosongkan; isian umum & lampiran tetap dipertahankan.', 'warning');
                    } else {
                        setStatusNotice('', 'info');
                    }
                };
                if (ENGINE.hasFilledMetadata(state, currentUnit())) {
                    ENGINE.openConfirmDialog(confirmDialog, {
                        title: 'Ganti Jenis Arsip?',
                        body: 'Isian informasi khusus serta pilihan box/map yang tidak cocok akan dikosongkan. Nomor, perihal, dan lampiran tetap dipertahankan.',
                        confirmText: 'Ya, Ganti Jenis',
                        cancelText: 'Batal',
                    }).then(function (ok) {
                        if (state.isSubmitting) return;
                        if (ok) {
                            applyTypeChange();
                        } else {
                            typeSelect.value = state.archiveTypeId;
                            setStatusNotice('Perubahan jenis arsip dibatalkan. Isian informasi khusus dan lokasi tetap utuh.', 'info');
                        }
                    });
                } else {
                    applyTypeChange();
                }
            });
        }

        form.querySelectorAll('input[name="medium"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.medium = radio.value;
                state.isDirty = true;
                syncMediumUI();
            });
        });

        if (nomorInput) {
            nomorInput.addEventListener('input', function () {
                if (state.isSubmitting) return;
                state.nomorDokumen = nomorInput.value;
                state.isDirty = true;
                renderSummary();
            });
        }
        if (tahunInput) {
            tahunInput.addEventListener('input', function () {
                if (state.isSubmitting) return;
                state.tahunDokumen = tahunInput.value;
                state.isDirty = true;
                renderSummary();
            });
        }
        if (namaInput) {
            namaInput.addEventListener('input', function () {
                if (state.isSubmitting) return;
                state.namaDokumen = namaInput.value;
                state.isDirty = true;
                renderSummary();
            });
        }

        if (filterRoom) {
            filterRoom.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.filterRoom = filterRoom.value;
                state.filterRack = '';
                state.filterShelf = '';
                populateRackFilter();
                rebuildBoxes();
                renderSummary();
            });
        }
        if (filterRack) {
            filterRack.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.filterRack = filterRack.value;
                state.filterShelf = '';
                populateShelfFilter();
                rebuildBoxes();
                renderSummary();
            });
        }
        if (filterShelf) {
            filterShelf.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.filterShelf = filterShelf.value;
                rebuildBoxes();
                renderSummary();
            });
        }

        const doResetFilters = function () {
            if (state.isSubmitting) return;
            state.filterRoom = '';
            state.filterRack = '';
            state.filterShelf = '';
            populateRoomFilter();
            rebuildBoxes();
            renderSummary();
        };
        if (resetFilterBtn) resetFilterBtn.addEventListener('click', doResetFilters);
        if (emptyResetFilterBtn) emptyResetFilterBtn.addEventListener('click', doResetFilters);

        if (boxSelect) {
            boxSelect.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.boxId = boxSelect.value;
                state.folderId = '';
                state.isDirty = true;
                clearLostFolderGate();
                rebuildFolders();
                renderSummary();
            });
        }

        if (folderSelect) {
            folderSelect.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.folderId = folderSelect.value;
                state.isDirty = true;
                if (state.folderId) {
                    clearLostFolderGate();
                }
                if (simulateLostFolderBtn) {
                    simulateLostFolderBtn.disabled = !state.folderId || state.medium === 'elektronik';
                }
                updateLocationPreview();
                renderSummary();
            });
        }

        if (simulateLostFolderBtn) {
            simulateLostFolderBtn.addEventListener('click', function () {
                if (state.isSubmitting || !state.boxId || !state.folderId) return;
                const unit = currentUnit();
                const box = ENGINE.findBoxInUnit(unit, state.boxId);
                const avail = ENGINE.getAvailableFolders(box, state.hiddenFolderIds);
                const found = avail.find(function (f) { return f.id === state.folderId; });
                if (!found) return;

                state.hiddenFolderIds.push(found.id);
                state.lostFolderPending = true;
                state.lostFolderConfirmed = false;
                state.lostFolderBoxId = state.boxId;
                state.lostFolderPrevLabel = found.label;
                state.folderId = '';

                rebuildFolders();
                if (lostFolderGate) lostFolderGate.classList.remove('d-none');
                if (lostFolderCheckbox) lostFolderCheckbox.checked = false;
                setStatusNotice('Simulasi pembaruan lokasi: Map "' + found.label + '" tidak lagi tersedia. Pilih map lain atau konfirmasi lanjut tanpa map.', 'warning');
                renderSummary();
            });
        }

        if (lostFolderCheckbox) {
            lostFolderCheckbox.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.lostFolderConfirmed = lostFolderCheckbox.checked;
            });
        }

        // P3A.1: pemilih lampiran sintetis saja (tanpa input file asli)
        if (mockFileSelect) {
            mockFileSelect.addEventListener('change', function () {
                if (state.isSubmitting) return;
                const picked = ENGINE.findMockFile(mockFileSelect.value);
                state.file = picked
                    ? { id: picked.id, name: picked.name, sizeLabel: picked.sizeLabel, type: picked.type, source: 'synthetic' }
                    : null;
                state.isDirty = true;
                syncFileUI();
            });
        }

        if (clearFileBtn) {
            clearFileBtn.addEventListener('click', function () {
                if (state.isSubmitting) return;
                state.file = null;
                state.isDirty = true;
                syncFileUI();
                if (mockFileSelect) mockFileSelect.focus();
            });
        }

        if (accessSelect) {
            accessSelect.addEventListener('change', function () {
                if (state.isSubmitting) return;
                state.accessLevel = accessSelect.value;
                state.isDirty = true;
                syncAccessUI();
            });
        }

        // Wizard controls
        if (mode === 'wizard') {
            [1, 2, 3].forEach(function (s) {
                if (stepButtons[s]) {
                    stepButtons[s].addEventListener('click', function () {
                        if (state.isSubmitting) return;
                        goToStep(s, true);
                    });
                }
            });
            if (btnStep1Next) {
                btnStep1Next.addEventListener('click', function () {
                    if (state.isSubmitting) return;
                    const res = ENGINE.validateDraft(state, currentUnit(), 1);
                    if (!res.valid) {
                        renderErrors(res.errors, true);
                        return;
                    }
                    clearErrors();
                    goToStep(2, true);
                });
            }
            if (btnStep2Back) {
                btnStep2Back.addEventListener('click', function () {
                    if (state.isSubmitting) return;
                    goToStep(1, true);
                });
            }
            if (btnStep2Next) {
                btnStep2Next.addEventListener('click', function () {
                    if (state.isSubmitting) return;
                    const res = ENGINE.validateDraft(state, currentUnit(), 2);
                    if (!res.valid) {
                        renderErrors(res.errors, true);
                        return;
                    }
                    clearErrors();
                    goToStep(3, true);
                });
            }
            if (btnStep3Back) {
                btnStep3Back.addEventListener('click', function () {
                    if (state.isSubmitting) return;
                    goToStep(2, true);
                });
            }
        }

        // Enter key & Form submit
        form.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Enter') return;
            const tag = ev.target && ev.target.tagName ? ev.target.tagName.toLowerCase() : '';
            if (tag === 'textarea' || tag === 'button' || tag === 'a') return;

            if (state.isSubmitting) {
                ev.preventDefault();
                return;
            }
            if (mode === 'wizard' && currentStep < 3) {
                ev.preventDefault();
                if (currentStep === 1 && btnStep1Next) btnStep1Next.click();
                else if (currentStep === 2 && btnStep2Next) btnStep2Next.click();
            }
        });

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            handleSimulatedSubmit();
        });

        if (nextInputBtn) {
            nextInputBtn.addEventListener('click', function () {
                const prevTypeId = state.archiveTypeId;
                resetDraft({ keepUnit: true, keepRole: true, keepSeq: true, keepTypeId: prevTypeId });
                setStatusNotice('Siap untuk input arsip berikutnya pada unit ' + currentUnit().kode + ' (jenis arsip terakhir dipertahankan untuk kecepatan input).', 'info');
                if (nomorInput) nomorInput.focus();
            });
        }

        global.addEventListener('beforeunload', function (ev) {
            if (state.isDirty && !state.isSubmitting) {
                ev.preventDefault();
                ev.returnValue = '';
            }
        });

        // Inisialisasi awal
        resetDraft({ keepUnit: true, keepRole: true, keepSeq: false });

        // Ekspos hook baca-saja untuk verifikasi otomatis (tidak menulis ke storage)
        global.__P3A_DEBUG__ = {
            getState: function () { return ENGINE.clone(state); },
            getMode: function () { return mode; },
            getStep: function () { return currentStep; },
            getSubmitEpoch: function () { return submitEpoch; },
            hasPendingTimer: function () { return pendingSubmitTimer !== null; },
        };
    }

    if (typeof document !== 'undefined') {
        document.addEventListener('DOMContentLoaded', initPrototype);
    }
    global.P3A_UI_INIT = initPrototype;
})(typeof window !== 'undefined' ? window : globalThis);
