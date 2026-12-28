import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const protoDir = path.resolve(__dirname, '..');

/**
 * Harness DOM ringan tanpa dependensi eksternal untuk menguji interaksi nyata
 * p3a-ui.js terhadap struktur ID & atribut dari variasi-a-satu-halaman.html dan variasi-b-tiga-langkah.html.
 */
function createDomHarness(htmlFile, dialogDecision = () => true) {
    const html = fs.readFileSync(path.join(protoDir, htmlFile), 'utf8');
    const modeMatch = html.match(/data-p3a-mode="([^"]+)"/);
    assert.ok(modeMatch, `data-p3a-mode not found in ${htmlFile}`);
    const mode = modeMatch[1];

    const byId = new Map();
    const allElements = [];
    let activeElement = null;

    class ClassList {
        constructor(initial = '') {
            this.set = new Set(initial.split(/\s+/).filter(Boolean));
        }
        add(...cls) { cls.forEach((c) => c && this.set.add(c)); }
        remove(...cls) { cls.forEach((c) => this.set.delete(c)); }
        contains(c) { return this.set.has(c); }
        toggle(c, force) {
            if (force === undefined) {
                if (this.set.has(c)) this.set.delete(c);
                else this.set.add(c);
            } else if (force) {
                this.set.add(c);
            } else {
                this.set.delete(c);
            }
        }
        toString() { return Array.from(this.set).join(' '); }
    }

    class FakeElement {
        constructor(tag, attrs = {}) {
            this.tagName = tag.toUpperCase();
            this.attrs = { ...attrs };
            this.id = attrs.id || '';
            this.name = attrs.name || '';
            this.type = attrs.type || (this.tagName === 'BUTTON' ? 'submit' : '');
            this.value = attrs.value || '';
            this.checked = 'checked' in attrs;
            this.disabled = 'disabled' in attrs;
            this.required = 'required' in attrs;
            this.classList = new ClassList(attrs.class || '');
            this.children = [];
            this.parent = null;
            this.listeners = new Map();
            this.style = {};
            this.open = false;
            this._textContent = '';
            allElements.push(this);
            if (this.id) byId.set(this.id, this);
        }
        get className() { return this.classList.toString(); }
        set className(v) { this.classList = new ClassList(String(v || '')); }
        get textContent() {
            if (this.children.length === 0) return this._textContent;
            return [this._textContent, ...this.children.map((c) => c.textContent)].filter(Boolean).join(' ');
        }
        set textContent(v) {
            this._textContent = String(v ?? '');
            this.children = [];
        }
        set innerHTML(v) {
            this._textContent = String(v ?? '');
            this.children = [];
        }
        get options() {
            return this.children.filter((c) => c.tagName === 'OPTION');
        }
        appendChild(child) {
            child.parent = this;
            this.children.push(child);
            if (child.id) byId.set(child.id, child);
            if (this.tagName === 'SELECT' && child.tagName === 'OPTION' && child.selected) {
                this.value = child.value;
            }
            return child;
        }
        setAttribute(k, v) {
            this.attrs[k] = String(v);
            if (k === 'id') { this.id = String(v); byId.set(this.id, this); }
            if (k === 'class') this.className = String(v);
        }
        getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
        hasAttribute(k) { return k in this.attrs; }
        removeAttribute(k) { delete this.attrs[k]; }
        addEventListener(type, fn) {
            if (!this.listeners.has(type)) this.listeners.set(type, []);
            this.listeners.get(type).push(fn);
        }
        removeEventListener(type, fn) {
            const list = this.listeners.get(type) || [];
            this.listeners.set(type, list.filter((f) => f !== fn));
        }
        dispatchEvent(ev) {
            ev.target = ev.target || this;
            ev.preventDefault = ev.preventDefault || (() => { ev.defaultPrevented = true; });
            const list = [...(this.listeners.get(ev.type) || [])];
            list.forEach((fn) => fn.call(this, ev));
            if (this.parent && ev.bubbles !== false) {
                this.parent.dispatchEvent(ev);
            }
            return !ev.defaultPrevented;
        }
        click() {
            if (this.disabled) return;
            this.dispatchEvent({ type: 'click', bubbles: true });
            if (this.tagName === 'BUTTON' && this.type === 'submit') {
                const form = byId.get('p3aRegisterForm');
                if (form) form.dispatchEvent({ type: 'submit', bubbles: false });
            }
        }
        focus() { activeElement = this; }
        scrollIntoView() {}
        showModal() {
            this.open = true;
            const decision = dialogDecision({
                title: this.querySelector('[data-dialog-title]')?.textContent,
                body: this.querySelector('[data-dialog-body]')?.textContent,
            });
            const btn = this.querySelector(decision ? '[data-dialog-confirm]' : '[data-dialog-cancel]');
            if (btn) btn.click();
        }
        close() { this.open = false; }
        querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
        querySelectorAll(sel) {
            const results = [];
            const walk = (node) => {
                for (const c of node.children) {
                    if (matchesSelector(c, sel)) results.push(c);
                    walk(c);
                }
            };
            walk(this);
            return results;
        }
    }

    function matchesSelector(el, sel) {
        return sel.split(',').map((s) => s.trim()).some((part) => {
            if (part.startsWith('.')) return el.classList.contains(part.slice(1));
            if (part.startsWith('[') && part.endsWith(']')) {
                const inner = part.slice(1, -1);
                if (inner.includes('=')) {
                    const [k, raw] = inner.split('=');
                    const val = raw.replace(/^["']|["']$/g, '');
                    return el.getAttribute(k) === val || el[k] === val;
                }
                return el.hasAttribute(inner);
            }
            if (part.includes('[name=')) {
                const [tag, rest] = part.split('[');
                const val = rest.replace(/^name=["']|["']\]$/g, '');
                return el.tagName === tag.toUpperCase() && el.name === val;
            }
            return el.tagName === part.toUpperCase();
        });
    }

    // Parse all elements with id, data-*, or radio name="medium" from the real HTML file
    const bodyEl = new FakeElement('body', { 'data-p3a-mode': mode });
    const formEl = new FakeElement('form', { id: 'p3aRegisterForm' });
    bodyEl.appendChild(formEl);

    const tagRe = /<(button|input|select|textarea|div|section|span|strong|ul|ol|p|h2|a|dialog)\b([^>]*)>/gi;
    const dialogEl = new FakeElement('dialog', { id: 'sipatConfirmDialog' });
    bodyEl.appendChild(dialogEl);

    let m;
    while ((m = tagRe.exec(html)) !== null) {
        const tag = m[1].toLowerCase();
        const attrStr = m[2];
        const attrs = {};
        const attrRe = /([a-zA-Z0-9_-]+)(?:="([^"]*)")?/g;
        let am;
        while ((am = attrRe.exec(attrStr)) !== null) {
            attrs[am[1]] = am[2] !== undefined ? am[2] : '';
        }
        if (attrs.id === 'p3aRegisterForm' || attrs.id === 'sipatConfirmDialog') continue;
        const hasKey = (k) => Object.prototype.hasOwnProperty.call(attrs, k);
        if (!hasKey('id') && !hasKey('data-dialog-title') && !hasKey('data-dialog-body') && !hasKey('data-dialog-confirm') && !hasKey('data-dialog-cancel') && !hasKey('data-step-heading') && !hasKey('data-success-heading')) {
            continue;
        }
        const el = new FakeElement(tag, attrs);
        if (hasKey('data-dialog-title') || hasKey('data-dialog-body') || hasKey('data-dialog-confirm') || hasKey('data-dialog-cancel')) {
            dialogEl.appendChild(el);
        } else if (['simUnitSelect', 'simRoleSelect', 'btnResetSim', 'btnToggleSettings', 'simSettingsDrawer', 'btnSimLeave', 'activeUnitBadge', 'activeUnitName', 'formStatusNotice', 'formErrorSummary', 'formErrorList', 'simSuccessPanel', 'simSuccessRegNo', 'simSuccessGuidance', 'simSuccessSummary', 'simSuccessDetailBadge', 'btnNextArchiveInput'].includes(el.id) || hasKey('data-success-heading')) {
            if (hasKey('data-success-heading') && byId.get('simSuccessPanel')) {
                byId.get('simSuccessPanel').appendChild(el);
            } else {
                bodyEl.appendChild(el);
            }
        } else {
            formEl.appendChild(el);
        }
    }

    const docListeners = new Map();
    const winListeners = new Map();
    const document = {
        getElementById: (id) => byId.get(id) || null,
        querySelector: (sel) => (sel === '[data-p3a-mode]' ? bodyEl : bodyEl.querySelector(sel)),
        createElement: (tag) => new FakeElement(tag),
        addEventListener: (t, fn) => {
            if (!docListeners.has(t)) docListeners.set(t, []);
            docListeners.get(t).push(fn);
        },
        get activeElement() { return activeElement; },
    };

    const ctx = {
        console,
        document,
        setTimeout,
        clearTimeout,
        location: { href: htmlFile },
        confirm: () => dialogDecision({}),
        addEventListener: (t, fn) => {
            if (!winListeners.has(t)) winListeners.set(t, []);
            winListeners.get(t).push(fn);
        },
    };
    ctx.window = ctx;
    ctx.globalThis = ctx;
    vm.createContext(ctx);
    vm.runInContext(fs.readFileSync(path.join(protoDir, 'assets/p3a-data.js'), 'utf8'), ctx);
    vm.runInContext(fs.readFileSync(path.join(protoDir, 'assets/p3a-engine.js'), 'utf8'), ctx);
    vm.runInContext(fs.readFileSync(path.join(protoDir, 'assets/p3a-ui.js'), 'utf8'), ctx);

    (docListeners.get('DOMContentLoaded') || []).forEach((fn) => fn());

    return {
        ctx,
        document,
        el: (id) => byId.get(id),
        debug: () => ctx.__P3A_DEBUG__,
        setVal: (id, val, evType = 'input') => {
            const node = byId.get(id);
            assert.ok(node, `Element #${id} not found`);
            assert.equal(node.disabled, false, `Element #${id} is disabled`);
            node.value = val;
            node.dispatchEvent({ type: evType, bubbles: true });
        },
        setSelect: (id, val) => {
            const node = byId.get(id);
            assert.ok(node, `Select #${id} not found`);
            node.value = val;
            node.dispatchEvent({ type: 'change', bubbles: true });
        },
    };
}

const wait = (ms) => new Promise((r) => setTimeout(r, ms));

function fillValidPhysicalSTG(h, nomor = '094/111/2026', nama = 'Surat Tugas Latihan') {
    h.setSelect('archiveTypeSelect', 'stg');
    h.setVal('archiveNomorDokumen', nomor);
    h.setVal('archiveNamaDokumen', nama);
    h.setVal('meta-field-tujuan_tugas', 'Inspeksi Aset');
    h.setVal('meta-field-tanggal_tugas', '2026-12-28');
    if (h.debug().getMode() === 'wizard') {
        h.el('btnStep1Next').click();
    }
    h.setSelect('archiveBoxSelect', 'box-stg-1');
    if (h.debug().getMode() === 'wizard') {
        h.el('btnStep2Next').click();
    }
}

for (const [label, file] of [
    ['Variasi A', 'variasi-a-satu-halaman.html'],
    ['Variasi B', 'variasi-b-tiga-langkah.html'],
]) {
    test(`${label}: Simpan -> Reset dalam 50ms -> tunggu 650ms membatalkan hasil lama sepenuhnya`, async () => {
        const h = createDomHarness(file);
        fillValidPhysicalSTG(h, '094/STALE/2026', 'Draf Lama Dibatalkan');

        h.el('btnSubmitSimulation').click();
        assert.equal(h.debug().getState().isSubmitting, true);
        assert.equal(h.debug().hasPendingTimer(), true);
        assert.equal(h.el('btnSubmitSimulation').disabled, true);
        assert.equal(h.el('simUnitSelect').disabled, true, 'Unit selector must be locked while submitting');
        assert.equal(h.el('simRoleSelect').disabled, true, 'Role selector must be locked while submitting');
        assert.equal(h.el('btnResetSim').disabled, false, 'Reset must remain enabled to cancel simulation');

        await wait(50);
        h.el('btnResetSim').click();

        assert.equal(h.debug().getState().isSubmitting, false);
        assert.equal(h.debug().hasPendingTimer(), false);
        assert.equal(h.el('btnSubmitSimulation').disabled, false);

        await wait(650);
        assert.ok(h.el('simSuccessPanel').classList.contains('d-none'), 'Success panel must stay hidden');
        assert.equal(h.el('simSuccessRegNo').textContent.trim(), '', 'Register number must remain empty');
        assert.equal(h.debug().getState().savedSeq, 0, 'savedSeq must remain 0 after cancelled submit');
        assert.equal(h.el('archiveNomorDokumen').value, '', 'Old draft data must not reappear');
    });

    test(`${label}: Simpan -> Reset 50ms -> Simpan draf baru segera menghasilkan tepat 1 hasil untuk draf baru`, async () => {
        const h = createDomHarness(file);
        fillValidPhysicalSTG(h, '094/OLD/2026', 'Draf Lama');
        h.el('btnSubmitSimulation').click();

        await wait(50);
        h.el('btnResetSim').click();

        fillValidPhysicalSTG(h, '094/NEW/2026', 'Draf Baru Sah');
        h.el('btnSubmitSimulation').click();
        // Klik ganda selama simpan harus ditolak
        h.el('p3aRegisterForm').dispatchEvent({ type: 'submit', bubbles: false });

        await wait(650);
        assert.equal(h.el('simSuccessPanel').classList.contains('d-none'), false, 'Success panel must show for new draft');
        assert.equal(h.debug().getState().savedSeq, 1, 'Only 1 save must be recorded');
        assert.equal(h.debug().getState().lastResult.summary.nomorDokumen, '094/NEW/2026');
        assert.equal(h.debug().getState().doubleSubmitBlockedCount, 1);

        // Uji Input Arsip Berikutnya
        h.el('btnNextArchiveInput').click();
        assert.equal(h.el('simSuccessPanel').classList.contains('d-none'), true);
        assert.equal(h.el('archiveNomorDokumen').value, '');
        assert.equal(h.debug().getState().archiveTypeId, 'stg');
    });

    test(`${label}: Lampiran sintetis wajib/opsional, hapus lampiran, fokus validasi, dan batal ganti jenis`, async () => {
        let confirmResult = false;
        const h = createDomHarness(file, () => confirmResult);

        // Isi metadata khusus lalu coba ganti jenis -> Batal
        h.setVal('archiveNomorDokumen', '094/TYPE/2026');
        h.setVal('archiveNamaDokumen', 'Uji Ganti Jenis');
        h.setVal('meta-field-tujuan_tugas', 'Tujuan Tetap');
        h.setVal('meta-field-tanggal_tugas', '2026-12-28');
        h.setSelect('archiveTypeSelect', 'skp');
        await wait(0);
        assert.equal(h.debug().getState().archiveTypeId, 'stg', 'Cancelled type change must keep stg');
        assert.equal(h.debug().getState().metadata.tujuan_tugas, 'Tujuan Tetap');

        // Ubah ke Elektronik tanpa lampiran -> validasi fokus ke archiveMockFileSelect
        const elekRadio = h.el('medium-elektronik');
        elekRadio.checked = true;
        elekRadio.dispatchEvent({ type: 'change', bubbles: true });
        if (h.debug().getMode() === 'wizard') {
            h.el('btnStep1Next').click();
            h.el('btnStep2Next').click();
        } else {
            h.el('btnSubmitSimulation').click();
        }
        assert.equal(h.document.activeElement.id, 'archiveMockFileSelect', 'Focus must move to synthetic attachment select');

        // Pilih lampiran gambar JPG sintetis lalu klik Hapus
        h.setSelect('archiveMockFileSelect', 'mock-jpg-scan');
        assert.equal(h.debug().getState().file.name, 'latihan-scan-halaman1.jpg');
        assert.equal(h.el('selectedFileChip').classList.contains('d-none'), false);

        h.el('btnClearFile').click();
        assert.equal(h.debug().getState().file, null);
        assert.equal(h.el('selectedFileChip').classList.contains('d-none'), true);
        assert.equal(h.document.activeElement.id, 'archiveMockFileSelect');

        // Pilih PDF sintetis lalu setujui ganti jenis -> lampiran tetap bertahan
        h.setSelect('archiveMockFileSelect', 'mock-pdf-st');
        confirmResult = true;
        if (h.debug().getMode() === 'wizard') h.el('btnStep2Back').click();
        h.setSelect('archiveTypeSelect', 'skp');
        await wait(0);
        assert.equal(h.debug().getState().archiveTypeId, 'skp');
        assert.equal(h.debug().getState().file.id, 'mock-pdf-st');
    });
}

test('Variasi B: Tombol Enter melangkah 1->2->3, Kembali menjaga nilai tanpa simpan, dan batal tinggalkan draf', async () => {
    const h = createDomHarness('variasi-b-tiga-langkah.html', () => false);
    h.setVal('archiveNomorDokumen', '094/WIZ/2026');
    h.setVal('archiveNamaDokumen', 'Uji Wizard Enter');
    h.setVal('meta-field-tujuan_tugas', 'Kota Palu');
    h.setVal('meta-field-tanggal_tugas', '2026-12-28');

    // Enter di input Langkah 1 -> pindah ke Langkah 2 tanpa simpan
    h.el('archiveNamaDokumen').dispatchEvent({ type: 'keydown', key: 'Enter', bubbles: true });
    assert.equal(h.debug().getStep(), 2);
    assert.equal(h.debug().getState().savedSeq, 0);

    // Kembali ke Langkah 1 -> nilai tetap utuh
    h.el('btnStep2Back').click();
    assert.equal(h.debug().getStep(), 1);
    assert.equal(h.debug().getState().nomorDokumen, '094/WIZ/2026');

    // Batal tinggalkan draf mempertahankan seluruh isian
    h.el('btnSimLeave').click();
    await wait(0);
    assert.equal(h.debug().getState().nomorDokumen, '094/WIZ/2026');
});
