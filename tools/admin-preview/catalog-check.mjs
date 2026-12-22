import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdtemp, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const artifacts = path.join(root, 'storage/app/private/previews/admin');
const profile = await mkdtemp(path.join(tmpdir(), 'wbalance-catalog-chrome-'));
const chrome = spawn(process.env.ADMIN_PREVIEW_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
    '--headless=new', '--no-sandbox', '--disable-gpu', '--remote-allow-origins=*', '--remote-debugging-port=0',
    `--user-data-dir=${profile}`, '--no-first-run', '--disable-background-networking', '--disable-extensions', 'about:blank',
], { windowsHide: true, stdio: 'ignore' });
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
try {
    let port;
    for (let attempt = 0; attempt < 100; attempt++) {
        try { port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; }
        catch { await delay(100); }
    }
    assert.ok(port);
    const tabs = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
    socket = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl);
    await once(socket, 'open');
    let nextId = 0;
    const pending = new Map();
    socket.onmessage = event => {
        const message = JSON.parse(event.data);
        if (!message.id) return;
        const task = pending.get(message.id);
        if (!task) return;
        pending.delete(message.id);
        message.error ? task.reject(Error(JSON.stringify(message.error))) : task.resolve(message.result);
    };
    const cdp = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++nextId;
        pending.set(id, { resolve, reject });
        socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await cdp('Runtime.evaluate', { expression, returnByValue: true });
        assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails));
        return result.result.value;
    };
    await cdp('Page.enable'); await cdp('Runtime.enable');
    const catalogScript = await readFile(path.join(root, 'resources/js/admin-catalog.js'), 'utf8');
    for (const [page, width, height, mobile] of [
        ['catalog-list', 1440, 900, false], ['catalog-list', 390, 844, true],
        ['catalog-package', 1440, 900, false], ['catalog-package', 390, 844, true],
        ['catalog-form', 1440, 900, false], ['catalog-form', 390, 844, true],
    ]) {
        await cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
        await cdp('Page.navigate', { url: pathToFileURL(path.join(artifacts, `${page}.html`)).href });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate("document.readyState === 'complete' && !!document.querySelector('.client-content h1')")) break;
            await delay(50);
        }
        await evaluate(catalogScript);
        const metrics = await evaluate(`({ width: innerWidth, scrollWidth: document.documentElement.scrollWidth, sidebar: getComputedStyle(document.querySelector('.client-sidebar')).display, mobileBar: getComputedStyle(document.querySelector('.client-mobile-bar')).position })`);
        assert.equal(metrics.width, width);
        assert.ok(metrics.scrollWidth <= width, `${page} at ${width}px overflows: ${JSON.stringify(metrics)}`);
        if (mobile) {
            assert.equal(metrics.sidebar, 'none');
            assert.equal(metrics.mobileBar, 'fixed');
        }
        if (page === 'catalog-form') {
            assert.equal(await evaluate("document.querySelector('[data-catalog-package]').hidden"), false);
            assert.equal(await evaluate("document.querySelector('[data-catalog-fixed]').hidden"), false);
        }
        const shot = await cdp('Page.captureScreenshot', { format: 'png' });
        await writeFile(path.join(artifacts, `${page}-${width}.png`), Buffer.from(shot.data, 'base64'));
        if (page !== 'catalog-form') {
            const modalMetrics = await evaluate(`(() => {
                document.querySelector('[data-catalog-confirm]').requestSubmit();
                const modal = document.querySelector('[data-catalog-modal]');
                const card = modal.querySelector('.catalog-modal-card').getBoundingClientRect();
                return { open: !modal.hidden, centeredX: Math.abs((card.left + card.right) / 2 - innerWidth / 2) < 2,
                    centeredY: Math.abs((card.top + card.bottom) / 2 - innerHeight / 2) < 2,
                    focusOnCancel: document.activeElement === modal.querySelector('[data-catalog-cancel]'),
                    scrollWidth: document.documentElement.scrollWidth };
            })()`);
            assert.equal(modalMetrics.open, true);
            assert.equal(modalMetrics.centeredX, true);
            assert.equal(modalMetrics.centeredY, true);
            assert.equal(modalMetrics.focusOnCancel, true);
            assert.ok(modalMetrics.scrollWidth <= width);
            const modalShot = await cdp('Page.captureScreenshot', { format: 'png' });
            await writeFile(path.join(artifacts, `${page}-modal-${width}.png`), Buffer.from(modalShot.data, 'base64'));
            console.log(`${page} modal ${width}px: ${JSON.stringify(modalMetrics)}`);
        }
        console.log(`${page} ${width}px: ${JSON.stringify(metrics)}`);
    }
} finally {
    socket?.close();
    chrome.kill();
    await delay(300);
    await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
}
