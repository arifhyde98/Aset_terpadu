import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const protoDir = path.resolve(__dirname, '..');
const evidenceDir = path.resolve(protoDir, '..', 'evidence', 'p3a-1');

function findChrome() {
    const candidates = [
        process.env.CHROME_BIN,
        '/opt/google/chrome/google-chrome',
        '/usr/bin/google-chrome',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
    ].filter(Boolean);

    for (const bin of candidates) {
        try {
            if (fs.existsSync(bin)) {
                execFileSync(bin, ['--version'], { stdio: 'ignore', timeout: 3000 });
                return bin;
            }
        } catch {
            // Coba kandidat berikutnya
        }
    }
    return null;
}

async function runCdpCheck(chromeBin) {
    fs.mkdirSync(evidenceDir, { recursive: true });
    const port = 9222 + Math.floor(Math.random() * 500);
    const userDataDir = `/tmp/p3a1-chrome-${process.pid}`;
    const proc = spawn(chromeBin, [
        '--headless=new',
        '--no-sandbox',
        '--disable-gpu',
        `--remote-debugging-port=${port}`,
        `--user-data-dir=${userDataDir}`,
        'about:blank',
    ], { stdio: 'ignore' });

    const wait = (ms) => new Promise((r) => setTimeout(r, ms));
    try {
        let wsUrl = null;
        for (let i = 0; i < 30; i++) {
            try {
                const res = await fetch(`http://127.0.0.1:${port}/json/list`);
                const pages = await res.json();
                const page = pages.find((p) => p.type === 'page' && p.webSocketDebuggerUrl);
                if (page) { wsUrl = page.webSocketDebuggerUrl; break; }
            } catch {
                await wait(150);
            }
        }
        if (!wsUrl) throw new Error('Chrome DevTools endpoint tidak merespons');

        const ws = new WebSocket(wsUrl);
        await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
        let seq = 0;
        const send = (method, params = {}) => new Promise((resolve, reject) => {
            const id = ++seq;
            const onMsg = (ev) => {
                const msg = JSON.parse(ev.data);
                if (msg.id !== id) return;
                ws.removeEventListener('message', onMsg);
                if (msg.error) reject(new Error(msg.error.message));
                else resolve(msg.result);
            };
            ws.addEventListener('message', onMsg);
            ws.send(JSON.stringify({ id, method, params }));
        });

        await send('Page.enable');
        const targets = [
            { name: 'A360', file: 'variasi-a-satu-halaman.html', w: 360, h: 800, fieldId: 'archiveTypeSelect' },
            { name: 'B360', file: 'variasi-b-tiga-langkah.html', w: 360, h: 800, fieldId: 'archiveTypeSelect' },
            { name: 'C360', file: 'tanpa-js-statis.html', w: 360, h: 800, fieldId: 'nojsType' },
            { name: 'A1366', file: 'variasi-a-satu-halaman.html', w: 1366, h: 768, fieldId: 'archiveTypeSelect' },
            { name: 'B1366', file: 'variasi-b-tiga-langkah.html', w: 1366, h: 768, fieldId: 'archiveTypeSelect' },
        ];

        const report = [];
        for (const t of targets) {
            await send('Emulation.setDeviceMetricsOverride', { width: t.w, height: t.h, deviceScaleFactor: 1, mobile: t.w <= 480 });
            await send('Page.navigate', { url: 'file://' + path.join(protoDir, t.file) });
            await wait(350);

            const evalRes = await send('Runtime.evaluate', {
                returnByValue: true,
                expression: `(() => {
                    const sel = document.getElementById(${JSON.stringify(t.fieldId)});
                    const lbl = document.querySelector('label[for=' + JSON.stringify(t.fieldId) + ']');
                    const resetBtn = document.getElementById('btnResetSim');
                    return {
                        scrollWidth: document.documentElement.scrollWidth,
                        innerWidth: window.innerWidth,
                        labelTop: lbl ? Math.round(lbl.getBoundingClientRect().top) : null,
                        selectBottom: sel ? Math.round(sel.getBoundingClientRect().bottom) : null,
                        selectHeight: sel ? Math.round(sel.getBoundingClientRect().height) : null,
                        resetBtnHeight: resetBtn ? Math.round(resetBtn.getBoundingClientRect().height) : null
                    };
                })()`,
            });
            const m = evalRes.result.value;
            const shot = await send('Page.captureScreenshot', { format: 'png' });
            fs.writeFileSync(path.join(evidenceDir, `${t.name}.png`), Buffer.from(shot.data, 'base64'));
            report.push({ target: t.name, viewport: `${t.w}x${t.h}`, ...m });
        }

        ws.close();
        console.log(JSON.stringify(report, null, 2));
    } finally {
        proc.kill('SIGTERM');
        fs.rmSync(userDataDir, { recursive: true, force: true });
    }
}

const chromeBin = findChrome();
if (!chromeBin) {
    console.log('NOT TESTED: Biner Google Chrome / Chromium tidak tersedia atau diblokir di lingkungan ini.');
    process.exit(0);
}

runCdpCheck(chromeBin).catch((err) => {
    console.error('Chrome verification error:', err.message);
    process.exit(1);
});
