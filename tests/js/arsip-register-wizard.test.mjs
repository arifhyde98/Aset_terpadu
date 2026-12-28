import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(__dirname, '../..');
const createBladePath = path.join(repoRoot, 'resources/views/elabel/dynamic/catalog/partials/register-wizard.blade.php');

function createBladeHarness(opts = {}) {
    const schemas = opts.schemas || {
        1: [
            { name: 'tujuan', label: 'Tujuan', type: 'text', required: true },
            { name: 'terverifikasi', label: 'Sudah Verifikasi', type: 'checkbox', required: false },
        ],
        2: [
            { name: 'nomor_sk', label: 'Nomor SK', type: 'text', required: true },
        ],
    };
    const rooms = opts.rooms || [
        { id: 10, kode: 'R-01', nama: 'Ruang Utama', racks: [{ id: 100, room_id: 10, kode: 'RAK-A', levels: 3 }] },
    ];
    const boxes = opts.boxes || [
        {
            id: 1000,
            archive_type_id: 1,
            archive_type_nama: 'Surat Tugas',
            nomor_box: 'BOX-STG-01',
            has_verified_rack: true,
            room_id: 10,
            rack_id: 100,
            shelf_no: 1,
            location_short: 'R-01 / RAK-A / T1',
            location_path: 'R-01 → RAK-A → T1 → BOX-STG-01',
            option_label: 'BOX-STG-01 · R-01 / RAK-A / T1',
            folders: [{ id: 500, kode: 'MAP-01', label: 'MAP-01 — Triwulan I' }],
        },
        {
            id: 2000,
            archive_type_id: 2,
            archive_type_nama: 'SK Penghapusan',
            nomor_box: 'BOX-SKP-01',
            has_verified_rack: true,
            room_id: 10,
            rack_id: 100,
            shelf_no: 2,
            location_short: 'R-01 / RAK-A / T2',
            location_path: 'R-01 → RAK-A → T2 → BOX-SKP-01',
            option_label: 'BOX-SKP-01 · R-01 / RAK-A / T2',
            folders: [],
        },
    ];

    const byId = new Map();
    let activeElement = null;

    class ClassList {
        constructor(init = '') { this.set = new Set(init.split(/\s+/).filter(Boolean)); }
        add(...c) { c.forEach((x) => x && this.set.add(x)); }
        remove(...c) { c.forEach((x) => x && this.set.delete(x)); }
        contains(x) { return this.set.has(x); }
        toggle(x, force) {
            if (force === undefined) {
                if (this.set.has(x)) this.set.delete(x); else this.set.add(x);
            } else if (force) this.set.add(x);
            else this.set.delete(x);
        }
        toString() { return [...this.set].join(' '); }
    }

    class El {
        constructor(tag, attrs = {}) {
            this.tagName = tag.toUpperCase();
            this.attrs = { ...attrs };
            this.id = attrs.id || '';
            this.name = attrs.name || '';
            this.type = attrs.type || (this.tagName === 'BUTTON' ? 'submit' : '');
            this.value = attrs.value || '';
            this.checked = false;
            this.disabled = false;
            this.required = false;
            this.files = [];
            this.dataset = {};
            this.classList = new ClassList(attrs.class || '');
            this.children = [];
            this.parent = null;
            this.listeners = new Map();
            this._text = '';
            if (this.id) byId.set(this.id, this);
        }
        get className() { return this.classList.toString(); }
        set className(v) { this.classList = new ClassList(String(v || '')); }
        get textContent() {
            if (this.children.length === 0) return this._text;
            return [this._text, ...this.children.map((c) => c.textContent)].filter(Boolean).join(' ');
        }
        set textContent(v) { this._text = String(v ?? ''); this.children = []; }
        set innerHTML(v) { this._text = String(v ?? ''); this.children = []; }
        get options() { return this.children.filter((c) => c.tagName === 'OPTION'); }
        get selectedIndex() {
            const idx = this.options.findIndex((o) => String(o.value) === String(this.value));
            return idx >= 0 ? idx : 0;
        }
        appendChild(c) {
            c.parent = this;
            this.children.push(c);
            if (c.id) byId.set(c.id, c);
            if (this.tagName === 'SELECT' && c.tagName === 'OPTION' && c.selected) this.value = c.value;
            return c;
        }
        setAttribute(k, v) {
            this.attrs[k] = String(v);
            if (k === 'id') { this.id = String(v); byId.set(this.id, this); }
        }
        getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
        hasAttribute(k) { return k in this.attrs; }
        removeAttribute(k) { delete this.attrs[k]; }
        addEventListener(t, fn) {
            if (!this.listeners.has(t)) this.listeners.set(t, []);
            this.listeners.get(t).push(fn);
        }
        dispatchEvent(ev) {
            ev.target = ev.target || this;
            ev.preventDefault = ev.preventDefault || (() => { ev.defaultPrevented = true; });
            [...(this.listeners.get(ev.type) || [])].forEach((fn) => fn.call(this, ev));
            if (this.parent && ev.bubbles !== false) this.parent.dispatchEvent(ev);
            return !ev.defaultPrevented;
        }
        click() {
            if (this.disabled) return;
            this.dispatchEvent({ type: 'click', bubbles: true });
            if (this.tagName === 'BUTTON' && this.type === 'submit') {
                byId.get('archiveRegisterForm').dispatchEvent({ type: 'submit', bubbles: false });
            }
        }
        focus() { activeElement = this; }
        scrollIntoView() {}
        querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
        querySelectorAll(sel) {
            const out = [];
            const match = (node) => sel.split(',').map((s) => s.trim()).some((p) => {
                if (p.startsWith('.')) return node.classList.contains(p.slice(1));
                if (p.startsWith('[') && p.endsWith(']')) {
                    const inner = p.slice(1, -1);
                    if (inner.includes('=')) {
                        const [k, v] = inner.split('=');
                        return node.getAttribute(k) === v.replace(/^["']|["']$/g, '');
                    }
                    return node.hasAttribute(inner);
                }
                return node.tagName === p.toUpperCase();
            });
            const walk = (n) => {
                for (const c of n.children) {
                    if (match(c)) out.push(c);
                    walk(c);
                }
            };
            walk(this);
            return out;
        }
    }

    const form = new El('form', { id: 'archiveRegisterForm' });
    form.dataset = {
        unitId: '1',
        unitLabel: 'UNIT-1 — Bidang Aset',
        refreshUrl: '/refresh',
        initialErrorStep: String(opts.initialErrorStep || 0),
    };

    const add = (parent, tag, id, extra = {}) => {
        const node = new El(tag, { id, ...extra });
        parent.appendChild(node);
        return node;
    };

    const stepper = add(form, 'nav', 'archiveWizardStepper', { class: 'd-none' });
    add(stepper, 'button', 'wizardStepBtn1', { type: 'button' });
    add(stepper, 'button', 'wizardStepBtn2', { type: 'button' });
    add(stepper, 'button', 'wizardStepBtn3', { type: 'button' });

    const errSummary = add(form, 'div', 'wizardClientErrorSummary', { class: 'd-none' });
    add(errSummary, 'ul', 'wizardClientErrorList');

    const step1 = add(form, 'section', 'wizardStep1');
    add(step1, 'h6', 'wizardStep1Heading', { 'data-wizard-heading': '1' });
    const typeSelect = add(step1, 'select', 'archiveTypeSelect');
    [{ v: '', t: '-- Pilih --' }, { v: '1', t: 'STG — Surat Tugas', sel: true }, { v: '2', t: 'SKP — SK Penghapusan' }].forEach((o) => {
        const opt = new El('option', { value: o.v });
        opt.textContent = o.t;
        if (o.sel) opt.selected = true;
        typeSelect.appendChild(opt);
    });
    const mediumSelect = add(step1, 'select', 'archiveMediumSelect');
    [{ v: 'fisik', t: 'Fisik', sel: true }, { v: 'elektronik', t: 'Elektronik' }, { v: 'keduanya', t: 'Fisik & Digital' }].forEach((o) => {
        const opt = new El('option', { value: o.v });
        opt.textContent = o.t;
        if (o.sel) opt.selected = true;
        mediumSelect.appendChild(opt);
    });
    add(step1, 'input', 'archiveNomorDokumen', { type: 'text' });
    const tahun = add(step1, 'input', 'archiveTahunDokumen', { type: 'number', value: '2026' });
    tahun.value = '2026';
    add(step1, 'input', 'archiveNamaDokumen', { type: 'text' });
    const metaContainer = add(step1, 'div', 'dynamicMetadataFields');
    add(metaContainer, 'input', 'meta-field-tujuan', { type: 'text', name: 'metadata[tujuan]' });
    add(metaContainer, 'input', 'meta-field-terverifikasi', { type: 'checkbox', name: 'metadata[terverifikasi]' });
    const step1Nav = add(step1, 'div', 'wizardStep1Nav', { class: 'd-none' });
    add(step1Nav, 'button', 'btnWizardStep1Next', { type: 'button' });

    const step2 = add(form, 'section', 'wizardStep2');
    add(step2, 'h6', 'wizardStep2Heading', { 'data-wizard-heading': '2' });
    add(step2, 'div', 'archiveElectronicNotice', { class: 'd-none' });
    const phys = add(step2, 'div', 'archivePhysicalStorageSection');
    const fDetails = add(phys, 'details', 'archiveLocationFilterDetails', { class: 'd-none' });
    const fBar = add(fDetails, 'div', 'archiveLocationFilterBar', { class: 'd-none' });
    add(fBar, 'select', 'archiveFilterRoom');
    add(fBar, 'select', 'archiveFilterRack');
    add(fBar, 'select', 'archiveFilterShelf');
    add(fBar, 'button', 'btnResetLocationFilter', { type: 'button' });
    add(fBar, 'button', 'btnRefreshBoxOptions', { type: 'button' });
    add(phys, 'div', 'archiveRefreshStatus', { class: 'd-none' });
    const boxGroup = add(phys, 'div', 'archiveBoxGroup');
    add(boxGroup, 'span', 'archiveBoxReqMark');
    const boxSelect = add(boxGroup, 'select', 'archiveBoxSelect');
    boxSelect.dataset = { initialBox: '' };
    const folderGroup = add(phys, 'div', 'archiveFolderGroup');
    const folderSelect = add(folderGroup, 'select', 'archiveFolderSelect');
    folderSelect.dataset = { initialFolder: '' };
    const lostGate = add(phys, 'div', 'archiveLostFolderGate', { class: 'd-none' });
    add(lostGate, 'input', 'confirmContinueWithoutLostFolder', { type: 'checkbox' });
    const emptyNotice = add(phys, 'div', 'archiveBoxEmptyNotice', { class: 'd-none' });
    add(emptyNotice, 'span', 'archiveBoxEmptyText');
    add(emptyNotice, 'button', 'btnEmptyResetFilter', { type: 'button' });
    add(emptyNotice, 'a', 'linkOpenBoxesTab');
    add(phys, 'strong', 'archiveSelectedLocationText');

    add(step2, 'input', 'archivePrimaryFile', { type: 'file' });
    add(step2, 'span', 'archiveFileReqMark', { class: 'd-none' });
    add(step2, 'span', 'archiveFileOptLabel');
    const accessSelect = add(step2, 'select', 'archiveAccessLevel');
    ['internal', 'terbatas', 'rahasia', 'sangat_rahasia'].forEach((lvl, i) => {
        const opt = new El('option', { value: lvl });
        opt.textContent = lvl.toUpperCase();
        if (i === 0) opt.selected = true;
        accessSelect.appendChild(opt);
    });
    const sensBox = add(step2, 'div', 'archiveSensitiveNotice', { class: 'd-none' });
    add(sensBox, 'div', 'archiveSensitiveNoticeText');
    const step2Nav = add(step2, 'div', 'wizardStep2Nav', { class: 'd-none' });
    add(step2Nav, 'button', 'btnWizardStep2Back', { type: 'button' });
    add(step2Nav, 'button', 'btnWizardStep2Next', { type: 'button' });

    const step3 = add(form, 'section', 'wizardStep3', { class: 'd-none' });
    add(step3, 'h6', 'wizardStep3Heading', { 'data-wizard-heading': '3' });
    add(step3, 'div', 'wizardReviewContent');
    const step3Nav = add(step3, 'div', 'wizardStep3Nav', { class: 'd-none' });
    add(step3Nav, 'button', 'btnWizardStep3Back', { type: 'button' });

    const finalActions = add(form, 'div', 'wizardFinalActions');
    add(finalActions, 'button', 'archiveRegisterSubmitBtn', { type: 'submit' });

    const docListeners = new Map();
    const document = {
        getElementById: (id) => byId.get(id) || null,
        createElement: (tag) => new El(tag),
        addEventListener: (t, fn) => {
            if (!docListeners.has(t)) docListeners.set(t, []);
            docListeners.get(t).push(fn);
        },
        get activeElement() { return activeElement; },
    };

    form.dataset.registerOptions = JSON.stringify({ schemas, rooms, boxes });
    const script = fs.readFileSync(createBladePath, 'utf8');

    let confirmAnswer = false;
    const ctx = {
        console,
        document,
        confirm: () => confirmAnswer,
        addEventListener: () => {},
        fetch: opts.fetch || (() => Promise.reject(new Error('offline'))),
    };
    ctx.window = ctx;
    ctx.globalThis = ctx;
    vm.createContext(ctx);
    vm.runInContext(script, ctx);
    const wizard = ctx.initArchiveRegister(form, opts.onSave);

    return {
        wizard,
        el: (id) => byId.get(id),
        document,
        setConfirm: (v) => { confirmAnswer = v; },
    };
}

test('P3B Wizard: Enter sebelum Tahap 3 tidak memicu POST, Ubah menjaga nilai & file, XSS aman, klik ganda 1 submit', () => {
    const h = createBladeHarness();
    const form = h.el('archiveRegisterForm');
    assert.equal(form.getAttribute('data-wizard-active'), '1');
    assert.equal(h.el('wizardStep1').classList.contains('d-none'), false);
    assert.equal(h.el('wizardStep2').classList.contains('d-none'), true);
    assert.equal(h.el('wizardFinalActions').classList.contains('d-none'), true);

    let unpreventedSubmits = 0;
    form.addEventListener('submit', (ev) => {
        if (!ev.defaultPrevented) unpreventedSubmits += 1;
    });

    // Isi Tahap 1 dengan string berpotensi XSS untuk menguji textContent escaping
    h.el('archiveNomorDokumen').value = '094/<script>alert(1)</script>';
    h.el('archiveNamaDokumen').value = 'Perihal <b>Uji</b>';
    h.el('meta-field-tujuan').value = 'Inspektorat';

    // Tekan Enter di input Tahap 1 -> berpindah ke Tahap 2 tanpa POST
    h.el('archiveNamaDokumen').dispatchEvent({ type: 'keydown', key: 'Enter', bubbles: true });
    assert.equal(unpreventedSubmits, 0);
    assert.equal(h.el('wizardStep2').classList.contains('d-none'), false);

    // Pilih box, file asli (simulasi FileList), dan akses rahasia
    h.el('archiveBoxSelect').value = '1000';
    h.el('archiveBoxSelect').dispatchEvent({ type: 'change', bubbles: true });
    const mockFileObj = { name: 'asli-scan.pdf', size: 204800 };
    h.el('archivePrimaryFile').files = [mockFileObj];
    h.el('archiveAccessLevel').value = 'rahasia';
    h.el('archiveAccessLevel').dispatchEvent({ type: 'change', bubbles: true });
    assert.equal(h.el('archiveSensitiveNotice').classList.contains('d-none'), false);

    // Lanjut ke Tahap 3 (Periksa & Simpan)
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), false);
    assert.equal(h.el('wizardFinalActions').classList.contains('d-none'), false);
    const reviewText = h.el('wizardReviewContent').textContent;
    assert.ok(reviewText.includes('094/<script>alert(1)</script>'));
    assert.ok(reviewText.includes('asli-scan.pdf'));
    assert.ok(reviewText.includes('RAHASIA'));

    // Klik Ubah Bagian 1 -> kembali ke Tahap 1 tanpa menghapus nilai atau fileInput.files
    const editBtn1 = h.el('wizardReviewContent').querySelector('[data-wizard-edit-step="1"]');
    assert.ok(editBtn1);
    editBtn1.click();
    assert.equal(h.el('wizardStep1').classList.contains('d-none'), false);
    assert.equal(h.el('archivePrimaryFile').files[0], mockFileObj, 'FileList must stay intact across steps');

    // Kembali ke Tahap 3 lalu kirim ganda -> maksimal 1 submit tidak terblokir
    h.el('btnWizardStep1Next').click();
    h.el('btnWizardStep2Next').click();
    h.el('archiveRegisterSubmitBtn').click();
    form.dispatchEvent({ type: 'submit', bubbles: false });
    assert.equal(unpreventedSubmits, 1);
    assert.equal(h.el('archiveRegisterSubmitBtn').disabled, true);
});

test('P3B Wizard: Bentuk Elektronik menyembunyikan box & tidak memasukkan box lama ke ringkasan, batal ganti jenis menjaga metadata', () => {
    const h = createBladeHarness();
    h.el('archiveNomorDokumen').value = 'EL-001';
    h.el('archiveNamaDokumen').value = 'Dokumen Elektronik';
    h.el('meta-field-tujuan').value = 'Rapat Daring';

    // Batal ganti jenis menjaga metadata
    h.setConfirm(false);
    h.el('archiveTypeSelect').value = '2';
    h.el('archiveTypeSelect').dispatchEvent({ type: 'change', bubbles: true });
    assert.equal(h.el('archiveTypeSelect').value, '1');
    assert.equal(h.el('meta-field-tujuan').value, 'Rapat Daring');

    // Ubah ke Elektronik -> tanpa file ditolak & fokus ke fileInput
    h.el('archiveMediumSelect').value = 'elektronik';
    h.el('archiveMediumSelect').dispatchEvent({ type: 'change', bubbles: true });
    assert.equal(h.el('archivePhysicalStorageSection').classList.contains('d-none'), true);

    h.el('btnWizardStep1Next').click();
    h.el('btnWizardStep2Next').click();
    assert.equal(h.document.activeElement.id, 'archivePrimaryFile');
    assert.equal(h.el('wizardStep2').classList.contains('d-none'), false);

    // Setelah pilih file -> Tahap 3 menampilkan keterangan Elektronik tanpa box
    h.el('archivePrimaryFile').files = [{ name: 'dok-elektronik.pdf', size: 102400 }];
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), false);
    assert.ok(h.el('wizardReviewContent').textContent.includes('Tidak menggunakan box (bentuk Elektronik)'));
    assert.equal(h.el('wizardReviewContent').textContent.includes('BOX-STG-01'), false);
});

const flushMicrotasks = () => new Promise((r) => setTimeout(r, 15));

function createDeferred() {
    let resolve;
    let reject;
    const promise = new Promise((res, rej) => {
        resolve = res;
        reject = rej;
    });
    return { promise, resolve, reject };
}

function makePayload(locationShort, locationPath, folders = [{ id: 500, kode: 'MAP-01', label: 'MAP-01 — Triwulan I' }]) {
    return {
        unit_id: 1,
        rooms: [{ id: 10, kode: 'R-01', nama: 'Ruang Utama', racks: [{ id: 100, room_id: 10, kode: 'RAK-A', levels: 3 }] }],
        boxes: [
            {
                id: 1000,
                archive_type_id: 1,
                archive_type_nama: 'Surat Tugas',
                nomor_box: 'BOX-STG-01',
                has_verified_rack: true,
                room_id: 10,
                rack_id: 100,
                shelf_no: 1,
                location_short: locationShort,
                location_path: locationPath,
                option_label: 'BOX-STG-01 · ' + locationShort,
                folders,
            },
        ],
    };
}

test('P3B.1 R01: Tahan Langkah 3 & submit selama refresh tertunda, perbarui lokasi ID sama, dan izinkan tepat 1 simpan setelah tinjauan terbaru', async () => {
    const req1 = createDeferred();
    const h = createBladeHarness({
        fetch: () => req1.promise,
    });
    const form = h.el('archiveRegisterForm');
    let unpreventedSubmits = 0;
    form.addEventListener('submit', (ev) => {
        if (!ev.defaultPrevented) unpreventedSubmits += 1;
    });

    h.el('archiveNomorDokumen').value = 'R01-001';
    h.el('archiveNamaDokumen').value = 'Uji Refresh Tertunda';
    h.el('meta-field-tujuan').value = 'Audit';
    h.el('btnWizardStep1Next').click();

    h.el('archiveBoxSelect').value = '1000';
    h.el('archiveBoxSelect').dispatchEvent({ type: 'change', bubbles: true });

    // Mulai refresh asinkron yang tertunda
    h.el('btnRefreshBoxOptions').click();

    // Selama refresh berlangsung: Lanjut, Stepper 3, Enter, dan submit langsung SEMUA harus ditahan
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), true, 'Step 3 must be blocked during refresh');
    h.el('wizardStepBtn3').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), true, 'Stepper button 3 must be blocked during refresh');
    h.el('archiveBoxSelect').dispatchEvent({ type: 'keydown', key: 'Enter', bubbles: true });
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), true, 'Enter must be blocked during refresh');
    form.dispatchEvent({ type: 'submit', bubbles: false });
    assert.equal(unpreventedSubmits, 0, 'Direct submit must be blocked during refresh');

    // Selesaikan refresh dengan ID box sama (1000) tetapi lokasi baru
    req1.resolve({
        ok: true,
        status: 200,
        json: async () => makePayload('R-99 / RAK-Z / T3', 'R-99 → RAK-Z → T3 → BOX-STG-01'),
    });
    await flushMicrotasks();

    assert.equal(h.el('archiveSelectedLocationText').textContent.trim(), 'R-99 → RAK-Z → T3 → BOX-STG-01');

    // Sekarang boleh masuk Tahap 3 dan ringkasan harus menampilkan lokasi terbaru
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), false);
    const reviewText = h.el('wizardReviewContent').textContent;
    assert.ok(reviewText.includes('R-99 → RAK-Z → T3 → BOX-STG-01'), 'Review must match latest location');
    assert.equal(reviewText.includes('R-01 → RAK-A → T1'), false, 'Review must not contain stale location');

    // Satu submit sah lolos
    h.el('archiveRegisterSubmitBtn').click();
    assert.equal(unpreventedSubmits, 1);
});

test('P3B.1 R01: Kehilangan map setelah refresh menahan Tahap 3 & submit sampai dikonfirmasi', async () => {
    const req = createDeferred();
    const h = createBladeHarness({ fetch: () => req.promise });
    const form = h.el('archiveRegisterForm');
    let unpreventedSubmits = 0;
    form.addEventListener('submit', (ev) => {
        if (!ev.defaultPrevented) unpreventedSubmits += 1;
    });

    h.el('archiveNomorDokumen').value = 'R01-MAP';
    h.el('archiveNamaDokumen').value = 'Uji Map Hilang';
    h.el('meta-field-tujuan').value = 'Audit';
    h.el('btnWizardStep1Next').click();

    h.el('archiveBoxSelect').value = '1000';
    h.el('archiveBoxSelect').dispatchEvent({ type: 'change', bubbles: true });
    h.el('archiveFolderSelect').value = '500';
    h.el('archiveFolderSelect').dispatchEvent({ type: 'change', bubbles: true });

    h.el('btnRefreshBoxOptions').click();
    req.resolve({
        ok: true,
        status: 200,
        json: async () => makePayload('R-01 / RAK-A / T1', 'R-01 → RAK-A → T1 → BOX-STG-01', []),
    });
    await flushMicrotasks();

    assert.equal(h.el('archiveLostFolderGate').classList.contains('d-none'), false);
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), true, 'Step 3 blocked until lost folder confirmed');
    assert.equal(unpreventedSubmits, 0);

    // Centang konfirmasi -> boleh ke Tahap 3 & 1 submit sah
    h.el('confirmContinueWithoutLostFolder').checked = true;
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), false);
    h.el('archiveRegisterSubmitBtn').click();
    assert.equal(unpreventedSubmits, 1);
});

test('P3B.1 R01: Dua respons terbalik (out-of-order) tidak menimpa data baru atau membuka kunci prematur', async () => {
    const req1 = createDeferred();
    const req2 = createDeferred();
    let callIdx = 0;
    const h = createBladeHarness({
        fetch: () => (++callIdx === 1 ? req1.promise : req2.promise),
    });

    h.el('archiveNomorDokumen').value = 'R01-OOO';
    h.el('archiveNamaDokumen').value = 'Uji Out of Order';
    h.el('meta-field-tujuan').value = 'Audit';
    h.el('btnWizardStep1Next').click();

    h.el('archiveBoxSelect').value = '1000';
    h.el('archiveBoxSelect').dispatchEvent({ type: 'change', bubbles: true });

    // Picu refresh #1 lalu paksa refresh #2 (simulasi 2 permintaan bertumpuk)
    h.el('btnRefreshBoxOptions').click();
    h.el('btnRefreshBoxOptions').disabled = false;
    h.el('btnRefreshBoxOptions').click();

    // Selesaikan respons #1 yang lebih lama duluan -> tidak boleh membuka kunci karena #2 masih berjalan
    req1.resolve({
        ok: true,
        status: 200,
        json: async () => makePayload('R-LAMA / RAK-1 / T1', 'R-LAMA → RAK-1 → T1 → BOX-STG-01'),
    });
    await flushMicrotasks();

    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), true, 'Stale response #1 must NOT unlock while #2 is in-flight');

    // Selesaikan respons #2 (terbaru) -> lokasi harus memakai #2 dan kunci terbuka
    req2.resolve({
        ok: true,
        status: 200,
        json: async () => makePayload('R-BARU / RAK-2 / T2', 'R-BARU → RAK-2 → T2 → BOX-STG-01'),
    });
    await flushMicrotasks();

    assert.equal(h.el('archiveSelectedLocationText').textContent.trim(), 'R-BARU → RAK-2 → T2 → BOX-STG-01');
    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), false);
    assert.ok(h.el('wizardReviewContent').textContent.includes('R-BARU → RAK-2 → T2 → BOX-STG-01'));
});

test('P3B.1 R01: Kegagalan refresh lalu coba ulang, serta pembatalan saat beralih ke Elektronik tidak mengunci form', async () => {
    let attempt = 0;
    const pendingThird = createDeferred();
    const h = createBladeHarness({
        fetch: () => {
            attempt += 1;
            if (attempt === 1) return Promise.reject(new Error('Koneksi terputus'));
            if (attempt === 2) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    json: async () => makePayload('R-RETRY / RAK-R / T1', 'R-RETRY → RAK-R → T1 → BOX-STG-01'),
                });
            }
            return pendingThird.promise;
        },
    });
    const form = h.el('archiveRegisterForm');
    let unpreventedSubmits = 0;
    form.addEventListener('submit', (ev) => {
        if (!ev.defaultPrevented) unpreventedSubmits += 1;
    });

    h.el('archiveNomorDokumen').value = 'R01-RETRY';
    h.el('archiveNamaDokumen').value = 'Uji Gagal & Batal Elektronik';
    h.el('meta-field-tujuan').value = 'Audit';
    h.el('btnWizardStep1Next').click();

    h.el('archiveBoxSelect').value = '1000';
    h.el('archiveBoxSelect').dispatchEvent({ type: 'change', bubbles: true });

    // Percobaan 1 gagal -> form tidak terkunci
    h.el('btnRefreshBoxOptions').click();
    await flushMicrotasks();
    assert.equal(h.el('btnRefreshBoxOptions').disabled, false);

    // Percobaan 2 (coba ulang) berhasil -> lokasi terbaru diterapkan
    h.el('btnRefreshBoxOptions').click();
    await flushMicrotasks();
    assert.equal(h.el('archiveSelectedLocationText').textContent.trim(), 'R-RETRY → RAK-R → T1 → BOX-STG-01');

    // Percobaan 3 tertunda, lalu beralih ke Elektronik -> refresh dibatalkan & kunci dilepas
    h.el('btnRefreshBoxOptions').click();
    h.el('archiveMediumSelect').value = 'elektronik';
    h.el('archiveMediumSelect').dispatchEvent({ type: 'change', bubbles: true });
    h.el('archivePrimaryFile').files = [{ name: 'elek-r01.pdf', size: 51200 }];

    h.el('btnWizardStep2Next').click();
    assert.equal(h.el('wizardStep3').classList.contains('d-none'), false, 'Switching to Elektronik must cancel refresh lock');
    assert.ok(h.el('wizardReviewContent').textContent.includes('Tidak menggunakan box (bentuk Elektronik)'));
    h.el('archiveRegisterSubmitBtn').click();
    assert.equal(unpreventedSubmits, 1);
});

test('Modal registrasi menahan kirim ganda dan mempertahankan berkas saat validasi server gagal', () => {
    let saves = 0;
    const h = createBladeHarness({ onSave: () => { saves += 1; } });
    const file = { name: 'arsip.pdf', size: 1024 };
    h.el('archiveNomorDokumen').value = 'REG-01';
    h.el('archiveNamaDokumen').value = 'Uji registrasi';
    h.el('meta-field-tujuan').value = 'Audit';
    h.el('btnWizardStep1Next').click();
    h.el('archiveBoxSelect').value = '1000';
    h.el('archiveBoxSelect').dispatchEvent({ type: 'change', bubbles: true });
    h.el('archivePrimaryFile').files = [file];
    h.el('btnWizardStep2Next').click();
    h.el('archiveRegisterSubmitBtn').click();
    h.el('archiveRegisterSubmitBtn').click();
    assert.equal(saves, 1);
    h.wizard.showServerErrors({ archive_box_id: ['Pilih box aktif.'] });
    assert.equal(h.el('wizardStep2').classList.contains('d-none'), false);
    assert.equal(h.el('archivePrimaryFile').files[0], file);
    assert.equal(h.el('archiveRegisterSubmitBtn').disabled, false);
    h.el('btnWizardStep2Next').click();
    h.el('archiveRegisterSubmitBtn').click();
    assert.equal(saves, 2);
});
