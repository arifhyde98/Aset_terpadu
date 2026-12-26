import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

/**
 * Harness deterministik yang meniru siklus internal Tom Select v2.4.1
 * (_onInput -> shouldLoad -> canLoad(loadedSearches) -> loadDebounce(300ms) -> load -> score -> clearOptions)
 * untuk menguji resources/js/arsip-remote-select.js secara langsung pada ketiga konteks
 * (service, movement, upload) termasuk F02-R1 (alpha -> beta -> alpha, alpha -> kosong -> alpha).
 */

function createElement(tag = 'div') {
    const listeners = new Map();
    const attrs = new Map();
    const classes = new Set();
    const el = {
        tagName: tag.toUpperCase(),
        id: '',
        value: '',
        textContent: '',
        innerHTML: '',
        dataset: {},
        options: [],
        children: [],
        scrollTop: 0,
        clientHeight: 200,
        scrollHeight: 200,
        classList: {
            add: (...c) => c.forEach((x) => classes.add(x)),
            remove: (...c) => c.forEach((x) => classes.delete(x)),
            contains: (c) => classes.has(c),
            toggle: (c, f) => (f === undefined ? (classes.has(c) ? classes.delete(c) : classes.add(c)) : (f ? classes.add(c) : classes.delete(c))),
        },
        set className(v) {
            classes.clear();
            String(v || '').split(/\s+/).filter(Boolean).forEach((x) => classes.add(x));
        },
        get className() {
            return Array.from(classes).join(' ');
        },
        setAttribute: (k, v) => attrs.set(k, String(v)),
        getAttribute: (k) => (attrs.has(k) ? attrs.get(k) : null),
        appendChild: (child) => {
            el.children.push(child);
            return child;
        },
        addEventListener: (type, fn) => {
            if (!listeners.has(type)) listeners.set(type, []);
            listeners.get(type).push(fn);
        },
        dispatchEvent: (ev) => {
            const list = listeners.get(ev.type) || [];
            list.forEach((fn) => fn(ev));
        },
    };
    return el;
}

class MockTomSelectV241 {
    constructor(selectEl, settings) {
        this.input = selectEl;
        this.settings = settings;
        this.loadedSearches = {};
        this.options = {};
        this.items = [];
        this.lastValue = '';
        this.wrapper = createElement('div');
        this.control_input = createElement('input');
        this.dropdown = createElement('div');
        this.dropdown_content = createElement('div');
        this._debounceTimer = null;

        if (typeof settings.onInitialize === 'function') {
            settings.onInitialize.call(this);
        }
    }

    getValue() {
        return this.items[0] || '';
    }

    addOption(opt) {
        const key = String(opt[this.settings.valueField]);
        this.options[key] = opt;
    }

    removeOption(key) {
        delete this.options[String(key)];
    }

    clearOptions() {
        this.loadedSearches = {};
        const keep = {};
        this.items.forEach((k) => {
            if (this.options[String(k)]) keep[String(k)] = this.options[String(k)];
        });
        this.options = keep;
    }

    refreshOptions() {
        // Re-evaluate visible options using settings.score
    }

    getVisibleOptions() {
        const scoreFn = this.settings.score ? this.settings.score.call(this, this.lastValue) : () => 1;
        return Object.values(this.options).filter((opt) => scoreFn(opt) > 0);
    }

    canLoad(value) {
        if (!this.settings.load) return false;
        if (Object.prototype.hasOwnProperty.call(this.loadedSearches, value)) return false;
        return true;
    }

    load(value) {
        if (!this.canLoad(value)) return;
        if (this._debounceTimer) clearTimeout(this._debounceTimer);
        const delay = this.settings.loadThrottle || 0;
        this._debounceTimer = setTimeout(() => {
            this._debounceTimer = null;
            // Persis seperti Tom Select v2.4.1 loadDebounce:
            this.loadedSearches[value] = true;
            this.settings.load.call(this, value, (results) => {
                if (Array.isArray(results)) {
                    results.forEach((r) => this.addOption(r));
                }
                this.refreshOptions(false);
            });
        }, delay);
    }

    // Tom Select 2.4.1 menunda input nonkosong 300 ms kecuali refreshThrottle diatur.
    simulateType(value) {
        this.lastValue = value;
        this.control_input.value = value;
        clearTimeout(this._refreshTimer);
        const delay = this.settings.refreshThrottle ?? 300;
        if (value && delay > 0) {
            this._refreshTimer = setTimeout(() => this.refreshQuery(value), delay);
            return;
        }
        this.refreshQuery(value);
    }

    refreshQuery(value) {
        if (this.settings.shouldLoad.call(this, value)) {
            this.load(value);
        }
        this.refreshOptions();
        if (typeof this.settings.onType === 'function') {
            this.settings.onType.call(this, value);
        }
    }

    selectOption(val) {
        this.items = [String(val)];
        if (typeof this.settings.onChange === 'function') {
            this.settings.onChange.call(this, String(val));
        }
    }

    // Meniru tombol Enter pada dropdown Tom Select: hanya memilih opsi pertama yang aktif/terlihat
    simulateEnter() {
        const visible = this.getVisibleOptions();
        if (visible.length > 0) {
            const first = visible[0];
            this.selectOption(first[this.settings.valueField]);
            return true;
        }
        return false;
    }
}

const wait = (ms) => new Promise((r) => setTimeout(r, ms));

// Dataset sintetis: 45 alpha + 3 beta + 5 pengisi tahun 2025 box 2
const dataset = [];
for (let i = 1; i <= 45; i++) {
    dataset.push({
        id: i,
        register_no: `REG-ALPHA-${String(i).padStart(4, '0')}`,
        nomor_dokumen: `ALP-${i}`,
        nama_dokumen: `Dokumen alpha ke-${i}`,
        tahun_dokumen: 2026,
        box_id: 1,
        box_nomor: 'BOX-1',
        medium: 'fisik',
    });
}
for (let j = 1; j <= 3; j++) {
    dataset.push({
        id: 100 + j,
        register_no: `REG-BETA-${String(j).padStart(4, '0')}`,
        nomor_dokumen: `BET-${j}`,
        nama_dokumen: `Dokumen beta ke-${j}`,
        tahun_dokumen: 2025,
        box_id: 2,
        box_nomor: 'BOX-2',
        medium: 'fisik',
    });
}

async function runContextSuite(contextName, valueField) {
    const requests = [];
    let forceFail = false;
    let forceUnitId = '1';
    let delayFirstAlpha = 0;

    const sandboxWindow = {
        location: { origin: 'http://localhost' },
        TomSelect: MockTomSelectV241,
        tsInstances: new WeakMap(),
    };

    const mockFetch = (urlStr, init) => {
        const u = new URL(urlStr);
        const q = (u.searchParams.get('q') || '').toLowerCase();
        const page = Number(u.searchParams.get('page') || 1);
        const perPage = Number(u.searchParams.get('per_page') || 20);
        const tahun = u.searchParams.get('tahun') || '';
        const boxId = u.searchParams.get('box_id') || '';
        requests.push({ q, page, perPage, tahun, boxId });

        const delayMs = q === 'a' && delayFirstAlpha > 0 ? delayFirstAlpha : 10;

        return new Promise((resolve, reject) => {
            const timer = setTimeout(() => {
                if (init?.signal?.aborted) {
                    const e = new Error('Aborted');
                    e.name = 'AbortError';
                    reject(e);
                    return;
                }
                if (forceFail) {
                    reject(new Error('Network down'));
                    return;
                }
                const filtered = dataset.filter((item) => {
                    if (tahun && String(item.tahun_dokumen) !== String(tahun)) return false;
                    if (boxId && String(item.box_id) !== String(boxId)) return false;
                    if (!q) return true;
                    return (
                        item.register_no.toLowerCase().includes(q) ||
                        item.nama_dokumen.toLowerCase().includes(q)
                    );
                });
                const start = (page - 1) * perPage;
                const slice = filtered.slice(start, start + perPage);
                const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
                resolve({
                    ok: true,
                    status: 200,
                    json: async () => ({
                        unit_id: Number(forceUnitId),
                        context: contextName,
                        data: slice,
                        meta: {
                            current_page: page,
                            last_page: lastPage,
                            per_page: perPage,
                            total: filtered.length,
                            has_more: page < lastPage,
                        },
                    }),
                });
            }, delayMs);

            if (init?.signal) {
                init.signal.addEventListener('abort', () => {
                    clearTimeout(timer);
                    const e = new Error('Aborted');
                    e.name = 'AbortError';
                    reject(e);
                });
            }
        });
    };

    const ctx = vm.createContext({
        window: sandboxWindow,
        document: {
            createElement,
            querySelector: () => null,
        },
        CSS: { escape: (s) => s },
        URL,
        AbortController,
        Event: class Event { constructor(type) { this.type = type; } },
        CustomEvent: class CustomEvent { constructor(type, opts) { this.type = type; this.detail = opts?.detail; } },
        fetch: mockFetch,
        setTimeout,
        clearTimeout,
        console,
    });

    const scriptSrc = fs.readFileSync(new URL('../../resources/js/arsip-remote-select.js', import.meta.url), 'utf8');
    vm.runInContext(scriptSrc, ctx);

    const selectEl = createElement('select');
    selectEl.id = `sel-${contextName}`;
    selectEl.dataset.searchUrl = 'http://localhost/elabel/dynamic/catalog/search';
    selectEl.dataset.remoteArchiveSelect = contextName;
    selectEl.dataset.unitId = '1';
    selectEl.dataset.valueField = valueField;

    let extraParams = { tahun: '', box_id: '' };
    const statusEl = createElement('div');
    const ts = sandboxWindow.initArchiveRemoteSelect(selectEl, {
        statusEl,
        getExtraParams: () => extraParams,
    });

    // 1. Skenario F02-R1: alpha -> beta -> alpha
    ts.simulateType('alpha');
    await wait((ts.settings.refreshThrottle ?? 300) + 360);
    let vis = ts.getVisibleOptions();
    assert.equal(vis.length, 20, `[${contextName}] alpha page 1 harus 20 hasil`);
    assert.ok(vis.every((o) => o.nama_dokumen.includes('alpha')));

    const beforeBeta = requests.length;
    const prevValueBeforeBeta = ts.getValue();
    ts.simulateType('beta');
    assert.equal(requests.length, beforeBeta, 'Permintaan server masih harus menunggu debounce');
    // Segera setelah mengetik beta, opsi alpha tidak boleh lagi terlihat/dapat dipilih
    assert.equal(ts.getVisibleOptions().length, 0, `[${contextName}] opsi alpha harus langsung dibersihkan saat mengetik beta`);
    await wait(95);
    assert.equal(requests.length, beforeBeta, `[${contextName}] pada 95 ms permintaan masih menunggu debounce 300 ms`);
    assert.equal(ts.simulateEnter(), false, `[${contextName}] Enter cepat 95 ms tidak boleh memilih opsi lama`);
    assert.equal(ts.getValue(), prevValueBeforeBeta, `[${contextName}] nilai sebelumnya harus tetap utuh pada 95 ms`);
    await wait(55); // total 150 ms
    assert.equal(requests.length, beforeBeta, `[${contextName}] pada 150 ms permintaan masih menunggu debounce 300 ms`);
    assert.equal(ts.simulateEnter(), false, `[${contextName}] Enter cepat 150 ms tidak boleh memilih opsi lama`);
    assert.equal(ts.getValue(), prevValueBeforeBeta, `[${contextName}] nilai sebelumnya harus tetap utuh pada 150 ms`);
    await wait(100); // total 250 ms
    assert.equal(requests.length, beforeBeta, `[${contextName}] pada 250 ms permintaan masih menunggu debounce 300 ms`);
    assert.equal(ts.simulateEnter(), false, `[${contextName}] Enter cepat 250 ms tidak boleh memilih opsi lama`);
    assert.equal(ts.getValue(), prevValueBeforeBeta, `[${contextName}] nilai sebelumnya harus tetap utuh pada 250 ms`);
    await wait(110); // total 360 ms -> melewati debounce 300 ms
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 3, `[${contextName}] beta harus 3 hasil`);
    assert.ok(vis.every((o) => o.nama_dokumen.includes('beta')));

    const reqCountBeforeThird = requests.length;
    ts.simulateType('alpha');
    assert.equal(ts.getVisibleOptions().length, 0, `[${contextName}] opsi beta harus langsung dibersihkan saat kembali mengetik alpha`);
    await wait(360);
    assert.equal(requests.length, reqCountBeforeThird + 1, `[${contextName}] permintaan ke-3 untuk alpha WAJIB dikirim ke server`);
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 20, `[${contextName}] kembali ke alpha harus menampilkan 20 hasil alpha halaman 1`);
    assert.ok(vis.every((o) => o.nama_dokumen.includes('alpha')), `[${contextName}] tidak boleh ada hasil beta tersisa`);

    // 2. Muat Lebih Banyak halaman 2 & 3 -> pilih hasil ke-41 (alpha-41) tanpa menyentuh filter
    const clickLoadMore = () => {
        const btn = { classList: { contains: (c) => c === 'js-ts-load-more' } };
        ts.dropdown.dispatchEvent({ type: 'click', target: btn, preventDefault() {} });
    };
    clickLoadMore();
    await wait(60);
    assert.equal(ts.getVisibleOptions().length, 40, `[${contextName}] setelah page 2 harus 40 hasil alpha`);

    clickLoadMore();
    await wait(60);
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 45, `[${contextName}] setelah page 3 harus 45 hasil alpha`);
    const item41 = vis.find((o) => o.register_no === 'REG-ALPHA-0041');
    assert.ok(item41, `[${contextName}] hasil ke-41 REG-ALPHA-0041 harus tersedia`);
    const chosen41 = valueField === 'register_no' ? item41.register_no : item41.id;
    ts.selectOption(chosen41);
    assert.equal(ts.getValue(), chosen41);

    // Pastikan Enter cepat saat mengetik ulang 'beta' TIDAK menimpa pilihan sah yang sudah ditetapkan (terutama unggah massal)
    ts.simulateType('beta');
    await wait(95);
    assert.equal(ts.simulateEnter(), false, `[${contextName}] Enter cepat 95 ms tidak boleh mengganti pilihan sah dengan hasil lama`);
    assert.equal(ts.getValue(), chosen41, `[${contextName}] pilihan sah (${chosen41}) harus tetap dipertahankan`);
    await wait(265);
    assert.equal(ts.getValue(), chosen41, `[${contextName}] pilihan sah tetap utuh setelah hasil beta masuk`);

    // 3. Skenario alpha -> kosong -> alpha
    ts.simulateType('');
    await wait(360);
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 20, `[${contextName}] query kosong harus memuat 20 hasil pertama`);

    ts.simulateType('alpha');
    await wait(360);
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 20, `[${contextName}] alpha setelah kosong harus kembali 20 hasil alpha`);
    assert.ok(vis.every((o) => o.nama_dokumen.includes('alpha')));

    // 4. Filter Tahun + Box lalu Reset
    extraParams = { tahun: '2025', box_id: '2' };
    ts.control_input.value = '';
    ts.reloadArchiveSearch();
    await wait(60);
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 3, `[${contextName}] filter tahun=2025 & box=2 harus 3 hasil beta`);
    assert.ok(vis.every((o) => o.tahun_dokumen === 2025));

    extraParams = { tahun: '', box_id: '' };
    ts.reloadArchiveSearch();
    await wait(60);
    assert.equal(ts.getVisibleOptions().length, 20, `[${contextName}] reset filter harus memuat ulang halaman 1`);

    // 5. Gagal jaringan lalu Coba lagi
    forceFail = true;
    ts.simulateType('beta');
    await wait(360);
    assert.equal(ts.getVisibleOptions().length, 0, `[${contextName}] saat gagal tidak boleh menyisakan hasil lama`);
    forceFail = false;
    const retryBtn = { classList: { contains: (c) => c === 'js-ts-retry' } };
    ts.dropdown.dispatchEvent({ type: 'click', target: retryBtn, preventDefault() {} });
    await wait(60);
    assert.equal(ts.getVisibleOptions().length, 3, `[${contextName}] coba lagi harus memulihkan 3 hasil beta`);

    // 6. Pengetikan cepat (a lambat, alpha cepat) -> respons lambat dibuang
    delayFirstAlpha = 180;
    ts.simulateType('a');
    await wait(320); // request 'a' mulai terbang (delay 180ms)
    ts.simulateType('beta');
    await wait(360); // request 'beta' selesai & membatalkan 'a'
    await wait(220); // tunggu setelah waktu delay 'a'
    vis = ts.getVisibleOptions();
    assert.equal(vis.length, 3, `[${contextName}] respons lambat dari pengetikan cepat harus dibuang`);
    assert.ok(vis.every((o) => o.nama_dokumen.includes('beta')));
    delayFirstAlpha = 0;

    // 7. Respons lintas unit ditolak
    forceUnitId = '999';
    ts.simulateType('alpha');
    await wait(360);
    assert.equal(ts.getVisibleOptions().length, 0, `[${contextName}] respons dari unit berbeda wajib dibuang`);
}

await runContextSuite('service', 'id');
await runContextSuite('movement', 'id');
await runContextSuite('upload', 'register_no');

console.log('ALL F02-R1 & F02-R2 REMOTE SELECT TESTS PASSED (service, movement, upload)!');
