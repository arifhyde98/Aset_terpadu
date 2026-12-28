import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const protoDir = path.resolve(__dirname, '..');

const htmlFiles = [
    'index.html',
    'variasi-a-satu-halaman.html',
    'variasi-b-tiga-langkah.html',
    'tanpa-js-statis.html',
];
const assetFiles = [
    'assets/sipat-p3a.css',
    'assets/p3a-data.js',
    'assets/p3a-engine.js',
    'assets/p3a-ui.js',
];

function loadEngine() {
    const ctx = { console };
    ctx.window = ctx;
    ctx.globalThis = ctx;
    vm.createContext(ctx);
    vm.runInContext(fs.readFileSync(path.join(protoDir, 'assets/p3a-data.js'), 'utf8'), ctx);
    vm.runInContext(fs.readFileSync(path.join(protoDir, 'assets/p3a-engine.js'), 'utf8'), ctx);
    return { DATA: ctx.P3A_DATA, ENGINE: ctx.P3A_ENGINE };
}

test('Kepatuhan offline, keamanan, tanpa file input asli, dan tanpa kirim URL saat JS mati', () => {
    const forbiddenPatterns = [
        { name: 'external URL', re: /https?:\/\//i },
        { name: 'fetch()', re: /\bfetch\s*\(/ },
        { name: 'XMLHttpRequest', re: /\bXMLHttpRequest\b/ },
        { name: 'localStorage', re: /\blocalStorage\b/ },
        { name: 'sessionStorage', re: /\bsessionStorage\b/ },
        { name: 'document.cookie', re: /\bdocument\.cookie\b/ },
        { name: 'indexedDB', re: /\bindexedDB\b/ },
        { name: 'HTML POST form', re: /method\s*=\s*["']post["']/i },
        { name: 'native file input', re: /type\s*=\s*["']file["']/i },
        { name: 'local-input branch', re: /local-input/i },
    ];

    for (const rel of [...htmlFiles, ...assetFiles]) {
        const content = fs.readFileSync(path.join(protoDir, rel), 'utf8');
        for (const pat of forbiddenPatterns) {
            assert.equal(pat.re.test(content), false, `Forbidden ${pat.name} found in ${rel}`);
        }
    }

    for (const rel of htmlFiles) {
        const content = fs.readFileSync(path.join(protoDir, rel), 'utf8');
        assert.ok(content.includes('Simulasi pelatihan — data tidak disimpan'), `Missing simulation banner in ${rel}`);
        assert.ok(content.includes('class="skip-link"'), `Missing skip-link in ${rel}`);
    }

    // Pembanding statis tidak boleh memiliki <script>, method="get", atau tombol submit ke URL
    const noJsHtml = fs.readFileSync(path.join(protoDir, 'tanpa-js-statis.html'), 'utf8');
    assert.equal(/<script\b/i.test(noJsHtml), false, 'tanpa-js-statis.html must have zero <script>');
    assert.equal(/method\s*=\s*["']get["']/i.test(noJsHtml), false, 'tanpa-js-statis.html must not use method="get"');
    assert.equal(/type\s*=\s*["']submit["']/i.test(noJsHtml), false, 'tanpa-js-statis.html must not have submit button sending URL params');

    // Variasi A & B: tombol submit terkunci default di HTML agar tidak mengirim URL bila JS gagal
    for (const rel of ['variasi-a-satu-halaman.html', 'variasi-b-tiga-langkah.html']) {
        const html = fs.readFileSync(path.join(protoDir, rel), 'utf8');
        assert.match(html, /id="btnSubmitSimulation"[^>]*disabled/, `${rel} submit button must be disabled in static HTML`);
        assert.equal(/name="nomor_dokumen"/i.test(html), false, `${rel} text inputs must not serialize into URL query string`);
    }
});

test('Aturan bentuk dokumen: Fisik (box wajib, file opsional), Elektronik (file wajib, tanpa box), Gabungan (keduanya wajib)', () => {
    const { DATA, ENGINE } = loadEngine();
    const unit1 = ENGINE.getUnit('unit-1');
    const pdfMock = DATA.mockFiles.find((f) => f.type === 'application/pdf');
    const jpgMock = DATA.mockFiles.find((f) => f.type === 'image/jpeg');
    assert.ok(pdfMock && jpgMock, 'Synthetic PDF and JPG examples must exist');

    // 1. Fisik
    const fisik = ENGINE.createInitialState('unit-1', 'admin_arsip');
    fisik.archiveTypeId = 'stg';
    fisik.medium = 'fisik';
    fisik.nomorDokumen = '094/001/2026';
    fisik.namaDokumen = 'Surat Tugas Fisik';
    fisik.metadata = { tujuan_tugas: 'Inspeksi', tanggal_tugas: '2026-12-28' };
    assert.equal(ENGINE.validateDraft(fisik, unit1).valid, false);
    assert.equal(ENGINE.validateDraft(fisik, unit1).errors[0].fieldId, 'archiveBoxSelect');
    fisik.boxId = 'box-stg-1';
    assert.equal(ENGINE.validateDraft(fisik, unit1).valid, true);

    // 2. Elektronik (nilai box tersembunyi tidak boleh masuk ringkasan)
    const elek = ENGINE.createInitialState('unit-1', 'admin_arsip');
    elek.archiveTypeId = 'stg';
    elek.medium = 'elektronik';
    elek.nomorDokumen = '094/002/2026';
    elek.namaDokumen = 'Surat Tugas Elektronik';
    elek.metadata = { tujuan_tugas: 'Rapat Daring', tanggal_tugas: '2026-12-28' };
    elek.boxId = 'box-stg-1';
    elek.folderId = 'map-stg-1a';
    const invElek = ENGINE.validateDraft(elek, unit1);
    assert.equal(invElek.valid, false);
    assert.equal(invElek.errors[0].fieldId, 'archiveMockFileSelect');
    elek.file = jpgMock;
    assert.equal(ENGINE.validateDraft(elek, unit1).valid, true);
    assert.equal(ENGINE.buildSummary(elek, unit1).physical, null);

    // 3. Gabungan (Fisik & Digital)
    const dual = ENGINE.createInitialState('unit-1', 'admin_arsip');
    dual.archiveTypeId = 'skp';
    dual.medium = 'keduanya';
    dual.nomorDokumen = 'SK/003/2026';
    dual.namaDokumen = 'SK Penghapusan Gabungan';
    dual.metadata = { nomor_sk: 'SK-104/2026' };
    const invDual = ENGINE.validateDraft(dual, unit1);
    assert.equal(invDual.valid, false);
    assert.ok(invDual.errors.some((e) => e.fieldId === 'archiveBoxSelect'));
    assert.ok(invDual.errors.some((e) => e.fieldId === 'archiveMockFileSelect'));
    dual.boxId = 'box-skp-1';
    dual.file = pdfMock;
    assert.equal(ENGINE.validateDraft(dual, unit1).valid, true);
});

test('Prasyarat box kosong vs filter lokasi kosong, box tidak cocok, map hilang, sensitif & ganti unit', () => {
    const { ENGINE } = loadEngine();
    const unit1 = ENGINE.getUnit('unit-1');
    const unit2 = ENGINE.getUnit('unit-2');
    const adminArsip = ENGINE.getRole('admin_arsip');
    const superadmin = ENGINE.getRole('superadmin');

    assert.equal(ENGINE.filterBoxes(unit1, 'bau', { room: '', rack: '', shelf: '' }).emptyReason, 'no_box_for_type');
    assert.equal(ENGINE.filterBoxes(unit1, 'stg', { room: 'r-02', rack: '', shelf: '' }).emptyReason, 'filter_no_match');

    // Box tidak cocok & map hilang
    const s = ENGINE.createInitialState('unit-1', 'admin_arsip');
    s.archiveTypeId = 'stg';
    s.medium = 'fisik';
    s.nomorDokumen = '094/004/2026';
    s.namaDokumen = 'Uji Mismatch & Map Hilang';
    s.metadata = { tujuan_tugas: 'Uji', tanggal_tugas: '2026-12-28' };
    s.boxId = 'box-skp-1';
    assert.equal(ENGINE.validateDraft(s, unit1).valid, false);
    s.boxId = 'box-stg-1';
    s.lostFolderPending = true;
    s.lostFolderConfirmed = false;
    assert.equal(ENGINE.validateDraft(s, unit1).errors[0].fieldId, 'confirmContinueWithoutLostFolder');
    s.lostFolderConfirmed = true;
    assert.equal(ENGINE.validateDraft(s, unit1).valid, true);

    // Sensitif: tidak membuka akses otomatis dan tidak menyarankan registrasi ulang
    s.accessLevel = 'rahasia';
    const resAdmin = ENGINE.buildSuccessResult(s, unit1, adminArsip, 1);
    assert.equal(resAdmin.canOpenDetail, false);
    assert.ok(resAdmin.registerNo.startsWith('REG-LAT-'));
    assert.ok(resAdmin.nextGuidance.includes('Superadmin'));
    assert.ok(resAdmin.nextGuidance.toLowerCase().includes('jangan mendaftarkan ulang'));

    const resSuper = ENGINE.buildSuccessResult(s, unit1, superadmin, 2);
    assert.equal(resSuper.canOpenDetail, false);

    // Ganti unit tidak membawa draf
    const s2 = ENGINE.createInitialState('unit-2', 'admin_arsip');
    assert.equal(s2.unitId, 'unit-2');
    assert.equal(s2.archiveTypeId, 'spj');
    assert.equal(s2.nomorDokumen, '');
    assert.equal(s2.boxId, '');
    assert.equal(Object.keys(s2.metadata).length, 0);
    assert.equal(ENGINE.getType(unit2, s2.archiveTypeId).kode, 'SPJ');
});
