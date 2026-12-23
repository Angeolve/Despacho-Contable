import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createHash } from 'node:crypto';
import { mkdtemp, mkdir, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const demoName = 'wbalance-commerce-demo-' + createHash('sha256').update(root).digest('hex').slice(0, 12);
let settings;
for (const parent of [process.env.COMMERCE_DEMO_TMP, tmpdir(), 'D:/tmp'].filter(Boolean)) {
    try { settings = JSON.parse(await readFile(path.join(parent, demoName, 'runtime.json'), 'utf8')); break; }
    catch (error) { if (error.code !== 'ENOENT') throw error; }
}
assert.ok(settings, 'Start the isolated commerce demo first');
const base = `http://127.0.0.1:${settings.port}`;
const artifacts = path.join(root, 'storage/app/private/previews/commerce');
await mkdir(artifacts, { recursive: true });
const profile = await mkdtemp(path.join(tmpdir(), 'wbalance-commerce-chrome-'));
const chrome = spawn(process.env.COMMERCE_PREVIEW_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
    '--headless=new', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--remote-allow-origins=*',
    '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--disable-background-networking',
    '--disable-extensions', 'about:blank',
], { windowsHide: true, stdio: 'ignore' });
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
try {
    let port;
    for (let i = 0; i < 100; i++) {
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
    const waitFor = async expression => {
        for (let i = 0; i < 150; i++) {
            if (await evaluate(expression)) return;
            await delay(100);
        }
        throw Error(`Timeout waiting for ${expression}; URL ${await evaluate('location.href')}`);
    };
    const navigate = async url => { await cdp('Page.navigate', { url }); await waitFor(`location.href.startsWith(${JSON.stringify(url)}) && document.readyState === 'complete'`); };
    const screenshot = async name => {
        const shot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(path.join(artifacts, `${name}.png`), Buffer.from(shot.data, 'base64'));
    };
    await cdp('Page.enable'); await cdp('Runtime.enable');
    await navigate(`${base}/login`);
    await evaluate(`(() => { document.querySelector('[name=email]').value = 'cliente@demo.invalid'; document.querySelector('[name=password]').value = ${JSON.stringify(settings.client_password)}; document.querySelector('form').requestSubmit(); return true; })()`);
    await waitFor(`location.pathname === '/cliente'`);
    for (const width of [320, 375, 768, 1440]) {
        await cdp('Emulation.setDeviceMetricsOverride', { width, height: width < 500 ? 844 : 900, deviceScaleFactor: 1, mobile: width < 1024 });
        await navigate(`${base}/contratar/basic_package`);
        const metrics = await evaluate(`({ width: innerWidth, scrollWidth: document.documentElement.scrollWidth, total: document.querySelector('.contract-grand-total')?.textContent, banner: !!document.querySelector('.contract-demo') })`);
        assert.equal(metrics.width, width);
        assert.ok(metrics.scrollWidth <= width, `Overflow at ${width}px: ${JSON.stringify(metrics)}`);
        assert.ok(metrics.total.includes('1,160.00'), 'Basic package total');
        assert.ok(metrics.banner, 'Fictitious demo warning');
        await screenshot(`summary-${width}`);
        console.log(`summary ${width}px: ${JSON.stringify(metrics)}`);
    }
    await evaluate(`document.querySelector('[data-contract-confirm] button[type=submit]').click()`);
    await waitFor(`document.querySelector('[data-contract-dialog]')?.open === true`);
    await screenshot('confirm-modal');
    await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await waitFor(`document.querySelector('[data-contract-dialog]')?.open === false`);
    assert.equal(await evaluate(`location.pathname`), '/contratar/basic_package');
    await evaluate(`document.querySelector('[data-contract-confirm] button[type=submit]').click()`);
    await waitFor(`document.querySelector('[data-contract-dialog]')?.open === true`);
    await evaluate(`document.querySelector('[data-contract-accept]').click()`);
    await waitFor(`location.pathname.startsWith('/cliente/contrataciones/') && document.readyState === 'complete' && !!document.querySelector('.contract-status')`);
    const contractPath = await evaluate(`location.pathname`);
    const contractId = contractPath.split('/').pop();
    assert.equal(await evaluate(`document.querySelectorAll('[data-contract-copy]').length`), 5);
    assert.ok(await evaluate(`document.body.textContent.includes('Concepto de pago')`));
    await screenshot('contract-pending-payment');
    await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 844, deviceScaleFactor: 1, mobile: true });
    assert.ok(await evaluate(`document.documentElement.scrollWidth <= innerWidth`), 'Contract detail overflows at 320px');
    await screenshot('contract-mobile-320');
    assert.ok(await evaluate(`!!document.querySelector('[data-contract-dropzone]') && !!document.querySelector('[data-contract-file-open]')`), 'Accessible upload controls');
    assert.ok(await evaluate(`document.querySelector('[data-contract-dropzone]').getBoundingClientRect().width <= innerWidth`), 'Upload zone fits mobile');
    await cdp('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await screenshot('receipt-upload-desktop');
    await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 844, deviceScaleFactor: 1, mobile: true });
    await screenshot('receipt-upload-mobile');
    await evaluate(`(() => { const zone = document.querySelector('[data-contract-dropzone]'); const dataTransfer = new DataTransfer(); dataTransfer.items.add(new File(['invalid'], 'receipt.txt', { type: 'text/plain' })); zone.dispatchEvent(new DragEvent('dragenter', { bubbles: true, dataTransfer })); zone.dispatchEvent(new DragEvent('drop', { bubbles: true, dataTransfer })); return true; })()`);
    assert.ok(await evaluate(`document.querySelector('[data-contract-file-error]').textContent.includes('PDF') && document.querySelector('[data-contract-file]').files.length === 0`), 'Invalid drop rejected');
    await evaluate(`(() => { const zone = document.querySelector('[data-contract-dropzone]'); const dataTransfer = new DataTransfer(); dataTransfer.items.add(new File([new Uint8Array(5 * 1024 * 1024 + 1)], 'large.png', { type: 'image/png' })); zone.dispatchEvent(new DragEvent('drop', { bubbles: true, dataTransfer })); return true; })()`);
    assert.ok(await evaluate(`document.querySelector('[data-contract-file-error]').textContent.includes('5 MB') && document.querySelector('[data-contract-file]').files.length === 0`), 'Oversize drop rejected');
    const receiptFixture = path.join(artifacts, 'receipt-fixture.png');
    const fixtureImage = await evaluate(`(() => { const canvas = document.createElement('canvas'); canvas.width = 480; canvas.height = 300; const context = canvas.getContext('2d'); context.fillStyle = '#fffaf1'; context.fillRect(0, 0, 480, 300); context.strokeStyle = '#d5ac58'; context.lineWidth = 5; context.strokeRect(12, 12, 456, 276); context.fillStyle = '#390304'; context.font = 'bold 30px Arial'; context.fillText('COMPROBANTE DEMO', 36, 75); context.font = '20px Arial'; context.fillText('Datos ficticios', 36, 125); context.fillText('Importe: $1,160.00 MXN', 36, 165); context.fillStyle = '#8b2525'; context.font = 'bold 20px Arial'; context.fillText('NO REALIZAR PAGOS', 36, 235); return canvas.toDataURL('image/png').split(',')[1]; })()`);
    await writeFile(receiptFixture, Buffer.from(fixtureImage, 'base64'));
    const { root: documentNode } = await cdp('DOM.getDocument');
    const { nodeId } = await cdp('DOM.querySelector', { nodeId: documentNode.nodeId, selector: '[data-contract-file]' });
    await cdp('DOM.setFileInputFiles', { nodeId, files: [receiptFixture] });
    await waitFor(`!!document.querySelector('[data-contract-file-name]')?.textContent`);
    assert.ok(await evaluate(`!!document.querySelector('[data-contract-file-size]').textContent && !document.querySelector('[data-contract-image-preview]').hidden`), 'Name, size and image preview rendered');
    assert.ok(await evaluate(`(() => { const input = document.querySelector('[data-contract-file]'); const original = input.click; let called = false; input.click = () => { called = true; }; document.querySelector('[data-contract-file-change]').click(); input.click = original; return called; })()`), 'Change file opens picker');
    await screenshot('receipt-preview');
    await evaluate(`document.querySelector('[data-contract-file-clear]').click()`);
    assert.equal(await evaluate(`document.querySelector('[data-contract-file]').files.length`), 0);
    await evaluate(`(() => { const input = document.querySelector('[data-contract-file]'); const dataTransfer = new DataTransfer(); dataTransfer.items.add(new File(['%PDF-1.4 demo'], 'example.pdf', { type: 'application/pdf' })); document.querySelector('[data-contract-dropzone]').dispatchEvent(new DragEvent('drop', { bubbles: true, dataTransfer })); return input.files.length === 1 && !document.querySelector('[data-contract-pdf-preview]').hidden; })()`);
    assert.ok(await evaluate(`document.querySelector('[data-contract-file]').files.length === 1 && !document.querySelector('[data-contract-pdf-preview]').hidden`), 'PDF drag and drop accepted');
    await cdp('DOM.setFileInputFiles', { nodeId, files: [receiptFixture] });
    await waitFor(`!!document.querySelector('[data-contract-file-name]')?.textContent`);
    await evaluate(`document.querySelector('form[action$="/comprobante"] button[type=submit]').click()`);
    await waitFor(`document.querySelector('[data-contract-dialog]')?.open === true`);
    await evaluate(`document.querySelector('[data-contract-accept]').click()`);
    await waitFor(`document.readyState === 'complete' && document.querySelector('.contract-status')?.textContent.includes('revisión')`);
    await screenshot('contract-pending-review');
    await rm(receiptFixture);
    console.log('receipt selected, confirmed, and marked pending review');
    await navigate(`${base}/cliente/mis-servicios`);
    await screenshot('my-services');
    console.log('client contract and history rendered');
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await waitFor(`location.pathname === '/login'`);
    await evaluate(`(() => { document.querySelector('[name=email]').value = 'administrador@demo.invalid'; document.querySelector('[name=password]').value = ${JSON.stringify(settings.admin_password)}; document.querySelector('form').requestSubmit(); return true; })()`);
    await waitFor(`location.pathname === '/administrador'`);
    await navigate(`${base}/administrador/contrataciones`);
    assert.ok(await evaluate(`document.querySelectorAll('.contract-list-item').length > 0`));
    await screenshot('admin-contracts');
    await navigate(`${base}/administrador/pagos`);
    assert.ok(await evaluate(`document.querySelector('.payment-indicators')?.textContent.includes('Por revisar')`));
    await screenshot('payments-pending');
    for (const width of [375, 768, 1440]) {
        await cdp('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 1024 });
        assert.ok(await evaluate(`document.documentElement.scrollWidth <= innerWidth`), `Payments overflow at ${width}px`);
        if (width === 1440) await screenshot('payments-desktop-1440');
    }
    await navigate(`${base}/administrador/pagos/${contractId}`);
    assert.ok(await evaluate(`document.querySelectorAll('.payment-receipt-preview').length === 1`));
    assert.ok(await evaluate(`document.documentElement.scrollWidth <= innerWidth`), 'Payment review overflows at 1440px');
    await screenshot('payment-review-desktop-1440');
    await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 844, deviceScaleFactor: 1, mobile: true });
    assert.ok(await evaluate(`document.documentElement.scrollWidth <= innerWidth`), 'Payment review overflows at 320px');
    await screenshot('payment-review');
    await evaluate(`document.querySelector('[data-payment-open="payment-reject-dialog"]').click()`);
    await waitFor(`document.querySelector('#payment-reject-dialog')?.open === true`);
    await screenshot('payment-reject-modal');
    await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await waitFor(`document.querySelector('#payment-reject-dialog')?.open === false`);
    await evaluate(`(() => { document.querySelector('[data-payment-open="payment-reject-dialog"]').click(); document.querySelector('#payment-rejection-reason').value = 'El comprobante no muestra el abono completo.'; document.querySelector('#payment-reject-dialog form').requestSubmit(); return true; })()`);
    await waitFor(`document.readyState === 'complete' && document.querySelector('.contract-status')?.textContent.includes('rechazado')`);
    await screenshot('payment-rejected');
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await waitFor(`location.pathname === '/login'`);
    await evaluate(`(() => { document.querySelector('[name=email]').value = 'cliente@demo.invalid'; document.querySelector('[name=password]').value = ${JSON.stringify(settings.client_password)}; document.querySelector('form').requestSubmit(); return true; })()`);
    await waitFor(`location.pathname === '/cliente'`);
    await navigate(`${base}${contractPath}`);
    assert.ok(await evaluate(`document.body.textContent.includes('El comprobante no muestra el abono completo.')`));
    await screenshot('client-rejected');
    const { root: retryDocument } = await cdp('DOM.getDocument');
    const { nodeId: retryInput } = await cdp('DOM.querySelector', { nodeId: retryDocument.nodeId, selector: '[data-contract-file]' });
    await writeFile(receiptFixture, Buffer.from(fixtureImage, 'base64'));
    await cdp('DOM.setFileInputFiles', { nodeId: retryInput, files: [receiptFixture] });
    await evaluate(`document.querySelector('form[action$="/comprobante"] button[type=submit]').click()`);
    await waitFor(`document.querySelector('[data-contract-dialog]')?.open === true`);
    await evaluate(`document.querySelector('[data-contract-accept]').click()`);
    await waitFor(`document.readyState === 'complete' && document.querySelector('.contract-status')?.textContent.includes('revisión')`);
    await rm(receiptFixture);
    assert.equal(await evaluate(`document.querySelectorAll('.payment-history-item').length`), 2);
    await screenshot('client-resubmitted');
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await waitFor(`location.pathname === '/login'`);
    await evaluate(`(() => { document.querySelector('[name=email]').value = 'administrador@demo.invalid'; document.querySelector('[name=password]').value = ${JSON.stringify(settings.admin_password)}; document.querySelector('form').requestSubmit(); return true; })()`);
    await waitFor(`location.pathname === '/administrador'`);
    await navigate(`${base}/administrador/pagos/${contractId}`);
    await evaluate(`document.querySelector('[data-payment-open="payment-confirm-dialog"]').click()`);
    await waitFor(`document.querySelector('#payment-confirm-dialog')?.open === true`);
    await screenshot('payment-confirm-modal');
    await evaluate(`(() => { document.querySelector('[name=bank_credit_verified]').checked = true; document.querySelector('#payment-confirm-dialog form').requestSubmit(); return true; })()`);
    await waitFor(`document.readyState === 'complete' && document.querySelector('.contract-status')?.textContent.includes('confirmado')`);
    assert.ok(await evaluate(`document.body.textContent.includes('WB-P-') && document.querySelectorAll('.payment-history-item').length === 2`));
    await screenshot('payment-confirmed');
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await waitFor(`location.pathname === '/login'`);
    await evaluate(`(() => { document.querySelector('[name=email]').value = 'cliente@demo.invalid'; document.querySelector('[name=password]').value = ${JSON.stringify(settings.client_password)}; document.querySelector('form').requestSubmit(); return true; })()`);
    await waitFor(`location.pathname === '/cliente'`);
    await navigate(`${base}${contractPath}`);
    assert.ok(await evaluate(`document.body.textContent.includes('WB-P-') && !!document.querySelector('a[href*="wa.me/529992393507"]')`));
    await screenshot('client-payment-confirmed');
    console.log('rejection, resubmission, manual confirmation, folio and WhatsApp rendered');
} finally {
    socket?.close(); chrome.kill(); await delay(300);
    await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
}
