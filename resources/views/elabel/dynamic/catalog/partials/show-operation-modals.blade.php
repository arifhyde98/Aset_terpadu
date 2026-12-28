@php
    $isItemActiveForOps = ($item->lifecycle ?? 'aktif') !== 'keluar';
    $isItemElectronic = $item->medium === 'elektronik';
    $modalSource = (string) old('modal_source', '');

    $movementFoldersByBox = ($movementBoxes ?? collect())->mapWithKeys(static fn ($b) => [
        $b->id => $b->activeFolders->map(static fn ($f) => ['id' => $f->id, 'label' => "{$f->kode} — {$f->nama}"])->values()->all(),
    ]);
    $movementBoxNames = ($movementBoxes ?? collect())->mapWithKeys(static fn ($b) => [
        $b->id => $b->nomor_box,
    ]);
    $originLocationText = $isItemElectronic
        ? 'Elektronik (Tanpa Box Fisik)'
        : trim(($item->box?->nomor_box ?? 'Lokasi belum tercatat').($item->folder ? ' / '.$item->folder->kode.' — '.$item->folder->nama : ''));
@endphp

@if($isItemActiveForOps)
    {{-- MODAL P2.4a: AJUKAN LAYANAN --}}
    @can('loan', $item)
    @php
        $rawOldServiceJenis = (string) old('jenis_layanan', '');
        $defaultJenisLayanan = $isItemElectronic
            ? 'scan_digital'
            : ($modalSource === 'show_service' && in_array($rawOldServiceJenis, ['pinjam_fisik', 'scan_digital'], true)
                ? $rawOldServiceJenis
                : 'pinjam_fisik');
    @endphp
    <div class="modal fade" id="modalShowServiceRequest" tabindex="-1" aria-labelledby="modalShowServiceRequestTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow rounded-4">
                <div class="modal-header border-bottom flex-shrink-0">
                    <h5 class="modal-title fw-bold text-navy fs-6" id="modalShowServiceRequestTitle">
                        <i class="bi bi-inbox me-1 text-primary" aria-hidden="true"></i>Ajukan Layanan Arsip
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form id="showServiceRequestForm"
                      method="POST"
                      action="{{ route('elabel.dynamic.services.store') }}"
                      class="d-flex flex-column flex-grow-1 overflow-hidden"
                      style="min-height: 0;">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="archive_item_id" value="{{ $item->id }}">
                    <input type="hidden" name="modal_source" value="show_service">
                    <div class="modal-body overflow-y-auto flex-grow-1">
                        <div class="bg-body-tertiary border rounded-3 p-2 mb-3 small">
                            <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Dokumen Terpilih</div>
                            <div class="font-monospace fw-bold text-navy">{{ $item->register_no ?: '-' }}</div>
                            <div class="text-body text-break">{{ $item->nama_dokumen }}</div>
                        </div>

                        <div class="mb-2">
                            <label for="showServiceJenis" class="form-label small fw-semibold">Jenis Layanan <span class="text-danger">*</span></label>
                            <select id="showServiceJenis"
                                    name="jenis_layanan"
                                    class="form-select form-select-sm @error('jenis_layanan') is-invalid @enderror"
                                    required>
                                @if(! $isItemElectronic)
                                    <option value="pinjam_fisik" @selected($defaultJenisLayanan === 'pinjam_fisik')>Pinjam Fisik</option>
                                @endif
                                <option value="scan_digital" @selected($defaultJenisLayanan === 'scan_digital')>Permintaan Scan Digital</option>
                            </select>
                            @if($isItemElectronic)
                                <div class="form-text small text-warning-emphasis">Dokumen elektronik hanya mendukung Permintaan Scan Digital.</div>
                            @endif
                            @error('jenis_layanan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-12 col-sm-6">
                                <label for="showServiceRequesterName" class="form-label small fw-semibold">Nama Pemohon</label>
                                <input id="showServiceRequesterName"
                                       type="text"
                                       name="requester_name"
                                       value="{{ $modalSource === 'show_service' ? old('requester_name', auth()->user()?->name) : auth()->user()?->name }}"
                                       class="form-control form-control-sm @error('requester_name') is-invalid @enderror"
                                       maxlength="150">
                                @error('requester_name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="showServiceRequesterOrg" class="form-label small fw-semibold">Unit / Instansi Pemohon</label>
                                <input id="showServiceRequesterOrg"
                                       type="text"
                                       name="requester_org"
                                       value="{{ $modalSource === 'show_service' ? old('requester_org') : '' }}"
                                       class="form-control form-control-sm @error('requester_org') is-invalid @enderror"
                                       maxlength="150"
                                       placeholder="Opsional">
                                @error('requester_org')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div id="showServiceDueOnGroup" class="mb-2 {{ $defaultJenisLayanan === 'scan_digital' ? 'd-none' : '' }}">
                            <label for="showServiceDueOn" class="form-label small fw-semibold">Tenggat Pengembalian (Pinjam Fisik)</label>
                            <input id="showServiceDueOn"
                                   type="date"
                                   name="due_on"
                                   value="{{ $modalSource === 'show_service' ? old('due_on') : '' }}"
                                   class="form-control form-control-sm @error('due_on') is-invalid @enderror"
                                   @disabled($defaultJenisLayanan === 'scan_digital')>
                            @error('due_on')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-2">
                            <label for="showServiceKeperluan" class="form-label small fw-semibold">Keperluan <span class="text-danger">*</span></label>
                            <textarea id="showServiceKeperluan"
                                      name="keperluan"
                                      rows="2"
                                      class="form-control form-control-sm @error('keperluan') is-invalid @enderror"
                                      required
                                      maxlength="1000"
                                      placeholder="Tuliskan keperluan peminjaman atau permintaan scan">{{ $modalSource === 'show_service' ? old('keperluan') : '' }}</textarea>
                            @error('keperluan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="modal-footer border-top flex-shrink-0 d-flex flex-wrap justify-content-between gap-2">
                        <a href="{{ route('elabel.dynamic.services.index', ['item_id' => $item->id]) }}" class="btn btn-link btn-sm text-decoration-none px-0">
                            Halaman penuh Layanan
                        </a>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary btn-sm">Ajukan Layanan</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan

    {{-- MODAL P2.4b: PINDAHKAN ARSIP --}}
    @if(! $isItemElectronic)
        @can('edit', $item)
        @php
            $oldMoveBoxId = $modalSource === 'show_movement' ? (string) old('to_box_id', '') : '';
            $oldMoveFolderId = $modalSource === 'show_movement' ? (string) old('to_folder_id', '') : '';
        @endphp
        <div class="modal fade" id="modalShowMovement" tabindex="-1" aria-labelledby="modalShowMovementTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow rounded-4">
                    <div class="modal-header border-bottom flex-shrink-0">
                        <h5 class="modal-title fw-bold text-navy fs-6" id="modalShowMovementTitle">
                            <i class="bi bi-arrow-left-right me-1 text-primary" aria-hidden="true"></i>Pindahkan Lokasi Fisik Arsip
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <form id="showMovementForm"
                          method="POST"
                          action="{{ route('elabel.dynamic.movements.store') }}"
                          class="d-flex flex-column flex-grow-1 overflow-hidden"
                          style="min-height: 0;">
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <input type="hidden" name="archive_item_id" value="{{ $item->id }}">
                        <input type="hidden" name="modal_source" value="show_movement">
                        <div class="modal-body overflow-y-auto flex-grow-1">
                            <div class="bg-body-tertiary border rounded-3 p-2 mb-3 small">
                                <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Dokumen &amp; Lokasi Asal</div>
                                <div class="font-monospace fw-bold text-navy">{{ $item->register_no ?: '-' }}</div>
                                <div class="text-body text-break">{{ $item->nama_dokumen }}</div>
                                <div class="text-secondary mt-1 pt-1 border-top">
                                    Asal: <span class="font-monospace fw-semibold text-navy" id="showMovementOriginText">{{ $originLocationText }}</span>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label for="showMovementToBox" class="form-label small fw-semibold">Box Tujuan <span class="text-danger">*</span></label>
                                <select id="showMovementToBox"
                                        name="to_box_id"
                                        class="form-select form-select-sm @error('to_box_id') is-invalid @enderror"
                                        required>
                                    <option value="">-- Pilih Box Tujuan --</option>
                                    @foreach(($movementBoxes ?? collect()) as $bx)
                                        <option value="{{ $bx->id }}" @selected($oldMoveBoxId === (string) $bx->id)>
                                            {{ $bx->nomor_box }} (Terlihat: {{ (int) ($bx->visible_active_count ?? 0) }} / Maks: {{ (int) $bx->kapasitas_maksimal }})
                                        </option>
                                    @endforeach
                                </select>
                                <div class="form-text small">Kapasitas aktual termasuk dokumen sensitif tetap divalidasi di server.</div>
                                @error('to_box_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-2">
                                <label for="showMovementToFolder" class="form-label small fw-semibold">Map Tujuan (opsional)</label>
                                <select id="showMovementToFolder"
                                        name="to_folder_id"
                                        class="form-select form-select-sm @error('to_folder_id') is-invalid @enderror">
                                    <option value="">-- Tanpa Map --</option>
                                    @if($oldMoveBoxId !== '' && isset($movementFoldersByBox[(int) $oldMoveBoxId]))
                                        @foreach($movementFoldersByBox[(int) $oldMoveBoxId] as $fItem)
                                            <option value="{{ $fItem['id'] }}" @selected($oldMoveFolderId === (string) $fItem['id'])>{{ $fItem['label'] }}</option>
                                        @endforeach
                                    @endif
                                </select>
                                @error('to_folder_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div id="showMovementSummary" class="bg-primary-subtle text-primary-emphasis border border-primary-subtle rounded-3 p-2 mb-2 small d-none">
                                <div class="fw-semibold" style="font-size: 0.75rem;">Ringkasan Pemindahan</div>
                                <div class="font-monospace arsip-break-anywhere" id="showMovementSummaryText">-</div>
                            </div>

                            <div class="mb-2">
                                <label for="showMovementReason" class="form-label small fw-semibold">Alasan Pemindahan <span class="text-danger">*</span></label>
                                <textarea id="showMovementReason"
                                          name="reason"
                                          rows="2"
                                          class="form-control form-control-sm @error('reason') is-invalid @enderror"
                                          required
                                          maxlength="1000"
                                          placeholder="Misal: Penataan ulang rak berdasarkan tahun">{{ $modalSource === 'show_movement' ? old('reason') : '' }}</textarea>
                                @error('reason')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="modal-footer border-top flex-shrink-0 d-flex flex-wrap justify-content-between gap-2">
                            <a href="{{ route('elabel.dynamic.movements.index', ['item_id' => $item->id]) }}" class="btn btn-link btn-sm text-decoration-none px-0">
                                Halaman penuh Pemindahan
                            </a>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Pemindahan</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endcan
    @endif

    {{-- MODAL P2.6: KELUARKAN ARSIP --}}
    @can('edit', $item)
    <div class="modal fade" id="modalShowExitItem" tabindex="-1" aria-labelledby="modalShowExitItemTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow rounded-4">
                <div class="modal-header border-bottom flex-shrink-0">
                    <h5 class="modal-title fw-bold text-danger fs-6" id="modalShowExitItemTitle">
                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Keluarkan dari katalog aktif
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form id="showExitItemForm"
                      method="POST"
                      action="{{ route('elabel.dynamic.items.exit', $item) }}"
                      class="d-flex flex-column flex-grow-1 overflow-hidden"
                      style="min-height: 0;">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="modal_source" value="show_exit">
                    <div class="modal-body overflow-y-auto flex-grow-1">
                        <div class="bg-body-tertiary border rounded-3 p-3 mb-3 small">
                            <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Identitas &amp; Lokasi Saat Ini</div>
                            <div class="font-monospace fw-bold text-navy mt-1">{{ $item->register_no ?: '-' }}</div>
                            <div class="fw-semibold text-body text-break">{{ $item->nama_dokumen }}</div>
                            <div class="text-secondary mt-2 pt-2 border-top">
                                <strong>Lokasi:</strong> <span class="font-monospace">{{ $originLocationText }}</span>
                            </div>
                        </div>

                        @if(!empty($hasActivePhysicalLoan))
                            <div class="alert alert-danger border-0 bg-danger-subtle text-danger-emphasis rounded-3 small mb-3">
                                <div class="fw-bold mb-1"><i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Tidak Dapat Dikeluarkan Saat Ini</div>
                                <div>Dokumen ini sedang dipinjam secara fisik. Selesaikan pengembalian terlebih dahulu pada menu Pengembalian sebelum mengeluarkan arsip.</div>
                            </div>
                        @else
                            <div class="alert alert-warning border-0 bg-warning-subtle text-warning-emphasis rounded-3 small mb-3">
                                <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Dampak pada Slot Penyimpanan</div>
                                @if($isItemElectronic)
                                    <div>Status dokumen akan berubah menjadi <strong>Keluar</strong>. Berkas digital dan seluruh riwayat tetap tersimpan dan dapat dipulihkan kembali.</div>
                                @else
                                    <div>Slot box fisik <span class="font-monospace fw-semibold">{{ $item->box?->nomor_box ?? '-' }}</span> akan dilepas agar tersedia kembali. Berkas digital dan seluruh riwayat tetap tersimpan dan dapat dipulihkan dari menu Arsip Keluar.</div>
                                @endif
                            </div>
                        @endif

                        <div class="mb-2">
                            <label for="showExitReasonInput" class="form-label small fw-semibold">Alasan Pengeluaran <span class="text-danger">*</span></label>
                            <textarea id="showExitReasonInput"
                                      name="reason"
                                      rows="3"
                                      class="form-control form-control-sm @error('reason') is-invalid @enderror"
                                      required
                                      maxlength="1000"
                                      @disabled(!empty($hasActivePhysicalLoan))
                                      placeholder="Misal: Diserahkan ke Inspektorat sesuai Berita Acara">{{ $modalSource === 'show_exit' ? old('reason') : '' }}</textarea>
                            @error('reason')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="modal-footer border-top flex-shrink-0 d-flex justify-content-between gap-2">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit"
                                class="btn btn-danger btn-sm"
                                @if(!empty($hasActivePhysicalLoan)) data-permanently-disabled="1" @endif
                                @disabled(!empty($hasActivePhysicalLoan))>
                            <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Ya, Keluarkan dari katalog aktif
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof window.bootstrap === 'undefined' || !window.bootstrap.Modal) return;

        const activeModalSource = @json($errors->any() ? $modalSource : '');
        const foldersByBox = @json($movementFoldersByBox);
        const boxNames = @json($movementBoxNames);
        const originText = @json($originLocationText);
        const isItemElectronic = @json($isItemElectronic);
        const defaultRequesterName = @json((string) (auth()->user()?->name ?? ''));

        const modalIds = ['modalShowServiceRequest', 'modalShowMovement', 'modalShowExitItem', 'modalArchivePreview'];
        const hideOtherModals = function (currentId) {
            modalIds.forEach(function (id) {
                if (id === currentId) return;
                const el = document.getElementById(id);
                if (!el) return;
                const inst = bootstrap.Modal.getInstance(el);
                if (inst) inst.hide();
            });
        };

        const clearValidationUi = function (formEl) {
            formEl.querySelectorAll('.is-invalid').forEach(function (el) {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });
            formEl.querySelectorAll('.invalid-feedback').forEach(function (el) {
                el.classList.add('d-none');
            });
        };

        // Toggle due_on visibility based on jenis_layanan
        const jenisSelect = document.getElementById('showServiceJenis');
        const dueGroup = document.getElementById('showServiceDueOnGroup');
        const dueInput = document.getElementById('showServiceDueOn');
        const syncDueState = function () {
            if (!jenisSelect || !dueGroup || !dueInput) return;
            const isScan = jenisSelect.value === 'scan_digital';
            dueGroup.classList.toggle('d-none', isScan);
            dueInput.disabled = isScan;
            if (isScan) dueInput.value = '';
        };
        if (jenisSelect) {
            jenisSelect.addEventListener('change', syncDueState);
            syncDueState();
        }

        // Dynamic folder list & movement summary
        const moveBoxSelect = document.getElementById('showMovementToBox');
        const moveFolderSelect = document.getElementById('showMovementToFolder');
        const moveSummaryBox = document.getElementById('showMovementSummary');
        const moveSummaryText = document.getElementById('showMovementSummaryText');
        const updateMoveSummary = function () {
            if (!moveBoxSelect || !moveFolderSelect || !moveSummaryBox || !moveSummaryText) return;
            const boxId = moveBoxSelect.value;
            if (!boxId) {
                moveSummaryBox.classList.add('d-none');
                return;
            }
            const targetBoxName = boxNames[boxId] || boxNames[Number(boxId)] || ('Box #' + boxId);
            const selectedFolderOpt = moveFolderSelect.options[moveFolderSelect.selectedIndex];
            const folderPart = moveFolderSelect.value && selectedFolderOpt ? (' / ' + selectedFolderOpt.textContent) : '';
            moveSummaryText.textContent = originText + ' → ' + targetBoxName + folderPart;
            moveSummaryBox.classList.remove('d-none');
        };
        const populateMoveFolders = function (boxId) {
            if (!moveFolderSelect) return;
            const list = boxId ? (foldersByBox[boxId] || foldersByBox[Number(boxId)] || []) : [];
            moveFolderSelect.innerHTML = '<option value="">-- Tanpa Map --</option>';
            list.forEach(function (f) {
                const opt = document.createElement('option');
                opt.value = String(f.id);
                opt.textContent = f.label;
                moveFolderSelect.appendChild(opt);
            });
            updateMoveSummary();
        };
        if (moveBoxSelect && moveFolderSelect) {
            moveBoxSelect.addEventListener('change', function () {
                populateMoveFolders(moveBoxSelect.value);
            });
            moveFolderSelect.addEventListener('change', updateMoveSummary);
            updateMoveSummary();
        }

        const wireModalForm = function (modalId, formId, triggerSelector, focusSelector, sourceKey, resetToCleanFn) {
            const modalEl = document.getElementById(modalId);
            const formEl = document.getElementById(formId);
            if (!modalEl || !formEl) return;

            let lastTrigger = null;
            let isDirty = activeModalSource === sourceKey;
            let isSubmitting = false;

            document.querySelectorAll(triggerSelector).forEach(function (el) {
                el.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    lastTrigger = el;
                    hideOtherModals(modalId);
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                });
            });

            formEl.addEventListener('input', function () { isDirty = true; });
            formEl.addEventListener('change', function () { isDirty = true; });

            formEl.addEventListener('submit', function (ev) {
                if (isSubmitting) {
                    ev.preventDefault();
                    return;
                }
                isSubmitting = true;
                isDirty = false;
                formEl.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
            });

            modalEl.addEventListener('hide.bs.modal', function (ev) {
                if (isSubmitting || !isDirty) return;
                if (!window.confirm('Ada isian formulir yang belum disimpan. Tutup dialog dan buang perubahan?')) {
                    ev.preventDefault();
                    return;
                }
                if (typeof resetToCleanFn === 'function') {
                    resetToCleanFn(formEl);
                }
                clearValidationUi(formEl);
                isDirty = false;
                document.dispatchEvent(new CustomEvent('arsip:form-clean', { detail: { form: formEl } }));
            });

            modalEl.addEventListener('shown.bs.modal', function () {
                const focusEl = focusSelector ? modalEl.querySelector(focusSelector) : null;
                if (focusEl && !focusEl.disabled && typeof focusEl.focus === 'function') {
                    focusEl.focus();
                }
            });

            modalEl.addEventListener('hidden.bs.modal', function () {
                isSubmitting = false;
                formEl.querySelectorAll('button[type="submit"]').forEach(function (b) {
                    if (!b.hasAttribute('data-permanently-disabled')) {
                        b.disabled = false;
                    }
                });
                if (lastTrigger && document.body.contains(lastTrigger) && typeof lastTrigger.focus === 'function') {
                    lastTrigger.focus({ preventScroll: true });
                }
            });
        };

        wireModalForm('modalShowServiceRequest', 'showServiceRequestForm', '.js-open-show-service-modal', '#showServiceKeperluan', 'show_service', function (formEl) {
            if (jenisSelect) jenisSelect.value = isItemElectronic ? 'scan_digital' : 'pinjam_fisik';
            const reqName = formEl.querySelector('#showServiceRequesterName');
            const reqOrg = formEl.querySelector('#showServiceRequesterOrg');
            const keperluan = formEl.querySelector('#showServiceKeperluan');
            if (reqName) reqName.value = defaultRequesterName;
            if (reqOrg) reqOrg.value = '';
            if (dueInput) dueInput.value = '';
            if (keperluan) keperluan.value = '';
            syncDueState();
        });

        wireModalForm('modalShowMovement', 'showMovementForm', '.js-open-show-movement-modal', '#showMovementToBox', 'show_movement', function (formEl) {
            if (moveBoxSelect) moveBoxSelect.value = '';
            populateMoveFolders('');
            const reason = formEl.querySelector('#showMovementReason');
            if (reason) reason.value = '';
        });

        wireModalForm('modalShowExitItem', 'showExitItemForm', '.js-open-show-exit-modal', '#showExitReasonInput', 'show_exit', function (formEl) {
            const reason = formEl.querySelector('#showExitReasonInput');
            if (reason) reason.value = '';
        });

        // Reopen modal on server validation failure
        if (activeModalSource === 'show_service') {
            const el = document.getElementById('modalShowServiceRequest');
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
        } else if (activeModalSource === 'show_movement') {
            const el = document.getElementById('modalShowMovement');
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
        } else if (activeModalSource === 'show_exit') {
            const el = document.getElementById('modalShowExitItem');
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
        }
    });
    </script>
@endif
