/*
 * Mesin aturan & validasi bersama untuk Prototipe P3A (Variasi A & Variasi B).
 * 100% offline, in-memory only (tanpa penyimpanan browser permanen dan tanpa permintaan jaringan).
 */
(function (global) {
    'use strict';

    const DATA = global.P3A_DATA;

    function clone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    function createInitialState(unitId, roleId) {
        const unit = getUnit(unitId || DATA.units[0].id);
        const firstType = unit.types[0] ? unit.types[0].id : '';
        return {
            unitId: unit.id,
            roleId: roleId || DATA.roles[0].id,
            archiveTypeId: firstType,
            medium: 'fisik',
            nomorDokumen: '',
            tahunDokumen: '2026',
            namaDokumen: '',
            metadata: {},
            filterRoom: '',
            filterRack: '',
            filterShelf: '',
            boxId: '',
            folderId: '',
            hiddenFolderIds: [],
            lostFolderPending: false,
            lostFolderConfirmed: false,
            lostFolderBoxId: '',
            lostFolderPrevLabel: '',
            accessLevel: 'internal',
            file: null, // { name, sizeLabel, source }
            isDirty: false,
            isSubmitting: false,
            doubleSubmitBlockedCount: 0,
            savedSeq: 0,
            lastResult: null,
        };
    }

    function getUnit(unitId) {
        return DATA.units.find(function (u) { return u.id === unitId; }) || DATA.units[0];
    }

    function getRole(roleId) {
        return DATA.roles.find(function (r) { return r.id === roleId; }) || DATA.roles[0];
    }

    function getType(unit, typeId) {
        if (!unit || !typeId) return null;
        return unit.types.find(function (t) { return t.id === typeId; }) || null;
    }

    function getMediumInfo(mediumValue) {
        return DATA.mediums.find(function (m) { return m.value === mediumValue; }) || DATA.mediums[0];
    }

    function getAccessInfo(accessValue) {
        return DATA.accessLevels.find(function (a) { return a.value === accessValue; }) || DATA.accessLevels[0];
    }

    function getAvailableFolders(box, hiddenFolderIds) {
        if (!box) return [];
        const hidden = Array.isArray(hiddenFolderIds) ? hiddenFolderIds : [];
        return (box.folders || []).filter(function (f) {
            return hidden.indexOf(f.id) === -1;
        });
    }

    function filterBoxes(unit, typeId, filters) {
        if (!unit || !typeId) {
            return { typeBoxes: [], filteredBoxes: [], emptyReason: 'no_type' };
        }
        const typeBoxes = unit.boxes.filter(function (b) {
            return b.archiveTypeId === typeId;
        });
        if (typeBoxes.length === 0) {
            return { typeBoxes: [], filteredBoxes: [], emptyReason: 'no_box_for_type' };
        }

        const roomVal = (filters && filters.room) || '';
        const rackVal = (filters && filters.rack) || '';
        const shelfVal = (filters && filters.shelf) || '';

        const filteredBoxes = typeBoxes.filter(function (b) {
            if (roomVal === '__unplaced__') {
                return !b.hasVerifiedRack;
            }
            if (roomVal && b.roomId !== roomVal) return false;
            if (rackVal && b.rackId !== rackVal) return false;
            if (shelfVal && String(b.shelfNo || '') !== String(shelfVal)) return false;
            return true;
        });

        const hasFilter = Boolean(roomVal || rackVal || shelfVal);
        const emptyReason = filteredBoxes.length === 0 && hasFilter ? 'filter_no_match' : null;
        return { typeBoxes: typeBoxes, filteredBoxes: filteredBoxes, emptyReason: emptyReason };
    }

    function hasFilledMetadata(state, unit) {
        const type = getType(unit, state.archiveTypeId);
        if (!type) return false;
        const meta = state.metadata || {};
        return type.schemaFields.some(function (f) {
            const val = meta[f.name];
            if (f.type === 'checkbox') return Boolean(val);
            return typeof val === 'string' ? val.trim() !== '' : Boolean(val);
        });
    }

    function findBoxInUnit(unit, boxId) {
        if (!unit || !boxId) return null;
        return unit.boxes.find(function (b) { return b.id === boxId; }) || null;
    }

    function validateDraft(state, unit, stepOnly) {
        const errors = [];
        const mediumInfo = getMediumInfo(state.medium);
        const type = getType(unit, state.archiveTypeId);

        // Langkah 1: Identitas & Informasi Khusus
        if (!stepOnly || stepOnly === 1) {
            if (!type) {
                errors.push({
                    step: 1,
                    fieldId: 'archiveTypeSelect',
                    label: 'Jenis Arsip',
                    message: 'Jenis arsip wajib dipilih.',
                });
            }
            if (!state.medium) {
                errors.push({
                    step: 1,
                    fieldId: 'medium-fisik',
                    label: 'Bentuk Dokumen',
                    message: 'Bentuk dokumen wajib dipilih.',
                });
            }
            if (!state.nomorDokumen || !state.nomorDokumen.trim()) {
                errors.push({
                    step: 1,
                    fieldId: 'archiveNomorDokumen',
                    label: 'Nomor Dokumen',
                    message: 'Nomor dokumen wajib diisi.',
                });
            } else if (state.nomorDokumen.trim().length > 150) {
                errors.push({
                    step: 1,
                    fieldId: 'archiveNomorDokumen',
                    label: 'Nomor Dokumen',
                    message: 'Nomor dokumen maksimal 150 karakter.',
                });
            }
            if (state.tahunDokumen !== '' && state.tahunDokumen !== null && state.tahunDokumen !== undefined) {
                const yr = Number(state.tahunDokumen);
                if (!Number.isInteger(yr) || yr < 1900 || yr > 2100) {
                    errors.push({
                        step: 1,
                        fieldId: 'archiveTahunDokumen',
                        label: 'Tahun Dokumen',
                        message: 'Tahun dokumen harus berupa angka antara 1900 hingga 2100.',
                    });
                }
            }
            if (!state.namaDokumen || !state.namaDokumen.trim()) {
                errors.push({
                    step: 1,
                    fieldId: 'archiveNamaDokumen',
                    label: 'Nama / Perihal Dokumen',
                    message: 'Nama / perihal dokumen wajib diisi.',
                });
            } else if (state.namaDokumen.trim().length > 255) {
                errors.push({
                    step: 1,
                    fieldId: 'archiveNamaDokumen',
                    label: 'Nama / Perihal Dokumen',
                    message: 'Nama / perihal dokumen maksimal 255 karakter.',
                });
            }

            if (type) {
                type.schemaFields.forEach(function (field) {
                    if (!field.required) return;
                    const val = state.metadata ? state.metadata[field.name] : '';
                    const isEmpty = field.type === 'checkbox'
                        ? !val
                        : (val === undefined || val === null || String(val).trim() === '');
                    if (isEmpty) {
                        errors.push({
                            step: 1,
                            fieldId: 'meta-field-' + field.name,
                            label: field.label,
                            message: field.label + ' wajib diisi untuk jenis ' + type.nama + '.',
                        });
                    }
                });
            }
        }

        // Langkah 2: Lokasi, File & Akses
        if (!stepOnly || stepOnly === 2) {
            if (mediumInfo.needsBox) {
                const box = findBoxInUnit(unit, state.boxId);
                if (!box) {
                    errors.push({
                        step: 2,
                        fieldId: 'archiveBoxSelect',
                        label: 'Box Fisik',
                        message: mediumInfo.value === 'keduanya'
                            ? 'Dokumen Fisik & Digital wajib ditempatkan pada box fisik.'
                            : 'Dokumen fisik wajib ditempatkan pada box fisik.',
                    });
                } else if (type && box.archiveTypeId !== type.id) {
                    errors.push({
                        step: 2,
                        fieldId: 'archiveBoxSelect',
                        label: 'Box Fisik',
                        message: 'Box yang dipilih tidak cocok dengan jenis arsip aktif. Pilih box yang sesuai.',
                    });
                }

                if (state.lostFolderPending && !state.lostFolderConfirmed) {
                    errors.push({
                        step: 2,
                        fieldId: 'confirmContinueWithoutLostFolder',
                        label: 'Konfirmasi Map Hilang',
                        message: 'Map yang sebelumnya dipilih tidak lagi tersedia. Pilih map lain atau centang konfirmasi lanjut tanpa map.',
                    });
                }
            }

            if (mediumInfo.needsFile && !state.file) {
                errors.push({
                    step: 2,
                    fieldId: 'archiveMockFileSelect',
                    label: 'Berkas Digital Utama',
                    message: mediumInfo.value === 'elektronik'
                        ? 'Dokumen elektronik wajib memilih lampiran latihan digital utama.'
                        : 'Dokumen Fisik & Digital wajib memilih lampiran latihan digital utama.',
                });
            }
        }

        return {
            valid: errors.length === 0,
            errors: errors,
        };
    }

    function buildSummary(state, unit) {
        const type = getType(unit, state.archiveTypeId);
        const mediumInfo = getMediumInfo(state.medium);
        const accessInfo = getAccessInfo(state.accessLevel);

        // Hanya sertakan metadata dari skema jenis aktif
        const metadataItems = [];
        if (type) {
            type.schemaFields.forEach(function (field) {
                const raw = state.metadata ? state.metadata[field.name] : '';
                let display = '—';
                if (field.type === 'checkbox') {
                    display = raw ? 'Ya' : 'Tidak';
                } else if (raw !== undefined && raw !== null && String(raw).trim() !== '') {
                    display = String(raw).trim();
                }
                metadataItems.push({
                    name: field.name,
                    label: field.label,
                    value: display,
                    required: Boolean(field.required),
                });
            });
        }

        // Nilai lokasi fisik TIDAK BOLEH masuk ringkasan bila bentuk adalah elektronik
        let physical = null;
        if (mediumInfo.needsBox) {
            const box = findBoxInUnit(unit, state.boxId);
            const validBox = box && type && box.archiveTypeId === type.id ? box : null;
            let folderLabel = 'Tanpa map';
            let locationPath = validBox ? validBox.locationPath : 'Belum memilih box fisik';
            if (validBox && state.folderId) {
                const avail = getAvailableFolders(validBox, state.hiddenFolderIds);
                const folder = avail.find(function (f) { return f.id === state.folderId; });
                if (folder) {
                    folderLabel = folder.label;
                    locationPath = validBox.locationPath + ' → ' + folder.kode;
                }
            }
            physical = {
                boxLabel: validBox ? (validBox.nomorBox + ' · ' + validBox.locationShort) : 'Belum dipilih',
                folderLabel: folderLabel,
                locationPath: locationPath,
            };
        }

        return {
            unitLabel: unit.kode + ' — ' + unit.nama,
            typeLabel: type ? (type.kode + ' — ' + type.nama) : 'Belum dipilih',
            mediumLabel: mediumInfo.label + ' (' + mediumInfo.shortDesc + ')',
            mediumValue: mediumInfo.value,
            nomorDokumen: (state.nomorDokumen || '').trim() || 'Belum diisi',
            tahunDokumen: (state.tahunDokumen || '').trim() || '—',
            namaDokumen: (state.namaDokumen || '').trim() || 'Belum diisi',
            metadataItems: metadataItems,
            physical: physical,
            fileLabel: state.file
                ? (state.file.name + ' (' + state.file.sizeLabel + ')')
                : (mediumInfo.needsFile ? 'Belum dilampirkan (wajib)' : 'Tidak dilampirkan (opsional)'),
            accessLabel: accessInfo.label,
            isSensitive: accessInfo.sensitive,
            sensitiveNotice: accessInfo.notice,
        };
    }

    function buildSuccessResult(state, unit, role, seqNumber) {
        const year = state.tahunDokumen && /^\d{4}$/.test(String(state.tahunDokumen)) ? state.tahunDokumen : '2026';
        const padded = String(seqNumber).padStart(4, '0');
        const registerNo = 'REG-LAT-' + unit.kode.slice(-2) + '-' + year + '-' + padded;
        const accessInfo = getAccessInfo(state.accessLevel);
        const summary = buildSummary(state, unit);

        let nextGuidance = '';
        let canOpenDetail = true;

        if (!accessInfo.sensitive) {
            nextGuidance = 'Dokumen internal langsung tersedia pada katalog unit aktif. Pada aplikasi asli, Anda akan diarahkan ke halaman detail dokumen atau dapat langsung menambah arsip berikutnya.';
        } else {
            canOpenDetail = false;
            if (state.accessLevel === 'terbatas') {
                nextGuidance = role.id === 'superadmin'
                    ? 'Dokumen sensitif (TERBATAS) tercatat tanpa membuka akses baca otomatis. Sebagai Superadmin, Anda dapat meninjau pengelolaan izin bila diperlukan. Jangan mendaftarkan ulang dokumen ini.'
                    : 'Dokumen sensitif (TERBATAS) berhasil tercatat. Hak membuka detail, membaca berkas, mengunduh, mengubah, atau meminjam memerlukan pemberian izin terpisah sesuai kebijakan unit. Catat nomor register di atas dan jangan mendaftarkan ulang dokumen ini.';
            } else {
                nextGuidance = role.id === 'superadmin'
                    ? 'Dokumen sensitif (' + state.accessLevel.toUpperCase().replace('_', ' ') + ') berhasil tercatat. Pemberian izin per kemampuan tetap harus diberikan secara eksplisit melalui menu Izin Dokumen Sensitif (hak kelola tidak otomatis memberi hak baca). Jangan mendaftarkan ulang dokumen ini.'
                    : 'Dokumen sensitif (' + state.accessLevel.toUpperCase().replace('_', ' ') + ') berhasil tercatat. Akses detail memerlukan pemberian izin eksplisit oleh Superadmin. Catat nomor register di atas untuk permintaan izin dan jangan mendaftarkan ulang dokumen ini.';
            }
        }

        return {
            registerNo: registerNo,
            canOpenDetail: canOpenDetail,
            isSensitive: accessInfo.sensitive,
            accessLevel: state.accessLevel,
            nextGuidance: nextGuidance,
            summary: summary,
        };
    }

    function findMockFile(fileId) {
        if (!fileId) return null;
        return DATA.mockFiles.find(function (f) { return f.id === fileId; }) || null;
    }

    function openConfirmDialog(dialogEl, opts) {
        return new Promise(function (resolve) {
            if (!dialogEl || typeof dialogEl.showModal !== 'function') {
                resolve(global.confirm(opts.body));
                return;
            }
            const titleEl = dialogEl.querySelector('[data-dialog-title]');
            const bodyEl = dialogEl.querySelector('[data-dialog-body]');
            const confirmBtn = dialogEl.querySelector('[data-dialog-confirm]');
            const cancelBtn = dialogEl.querySelector('[data-dialog-cancel]');

            if (titleEl) titleEl.textContent = opts.title || 'Konfirmasi';
            if (bodyEl) bodyEl.textContent = opts.body || '';
            if (confirmBtn) confirmBtn.textContent = opts.confirmText || 'Ya, Lanjutkan';
            if (cancelBtn) cancelBtn.textContent = opts.cancelText || 'Batal';

            let settled = false;
            const cleanup = function (result) {
                if (settled) return;
                settled = true;
                confirmBtn.removeEventListener('click', onConfirm);
                cancelBtn.removeEventListener('click', onCancel);
                dialogEl.removeEventListener('cancel', onCancel);
                if (dialogEl.open) dialogEl.close();
                resolve(result);
            };
            const onConfirm = function () { cleanup(true); };
            const onCancel = function (ev) {
                if (ev && ev.type === 'cancel') ev.preventDefault();
                cleanup(false);
            };

            confirmBtn.addEventListener('click', onConfirm);
            cancelBtn.addEventListener('click', onCancel);
            dialogEl.addEventListener('cancel', onCancel);
            dialogEl.showModal();
            // Fokus ke tombol Batal agar aman dari tekan Enter tak sengaja
            if (cancelBtn) cancelBtn.focus();
        });
    }

    global.P3A_ENGINE = {
        clone: clone,
        createInitialState: createInitialState,
        getUnit: getUnit,
        getRole: getRole,
        getType: getType,
        getMediumInfo: getMediumInfo,
        getAccessInfo: getAccessInfo,
        getAvailableFolders: getAvailableFolders,
        filterBoxes: filterBoxes,
        hasFilledMetadata: hasFilledMetadata,
        findBoxInUnit: findBoxInUnit,
        validateDraft: validateDraft,
        buildSummary: buildSummary,
        buildSuccessResult: buildSuccessResult,
        findMockFile: findMockFile,
        openConfirmDialog: openConfirmDialog,
    };
})(typeof window !== 'undefined' ? window : globalThis);
