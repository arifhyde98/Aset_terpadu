@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-sliders2-vertical me-2 text-primary"></i>Form Builder Berversi</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>. Menerbitkan versi baru tidak mengubah data dokumen pada versi lama.</p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-5">
            <form method="POST" action="{{ route('elabel.dynamic.forms.types.store') }}" class="card border-0 shadow-sm rounded-4 p-3 js-form-builder" data-preview-target="createTypePreview">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Tambah Jenis Arsip Baru (v1)</h6>
                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-5">
                        <label class="form-label small fw-semibold">Kode Jenis</label>
                        <input type="text" name="kode" class="form-control form-control-sm font-monospace" placeholder="STG" required maxlength="50">
                    </div>
                    <div class="col-12 col-sm-7">
                        <label class="form-label small fw-semibold">Nama Jenis Arsip</label>
                        <input type="text" name="nama" class="form-control form-control-sm" placeholder="Surat Tugas" required maxlength="150">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-2 mb-2">
                    <label class="form-label small fw-semibold mb-0">Kolom Metadata Awal (Opsional)</label>
                    <button type="button" class="btn btn-outline-secondary btn-sm js-add-field-row">
                        <i class="bi bi-plus-lg me-1"></i>Tambah Kolom
                    </button>
                </div>

                <div class="js-field-rows d-flex flex-column gap-2 mb-2" data-next-index="1">
                    <div class="border rounded-3 p-2 bg-light js-field-row">
                        <div class="row g-1 mb-1">
                            <div class="col-12 col-sm-4"><input type="text" name="schema_fields[0][name]" class="form-control form-control-sm font-monospace js-f-name" placeholder="tujuan"></div>
                            <div class="col-12 col-sm-4"><input type="text" name="schema_fields[0][label]" class="form-control form-control-sm js-f-label" placeholder="Tujuan"></div>
                            <div class="col-12 col-sm-4">
                                <select name="schema_fields[0][type]" class="form-select form-select-sm js-f-type">
                                    <option value="text">Teks</option>
                                    <option value="textarea">Paragraf</option>
                                    <option value="number">Angka</option>
                                    <option value="date">Tanggal</option>
                                    <option value="select">Pilihan (Select)</option>
                                    <option value="checkbox">Centang</option>
                                </select>
                            </div>
                        </div>
                        <div class="row g-1 align-items-center">
                            <div class="col-12 col-sm-7">
                                <input type="text" name="schema_fields[0][options]" class="form-control form-control-sm js-f-options" placeholder="Opsi pilihan (pisahkan koma, khusus Select)">
                            </div>
                            <div class="col-8 col-sm-3">
                                <label class="form-check small mb-0">
                                    <input class="form-check-input js-f-required" type="checkbox" name="schema_fields[0][required]" value="1" checked>
                                    <span class="form-check-label">Wajib</span>
                                </label>
                            </div>
                            <div class="col-4 col-sm-2 text-end">
                                <button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="border rounded-3 p-2 bg-white mb-3">
                    <div class="small fw-semibold text-secondary mb-1">Pratinjau Skema</div>
                    <div id="createTypePreview" class="row g-2 small text-muted">Belum ada kolom.</div>
                </div>

                <button type="submit" class="btn btn-primary btn-sm">Buat Jenis Arsip (v1)</button>
            </form>
        </div>

        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Kode</th>
                                <th>Jenis Arsip</th>
                                <th>Versi</th>
                                <th>Kolom</th>
                                <th class="text-end pe-3">Terbitkan Versi Baru</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($types as $type)
                                @php
                                    $currentFields = $type->latestVersion?->schema_fields ?? ($type->schema_fields ?? []);
                                    $nextIdx = count($currentFields);
                                @endphp
                                <tr>
                                    <td class="ps-3 font-monospace fw-semibold">{{ $type->kode }}</td>
                                    <td class="fw-semibold text-navy">{{ $type->nama }}</td>
                                    <td><span class="badge bg-primary-subtle text-primary">v{{ $type->latestVersion?->version ?? 1 }}</span></td>
                                    <td class="small">{{ count($currentFields) }} kolom ({{ $type->versions->count() }} versi)</td>
                                    <td class="text-end pe-3">
                                        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#publishVersion-{{ $type->id }}">
                                            Terbitkan v{{ ($type->latestVersion?->version ?? 1) + 1 }}
                                        </button>
                                    </td>
                                </tr>
                                <tr class="collapse" id="publishVersion-{{ $type->id }}">
                                    <td colspan="5" class="bg-light p-3">
                                        <form method="POST" action="{{ route('elabel.dynamic.types.versions.store', $type) }}" class="js-form-builder" data-preview-target="previewType-{{ $type->id }}">
                                            @csrf
                                            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <div class="small fw-semibold text-navy">Skema Versi Baru untuk {{ $type->nama }}</div>
                                                <button type="button" class="btn btn-outline-secondary btn-sm js-add-field-row">
                                                    <i class="bi bi-plus-lg me-1"></i>Tambah Kolom
                                                </button>
                                            </div>
                                            <div class="js-field-rows d-flex flex-column gap-2 mb-2" data-next-index="{{ $nextIdx + 1 }}">
                                                @foreach($currentFields as $idx => $cf)
                                                    @php
                                                        $optsStr = is_array($cf['options'] ?? null) ? implode(', ', $cf['options']) : (string) ($cf['options'] ?? '');
                                                    @endphp
                                                    <div class="border rounded-3 p-2 bg-white js-field-row">
                                                        <div class="row g-1 mb-1">
                                                            <div class="col-12 col-sm-4"><input type="text" name="schema_fields[{{ $idx }}][name]" value="{{ $cf['name'] ?? '' }}" class="form-control form-control-sm font-monospace js-f-name" required></div>
                                                            <div class="col-12 col-sm-4"><input type="text" name="schema_fields[{{ $idx }}][label]" value="{{ $cf['label'] ?? '' }}" class="form-control form-control-sm js-f-label" required></div>
                                                            <div class="col-12 col-sm-4">
                                                                <select name="schema_fields[{{ $idx }}][type]" class="form-select form-select-sm js-f-type">
                                                                    @foreach(['text', 'textarea', 'number', 'date', 'select', 'checkbox'] as $ft)
                                                                        <option value="{{ $ft }}" @selected(($cf['type'] ?? 'text') === $ft)>{{ $ft }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="row g-1 align-items-center">
                                                            <div class="col-12 col-sm-7">
                                                                <input type="text" name="schema_fields[{{ $idx }}][options]" value="{{ $optsStr }}" class="form-control form-control-sm js-f-options" placeholder="Opsi pilihan (pisahkan koma, khusus Select)">
                                                            </div>
                                                            <div class="col-8 col-sm-3">
                                                                <label class="form-check small mb-0">
                                                                    <input type="checkbox" name="schema_fields[{{ $idx }}][required]" value="1" class="form-check-input js-f-required" @checked(!empty($cf['required']))>
                                                                    <span class="form-check-label">Wajib</span>
                                                                </label>
                                                            </div>
                                                            <div class="col-4 col-sm-2 text-end">
                                                                <button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom"><i class="bi bi-trash"></i></button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                                <div class="border rounded-3 p-2 bg-white js-field-row">
                                                    <div class="row g-1 mb-1">
                                                        <div class="col-12 col-sm-4"><input type="text" name="schema_fields[{{ $nextIdx }}][name]" class="form-control form-control-sm font-monospace js-f-name" placeholder="kolom_baru"></div>
                                                        <div class="col-12 col-sm-4"><input type="text" name="schema_fields[{{ $nextIdx }}][label]" class="form-control form-control-sm js-f-label" placeholder="Label Kolom Baru"></div>
                                                        <div class="col-12 col-sm-4">
                                                            <select name="schema_fields[{{ $nextIdx }}][type]" class="form-select form-select-sm js-f-type">
                                                                <option value="text">text</option>
                                                                <option value="textarea">textarea</option>
                                                                <option value="number">number</option>
                                                                <option value="date">date</option>
                                                                <option value="select">select</option>
                                                                <option value="checkbox">checkbox</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="row g-1 align-items-center">
                                                        <div class="col-12 col-sm-7">
                                                            <input type="text" name="schema_fields[{{ $nextIdx }}][options]" class="form-control form-control-sm js-f-options" placeholder="Opsi pilihan (pisahkan koma, khusus Select)">
                                                        </div>
                                                        <div class="col-8 col-sm-3">
                                                            <label class="form-check small mb-0">
                                                                <input type="checkbox" name="schema_fields[{{ $nextIdx }}][required]" value="1" class="form-check-input js-f-required">
                                                                <span class="form-check-label">Wajib</span>
                                                            </label>
                                                        </div>
                                                        <div class="col-4 col-sm-2 text-end">
                                                            <button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom"><i class="bi bi-trash"></i></button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="border rounded-3 p-2 bg-white mb-2">
                                                <div class="small fw-semibold text-secondary mb-1">Pratinjau Skema</div>
                                                <div id="previewType-{{ $type->id }}" class="row g-2 small text-muted"></div>
                                            </div>
                                            <button type="submit" class="btn btn-primary btn-sm">Terbitkan Versi Baru</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada jenis arsip pada unit ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function buildFieldRow(idx) {
        const wrapper = document.createElement('div');
        wrapper.className = 'border rounded-3 p-2 bg-white js-field-row';
        wrapper.innerHTML =
            '<div class="row g-1 mb-1">' +
                '<div class="col-12 col-sm-4"><input type="text" name="schema_fields[' + idx + '][name]" class="form-control form-control-sm font-monospace js-f-name" placeholder="nama_kolom"></div>' +
                '<div class="col-12 col-sm-4"><input type="text" name="schema_fields[' + idx + '][label]" class="form-control form-control-sm js-f-label" placeholder="Label Kolom"></div>' +
                '<div class="col-12 col-sm-4"><select name="schema_fields[' + idx + '][type]" class="form-select form-select-sm js-f-type">' +
                    '<option value="text">text</option><option value="textarea">textarea</option><option value="number">number</option>' +
                    '<option value="date">date</option><option value="select">select</option><option value="checkbox">checkbox</option>' +
                '</select></div>' +
            '</div>' +
            '<div class="row g-1 align-items-center">' +
                '<div class="col-12 col-sm-7"><input type="text" name="schema_fields[' + idx + '][options]" class="form-control form-control-sm js-f-options" placeholder="Opsi pilihan (pisahkan koma, khusus Select)"></div>' +
                '<div class="col-8 col-sm-3"><label class="form-check small mb-0"><input type="checkbox" name="schema_fields[' + idx + '][required]" value="1" class="form-check-input js-f-required"><span class="form-check-label">Wajib</span></label></div>' +
                '<div class="col-4 col-sm-2 text-end"><button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom"><i class="bi bi-trash"></i></button></div>' +
            '</div>';
        return wrapper;
    }

    function renderPreview(form) {
        const targetId = form.getAttribute('data-preview-target');
        const preview = targetId ? document.getElementById(targetId) : null;
        if (!preview) return;
        preview.textContent = '';

        const rows = form.querySelectorAll('.js-field-row');
        let rendered = 0;
        rows.forEach(function (row) {
            const name = (row.querySelector('.js-f-name')?.value || '').trim();
            const labelText = (row.querySelector('.js-f-label')?.value || '').trim() || name;
            const type = row.querySelector('.js-f-type')?.value || 'text';
            const optionsRaw = row.querySelector('.js-f-options')?.value || '';
            const req = Boolean(row.querySelector('.js-f-required')?.checked);
            if (!name && !labelText) return;

            rendered++;
            const col = document.createElement('div');
            col.className = 'col-12 col-md-6';

            const lbl = document.createElement('label');
            lbl.className = 'form-label small fw-semibold mb-1';
            lbl.textContent = labelText;
            if (req) {
                const star = document.createElement('span');
                star.className = 'text-danger ms-1';
                star.textContent = '*';
                lbl.appendChild(star);
            }
            col.appendChild(lbl);

            let el;
            if (type === 'textarea') {
                el = document.createElement('textarea');
                el.rows = 1;
                el.className = 'form-control form-control-sm';
            } else if (type === 'select') {
                el = document.createElement('select');
                el.className = 'form-select form-select-sm';
                const seenOpts = new Set();
                optionsRaw.split(',').map(function (s) { return s.trim(); }).filter(function (s) { return s !== ''; }).forEach(function (opt) {
                    if (seenOpts.has(opt)) return;
                    seenOpts.add(opt);
                    const o = document.createElement('option');
                    o.textContent = opt;
                    el.appendChild(o);
                });
            } else if (type === 'checkbox') {
                el = document.createElement('input');
                el.type = 'checkbox';
                el.className = 'form-check-input d-block';
            } else {
                el = document.createElement('input');
                el.type = (type === 'number' || type === 'date') ? type : 'text';
                el.className = 'form-control form-control-sm';
            }
            el.disabled = true;
            col.appendChild(el);
            preview.appendChild(col);
        });

        if (rendered === 0) {
            preview.textContent = 'Belum ada kolom.';
        }
    }

    document.querySelectorAll('.js-form-builder').forEach(function (form) {
        const container = form.querySelector('.js-field-rows');
        const addBtn = form.querySelector('.js-add-field-row');
        if (addBtn && container) {
            addBtn.addEventListener('click', function () {
                const nextIdx = parseInt(container.getAttribute('data-next-index') || '0', 10);
                container.appendChild(buildFieldRow(nextIdx));
                container.setAttribute('data-next-index', String(nextIdx + 1));
                renderPreview(form);
            });
        }
        form.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-remove-field-row');
            if (btn && container && container.querySelectorAll('.js-field-row').length > 1) {
                btn.closest('.js-field-row').remove();
                renderPreview(form);
            }
        });
        form.addEventListener('input', function () { renderPreview(form); });
        form.addEventListener('change', function () { renderPreview(form); });
        renderPreview(form);
    });
});
</script>
@endsection
