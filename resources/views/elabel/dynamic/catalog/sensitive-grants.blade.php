@extends('layouts.app')

@section('content')
@php
    $abilityLabels = [
        'view_metadata' => 'Lihat Metadata',
        'read_file' => 'Baca Berkas',
        'preview' => 'Pratinjau',
        'download' => 'Unduh Berkas',
        'edit' => 'Sunting',
        'loan' => 'Layanan / Pinjam',
    ];

    $grantsMapByItem = [];
    $grantExpiriesByItem = [];
    foreach ($items as $it) {
        $byUser = [];
        $expByUser = [];
        foreach ($it->activeGrants->groupBy('user_id') as $uid => $rows) {
            $byUser[(string) $uid] = $rows->pluck('ability')->values()->all();
            $expMap = [];
            foreach ($rows as $row) {
                if ($row->expires_at) {
                    $expMap[$row->ability] = $row->expires_at->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA';
                }
            }
            if (! empty($expMap)) {
                $expByUser[(string) $uid] = $expMap;
            }
        }
        $grantsMapByItem[(string) $it->id] = $byUser;
        $grantExpiriesByItem[(string) $it->id] = $expByUser;
    }
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-shield-lock-fill me-2 text-primary" aria-hidden="true"></i>Izin Dokumen Sensitif</h4>
            <p class="text-secondary small mb-0 mt-1">
                @unless($unitHeaderShown)
                    Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>.
                @endunless
                Halaman ini hanya menampilkan nomor register dan tingkat akses tanpa mengungkap metadata atau berkas.
            </p>
        </div>
        <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm">Kembali ke Katalog</a>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'settings'])

    @include('elabel.dynamic.catalog.partials.grant-review-card')

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-lg-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Register No</th>
                        <th>Tingkat Akses</th>
                        <th>Status</th>
                        <th>Izin Aktif</th>
                        <th class="text-end pe-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $grantsByUser = $item->activeGrants->groupBy('user_id');
                        @endphp
                        <tr>
                            <td class="ps-3 font-monospace fw-semibold">{{ $item->register_no }}</td>
                            <td>
                                <span class="badge bg-danger-subtle text-danger">{{ strtoupper(str_replace('_', ' ', $item->access_level)) }}</span>
                            </td>
                            <td class="small">{{ strtoupper($item->lifecycle ?? 'aktif') }}</td>
                            <td class="small">
                                @forelse($grantsByUser as $userGrants)
                                    @php $grantee = $userGrants->first()?->user; @endphp
                                    <div class="mb-1">
                                        <strong>{{ $grantee?->name ?? 'User' }}</strong>:
                                        <span class="text-secondary">{{ $userGrants->pluck('ability')->implode(', ') }}</span>
                                    </div>
                                @empty
                                    <span class="text-muted">Belum ada izin</span>
                                @endforelse
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary text-nowrap js-open-manage-grant-btn"
                                        data-item-id="{{ $item->id }}"
                                        data-action-url="{{ route('elabel.dynamic.items.grants.sync', $item) }}"
                                        data-register-no="{{ $item->register_no }}"
                                        data-access-level="{{ strtoupper(str_replace('_', ' ', $item->access_level)) }}"
                                        data-lifecycle="{{ strtoupper($item->lifecycle ?? 'aktif') }}"
                                        data-snapshot-token="{{ $grantSnapshotTokensByItem[(string) $item->id] ?? '' }}">
                                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Kelola Izin
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada dokumen sensitif pada unit ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-lg-none p-3 d-flex flex-column gap-2">
            @forelse($items as $item)
                @php
                    $grantsByUser = $item->activeGrants->groupBy('user_id');
                @endphp
                <div class="border rounded-3 p-3 bg-body-tertiary small">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                        <span class="font-monospace fw-bold text-navy">{{ $item->register_no }}</span>
                        <span class="badge bg-danger-subtle text-danger">{{ strtoupper(str_replace('_', ' ', $item->access_level)) }}</span>
                    </div>
                    <div class="text-secondary mb-2">Status: <strong>{{ strtoupper($item->lifecycle ?? 'aktif') }}</strong></div>
                    <div class="mb-2">
                        @forelse($grantsByUser as $userGrants)
                            @php $grantee = $userGrants->first()?->user; @endphp
                            <div class="mb-1">
                                <strong>{{ $grantee?->name ?? 'User' }}</strong>:
                                <span class="text-secondary">{{ $userGrants->pluck('ability')->implode(', ') }}</span>
                            </div>
                        @empty
                            <span class="text-muted">Belum ada izin aktif</span>
                        @endforelse
                    </div>
                    <button type="button"
                            class="btn btn-outline-primary btn-sm w-100 arsip-touch-btn js-open-manage-grant-btn"
                            data-item-id="{{ $item->id }}"
                            data-action-url="{{ route('elabel.dynamic.items.grants.sync', $item) }}"
                            data-register-no="{{ $item->register_no }}"
                            data-access-level="{{ strtoupper(str_replace('_', ' ', $item->access_level)) }}"
                            data-lifecycle="{{ strtoupper($item->lifecycle ?? 'aktif') }}"
                            data-snapshot-token="{{ $grantSnapshotTokensByItem[(string) $item->id] ?? '' }}">
                        <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Kelola Izin
                    </button>
                </div>
            @empty
                <div class="text-center text-secondary py-3">Belum ada dokumen sensitif pada unit ini.</div>
            @endforelse
        </div>
    </div>

    @if($items->isNotEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-3 mt-3 js-grant-fallback-form">
            <h6 class="fw-bold text-navy mb-1">
                <i class="bi bi-shield-check me-1 text-primary" aria-hidden="true"></i>Formulir Kelola Izin Langsung (Cadangan Tanpa Skrip Modal)
            </h6>
            <p class="small text-secondary mb-3">
                Gunakan formulir ini jika dialog modal tidak tersedia. Perubahan tetap dilindungi pemeriksaan konflik dan masa berlaku di server.
            </p>
            <div class="d-flex flex-column gap-3">
                @foreach($items as $item)
                    <details open class="border rounded-3 p-3 bg-body-tertiary small">
                        <summary class="fw-semibold text-navy">
                            <span class="font-monospace">{{ $item->register_no }}</span>
                            — <span class="badge bg-danger-subtle text-danger">{{ strtoupper(str_replace('_', ' ', $item->access_level)) }}</span>
                        </summary>
                        <form method="POST" action="{{ route('elabel.dynamic.items.grants.sync', $item) }}" class="mt-3 d-flex flex-column gap-2" data-register-no="{{ $item->register_no }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                            <input type="hidden" name="grant_snapshot_token" value="{{ $grantSnapshotTokensByItem[(string) $item->id] ?? '' }}">
                            <div>
                                <label class="form-label small fw-semibold mb-1">Petugas Unit Aktif</label>
                                <select name="user_id" class="form-select form-select-sm" required>
                                    <option value="">-- Pilih Petugas Unit Aktif --</option>
                                    @foreach($unitMembers as $member)
                                        <option value="{{ $member->id }}">{{ $member->name }} ({{ $member->email }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach(\App\Models\Elabel\Dynamic\ArchiveItemGrant::ABILITIES as $ability)
                                    <label class="form-check form-check-inline small mb-0">
                                        <input class="form-check-input" type="checkbox" name="abilities[]" value="{{ $ability }}">
                                        <span class="form-check-label">{{ $abilityLabels[$ability] ?? $ability }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div>
                                <button type="submit" class="btn btn-sm btn-primary">Simpan Hak Akses</button>
                            </div>
                        </form>
                        <details class="mt-3 pt-2 border-top">
                            <summary class="small text-danger fw-semibold">Cabut Semua Izin (Perlu Konfirmasi Eksplisit)</summary>
                            <form method="POST" action="{{ route('elabel.dynamic.items.grants.sync', $item) }}" class="mt-2 d-flex flex-column gap-2">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                <input type="hidden" name="grant_snapshot_token" value="{{ $grantSnapshotTokensByItem[(string) $item->id] ?? '' }}">
                                <div>
                                    <label class="form-label small fw-semibold mb-1">Petugas yang Dicabut Izinnya</label>
                                    <select name="user_id" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Petugas Unit Aktif --</option>
                                        @foreach($unitMembers as $member)
                                            <option value="{{ $member->id }}">{{ $member->name }} ({{ $member->email }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <label class="form-check small mb-0">
                                    <input type="checkbox" class="form-check-input" name="confirm_revoke_all" value="1" required>
                                    <span class="form-check-label text-danger-emphasis">Saya memastikan ingin mencabut semua izin aktif petugas terpilih pada dokumen {{ $item->register_no }}.</span>
                                </label>
                                <div>
                                    <button type="submit" name="revoke_all" value="1" class="btn btn-sm btn-danger">Konfirmasi Cabut Semua Izin</button>
                                </div>
                            </form>
                        </details>
                    </details>
                @endforeach
            </div>
        </div>
    @endif
</div>

<div class="modal fade" id="modalManageSensitiveGrant" tabindex="-1" aria-labelledby="modalManageSensitiveGrantTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom flex-shrink-0">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalManageSensitiveGrantTitle">
                    <i class="bi bi-shield-lock me-1 text-primary" aria-hidden="true"></i>Kelola Izin Dokumen Sensitif
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="manageSensitiveGrantForm"
                  method="POST"
                  action="#"
                  class="js-grant-form d-flex flex-column flex-grow-1 overflow-hidden"
                  style="min-height: 0;">
                @csrf
                @method('PUT')
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" id="grantModalSnapshotToken" name="grant_snapshot_token" value="">
                <input type="hidden" id="grantKnownActivePresent" name="known_active_present" value="1">
                <input type="hidden" id="grantRevokeAllHidden" name="revoke_all" value="1" disabled>
                <input type="hidden" id="grantModalRevocationConfirmed" name="revocation_confirmed" value="1" disabled>
                <div id="grantKnownActiveContainer"></div>
                <div class="modal-body overflow-y-auto flex-grow-1">
                    <div class="bg-body-tertiary border rounded-3 p-3 mb-3 small">
                        <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Identitas Dokumen</div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                            <span class="font-monospace fw-bold text-navy" id="grantModalRegisterNo">-</span>
                            <span class="badge bg-danger-subtle text-danger" id="grantModalAccessLevel">-</span>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis" id="grantModalLifecycle">-</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="grantModalUserSelect" class="form-label small fw-semibold">Petugas Unit Aktif <span class="text-danger">*</span></label>
                        <select id="grantModalUserSelect" name="user_id" class="form-select form-select-sm js-grant-user-select" required>
                            <option value="">-- Pilih Petugas Unit Aktif --</option>
                            @foreach($unitMembers as $member)
                                <option value="{{ $member->id }}" data-user-name="{{ $member->name }}">{{ $member->name }} ({{ $member->email }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div id="grantCurrentAbilitiesBox" class="border rounded-3 p-2 mb-3 small bg-body-tertiary d-none">
                        <div class="text-secondary fw-semibold mb-1" style="font-size: 0.75rem;">Hak Akses Saat Ini</div>
                        <div id="grantCurrentAbilitiesText" class="text-body">-</div>
                        <div id="grantCurrentExpiryNote" class="text-warning-emphasis mt-1 d-none" style="font-size: 0.75rem;"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold d-block mb-2">Hak Akses yang Diberikan</label>
                        <div class="row g-2">
                            @foreach(\App\Models\Elabel\Dynamic\ArchiveItemGrant::ABILITIES as $ability)
                                <div class="col-6">
                                    <label class="form-check small mb-0 border rounded-3 px-2 py-2 bg-body">
                                        <input class="form-check-input js-grant-ability-checkbox"
                                               type="checkbox"
                                               name="abilities[]"
                                               value="{{ $ability }}"
                                               data-label="{{ $abilityLabels[$ability] ?? $ability }}">
                                        <span class="form-check-label ms-1">
                                            <span class="fw-semibold d-block">{{ $abilityLabels[$ability] ?? $ability }}</span>
                                            <span class="text-secondary font-monospace" style="font-size: 0.72rem;">{{ $ability }}</span>
                                        </span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div id="grantDiffPreviewBox" class="rounded-3 p-3 small border d-none">
                        <div class="fw-bold mb-1" style="font-size: 0.78rem;">Ringkasan Perubahan yang Akan Disimpan</div>
                        <div id="grantDiffContent"></div>
                    </div>
                </div>
                <div class="modal-footer border-top flex-shrink-0 d-flex flex-wrap justify-content-between gap-2">
                    <button type="button" id="grantModalRevokeAllBtn" class="btn btn-sm btn-outline-danger d-none">
                        <i class="bi bi-shield-x me-1" aria-hidden="true"></i>Cabut Semua Izin
                    </button>
                    <div class="d-flex gap-2 ms-auto">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" id="grantModalSaveBtn" class="btn btn-primary btn-sm" disabled>Simpan Hak Akses</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const grantsByItem = @json($grantsMapByItem);
    const grantExpiriesByItem = @json($grantExpiriesByItem);
    const abilityLabels = @json($abilityLabels);

    const modalEl = document.getElementById('modalManageSensitiveGrant');
    const formEl = document.getElementById('manageSensitiveGrantForm');
    const regNoEl = document.getElementById('grantModalRegisterNo');
    const accessEl = document.getElementById('grantModalAccessLevel');
    const lifecycleEl = document.getElementById('grantModalLifecycle');
    const userSelect = document.getElementById('grantModalUserSelect');
    const currentBox = document.getElementById('grantCurrentAbilitiesBox');
    const currentText = document.getElementById('grantCurrentAbilitiesText');
    const currentExpiryNote = document.getElementById('grantCurrentExpiryNote');
    const snapshotTokenInput = document.getElementById('grantModalSnapshotToken');
    const knownActiveContainer = document.getElementById('grantKnownActiveContainer');
    const diffBox = document.getElementById('grantDiffPreviewBox');
    const diffContent = document.getElementById('grantDiffContent');
    const revokeBtn = document.getElementById('grantModalRevokeAllBtn');
    const revokeHidden = document.getElementById('grantRevokeAllHidden');
    const revocationConfirmedHidden = document.getElementById('grantModalRevocationConfirmed');
    const saveBtn = document.getElementById('grantModalSaveBtn');
    const checkboxes = Array.from(document.querySelectorAll('.js-grant-ability-checkbox'));

    if (!modalEl || !formEl || !userSelect || typeof window.bootstrap === 'undefined' || !window.bootstrap.Modal) {
        return;
    }

    // Sembunyikan formulir cadangan HTML hanya jika modal JS berhasil siap
    document.querySelectorAll('.js-grant-fallback-form').forEach(function (el) {
        el.classList.add('d-none');
    });

    let currentItemId = '';
    let currentRegNo = '';
    let previousUserId = '';
    let lastTriggerBtn = null;
    let isSubmitting = false;

    const getCurrentAbilitiesFor = function (uid) {
        if (!currentItemId || !uid) return [];
        const itemMap = grantsByItem[currentItemId] || {};
        return Array.isArray(itemMap[uid]) ? itemMap[uid] : [];
    };

    const getCurrentAbilities = function () {
        return getCurrentAbilitiesFor(userSelect.value);
    };

    const getCurrentExpiries = function () {
        const uid = userSelect.value;
        if (!currentItemId || !uid) return {};
        const itemExp = grantExpiriesByItem[currentItemId] || {};
        return itemExp[uid] || {};
    };

    const getSelectedAbilities = function () {
        return checkboxes.filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
    };

    const computeDiffFor = function (uid) {
        if (!uid) return { before: [], after: [], added: [], removed: [] };
        const before = getCurrentAbilitiesFor(uid);
        const after = getSelectedAbilities();
        const added = after.filter(function (ab) { return before.indexOf(ab) === -1; });
        const removed = before.filter(function (ab) { return after.indexOf(ab) === -1; });
        return { before: before, after: after, added: added, removed: removed };
    };

    const hasPendingChangesFor = function (uid) {
        const diff = computeDiffFor(uid);
        return diff.added.length > 0 || diff.removed.length > 0;
    };

    const formatList = function (arr) {
        return arr.map(function (ab) { return abilityLabels[ab] || ab; }).join(', ');
    };

    const syncKnownActiveInputs = function (abilities) {
        if (!knownActiveContainer) return;
        knownActiveContainer.innerHTML = '';
        abilities.forEach(function (ab) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'known_active_abilities[]';
            input.value = ab;
            knownActiveContainer.appendChild(input);
        });
    };

    const resetModalFormState = function () {
        userSelect.value = '';
        previousUserId = '';
        checkboxes.forEach(function (cb) { cb.checked = false; });
        if (revokeHidden) {
            revokeHidden.value = '1';
            revokeHidden.disabled = true;
        }
        if (revocationConfirmedHidden) {
            revocationConfirmedHidden.disabled = true;
        }
        syncKnownActiveInputs([]);
        updateDiffPreview();
    };

    const updateDiffPreview = function () {
        const uid = userSelect.value;
        if (!uid) {
            currentBox.classList.add('d-none');
            if (currentExpiryNote) {
                currentExpiryNote.classList.add('d-none');
                currentExpiryNote.textContent = '';
            }
            diffBox.classList.add('d-none');
            revokeBtn.classList.add('d-none');
            if (saveBtn) saveBtn.disabled = true;
            return;
        }

        const diff = computeDiffFor(uid);
        const before = diff.before;
        const after = diff.after;
        const added = diff.added;
        const removed = diff.removed;
        const hasChanges = added.length > 0 || removed.length > 0;

        currentBox.classList.remove('d-none');
        currentText.textContent = before.length > 0 ? formatList(before) : 'Belum memiliki izin aktif pada dokumen ini.';

        const expMap = getCurrentExpiries();
        const expParts = Object.keys(expMap).map(function (ab) {
            return (abilityLabels[ab] || ab) + ' s.d. ' + expMap[ab];
        });
        if (currentExpiryNote) {
            if (expParts.length > 0) {
                currentExpiryNote.textContent = 'Batas waktu aktif dipertahankan otomatis: ' + expParts.join('; ') + '.';
                currentExpiryNote.classList.remove('d-none');
            } else {
                currentExpiryNote.textContent = '';
                currentExpiryNote.classList.add('d-none');
            }
        }

        revokeBtn.classList.toggle('d-none', before.length === 0);
        if (saveBtn) saveBtn.disabled = !hasChanges || isSubmitting;

        diffBox.classList.remove('d-none', 'bg-body-tertiary', 'bg-warning-subtle', 'border-warning-subtle', 'bg-danger-subtle', 'border-danger-subtle', 'bg-success-subtle', 'border-success-subtle');
        diffContent.innerHTML = '';

        if (!hasChanges) {
            diffBox.classList.add('bg-body-tertiary');
            diffContent.textContent = 'Tidak ada perubahan hak akses.';
            return;
        }

        if (removed.length > 0 && after.length === 0) {
            diffBox.classList.add('bg-danger-subtle', 'border-danger-subtle');
        } else if (removed.length > 0) {
            diffBox.classList.add('bg-warning-subtle', 'border-warning-subtle');
        } else {
            diffBox.classList.add('bg-success-subtle', 'border-success-subtle');
        }

        if (added.length > 0) {
            const pAdd = document.createElement('div');
            pAdd.className = 'text-success-emphasis';
            pAdd.textContent = '+ Ditambahkan: ' + formatList(added);
            diffContent.appendChild(pAdd);
        }
        if (removed.length > 0) {
            const pRem = document.createElement('div');
            pRem.className = 'text-danger-emphasis fw-semibold';
            pRem.textContent = '− Dicabut: ' + formatList(removed);
            diffContent.appendChild(pRem);
        }
    };

    const syncCheckboxesFromUser = function () {
        const nextUid = userSelect.value;
        if (previousUserId !== '' && previousUserId !== nextUid && hasPendingChangesFor(previousUserId)) {
            const ok = window.confirm('Ada perubahan izin yang belum disimpan untuk petugas sebelumnya. Ganti petugas dan buang perubahan?');
            if (!ok) {
                userSelect.value = previousUserId;
                return;
            }
        }
        previousUserId = nextUid;
        const before = getCurrentAbilities();
        syncKnownActiveInputs(before);
        checkboxes.forEach(function (cb) {
            cb.checked = before.indexOf(cb.value) !== -1;
        });
        if (revokeHidden) {
            revokeHidden.value = '1';
            revokeHidden.disabled = true;
        }
        updateDiffPreview();
    };

    userSelect.addEventListener('change', syncCheckboxesFromUser);
    checkboxes.forEach(function (cb) {
        cb.addEventListener('change', updateDiffPreview);
    });

    document.querySelectorAll('.js-open-manage-grant-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            lastTriggerBtn = btn;
            isSubmitting = false;
            if (revokeBtn) revokeBtn.disabled = false;

            currentItemId = btn.dataset.itemId || '';
            currentRegNo = btn.dataset.registerNo || '-';
            formEl.setAttribute('action', btn.dataset.actionUrl || '#');
            if (snapshotTokenInput) snapshotTokenInput.value = btn.dataset.snapshotToken || '';
            if (regNoEl) regNoEl.textContent = currentRegNo;
            if (accessEl) accessEl.textContent = btn.dataset.accessLevel || '-';
            if (lifecycleEl) lifecycleEl.textContent = btn.dataset.lifecycle || '-';

            resetModalFormState();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });

    const confirmRevocation = function (title, text, onConfirm) {
        if (typeof window.Swal !== 'undefined') {
            window.Swal.fire({
                title: title,
                text: text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                confirmButtonText: 'Ya, Lanjutkan',
                cancelButtonText: 'Batal',
                reverseButtons: true,
            }).then(function (res) {
                if (res.isConfirmed) onConfirm();
            });
        } else if (window.confirm(text)) {
            onConfirm();
        }
    };

    revokeBtn.addEventListener('click', function () {
        if (!userSelect.value || isSubmitting) return;
        const opt = userSelect.options[userSelect.selectedIndex];
        const userName = opt ? (opt.getAttribute('data-user-name') || opt.textContent.trim()) : 'petugas terpilih';
        const before = getCurrentAbilities();
        const text = 'Cabut semua izin (' + formatList(before) + ') untuk ' + userName + ' pada dokumen ' + currentRegNo + '?';
        confirmRevocation('Cabut Semua Izin?', text, function () {
            isSubmitting = true;
            if (saveBtn) saveBtn.disabled = true;
            if (revokeBtn) revokeBtn.disabled = true;
            checkboxes.forEach(function (cb) { cb.checked = false; });
            if (revokeHidden) {
                revokeHidden.value = '1';
                revokeHidden.disabled = false;
            }
            if (revocationConfirmedHidden) {
                revocationConfirmedHidden.disabled = false;
            }
            formEl.submit();
        });
    });

    formEl.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' && (!userSelect.value || !hasPendingChangesFor(userSelect.value))) {
            ev.preventDefault();
        }
    });

    formEl.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        if (!userSelect.value || !hasPendingChangesFor(userSelect.value)) {
            ev.preventDefault();
            updateDiffPreview();
            return;
        }
        if (revokeHidden) {
            revokeHidden.value = '1';
            revokeHidden.disabled = true;
        }

        const diff = computeDiffFor(userSelect.value);
        const after = diff.after;
        const removed = diff.removed;

        if (removed.length > 0 && after.length === 0) {
            ev.preventDefault();
            const opt = userSelect.options[userSelect.selectedIndex];
            const userName = opt ? (opt.getAttribute('data-user-name') || opt.textContent.trim()) : 'petugas terpilih';
            const text = 'Semua izin (' + formatList(removed) + ') untuk ' + userName + ' pada dokumen ' + currentRegNo + ' akan dicabut. Lanjutkan?';
            confirmRevocation('Konfirmasi Pencabutan Semua Izin', text, function () {
                isSubmitting = true;
                if (saveBtn) saveBtn.disabled = true;
                if (revokeBtn) revokeBtn.disabled = true;
                if (revokeHidden) {
                    revokeHidden.value = '1';
                    revokeHidden.disabled = false;
                }
                if (revocationConfirmedHidden) {
                    revocationConfirmedHidden.disabled = false;
                }
                formEl.submit();
            });
            return;
        }

        if (removed.length > 0) {
            ev.preventDefault();
            const opt = userSelect.options[userSelect.selectedIndex];
            const userName = opt ? (opt.getAttribute('data-user-name') || opt.textContent.trim()) : 'petugas terpilih';
            const text = 'Izin (' + formatList(removed) + ') untuk ' + userName + ' pada dokumen ' + currentRegNo + ' akan dicabut. Simpan perubahan?';
            confirmRevocation('Konfirmasi Perubahan Izin', text, function () {
                isSubmitting = true;
                if (saveBtn) saveBtn.disabled = true;
                if (revokeBtn) revokeBtn.disabled = true;
                if (revocationConfirmedHidden) {
                    revocationConfirmedHidden.disabled = false;
                }
                formEl.submit();
            });
            return;
        }

        isSubmitting = true;
        if (saveBtn) saveBtn.disabled = true;
        if (revokeBtn) revokeBtn.disabled = true;
    });

    modalEl.addEventListener('hide.bs.modal', function (ev) {
        if (isSubmitting) return;
        if (userSelect.value && hasPendingChangesFor(userSelect.value)) {
            const ok = window.confirm('Ada perubahan hak akses yang belum disimpan. Tutup dialog dan buang perubahan?');
            if (!ok) {
                ev.preventDefault();
                return;
            }
        }
        resetModalFormState();
        document.dispatchEvent(new CustomEvent('arsip:form-clean', { detail: { form: formEl } }));
    });

    modalEl.addEventListener('shown.bs.modal', function () {
        userSelect.focus();
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        isSubmitting = false;
        if (revokeBtn) revokeBtn.disabled = false;
        if (lastTriggerBtn && document.body.contains(lastTriggerBtn) && typeof lastTriggerBtn.focus === 'function') {
            lastTriggerBtn.focus({ preventScroll: true });
        }
    });
});
</script>
@endsection
