import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import cp from 'node:child_process';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const repoRoot = path.resolve(__dirname, '../..');

function extractScriptBlock(filePath) {
    const src = fs.readFileSync(filePath, 'utf8');
    const matches = [...src.matchAll(/<script>([\s\S]*?)<\/script>/g)];
    assert.ok(matches.length > 0, `Expected at least one <script> block in ${filePath}`);
    return matches[matches.length - 1][1];
}

function findChromeBinary() {
    for (const bin of ['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser']) {
        const res = cp.spawnSync('which', [bin], { encoding: 'utf8' });
        if (res.status === 0 && res.stdout.trim()) {
            return res.stdout.trim();
        }
    }
    return null;
}

function buildSyntheticUploadPageHtml() {
    const headerScript = extractScriptBlock(
        path.join(repoRoot, 'resources/views/elabel/dynamic/partials/unit-header-bar.blade.php')
    );
    const uploadsScript = extractScriptBlock(
        path.join(repoRoot, 'resources/views/elabel/dynamic/uploads/index.blade.php')
    )
        .replace(/@php[\s\S]*?@endphp/g, '')
        .replace(
            /@json\(\$candidateItemsPayload\)/g,
            JSON.stringify([
                {
                    id: 101,
                    register_no: 'REG-V32-001',
                    nomor_dokumen: 'SK/V32/001',
                    nama_dokumen: 'Dokumen Uji V32',
                },
            ])
        )
        .replace(/@json\(route\('elabel\.dynamic\.catalog\.search'\)\)/g, JSON.stringify('/elabel/dynamic/catalog/search'))
        .replace(/@json\(\(string\)\s*\$unit->id\)/g, JSON.stringify('1'));

    return `<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><title>F01-R1 Browser Regression</title></head>
<body>
<div data-arsip-unit-header="1">
    <form method="POST" action="/elabel/dynamic/active-unit" class="js-arsip-unit-switcher-form" data-current-unit-id="1">
        <select id="headerArchiveUnitSelect" name="unit_id">
            <option value="1" selected>UNIT-A — Unit Pertama</option>
            <option value="2">UNIT-B — Unit Kedua</option>
        </select>
        <button type="submit" id="headerArchiveUnitSubmit" disabled>Ganti Unit</button>
    </form>
</div>
<main>
    <form id="bulkUploadForm" method="POST" action="/elabel/dynamic/uploads" enctype="multipart/form-data" data-unit-id="1" data-batch-base-url="#batch" data-arsip-async-form="1">
        <input type="hidden" name="_archive_unit_id" value="1">
        <input type="hidden" name="idempotency_key" id="uploadIdempotencyKey" value="v32-fixed-idempotency-key">
        <input type="file" id="bulkUploadFiles" name="files[]" multiple required>
        <div id="bulkUploadSummary" class="d-none"></div>
        <div id="bulkFileMappingContainer" class="d-none">
            <div id="bulkFileMappingList"></div>
        </div>
        <div id="bulkUploadProgressBox" class="d-none">
            <div id="bulkUploadPhaseText"></div>
            <div id="bulkUploadProgressBarWrap" class="d-none">
                <div id="bulkUploadProgressBar"></div>
            </div>
        </div>
        <div id="bulkUploadErrorBox" class="d-none"></div>
        <button id="bulkUploadSubmitBtn" type="submit">Proses Unggah Massal</button>
    </form>

    <form id="secondaryExportForm" method="POST" action="/elabel/dynamic/exports">
        <input type="hidden" name="_archive_unit_id" value="1">
        <select id="exportFormat" name="format">
            <option value="csv" selected>CSV</option>
            <option value="xlsx">XLSX</option>
        </select>
        <button id="exportSubmitBtn" type="submit">Buat Ekspor</button>
    </form>
</main>
<script>${headerScript}</script>
<script>${uploadsScript}</script>
</body>
</html>`;
}

async function runChromeHarness(html) {
    const chromeBin = findChromeBinary();
    assert.ok(chromeBin, 'Chrome/Chromium binary is required to run F01-R1 browser regression test');

    const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'f01-r1-test-'));
    const htmlPath = path.join(tmpDir, 'fixture.html');
    const profileDir = path.join(tmpDir, 'profile');
    fs.writeFileSync(htmlPath, html, 'utf8');

    const chrome = cp.spawn(
        chromeBin,
        [
            '--headless',
            '--disable-gpu',
            '--no-first-run',
            '--disable-background-networking',
            '--allow-file-access-from-files',
            `--user-data-dir=${profileDir}`,
            '--remote-debugging-pipe',
            'about:blank',
        ],
        { stdio: ['ignore', 'ignore', 'pipe', 'pipe', 'pipe'] }
    );

    let seq = 0;
    const queue = {};
    let sid;
    let buf = '';

    chrome.stdio[4].on('data', (data) => {
        buf += data;
        const parts = buf.split('\0');
        buf = parts.pop();
        for (const line of parts) {
            if (!line) continue;
            const msg = JSON.parse(line);
            if (msg.id && queue[msg.id]) {
                queue[msg.id](msg);
                delete queue[msg.id];
            }
        }
    });

    const call = (method, params = {}) => {
        const id = ++seq;
        const p = new Promise((resolve) => {
            queue[id] = resolve;
        });
        chrome.stdio[3].write(JSON.stringify({ id, method, params, sessionId: sid }) + '\0');
        return p.then((r) => {
            if (r.error) throw new Error(JSON.stringify(r.error));
            return r.result;
        });
    };

    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
    const ev = async (expression) => {
        const res = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (res.exceptionDetails) {
            throw new Error('Browser JS error: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result.value;
    };

    let loadSeq = 0;
    async function loadFixture() {
        await call('Page.navigate', { url: 'file://' + htmlPath + '?run=' + (++loadSeq) });
        await sleep(300);
        await ev(`(() => {
            window.errors = [];
            window.addEventListener('error', (e) => window.errors.push(e.message));
            window.confirms = [];
            window.confirmReturn = false;
            window.confirm = (msg) => { window.confirms.push(msg); return window.confirmReturn; };
            window.sw = document.querySelector('.js-arsip-unit-switcher-form');
            window.swPosts = [];
            document.addEventListener('submit', (e) => {
                if (e.target === window.sw) {
                    window.swPosts.push({
                        prevented: e.defaultPrevented,
                        confirmCount: window.confirms.length,
                        choice: headerArchiveUnitSelect.value,
                    });
                    e.preventDefault();
                }
            });
            window.xhrCalls = [];
            window.xhrMode = 'pending';
            window.pendingXhr = null;
            XMLHttpRequest.prototype.open = function (m, u) { this._url = u; };
            XMLHttpRequest.prototype.setRequestHeader = function () {};
            XMLHttpRequest.prototype.send = function (fd) {
                window.xhrCalls.push({
                    url: this._url,
                    key: fd.get('idempotency_key'),
                    unitId: fd.get('_archive_unit_id'),
                    mode: window.xhrMode,
                });
                if (window.xhrMode === 'pending') {
                    window.pendingXhr = this;
                    return;
                }
                if (window.xhrMode === 'http_422') {
                    Object.defineProperty(this, 'status', { value: 422, configurable: true });
                    Object.defineProperty(this, 'responseText', {
                        value: JSON.stringify({ message: 'Validasi gagal', errors: { 'files.0': ['Berkas tidak valid'] } }),
                        configurable: true,
                    });
                    setTimeout(() => this.dispatchEvent(new Event('load')), 20);
                    return;
                }
                if (window.xhrMode === 'success') {
                    Object.defineProperty(this, 'status', { value: 201, configurable: true });
                    Object.defineProperty(this, 'responseText', {
                        value: JSON.stringify({ data: { id: 888 } }),
                        configurable: true,
                    });
                    setTimeout(() => this.dispatchEvent(new Event('load')), 20);
                }
            };
            window.selectUnit = (idx) => {
                headerArchiveUnitSelect.selectedIndex = idx;
                headerArchiveUnitSelect.dispatchEvent(new Event('change', { bubbles: true }));
            };
            window.attachMappedFile = () => {
                const dt = new DataTransfer();
                dt.items.add(new File(['%PDF-1.4\\n%%EOF'], 'REG-V32-001.pdf', { type: 'application/pdf' }));
                bulkUploadFiles.files = dt.files;
                bulkUploadFiles.dispatchEvent(new Event('change', { bubbles: true }));
            };
            window.snap = () => ({
                unit: headerArchiveUnitSelect.value,
                btnDisabled: headerArchiveUnitSubmit.disabled,
                files: bulkUploadFiles.files.length,
                register: bulkFileMappingList.querySelector('select')?.value || '',
                key: document.getElementById('uploadIdempotencyKey').value,
                confirms: window.confirms.length,
                swPosts: window.swPosts.slice(),
                xhrCalls: window.xhrCalls.slice(),
                errorText: bulkUploadErrorBox.innerText.trim(),
                errors: window.errors.slice(),
            });
            return true;
        })()`);
    }

    try {
        const target = (await call('Target.getTargets')).targetInfos.find((t) => t.type === 'page');
        sid = (await call('Target.attachToTarget', { targetId: target.targetId, flatten: true })).sessionId;
        await call('Page.enable');

        // 1. Same unit click & Enter + baseline before upload cancel
        await loadFixture();
        await ev('window.attachMappedFile()');
        await sleep(60);
        const sameUnit = await ev(`(() => {
            headerArchiveUnitSubmit.click();
            headerArchiveUnitSelect.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
            window.sw.requestSubmit();
            return window.snap();
        })()`);

        const beforeUploadCancel = await ev(`(() => {
            window.confirmReturn = false;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
            return window.snap();
        })()`);

        // 2. In-flight -> network error -> retry 422 -> cancel each time -> confirm switch
        await loadFixture();
        await ev('window.attachMappedFile()');
        await sleep(60);
        await ev(`(() => { window.xhrMode = 'pending'; bulkUploadSubmitBtn.click(); })()`);
        await sleep(50);
        const duringUploadCancel = await ev(`(() => {
            window.confirmReturn = false;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
            return window.snap();
        })()`);

        await ev(`(() => { window.pendingXhr.dispatchEvent(new Event('error')); })()`);
        await sleep(50);
        const afterNetworkErrorCancel = await ev(`(() => {
            window.confirmReturn = false;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
            return window.snap();
        })()`);

        await ev(`(() => { window.xhrMode = 'http_422'; bulkUploadSubmitBtn.click(); })()`);
        await sleep(80);
        const after422Cancel = await ev(`(() => {
            window.confirmReturn = false;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
            return window.snap();
        })()`);

        const afterFailureConfirm = await ev(`(() => {
            window.confirmReturn = true;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
            return window.snap();
        })()`);

        // 3. Secondary form draft stays protected when upload form resets or succeeds
        await loadFixture();
        await ev(`(() => {
            window.attachMappedFile();
            exportFormat.value = 'xlsx';
            exportFormat.dispatchEvent(new Event('change', { bubbles: true }));
            bulkUploadForm.reset();
            window.confirmReturn = false;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
        })()`);
        const otherFormProtected = await ev('window.snap()');

        // 4. Retry -> success clears upload form dirty state (no spurious confirm after success)
        await loadFixture();
        await ev('window.attachMappedFile()');
        await sleep(60);
        await ev(`(() => { window.xhrMode = 'success'; bulkUploadSubmitBtn.click(); })()`);
        await sleep(80);
        const afterSuccess = await ev(`(() => {
            window.confirmReturn = false;
            window.selectUnit(1);
            headerArchiveUnitSubmit.click();
            return { hash: window.location.hash, snap: window.snap() };
        })()`);

        return {
            sameUnit,
            beforeUploadCancel,
            duringUploadCancel,
            afterNetworkErrorCancel,
            after422Cancel,
            afterFailureConfirm,
            otherFormProtected,
            afterSuccess,
        };
    } finally {
        const exited = new Promise((resolve) => chrome.once('exit', resolve));
        // Let Chrome finish writing its profile before removing the temporary directory.
        if (chrome.exitCode === null && chrome.signalCode === null) {
            sid = undefined;
            void call('Browser.close').catch(() => chrome.kill());
            await Promise.race([exited, sleep(3000)]);
            if (chrome.exitCode === null && chrome.signalCode === null) {
                chrome.kill();
                await exited;
            }
        }
        fs.rmSync(tmpDir, { recursive: true, force: true, maxRetries: 5, retryDelay: 50 });
    }
}

test('F01-R1: draft protection survives in-flight XHR, network error, HTTP 422, retry, secondary forms, and clears on success', async () => {
    const html = buildSyntheticUploadPageHtml();
    const res = await runChromeHarness(html);

    // Same-unit click & Enter never trigger confirm or unprevented submit
    assert.equal(res.sameUnit.btnDisabled, true);
    assert.equal(res.sameUnit.confirms, 0);
    assert.equal(res.sameUnit.unit, '1');
    assert.equal(res.sameUnit.swPosts.every((p) => p.prevented), true);
    assert.equal(res.sameUnit.errors.length, 0);

    // Baseline before upload cancel
    assert.ok(res.sameUnit.key.length >= 16);
    assert.equal(res.beforeUploadCancel.confirms, 1);
    assert.equal(res.beforeUploadCancel.unit, '1');
    assert.equal(res.beforeUploadCancel.files, 1);
    assert.equal(res.beforeUploadCancel.register, 'REG-V32-001');
    assert.equal(res.beforeUploadCancel.key, res.sameUnit.key);
    assert.equal(res.beforeUploadCancel.swPosts.at(-1).prevented, true);

    // During in-flight XHR cancel
    const batchKey = res.duringUploadCancel.key;
    assert.ok(batchKey.length >= 16);
    assert.equal(res.duringUploadCancel.confirms, 1);
    assert.equal(res.duringUploadCancel.unit, '1');
    assert.equal(res.duringUploadCancel.files, 1);
    assert.equal(res.duringUploadCancel.register, 'REG-V32-001');
    assert.equal(res.duringUploadCancel.xhrCalls.length, 1);
    assert.equal(res.duringUploadCancel.xhrCalls[0].key, batchKey);
    assert.equal(res.duringUploadCancel.swPosts.at(-1).prevented, true);

    // After XHR network error cancel
    assert.equal(res.afterNetworkErrorCancel.confirms, 2);
    assert.equal(res.afterNetworkErrorCancel.unit, '1');
    assert.equal(res.afterNetworkErrorCancel.files, 1);
    assert.equal(res.afterNetworkErrorCancel.register, 'REG-V32-001');
    assert.equal(res.afterNetworkErrorCancel.key, batchKey);
    assert.equal(res.afterNetworkErrorCancel.swPosts.at(-1).prevented, true);
    assert.match(res.afterNetworkErrorCancel.errorText, /Gangguan jaringan/);

    // After retry HTTP 422 cancel (same idempotency key reused)
    assert.equal(res.after422Cancel.confirms, 3);
    assert.equal(res.after422Cancel.unit, '1');
    assert.equal(res.after422Cancel.files, 1);
    assert.equal(res.after422Cancel.register, 'REG-V32-001');
    assert.equal(res.after422Cancel.key, batchKey);
    assert.equal(res.after422Cancel.xhrCalls.length, 2);
    assert.equal(res.after422Cancel.xhrCalls[0].key, batchKey);
    assert.equal(res.after422Cancel.xhrCalls[1].key, batchKey);
    assert.equal(res.after422Cancel.swPosts.at(-1).prevented, true);
    assert.match(res.after422Cancel.errorText, /Berkas tidak valid/);

    // Confirmed switch after failure is permitted
    assert.equal(res.afterFailureConfirm.confirms, 4);
    assert.equal(res.afterFailureConfirm.unit, '2');
    assert.equal(res.afterFailureConfirm.swPosts.at(-1).prevented, false);

    // Secondary form draft remains protected after upload form reset
    assert.equal(res.otherFormProtected.confirms, 1);
    assert.equal(res.otherFormProtected.unit, '1');
    assert.equal(res.otherFormProtected.swPosts.at(-1).prevented, true);

    // Success clears upload form dirty state -> no duplicate confirm
    assert.equal(res.afterSuccess.hash, '#batch/888');
    assert.equal(res.afterSuccess.snap.confirms, 0);
    assert.equal(res.afterSuccess.snap.swPosts.at(-1).prevented, false);
    assert.equal(res.afterSuccess.snap.errors.length, 0);
});
