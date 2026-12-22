import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdtemp, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const artifacts = path.join(root, 'storage/app/private/previews/landing');
const profile = await mkdtemp(path.join(tmpdir(), 'wbalance-landing-chrome-'));
const chrome = spawn(process.env.LANDING_PREVIEW_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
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
    assert.ok(port, 'Chrome debugging port');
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
    const carouselScript = await readFile(path.join(root, 'resources/js/landing.js'), 'utf8');
    for (const width of [320, 390, 768, 1440]) {
        const height = width <= 390 ? 844 : 900;
        await cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 1024 });
        await cdp('Page.navigate', { url: 'about:blank' });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate("location.href === 'about:blank'")) break;
            await delay(20);
        }
        const previewUrl = pathToFileURL(path.join(artifacts, 'catalog.html')).href;
        await cdp('Page.navigate', { url: previewUrl });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate(`document.readyState === 'complete' && location.href === ${JSON.stringify(previewUrl)} && !!document.querySelector('.landing-packages-grid') && innerWidth === ${width}`)) break;
            await delay(50);
        }
        await evaluate(carouselScript);
        const metrics = await evaluate(`(() => {
            const packages = [...document.querySelectorAll('.landing-package-card')];
            const buttons = [...document.querySelectorAll('.landing-catalog-action:disabled')];
            const track = document.querySelector('[data-carousel-track]');
            const trackBounds = track.getBoundingClientRect();
            const visibleCards = [...track.children].filter(card => {
                const bounds = card.getBoundingClientRect();
                return bounds.left < trackBounds.right - 2 && bounds.right > trackBounds.left + 2;
            });
            const actionTops = visibleCards.map(card => Math.round(card.querySelector('.landing-catalog-action').getBoundingClientRect().top));
            const priceTops = visibleCards.map(card => Math.round(card.querySelector('.landing-service-price').getBoundingClientRect().top));
            return { width: innerWidth, scrollWidth: document.documentElement.scrollWidth,
                cards: document.querySelectorAll('.landing-service-card').length,
                visibleCards: visibleCards.length,
                actionTops, priceTops,
                position: document.querySelector('[data-carousel-position]').textContent,
                dots: document.querySelectorAll('.landing-carousel-dot').length,
                plusIva: [...document.querySelectorAll('.landing-price-block')].filter(block => block.querySelector('.landing-service-price')?.textContent.includes('+ IVA')).length,
                packages: packages.length, quote: !!document.querySelector('a.landing-catalog-action-quote[href*="wa.me/529992393507"]'),
                disabled: buttons.length, packageColumns: getComputedStyle(document.querySelector('.landing-packages-grid')).gridTemplateColumns.split(' ').length,
                menu: getComputedStyle(document.querySelector('.landing-mobile-menu')).display };
        })()`);
        assert.equal(metrics.width, width);
        assert.ok(metrics.scrollWidth <= width, `horizontal overflow at ${width}px: ${JSON.stringify(metrics)}`);
        assert.equal(metrics.cards, 8);
        assert.equal(metrics.visibleCards, width >= 1024 ? 3 : width >= 640 ? 2 : 1);
        assert.ok(Math.max(...metrics.actionTops) - Math.min(...metrics.actionTops) <= 2, `action alignment at ${width}px`);
        assert.ok(Math.max(...metrics.priceTops) - Math.min(...metrics.priceTops) <= 25, `price alignment at ${width}px`);
        assert.equal(metrics.dots, 9 - metrics.visibleCards);
        assert.equal(metrics.plusIva, 10);
        assert.equal(metrics.packages, 2);
        assert.equal(metrics.quote, true);
        assert.equal(metrics.disabled, 10);
        assert.equal(metrics.packageColumns, width <= 639 ? 1 : 2);
        assert.equal(metrics.menu === 'none', width >= 1024);
        if (width === 390) {
            await cdp('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 1 });
            await evaluate("document.documentElement.style.scrollBehavior = 'auto'; document.querySelector('[data-carousel-track]').scrollIntoView({ block: 'center', behavior: 'instant' })");
            await delay(150);
            const touch = await evaluate(`(() => { const rect = document.querySelector('[data-carousel-track]').getBoundingClientRect(); return { x: Math.round(rect.right - 35), y: Math.round(Math.max(110, Math.min(rect.top + 220, 700))) }; })()`);
            await cdp('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: touch.x, y: touch.y }] });
            for (let offset = 30; offset <= 300; offset += 30) {
                await cdp('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: touch.x - offset, y: touch.y }] });
                await delay(50);
            }
            await cdp('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
            await delay(900);
            assert.ok((await evaluate("document.querySelector('[data-carousel-track]').scrollLeft")) > 0, 'touch swipe at 390px');
            await evaluate("document.querySelector('.landing-carousel-dot:first-child').click()");
            await delay(900);
            await cdp('Emulation.setTouchEmulationEnabled', { enabled: false });
        }
        await evaluate("document.querySelector('[data-carousel-next]').click()");
        await delay(450);
        assert.ok((await evaluate("document.querySelector('[data-carousel-track]').scrollLeft")) > 0, `next arrow at ${width}px`);
        await evaluate("document.querySelector('[data-carousel-track]').focus(); document.querySelector('[data-carousel-track]').dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }))");
        await delay(450);
        assert.ok((await evaluate("document.querySelector('[data-carousel-track]').scrollLeft")) > 100, `keyboard at ${width}px`);
        await evaluate("document.querySelector('.landing-carousel-dot:last-child').click()");
        await delay(450);
        assert.equal(await evaluate("document.querySelector('[data-carousel-next]').disabled"), true);
        await evaluate("document.querySelector('.landing-carousel-dot:first-child').click()");
        await delay(900);
        assert.ok((await evaluate("document.querySelector('[data-carousel-track]').scrollLeft")) < 2, `first dot at ${width}px`);
        const shot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(path.join(artifacts, `catalog-${width}.png`), Buffer.from(shot.data, 'base64'));
        await evaluate("document.documentElement.style.scrollBehavior = 'auto'; scrollTo(0, document.querySelector('[data-services-carousel]').getBoundingClientRect().top + scrollY - 120)");
        await delay(100);
        const carouselShot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        await writeFile(path.join(artifacts, `catalog-carousel-${width}.png`), Buffer.from(carouselShot.data, 'base64'));
        if (width <= 390) {
            const topShot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
            await writeFile(path.join(artifacts, `catalog-top-${width}.png`), Buffer.from(topShot.data, 'base64'));
            await evaluate("document.documentElement.style.scrollBehavior = 'auto'; scrollTo(0, document.querySelector('.landing-packages-grid').getBoundingClientRect().top + scrollY - 90)");
            await delay(80);
            const packageShot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
            await writeFile(path.join(artifacts, `catalog-packages-${width}.png`), Buffer.from(packageShot.data, 'base64'));
        }
        console.log(`${width}px ${JSON.stringify(metrics)}`);
    }
    for (const [file, width, expectedVisible, controlsHidden] of [
        ['catalog-two.html', 1440, 2, true],
        ['catalog-two.html', 390, 1, false],
        ['catalog-one.html', 390, 1, true],
    ]) {
        await cdp('Emulation.setDeviceMetricsOverride', { width, height: 844, deviceScaleFactor: 1, mobile: width < 1024 });
        await cdp('Page.navigate', { url: 'about:blank' });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate("location.href === 'about:blank'")) break;
            await delay(20);
        }
        const url = pathToFileURL(path.join(artifacts, file)).href;
        await cdp('Page.navigate', { url });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await evaluate(`document.readyState === 'complete' && location.href === ${JSON.stringify(url)} && innerWidth === ${width}`)) break;
            await delay(50);
        }
        await evaluate(carouselScript);
        const few = await evaluate(`({ cards: document.querySelectorAll('.landing-service-card').length, controlsHidden: document.querySelector('[data-carousel-controls]').hidden, dots: document.querySelectorAll('.landing-carousel-dot').length })`);
        assert.equal(few.cards, file === 'catalog-two.html' ? 2 : 1);
        assert.equal(few.controlsHidden, controlsHidden);
        assert.equal(few.dots, controlsHidden ? 1 : 2);
        console.log(`${file} ${width}px ${JSON.stringify(few)}`);
    }
} finally {
    socket?.close();
    chrome.kill();
    await delay(300);
    await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
}
