// Kleiner Chrome-Fernbediener ohne Zusatzpakete (Node 22 bringt WebSocket mit).
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

export const sleep = ms => new Promise(r => setTimeout(r, ms));

export async function launch({ width, height, scale = 1, args = [] }) {
    const profile = mkdtempSync(join(tmpdir(), 'handbook-chrome-'));
    const chrome = spawn(process.env.CHROME || 'chromium', ['--headless=new', '--no-first-run', '--hide-scrollbars', '--remote-debugging-port=0',
        `--user-data-dir=${profile}`, `--window-size=${width},${height}`, '--force-color-profile=srgb', '--password-store=basic', ...args, 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
    const port = await new Promise((ok, no) => {
        let text = '';
        chrome.stderr.on('data', d => { text += d; const m = text.match(/ws:\/\/127\.0\.0\.1:(\d+)/); if (m) ok(m[1]); });
        chrome.on('exit', () => no(new Error('Chrome startet nicht: ' + text.slice(-500))));
    });
    const target = (await (await fetch(`http://127.0.0.1:${port}/json`)).json()).find(t => t.type === 'page');
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise(r => ws.addEventListener('open', r));
    let id = 0;
    const waiting = new Map(), listeners = [];
    ws.addEventListener('message', e => {
        const m = JSON.parse(e.data);
        if (m.id) { const w = waiting.get(m.id); waiting.delete(m.id); m.error ? w.no(new Error(m.error.message)) : w.ok(m.result); } else listeners.forEach(l => l(m));
    });
    const send = (method, params = {}) => new Promise((ok, no) => { waiting.set(++id, { ok, no }); ws.send(JSON.stringify({ id, method, params })); });
    const size = (w, h, s = scale, mobile = false) => send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: s, mobile });
    await Promise.all(['Page.enable', 'Runtime.enable', 'Network.enable'].map(m => send(m)));
    await size(width, height);

    const page = {
        send, size, on: l => listeners.push(l),
        async eval(code) {
            const r = await send('Runtime.evaluate', { expression: `(async () => { ${code} })()`, awaitPromise: true, returnByValue: true });
            if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
            return r.result.value;
        },
        async goto(url) {
            const loaded = new Promise(r => { const l = m => { if (m.method === 'Page.loadEventFired') { listeners.splice(listeners.indexOf(l), 1); r(); } }; listeners.push(l); });
            await send('Page.navigate', { url });
            await Promise.race([loaded, sleep(30000)]);
        },
        async until(code, what = code, ms = 15000) {
            for (const end = Date.now() + ms; Date.now() < end; await sleep(100)) if (await page.eval(`return !!(${code})`).catch(() => false)) return;
            throw new Error(`Wartezeit vorbei: ${what}`);
        },
        async close() { ws.close(); chrome.kill(); await new Promise(r => chrome.on('exit', r)); try { rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 }); } catch { /* Chrome schreibt noch */ }; },
    };
    return page;
}
