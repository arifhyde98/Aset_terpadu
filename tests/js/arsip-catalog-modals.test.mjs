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
    let activeElement = null;
    const docListeners = new Map();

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
        constructor(tag, { id = '', classes = '', attrs = {}, dataset = {} } = {}) {
            this.tagName = tag.toUpperCase();
            this.id = id;
            this.classList = new ClassList(classes);
            this.attrs = { ...attrs };
            this.dataset = { ...dataset };
            this.children = [];
            this.listeners = new Map();
            this.innerHTML = '';
            this.textContent = '';
            this.value = '';
            this.disabled = false;
            this.style = {};
            this.options = [];
            this.selectedIndex = 0;
            this.offsetParent = {};
            if (id) byId.set(id, this);
        }
        appendChild(child) { this.children.push(child); return child; }
        setAttribute(k, v) { this.attrs[k] = String(v); if (k === 'id') { this.id = String(v); byId.set(this.id, this); } }
        getAttribute(k) { return this.attrs[k] ?? null; }
        hasAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k); }
        removeAttribute(k) { delete this.attrs[k]; }
        addEventListener(ev, fn) {
            if (!this.listeners.has(ev)) this.listeners.set(ev, []);
            this.listeners.get(ev).push(fn);
        }
        dispatchEvent(ev) {
            ev.target = ev.target || this;
            if (ev.defaultPrevented === undefined) ev.defaultPrevented = false;
            if (!ev.preventDefault) ev.preventDefault = () => { ev.defaultPrevented = true; };
            for (const fn of (this.listeners.get(ev.type) || [])) {
                fn.call(this, ev);
            }
            return !ev.defaultPrevented;
        }
        focus() { activeElement = this; }
        scrollIntoView() {}
        querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
        querySelectorAll(sel) {
            const out = [];
            const walk = (node) => {
                for (const ch of node.children) {
                    if (matchesSelector(ch, sel)) out.push(ch);
                    walk(ch);
                }
            };
            walk(this);
            return out;
        }
        closest() { return null; }
    }

    function matchesSelector(el, sel) {
        if (sel.startsWith('#')) return el.id === sel.slice(1);
        if (sel.startsWith('.')) return el.classList.contains(sel.slice(1));
        if (sel === 'button[type="submit"]') return el.tagName === 'BUTTON' && el.attrs.type === 'submit';
        return el.tagName.toLowerCase() === sel.toLowerCase();
    }

    const root = new El('div', { id: '__root__' });
    const modalInstances = new WeakMap();

    class FakeBootstrapModal {
        constructor(el) {
            this.el = el;
            this.isShown = false;
            this.showCalls = 0;
            this.hideCalls = 0;
        }
        show() {
            this.showCalls++;
            this.isShown = true;
            this.el.dispatchEvent({ type: 'shown.bs.modal' });
        }
        hide() {
            const ev = { type: 'hide.bs.modal', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
            this.el.dispatchEvent(ev);
            if (ev.defaultPrevented) return;
            this.hideCalls++;
            this.isShown = false;
            this.el.dispatchEvent({ type: 'hidden.bs.modal' });
        }
        static getInstance(el) { return modalInstances.get(el) || null; }
        static getOrCreateInstance(el) {
            if (!modalInstances.has(el)) modalInstances.set(el, new FakeBootstrapModal(el));
            return modalInstances.get(el);
        }
    }

    const document = {
        body: {
            contains: () => true,
        },
        getElementById: (id) => byId.get(id) || null,
        querySelector: (sel) => root.querySelector(sel),
        querySelectorAll: (sel) => root.querySelectorAll(sel),
        createElement: (tag) => new El(tag),
        addEventListener: (ev, fn) => {
            if (!docListeners.has(ev)) docListeners.set(ev, []);
            docListeners.get(ev).push(fn);
        },
        dispatchEvent: (ev) => {
            for (const fn of (docListeners.get(ev.type) || [])) fn(ev);
        },
    };

    const windowObj = {
        location: { hash: '' },
        bootstrap: { Modal: FakeBootstrapModal },
        confirm: () => true,
        setTimeout,
        addEventListener: () => {},
    };

    return {
        El,
        root,
        document,
        window: windowObj,
        bootstrap: windowObj.bootstrap,
        getActiveElement: () => activeElement,
        fireDomReady: () => {
            for (const fn of (docListeners.get('DOMContentLoaded') || [])) fn();
        },
    };
}

test('P4A catalog quick-view: slow doc A never overwrites fast doc B, close aborts & restores focus, reopen loads fresh', async () => {
    const dom = createMinimalDom();
    const { El, root, document, window: win, bootstrap } = dom;

    const btnA = new El('button', {
        id: 'btnDocA',
        classes: 'js-catalog-quick-view-btn',
        dataset: { quickViewUrl: '/qv/A', detailUrl: '/show/A', qvRegisterNo: 'REG-A' },
    });
    const btnB = new El('button', {
        id: 'btnDocB',
        classes: 'js-catalog-quick-view-btn',
        dataset: { quickViewUrl: '/qv/B', detailUrl: '/show/B', qvRegisterNo: 'REG-B' },
    });
    const qvModal = new El('div', { id: 'modalCatalogQuickView' });
    const qvContent = new El('div', { id: 'catalogQuickViewContent' });
    qvModal.appendChild(qvContent);
    root.appendChild(btnA);
    root.appendChild(btnB);
    root.appendChild(qvModal);

    const pending = [];
    const fetchMock = (url, opts) => new Promise((resolve, reject) => {
        const entry = { url, signal: opts.signal, aborted: false, resolve, reject };
        opts.signal.addEventListener('abort', () => {
            entry.aborted = true;
            const err = new Error('Aborted');
            err.name = 'AbortError';
            reject(err);
        });
        pending.push(entry);
    });

    const script = extractScript('resources/views/elabel/dynamic/catalog/index.blade.php');
    vm.runInNewContext(script, {
        window: win,
        document,
        bootstrap,
        fetch: fetchMock,
        AbortController,
        CustomEvent: class CustomEvent { constructor(type, init = {}) { this.type = type; this.detail = init.detail; } },
        navigator: {},
    });
    dom.fireDomReady();

    // 1. Buka Dokumen A (lambat) lalu segera buka Dokumen B (cepat)
    btnA.dispatchEvent({ type: 'click' });
    assert.equal(pending.length, 1);
    assert.equal(pending[0].url, '/qv/A');
    assert.match(qvContent.innerHTML, /REG-A/);

    btnB.dispatchEvent({ type: 'click' });
    assert.equal(pending.length, 2);
    assert.equal(pending[0].aborted, true, 'Slow request A must be aborted when B is opened');
    assert.equal(pending[1].url, '/qv/B');

    // Respons B tiba terlebih dahulu
    pending[1].resolve({ ok: true, status: 200, text: async () => '<h5>Dokumen B</h5>' });
    await new Promise((r) => setImmediate(r));
    assert.equal(qvContent.innerHTML, '<h5>Dokumen B</h5>');

    // Sekalipun respons A mencoba resolve belakangan, konten B tidak boleh tertimpa
    pending[0].resolve({ ok: true, status: 200, text: async () => '<h5>Dokumen A STALE</h5>' });
    await new Promise((r) => setImmediate(r));
    assert.equal(qvContent.innerHTML, '<h5>Dokumen B</h5>', 'Stale doc A must never overwrite doc B');

    // 2. Tutup modal -> konten dikosongkan & fokus kembali ke pemicu terakhir (btnB)
    bootstrap.Modal.getInstance(qvModal).hide();
    assert.equal(qvContent.innerHTML, '');
    assert.equal(dom.getActiveElement(), btnB);

    // 3. Buka ulang Dokumen A -> memuat data segar
    btnA.dispatchEvent({ type: 'click' });
    assert.equal(pending.length, 3);
    assert.equal(pending[2].url, '/qv/A');
    pending[2].resolve({ ok: true, status: 200, text: async () => '<h5>Dokumen A FRESH</h5>' });
    await new Promise((r) => setImmediate(r));
    assert.equal(qvContent.innerHTML, '<h5>Dokumen A FRESH</h5>');
});

test('P4A quick-scan modal enforces single submission per action and restores focus on close', () => {
    const dom = createMinimalDom();
    const { El, root, document, window: win, bootstrap } = dom;

    const trigger = new El('button', {
        id: 'btnScan1',
        classes: 'js-quick-scan-btn',
        dataset: { uploadUrl: '/upload/1', detailUploadUrl: '/show/1#uploadNewVersionFile', registerNo: 'REG-SCAN-1', itemName: 'Dokumen Scan' },
    });
    const modal = new El('div', { id: 'modalQuickScanUpload' });
    const form = new El('form', { id: 'quickScanUploadForm' });
    const fileInput = new El('input', { id: 'quickScanFileInput' });
    const regNoEl = new El('div', { id: 'quickScanRegNo' });
    const itemNameEl = new El('div', { id: 'quickScanItemName' });
    const detailLinkEl = new El('a', { id: 'quickScanDetailLink' });
    const submitBtn = new El('button', { id: 'quickScanSubmitBtn', attrs: { type: 'submit' } });
    form.appendChild(fileInput);
    form.appendChild(submitBtn);
    modal.appendChild(form);
    root.appendChild(trigger);
    root.appendChild(modal);
    root.appendChild(regNoEl);
    root.appendChild(itemNameEl);
    root.appendChild(detailLinkEl);

    const script = extractScript('resources/views/elabel/dynamic/catalog/index.blade.php');
    vm.runInNewContext(script, {
        window: win,
        document,
        bootstrap,
        fetch: async () => ({ ok: true, text: async () => '' }),
        AbortController,
        navigator: {},
    });
    dom.fireDomReady();

    trigger.dispatchEvent({ type: 'click' });
    assert.equal(form.getAttribute('action'), '/upload/1');
    assert.equal(regNoEl.textContent, 'REG-SCAN-1');
    assert.equal(dom.getActiveElement(), fileInput);

    // Pengiriman pertama diizinkan; pengiriman kedua langsung dicegah
    const firstSubmit = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    const secondSubmit = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    form.dispatchEvent(firstSubmit);
    form.dispatchEvent(secondSubmit);
    assert.equal(firstSubmit.defaultPrevented, false);
    assert.equal(secondSubmit.defaultPrevented, true, 'Duplicate quick-scan submission must be prevented');
    assert.equal(submitBtn.disabled, true);

    // Tutup modal memulihkan fokus ke tombol pemicu
    bootstrap.Modal.getInstance(modal).hide();
    assert.equal(dom.getActiveElement(), trigger);
});

test('P4A show-operation-modals script binds once, enforces single submit per modal, and restores focus', () => {
    const dom = createMinimalDom();
    const { El, root, document, window: win, bootstrap } = dom;

    const triggerExit = new El('a', { id: 'triggerExit', classes: 'js-open-show-exit-modal' });
    const modalExit = new El('div', { id: 'modalShowExitItem' });
    const formExit = new El('form', { id: 'showExitItemForm' });
    const reasonInput = new El('textarea', { id: 'showExitReasonInput' });
    const submitExit = new El('button', { id: 'btnExitSubmit', attrs: { type: 'submit' } });
    formExit.appendChild(reasonInput);
    formExit.appendChild(submitExit);
    modalExit.appendChild(formExit);
    root.appendChild(triggerExit);
    root.appendChild(modalExit);

    let script = extractScript('resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php');
    // Replace Blade @json(...) directives with synthetic JSON literals
    script = script
        .replace(/@json\(\$errors->any\(\) \? \$modalSource : ''\)/g, '""')
        .replace(/@json\(\$movementFoldersByBox\)/g, '{}')
        .replace(/@json\(\$movementBoxNames\)/g, '{}')
        .replace(/@json\(\$originLocationText\)/g, '"BOX-01"')
        .replace(/@json\(\$isItemElectronic\)/g, 'false')
        .replace(/@json\(\(string\) \(auth\(\)->user\(\)\?->name \?\? ''\)\)/g, '"Petugas Uji"');

    vm.runInNewContext(script, {
        window: win,
        document,
        bootstrap,
        CustomEvent: class CustomEvent { constructor(type, init = {}) { this.type = type; this.detail = init.detail; } },
    });
    dom.fireDomReady();

    const clickEv = { type: 'click', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    triggerExit.dispatchEvent(clickEv);
    assert.equal(clickEv.defaultPrevented, true);
    assert.equal(bootstrap.Modal.getInstance(modalExit).showCalls, 1);
    assert.equal(dom.getActiveElement(), reasonInput);

    // Pengiriman pertama diizinkan, klik/submit kedua dicegah
    const sub1 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    const sub2 = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    formExit.dispatchEvent(sub1);
    formExit.dispatchEvent(sub2);
    assert.equal(sub1.defaultPrevented, false);
    assert.equal(sub2.defaultPrevented, true, 'Duplicate exit submission must be prevented');
    assert.equal(submitExit.disabled, true);

    bootstrap.Modal.getInstance(modalExit).hide();
    assert.equal(dom.getActiveElement(), triggerExit);
});
