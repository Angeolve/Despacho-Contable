import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdtemp, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const artifacts = path.join(root, 'storage/app/private/previews/admin');
const profile = await mkdtemp(path.join(tmpdir(), 'wbalance-admin-chrome-'));
const chromePath = process.env.ADMIN_PREVIEW_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const chrome = spawn(chromePath, ['--headless=new', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--remote-allow-origins=*', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--disable-background-networking', '--disable-extensions', 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
try {
    let port;
    for (let attempt = 0; attempt < 100; attempt++) {
        try { port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; }
        catch { await delay(100); }
    }
    assert.ok(port, 'Chrome debugging port');
    const tabs = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
    socket = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl);
    await once(socket, 'open');
    let id = 0;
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
        const next = ++id;
        pending.set(next, { resolve, reject });
        socket.send(JSON.stringify({ id: next, method, params }));
    });
    const evaluate = async expression => {
        const result = await cdp('Runtime.evaluate', { expression, returnByValue: true });
        assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails));
        return result.result.value;
    };
    await cdp('Page.enable'); await cdp('Runtime.enable');
    const menuScript = await readFile(path.join(root, 'resources/js/client.js'), 'utf8');
    for (const [name, width, height, mobile] of [['desktop', 1440, 900, false], ['mobile', 390, 844, true]]) {
        await cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
        await cdp('Page.navigate', { url: pathToFileURL(path.join(artifacts, 'home.html')).href });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate("document.readyState === 'complete' && !!document.querySelector('.admin-intro')")) break;
            await delay(50);
        }
        await evaluate(menuScript);
        const metrics = await evaluate(`({ width: innerWidth, scrollWidth: document.documentElement.scrollWidth, sidebar: getComputedStyle(document.querySelector('.client-sidebar')).display, mobileBar: getComputedStyle(document.querySelector('.client-mobile-bar')).position, cards: getComputedStyle(document.querySelector('.admin-section-grid')).gridTemplateColumns })`);
        assert.equal(metrics.width, width);
        assert.ok(metrics.scrollWidth <= width, `${name} horizontal overflow: ${JSON.stringify(metrics)}`);
        if (mobile) {
            assert.equal(metrics.sidebar, 'none');
            assert.equal(metrics.mobileBar, 'fixed');
            assert.equal(await evaluate("document.querySelector('.client-mobile-menu').open"), false);
            await evaluate("document.querySelector('.client-mobile-menu summary').click()");
            await delay(50);
            assert.equal(await evaluate("document.querySelector('.client-mobile-menu').open"), true);
            assert.equal(await evaluate("document.querySelector('.client-mobile-menu summary').getAttribute('aria-label')"), 'Cerrar menú del administrador');
        }
        const shot = await cdp('Page.captureScreenshot', { format: 'png' });
        await writeFile(path.join(artifacts, `${name}-cdp.png`), Buffer.from(shot.data, 'base64'));
        console.log(`${name}: ${JSON.stringify(metrics)}; menu ${mobile ? 'opened' : 'desktop'}; screenshot saved`);
    }
} finally {
    socket?.close();
    chrome.kill();
    await delay(300);
    await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
}
