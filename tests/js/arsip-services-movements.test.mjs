import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(__dirname, '../..');

function extractScript(relPath, index = -1) {
    const src = fs.readFileSync(path.join(repoRoot, relPath), 'utf8');
    const matches = [...src.matchAll(/<script>([\s\S]*?)<\/script>/g)];
    assert.ok(matches.length > 0, `Expected <script> block in ${relPath}`);
    const idx = index < 0 ? matches.length + index : index;
    return matches[idx][1];
}

function createMinimalDom() {
    const byId = new Map();
    const docListeners = new Map();
    let activeElement = null;

    class ClassList {
        constructor(init = '') { this.set = new Set(init.split(/\s+/).filter(Boolean)); }
        add(...cs) { cs.forEach((c) => c && this.set.add(c)); }
        remove(...cs) { cs.forEach((c) => c && this.set.delete(c)); }
        contains(c) { return this.set.has(c); }
        toggle(c, force) {
            if (force === undefined) {
                if (this.set.has(c)) this.set.delete(c); else this.set.add(c);
            } else if (force) this.set.add(c);
            else this.set.delete(c);
        }
    }

    class El {
        constructor(tag, { id = '', classes = '', attrs = {}, dataset = {}, value = '' } = {}) {
            this.tagName = tag.toUpperCase();
            this.id = id;
            this.classList = new ClassList(classes);
            this.attrs = { ...attrs };
            this.dataset = { ...dataset };
            this.children = [];
            this.listeners = new Map();
            this.innerHTML = '';
            this.textContent = '';
            this.value = value;
            this.disabled = false;
            this.options = [];
            this.selectedIndex = 0;
            if (id) byId.set(id, this);
        }
        appendChild(child) {
            this.children.push(child);
            if (this.tagName === 'SELECT' && child.tagName === 'OPTION') {
                this.options.push(child);
            }
            return child;
        }
        setAttribute(k, v) { this.attrs[k] = String(v); }
        getAttribute(k) { return this.attrs[k] ?? null; }
        addEventListener(ev, fn) {
            if (!this.listeners.has(ev)) this.listeners.set(ev, []);
            this.listeners.get(ev).push(fn);
        }
        dispatchEvent(ev) {
            ev.target = ev.target || this;
            if (ev.defaultPrevented === undefined) ev.defaultPrevented = false;
            if (!ev.preventDefault) ev.preventDefault = () => { ev.defaultPrevented = true; };
            for (const fn of (this.listeners.get(ev.type) || [])) fn.call(this, ev);
            return !ev.defaultPrevented;
        }
        focus() { activeElement = this; }
        querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
        querySelectorAll(sel) {
            const out = [];
            const walk = (node) => {
                for (const ch of node.children) {
                    if (matches(ch, sel)) out.push(ch);
                    walk(ch);
                }
            };
            walk(this);
            return out;
        }
    }

    function matches(el, sel) {
        if (sel.startsWith('#')) return el.id === sel.slice(1);
        if (sel.startsWith('.')) return el.classList.contains(sel.slice(1));
        if (sel === 'option[value="pinjam_fisik"]') return el.tagName === 'OPTION' && el.value === 'pinjam_fisik';
        return el.tagName.toLowerCase() === sel.toLowerCase();
    }

    const root = new El('div', { id: '__root__' });
    const modalInstances = new WeakMap();
    class FakeBootstrapModal {
        constructor(el) { this.el = el; this.showCalls = 0; }
        show() { this.showCalls++; this.el.dispatchEvent({ type: 'shown.bs.modal' }); }
        hide() { this.el.dispatchEvent({ type: 'hidden.bs.modal' }); }
        static getInstance(el) { return modalInstances.get(el) || null; }
        static getOrCreateInstance(el) {
            if (!modalInstances.has(el)) modalInstances.set(el, new FakeBootstrapModal(el));
            return modalInstances.get(el);
        }
    }

    const document = {
        getElementById: (id) => byId.get(id) || null,
        querySelector: (sel) => root.querySelector(sel),
        querySelectorAll: (sel) => root.querySelectorAll(sel),
        createElement: (tag) => new El(tag),
        addEventListener: (ev, fn) => {
            if (!docListeners.has(ev)) docListeners.set(ev, []);
            docListeners.get(ev).push(fn);
        },
    };
    const windowObj = { bootstrap: { Modal: FakeBootstrapModal } };
    return {
        El,
        root,
        document,
        window: windowObj,
        bootstrap: windowObj.bootstrap,
        getActiveElement: () => activeElement,
        fireDomReady: () => { for (const fn of (docListeners.get('DOMContentLoaded') || [])) fn(); },
    };
}

test('P5.1 & P5.2 services.blade.php: electronic forces scan_digital, due_on only for pinjam_fisik, double-submit blocked, modal distinguishes scan vs physical', () => {
    const dom = createMinimalDom();
    const { El, root, document, window: win, bootstrap } = dom;

    const reqForm = new El('form', { id: 'archiveServiceRequestForm' });
    const reqSubmitBtn = new El('button', { id: 'serviceSubmitBtn', attrs: { type: 'submit' } });
    const itemSelect = new El('select', { id: 'serviceArchiveItem' });
    const optEmpty = new El('option', { value: '', dataset: { medium: '' } });
    const optElec = new El('option', { value: '10', dataset: { medium: 'elektronik' } });
    const optPhys = new El('option', { value: '11', dataset: { medium: 'fisik' } });
    itemSelect.appendChild(optEmpty);
    itemSelect.appendChild(optElec);
    itemSelect.appendChild(optPhys);
    itemSelect.selectedIndex = 0;

    const jenisSelect = new El('select', { id: 'serviceJenisLayanan', value: 'pinjam_fisik' });
    const optPinjam = new El('option', { value: 'pinjam_fisik' });
    const optScan = new El('option', { value: 'scan_digital' });
    jenisSelect.appendChild(optPinjam);
    jenisSelect.appendChild(optScan);

    const jenisHelp = new El('div', { id: 'help-service-jenis', classes: 'd-none' });
    const dueGroup = new El('div', { id: 'serviceDueOnGroup' });
    const dueInput = new El('input', { id: 'serviceDueOn', value: '2026-12-30' });

    const modalEl = new El('div', { id: 'modalLoanDecision' });
    const decisionForm = new El('form', { id: 'loanDecisionForm' });
    const titleEl = new El('h5', { id: 'modalLoanDecisionTitle' });
    const introEl = new El('p', { id: 'loanDecisionIntro' });
    const noteEl = new El('textarea', { id: 'loanDecisionNote' });
    const cancelBtn = new El('button', { id: 'loanDecisionCancelBtn' });
    const submitBtn = new El('button', { id: 'loanDecisionSubmitBtn' });
    ['decRegister', 'decDocName', 'decRequester', 'decServiceType', 'decDue', 'decPurpose'].forEach((id) => root.appendChild(new El('span', { id })));

    const jsDecisionGroup = new El('div', { classes: 'd-none js-loan-decision-js-group' });
    const btnScanApprove = new El('button', {
        classes: 'js-loan-decision-btn',
        dataset: { decision: 'approve', serviceCode: 'scan_digital', action: '/approve/1', register: 'REG-1', docName: 'Doc 1', requester: 'User', purpose: 'Scan', serviceType: 'Permintaan Scan Digital', due: 'Tidak berlaku (scan)' },
    });
    const btnReject = new El('button', {
        classes: 'js-loan-decision-btn',
        dataset: { decision: 'reject', action: '/reject/1' },
    });
    jsDecisionGroup.appendChild(btnReject);
    jsDecisionGroup.appendChild(btnScanApprove);

    reqForm.appendChild(itemSelect);
    reqForm.appendChild(jenisSelect);
    reqForm.appendChild(dueGroup);
    dueGroup.appendChild(dueInput);
    reqForm.appendChild(reqSubmitBtn);
    root.appendChild(reqForm);
    root.appendChild(jenisHelp);
    root.appendChild(jsDecisionGroup);
    root.appendChild(modalEl);
    root.appendChild(decisionForm);
    root.appendChild(titleEl);
    root.appendChild(introEl);
    root.appendChild(noteEl);
    root.appendChild(cancelBtn);
    root.appendChild(submitBtn);

    let remoteOnSelect = null;
    win.initArchiveRemoteSelect = (_el, opts) => {
        remoteOnSelect = opts.onSelect;
        return { reloadArchiveSearch() {} };
    };

    const script = extractScript('resources/views/elabel/dynamic/operations/services.blade.php');
    vm.runInNewContext(script, { window: win, document, bootstrap });
    dom.fireDomReady();

    // 1. Pilih dokumen elektronik via remote select -> pinjam_fisik disabled, otomatis scan_digital, due_on hidden & disabled & cleared
    remoteOnSelect({ id: 10, medium: 'elektronik' });
    assert.equal(optPinjam.disabled, true);
    assert.equal(jenisSelect.value, 'scan_digital');
    assert.equal(dueInput.disabled, true);
    assert.equal(dueInput.value, '');
    assert.equal(dueGroup.classList.contains('d-none'), true);

    // 2. Ganti ke dokumen fisik via native select -> pinjam_fisik aktif kembali
    itemSelect.selectedIndex = 2;
    itemSelect.dispatchEvent({ type: 'change' });
    assert.equal(optPinjam.disabled, false);
    jenisSelect.value = 'pinjam_fisik';
    jenisSelect.dispatchEvent({ type: 'change' });
    assert.equal(dueInput.disabled, false);
    assert.equal(dueGroup.classList.contains('d-none'), false);

    // 3. Klik ganda submit form layanan dicegah
    const sub1 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    const sub2 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    reqForm.dispatchEvent(sub1);
    reqForm.dispatchEvent(sub2);
    assert.equal(sub1.defaultPrevented, false);
    assert.equal(sub2.defaultPrevented, true);

    // 4. Grup tombol modal JS dibuka (d-none dihapus) saat JS aktif, modal membedakan Selesaikan Scan, dan double submit keputusan dicegah
    assert.equal(jsDecisionGroup.classList.contains('d-none'), false, 'JS must reveal modal decision group');
    btnReject.dispatchEvent({ type: 'click' });
    assert.equal(noteEl.required, true);
    noteEl.value = 'Alasan uji';
    btnScanApprove.dispatchEvent({ type: 'click' });
    assert.equal(noteEl.required, false);
    assert.equal(noteEl.value, '');
    assert.match(titleEl.textContent, /Selesaikan Permintaan Scan/);
    assert.match(submitBtn.textContent, /Selesaikan Scan/);
    const decSub1 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    const decSub2 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    decisionForm.dispatchEvent(decSub1);
    decisionForm.dispatchEvent(decSub2);
    assert.equal(decSub1.defaultPrevented, false);
    assert.equal(decSub2.defaultPrevented, true, 'Duplicate decision modal submission must be prevented');
});

test('P5.3 movements.blade.php: updates origin-to-destination summary and blocks duplicate submission', () => {
    const dom = createMinimalDom();
    const { El, root, document, window: win, bootstrap } = dom;

    const form = new El('form', { id: 'archiveMovementForm' });
    const submitBtn = new El('button', { id: 'movementSubmitBtn', attrs: { type: 'submit' } });
    const itemSel = new El('select', { id: 'movementArchiveItem', value: '5' });
    const toBoxSel = new El('select', { id: 'movementToBox', value: '2' });
    const toFolderSel = new El('select', { id: 'movementToFolder', dataset: { initialFolder: '' } });
    const originBox = new El('div', { id: 'movementOriginInfo', classes: 'd-none' });
    const originLabel = new El('div', { id: 'movementOriginLabel' });
    originLabel.textContent = 'BOX-ASAL';
    const summaryBox = new El('div', { id: 'movementSummaryPreview', classes: 'd-none' });
    const summaryText = new El('div', { id: 'movementSummaryText' });

    form.appendChild(itemSel);
    form.appendChild(toBoxSel);
    form.appendChild(toFolderSel);
    form.appendChild(submitBtn);
    root.appendChild(form);
    root.appendChild(originBox);
    root.appendChild(originLabel);
    root.appendChild(summaryBox);
    root.appendChild(summaryText);

    let script = extractScript('resources/views/elabel/dynamic/operations/movements.blade.php');
    script = script
        .replace(/@json\(\$foldersByBox\)/g, '{"2":[{"id":7,"label":"MAP-07 — Tujuan"}]}')
        .replace(/@json\(\$boxMeta\)/g, '{"2":{"nomor_box":"BOX-TUJUAN","visible_count":1,"kapasitas":10}}');

    vm.runInNewContext(script, { window: win, document, bootstrap });
    dom.fireDomReady();

    assert.equal(summaryBox.classList.contains('d-none'), false);
    assert.equal(summaryText.textContent, 'BOX-ASAL → BOX-TUJUAN');

    const s1 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    const s2 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    form.dispatchEvent(s1);
    form.dispatchEvent(s2);
    assert.equal(s1.defaultPrevented, false);
    assert.equal(s2.defaultPrevented, true);
});
