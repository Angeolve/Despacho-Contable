// Real HTTP integration checks, no browser/library dependency. All data is fictional.
// Usage: node tools/fiscal-demo/check.mjs [--chrome]
import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { once } from 'node:events';
import { mkdtemp, readFile, mkdir, writeFile, rm } from 'node:fs/promises';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { randomBytes } from 'node:crypto';
import { request as httpRequest } from 'node:http';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const php = process.env.FISCAL_DEMO_PHP || 'D:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe';
const temporary = await mkdtemp(path.join(tmpdir(), 'wbalance-demo-qa-'));
const env = { ...process.env, TMP: temporary, TEMP: temporary, WBALANCE_FISCAL_DEMO_INSTANCE: 'qa-' + randomBytes(6).toString('hex') };
const protectedPaths = ['.env', 'routes/web.php', 'bootstrap/app.php', 'config/auth.php', 'app/Services/FiscalCaptureAccess.php'];
const before = await Promise.all(protectedPaths.map(file => readFile(path.join(root, file))));
const portServer = createServer();
await new Promise(resolve => portServer.listen(0, '127.0.0.1', resolve));
const port = portServer.address().port;
await new Promise(resolve => portServer.close(resolve));
const origin = `http://127.0.0.1:${port}`;
const launcher = path.join(root, 'tools/fiscal-demo/console.php');
const child = spawn(php, [launcher, 'serve', `--port=${port}`], { cwd: root, env, windowsHide: true });
let output = '';
child.stdout.on('data', data => { output += data; });
child.stderr.on('data', data => { output += data; });
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
const results = [];
const jar = new Map();
let chrome;
let socket;
const artifacts = path.join(root, 'storage/app/private/previews/fiscal-simple');
async function request(route, form, cookies = jar, headers = {}) {
    const response = await fetch(new URL(route, origin), {
        method: form ? 'POST' : 'GET', redirect: 'manual', signal: AbortSignal.timeout(5000), headers: {
            ...(cookies.size ? { Cookie: [...cookies].map(([key, value]) => `${key}=${value}`).join('; ') } : {}),
            ...headers,
        }, ...(form ? { body: new URLSearchParams(form) } : {}),
    });
    for (const cookie of response.headers.getSetCookie()) {
        const first = cookie.split(';')[0], split = first.indexOf('=');
        cookies.set(first.slice(0, split), first.slice(split + 1));
    }
    return { status: response.status, html: await response.text(), location: response.headers.get('location'), headers: response.headers };
}
const hidden = (html, name) => html.match(new RegExp(`name="${name}" value="([^"]+)"`))?.[1];
async function save(route, data, intent = 'review') {
    const page = await request(route);
    assert.equal(page.status, 200, route);
    const action = page.html.match(/<form class="fiscal-form[^"]*"[\s\S]*?action="([^"]+)"/)[1];
    return request(action, { _token: hidden(page.html, '_token'), ...(hidden(page.html, 'revision') ? { revision: hidden(page.html, 'revision') } : {}), ...(hidden(page.html, 'review_token') ? { review_token: hidden(page.html, 'review_token') } : {}), intent, ...data });
}
function passed(message) { results.push(message); console.log('OK ' + message); }
try {
    for (let attempt = 0; attempt < 100; attempt++) {
        try { if ((await request('/login')).status === 200) break; } catch { /* starting */ }
        if (child.exitCode !== null) throw Error(output);
        await delay(100);
    }
    assert.equal((await request('/capturas', null, new Map())).status, 302);
    assert.equal((await request('/login', {})).status, 419);
    assert.equal((await request('/capturas', { intent: 'draft' })).status, 419);
    const badHost = await new Promise((resolve, reject) => {
        const req = httpRequest(origin + '/login', { headers: { Host: 'wbalance.test' } }, res => { res.resume(); resolve(res.statusCode); });
        req.on('error', reject); req.end();
    });
    assert.equal(badHost, 404);
    assert.equal((await request('/.env')).status, 404);
    assert.equal((await request('/index.php')).status, 404);
    passed('Authentication, fiscal POST CSRF, Host boundary and private-file protection');
    let page = await request('/login');
    assert.equal((await request('/login', { _token: hidden(page.html, '_token') })).status, 302);
    page = await request('/capturas/nueva');
    const visibleForm = page.html.replace(/<template[\s\S]*?<\/template>/g, '');
    assert.equal((visibleForm.match(/data-employer-field=/g) || []).length, 4);
    assert.equal((visibleForm.match(/name="deductions\[/g) || []).length, 8);
    assert.doesNotMatch(visibleForm, /name="(?:institution_type|employer_count|worked_full_year|subsidy_state|beneficiary_reference|education_level)"/);
    assert.doesNotMatch(visibleForm, /value="0.00"/);
    passed('Exactly four income fields and eight deduction amounts, initially blank');
    let response = await save('/capturas/nueva', {}, 'draft');
    assert.equal(response.status, 302);
    const edit = new URL(response.location).pathname;
    const first = edit.replace(/\/editar$/, '');
    const review = first + '/revision';
    response = await save(review, {}, 'finalize');
    assert.equal(response.status, 422);
    assert.match(response.html, /ingresos anuales positivos/);
    const sqlite = output.match(/SQLite: (.+)\r?\n/)[1].trim();
    function query(sql) {
        const code = '$db = new PDO("sqlite:".$argv[1]); echo json_encode($db->query($argv[2])->fetchAll(PDO::FETCH_ASSOC), JSON_THROW_ON_ERROR);';
        const checked = spawnSync(php, ['-r', code, sqlite, sql], { env, encoding: 'utf8', windowsHide: true });
        assert.equal(checked.status, 0, checked.stderr);
        return JSON.parse(checked.stdout);
    }
    assert.equal(Number(query('SELECT annual_gross_income FROM fiscal_employers')[0].annual_gross_income), 0);
    assert.equal(query('SELECT status FROM fiscal_captures')[0].status, 'draft');
    passed('Empty amounts persist as zero but a capture without income cannot finalize');
    const fields = {
        'employers[0][annual_gross_income]': '350000.25', 'employers[0][isr_withheld]': '45000',
        'employers[0][annual_bonus]': '20000', 'employers[0][vacation_premium]': '5000',
        'employers[1][annual_gross_income]': '120000', 'employers[1][isr_withheld]': '0',
        'employers[1][annual_bonus]': '0', 'employers[1][vacation_premium]': '0',
    };
    const categories = ['medical', 'funeral', 'donations', 'mortgage_interest', 'retirement', 'medical_insurance', 'tuition', 'school_transport'];
    for (const category of categories) fields['deductions[' + category + ']'] =
        category === 'medical' ? '18000' : category === 'donations' ? '1500.25' : category === 'tuition' ? '32800' : '0';
    const beforeInvalid = JSON.stringify(query('SELECT * FROM fiscal_employers'));
    for (const invalid of ['-1', '1.001', '1e3', '3,40', '3.400,50']) {
        response = await save(edit, { ...fields, 'employers[0][annual_bonus]': invalid }, 'draft');
        assert.equal(response.status, 422);
    }
    response = await save(edit, { ...fields, 'employers[0][annual_gross_income]': '24999.99' }, 'draft');
    assert.equal(response.status, 422);
    assert.equal(JSON.stringify(query('SELECT * FROM fiscal_employers')), beforeInvalid);
    passed('Invalid money and inconsistent benefit components cannot change saved data');
    response = await save(edit, fields);
    assert.equal(response.status, 302);
    assert.equal(new URL(response.location).pathname, review);
    const rows = query('SELECT annual_gross_income, annual_bonus, vacation_premium, taxable_income, exempt_income FROM fiscal_employers ORDER BY position');
    assert.equal(Number(rows[0].annual_gross_income), 350000.25);
    assert.equal(rows[0].taxable_income, null);
    assert.equal(rows[0].exempt_income, null);
    assert.equal(Number(rows[1].annual_bonus), 0);
    assert.equal(query('SELECT * FROM fiscal_deductions').length, 8);
    const beforeReview = JSON.stringify(rows);
    assert.equal((await request(review)).status, 200);
    assert.equal(JSON.stringify(query('SELECT annual_gross_income, annual_bonus, vacation_premium, taxable_income, exempt_income FROM fiscal_employers ORDER BY position')), beforeReview);
    assert.equal((await save(review, {}, 'finalize')).status, 302);
    assert.equal(query('SELECT status FROM fiscal_captures')[0].status, 'ready');
    passed('Two employers, eight categories and review/finalization preserve gross totals and explicit zero');
    const correction = { ...fields, 'deductions[funeral]': '1000.50' };
    assert.equal((await save(edit, correction, 'draft')).status, 302);
    assert.equal(query('SELECT status FROM fiscal_captures')[0].status, 'draft');
    assert.equal((await save(review, {}, 'finalize')).status, 302);
    page = await request(edit);
    assert.equal((await request('/logout', { _token: hidden(page.html, '_token') })).status, 302);
    assert.equal((await request(edit)).status, 302);
    page = await request('/login');
    assert.equal((await request('/login', { _token: hidden(page.html, '_token') })).status, 302);
    assert.match((await request('/capturas')).html, new RegExp(first.replaceAll('/', '\\/')));
    passed('Corrections return ready to draft and saved captures survive logout/login');
    page = await request(review);
    assert.match(page.html, /Generar estimación preliminar/);
    const generated = await request(first + '/estimaciones', { _token: hidden(page.html, '_token') });
    assert.equal(generated.status, 302);
    const resultPath = new URL(generated.location).pathname;
    const stored = JSON.parse(query('SELECT result_snapshot FROM fiscal_estimates')[0].result_snapshot);
    assert.equal(stored.income.gross, '470000.25');
    assert.equal(stored.income.taxable_scenario, '464908.95');
    assert.equal(stored.deductions.categories.donations.considered, '1500.25');
    assert.equal(stored.deductions.categories.tuition.considered, '32800.00');
    assert.equal(stored.deductions.general_considered, '20500.75');
    assert.equal(stored.deductions.considered_scenario, '53300.75');
    assert.equal(stored.deductions.pending_review_total, '0.00');
    assert.equal(query('SELECT calculation_version FROM fiscal_estimates')[0].calculation_version, '2025.2-provisional');
    const amountShown = Number(stored.balance.scenario_amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const resultPage = await request(resultPath);
    assert.equal(resultPage.status, 200);
    assert.match(resultPage.html, new RegExp(amountShown.replace('.', '\\.')));
    assert.match(resultPage.html, /class="is-applied" aria-current="true"/);
    assert.equal((resultPage.html.match(/<tr[^>]*><td>\$[\d,]+\.\d{2}<\/td><td>/g) || []).length, 11);
    const repeated = await request(first + '/estimaciones', { _token: hidden(page.html, '_token') });
    assert.equal(new URL(repeated.location).pathname, resultPath);
    assert.equal(query('SELECT id FROM fiscal_estimates').length, 1);
    const pdfResponse = await fetch(new URL(resultPath + '/pdf', origin), { headers: { Cookie: [...jar].map(([key, value]) => `${key}=${value}`).join('; ') } });
    assert.equal(pdfResponse.status, 200);
    assert.match(pdfResponse.headers.get('content-type'), /application\/pdf/);
    const pdfBytes = Buffer.from(await pdfResponse.arrayBuffer());
    assert.equal(pdfBytes.subarray(0, 5).toString(), '%PDF-');
    await mkdir(artifacts, { recursive: true });
    await writeFile(path.join(artifacts, 'estimate.pdf'), pdfBytes);
    assert.equal((await request('/storage/app/private/previews/fiscal-simple/estimate.pdf')).status, 403);
    passed('Live calculation with donations and tuition, stored tariff, idempotent result and private PDF download');
    const changed = await save('/capturas/nueva', { ...fields, 'employers[0][annual_gross_income]': '450000.25' });
    assert.equal(changed.status, 302);
    const changedReview = new URL(changed.location).pathname;
    assert.equal((await save(changedReview, {}, 'finalize')).status, 302);
    const changedPage = await request(changedReview);
    const changedGenerated = await request(changedReview.replace(/\/revision$/, '') + '/estimaciones', { _token: hidden(changedPage.html, '_token') });
    assert.equal(changedGenerated.status, 302);
    assert.notEqual(new URL(changedGenerated.location).pathname, resultPath);
    assert.equal(query('SELECT id FROM fiscal_estimates').length, 2);
    assert.equal(JSON.parse(query('SELECT result_snapshot FROM fiscal_estimates ORDER BY id DESC')[0].result_snapshot).income.gross, '570000.25');
    passed('Changed capture amounts produce a different persisted estimate');
    const favorable = await save('/capturas/nueva', {
        ...fields,
        'employers[0][isr_withheld]': '100000.00',
    });
    assert.equal(favorable.status, 302);
    const favorReview = new URL(favorable.location).pathname;
    assert.equal((await save(favorReview, {}, 'finalize')).status, 302);
    const favorPage = await request(favorReview);
    const favorGenerated = await request(favorReview.replace(/\/revision$/, '') + '/estimaciones', { _token: hidden(favorPage.html, '_token') });
    assert.equal(favorGenerated.status, 302);
    const favorPath = new URL(favorGenerated.location).pathname;
    assert.equal(JSON.parse(query('SELECT result_snapshot FROM fiscal_estimates ORDER BY id DESC')[0].result_snapshot).balance.scenario_kind, 'favor');
    passed('A higher withholding amount produces a favorable scenario without changing the earlier snapshots');
    const highFields = { ...fields, 'employers[0][annual_gross_income]': '8,000,000.99' };
    for (const category of categories) highFields['deductions[' + category + ']'] = '1,000.25';
    const high = await save('/capturas/nueva', highFields);
    assert.equal(high.status, 302);
    const highReview = new URL(high.location).pathname;
    assert.equal((await save(highReview, {}, 'finalize')).status, 302);
    const highReviewPage = await request(highReview);
    const highGenerated = await request(highReview.replace(/\/revision$/, '') + '/estimaciones', { _token: hidden(highReviewPage.html, '_token') });
    assert.equal(highGenerated.status, 302);
    const highPath = new URL(highGenerated.location).pathname;
    const highResult = JSON.parse(query('SELECT result_snapshot FROM fiscal_estimates ORDER BY id DESC')[0].result_snapshot);
    assert.equal(highResult.income.gross, '8120000.99');
    for (const category of categories) assert.equal(highResult.deductions.categories[category].considered, '1000.25');
    const highPdfResponse = await fetch(new URL(highPath + '/pdf', origin), { headers: { Cookie: [...jar].map(([key, value]) => `${key}=${value}`).join('; ') } });
    assert.equal(highPdfResponse.status, 200);
    const highPdf = Buffer.from(await highPdfResponse.arrayBuffer());
    assert.equal(highPdf.subarray(0, 5).toString(), '%PDF-');
    await writeFile(path.join(artifacts, 'high-amount.pdf'), highPdf);
    passed('High-value PDF with all eight positive deduction categories and exact snapshot totals');
    if (process.argv.includes('--chrome')) {
        const chromePath = process.env.FISCAL_DEMO_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
        const profile = path.join(temporary, 'chrome');
        await mkdir(profile, { recursive: true });
        chrome = spawn(chromePath, ['--headless=new', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--remote-allow-origins=*', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--disable-background-networking', '--disable-extensions', '--disable-sync', '--no-default-browser-check', 'about:blank'], { windowsHide: true, stdio: 'ignore' });
        let debugPort;
        for (let attempt = 0; attempt < 100; attempt++) {
            try { debugPort = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]; break; } catch { await delay(100); }
        }
        assert.ok(debugPort, 'Chrome debugging port');
        const tabs = await (await fetch(`http://127.0.0.1:${debugPort}/json/list`)).json();
        socket = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl);
        await once(socket, 'open');
        let nextId = 0;
        const pending = new Map(), failures = [], expectedValidation = new Set();
        socket.onmessage = event => {
            const message = JSON.parse(event.data);
            if (message.id) {
                const task = pending.get(message.id);
                if (!task) return;
                clearTimeout(task.timer); pending.delete(message.id);
                message.error ? task.reject(Error(JSON.stringify(message.error))) : task.resolve(message.result);
            } else if (message.method === 'Runtime.exceptionThrown') failures.push(message.params.exceptionDetails.text);
            else if (message.method === 'Network.responseReceived' && message.params.response.status >= 400
                && !(message.params.response.status === 422 && expectedValidation.has(message.params.response.url))) failures.push(message.params.response.url);
        };
        const cdp = (method, params = {}) => new Promise((resolve, reject) => {
            const id = ++nextId;
            const timer = setTimeout(() => { pending.delete(id); reject(Error('Timeout: ' + method)); }, 30000);
            pending.set(id, { resolve, reject, timer }); socket.send(JSON.stringify({ id, method, params }));
        });
        const evaluate = async expression => {
            const result = await cdp('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
            assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails));
            return result.result.value;
        };
        async function until(expression) {
            for (let attempt = 0; attempt < 100; attempt++) { if (await evaluate(expression)) return; await delay(75); }
            throw Error('Browser condition failed: ' + expression);
        }
        const go = async route => {
            await cdp('Page.navigate', { url: origin + route });
            await until(`document.readyState === 'complete' && location.pathname === ${JSON.stringify(route)}`);
        };
        const press = async key => {
            const enter = key === 'Enter';
            await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key, code: key, windowsVirtualKeyCode: enter ? 13 : 27, ...(enter ? { text: '\r' } : {}) });
            await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: enter ? 13 : 27 });
        };
        const savedData = () => JSON.stringify(['fiscal_captures', 'fiscal_employers', 'fiscal_deductions'].map(table => query(`SELECT * FROM ${table} ORDER BY id`)));
        const contrast = async selector => evaluate(`(() => {
            const styles = getComputedStyle(document.querySelector(${JSON.stringify(selector)}));
            const canvas = document.createElement('canvas'), context = canvas.getContext('2d');
            function luminance(color) {
                context.fillStyle = color; context.fillRect(0, 0, 1, 1);
                const channels = [...context.getImageData(0, 0, 1, 1).data].slice(0, 3).map(v => { const c = v / 255; return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; });
                return channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722;
            }
            const a = luminance(styles.color), b = luminance(styles.backgroundColor);
            return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
        })()`);
        const screenshot = async filename => {
            const metrics = await cdp('Page.getLayoutMetrics'), size = metrics.cssContentSize || metrics.contentSize;
            const shot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true,
                clip: { x: 0, y: 0, width: Math.ceil(size.width), height: Math.ceil(size.height), scale: 1 } });
            await writeFile(path.join(artifacts, filename), Buffer.from(shot.data, 'base64'));
        };
        await cdp('Page.enable'); await cdp('Runtime.enable'); await cdp('Network.enable');
        await cdp('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await go('/login');
        await evaluate("document.querySelector('button[type=submit]').click()");
        await until("location.pathname === '/capturas' && document.readyState === 'complete'");
        await go('/capturas/nueva');
        assert.equal(await evaluate("document.querySelector('.fiscal-limits-guide').open"), false);
        await evaluate("document.querySelector('.fiscal-limits-guide summary').click()");
        assert.equal(await evaluate("document.querySelector('.fiscal-limits-guide').open"), true);
        await mkdir(artifacts, { recursive: true });
        await screenshot('guide-1440.png');
        await evaluate("document.querySelector('.fiscal-limits-guide summary').click()");
        assert.equal(await evaluate("document.querySelectorAll('[data-simple-employer]').length"), 1);
        assert.equal(await evaluate("[...document.querySelectorAll('.simple-fiscal-form input:not([type=hidden])')].every(input => input.value === '')"), true);
        await evaluate("const field = document.querySelector('[data-employer-field]'); field.value = ' $ 3,400.5 '; field.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));");
        assert.equal(await evaluate("document.querySelector('[data-employer-field]').value"), '3,400.50');
        await evaluate("document.querySelector('[data-employer-field]').value = ''");
        await evaluate("document.querySelector('[data-add-employer]').click()");
        assert.equal(await evaluate("document.querySelectorAll('[data-simple-employer]').length"), 2);
        await evaluate("document.querySelectorAll('[data-simple-employer]')[1].querySelector('input').value = '0'; document.querySelector('[data-remove-employer]').click()");
        assert.equal(await evaluate("document.querySelector('[data-employer-field]').value"), '0');
        assert.equal(await evaluate("document.querySelector('[data-employer-field]').name"), 'employers[0][annual_gross_income]');
        assert.equal(await evaluate("document.querySelector('[data-remove-employer]').hidden"), true);
        await evaluate("for (let i=0; i<9; i++) document.querySelector('[data-add-employer]').click()");
        assert.equal(await evaluate("document.querySelectorAll('[data-simple-employer]').length"), 10);
        assert.equal(await evaluate("document.querySelector('[data-add-employer]').disabled"), true);
        assert.equal(await evaluate("(() => { const ids=[...document.querySelectorAll('input[id]')].map(input=>input.id); return new Set(ids).size===ids.length && [...document.querySelectorAll('input[id]')].every(input=>document.querySelector('label[for=\"'+input.id+'\"]') && document.getElementById(input.getAttribute('aria-describedby'))); })()"), true);
        await evaluate("while(document.querySelectorAll('[data-simple-employer]').length>1) [...document.querySelectorAll('[data-remove-employer]')].at(-1).click()");
        await evaluate("document.querySelector('button[value=draft]').click()");
        await until("location.pathname.endsWith('/editar') && document.querySelector('[name=revision]') !== null");
        const browserEdit = await evaluate('location.pathname');
        const browserBase = browserEdit.replace(/\/editar$/, '');
        passed('Chrome: blank defaults, add/remove employers, ten-employer limit, unique labels and preserved zero');
        await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 800, deviceScaleFactor: 1, mobile: true });
        await go(browserBase + '/revision');
        expectedValidation.add(origin + browserBase);
        const beforeValidation = savedData();
        await evaluate("document.querySelector('button[value=finalize]').click()");
        await until("document.querySelector('[data-simple-errors]') !== null && document.readyState === 'complete'");
        assert.equal(await evaluate("document.activeElement.matches('[data-simple-errors]')"), true);
        assert.equal(await evaluate("document.activeElement.getBoundingClientRect().top >= document.querySelector('.client-mobile-bar').getBoundingClientRect().bottom"), true);
        assert.ok(await contrast('.fiscal-error-summary') >= 4.5);
        assert.equal(savedData(), beforeValidation);
        passed('Chrome: incomplete review is rejected with visible focused errors below the fixed bar');
        await mkdir(artifacts, { recursive: true });
        const beforeNavigation = savedData();
        for (const width of [320, 375, 390, 430, 768, 1440]) {
            await cdp('Emulation.setDeviceMetricsOverride', { width, height: 800, deviceScaleFactor: 1, mobile: width < 768 });
            for (const [view, route] of [['form', edit], ['review', review]]) {
                await go(route);
                assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, 'Overflow ' + width + '/' + view);
                if (view === 'form') {
                    assert.equal(await evaluate("getComputedStyle(document.querySelector('.simple-section .fiscal-fields')).gridTemplateColumns.split(' ').length"), width < 768 ? 1 : 2);
                    assert.equal(await evaluate("document.querySelectorAll('[data-simple-employer]').length"), 2);
                    assert.equal(await evaluate("document.querySelectorAll('.simple-section input[name^=\"deductions[\"]').length"), 8);
                }
                if (width < 1100) {
                    await evaluate('scrollTo(0, document.documentElement.scrollHeight)');
                    assert.equal(await evaluate("Math.abs(document.querySelector('.client-mobile-bar').getBoundingClientRect().top) < 1"), true);
                    assert.equal(await evaluate("getComputedStyle(document.querySelector('.client-mobile-bar')).position"), 'fixed');
                    await evaluate("document.querySelector('[data-client-menu] summary').focus()");
                    await press('Enter');
                    await until("document.querySelector('[data-client-menu]').open && document.querySelector('[data-client-menu] summary').getAttribute('aria-expanded') === 'true'");
                    assert.equal(await evaluate("document.querySelector('[data-client-menu] summary').getAttribute('aria-expanded')"), 'true');
                    await press('Escape');
                    assert.equal(await evaluate("document.querySelector('[data-client-menu]').open"), false);
                    assert.equal(await evaluate("document.activeElement.matches('[data-client-menu] summary')"), true);
                    await evaluate("document.querySelector('main input:not([type=hidden]), main button, main a').focus()");
                    assert.equal(await evaluate("document.activeElement.getBoundingClientRect().top >= document.querySelector('.client-mobile-bar').getBoundingClientRect().bottom"), true);
                }
                await evaluate('scrollTo(0, 0)');
                if ([390, 1440].includes(width)) {
                    const metrics = await cdp('Page.getLayoutMetrics'), size = metrics.cssContentSize || metrics.contentSize;
                    const shot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: Math.ceil(size.width), height: Math.ceil(size.height), scale: 1 } });
                    await writeFile(path.join(artifacts, view + '-' + width + '.png'), Buffer.from(shot.data, 'base64'));
                }
            }
            await go(resultPath);
            assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, 'Overflow ' + width + '/result');
            assert.equal(await evaluate("document.querySelectorAll('.estimate-tax-table tbody tr').length"), 11);
            assert.equal(await evaluate("document.querySelectorAll('.estimate-tax-table tbody tr.is-applied').length"), 1);
            assert.equal(await evaluate("document.querySelector('.estimate-upcoming button').disabled"), true);
            assert.equal(await evaluate("document.querySelector('a[href$=\"/pdf\"]') !== null"), true);
            if (width <= 430) {
                assert.equal(await evaluate("document.querySelector('.estimate-table-scroll').scrollWidth > document.querySelector('.estimate-table-scroll').clientWidth"), true);
                await evaluate("document.querySelector('.estimate-table-scroll').scrollLeft = 100");
                assert.equal(await evaluate("document.querySelector('.estimate-table-scroll').scrollLeft > 0"), true);
            }
            if ([390, 1440].includes(width)) {
                const metrics = await cdp('Page.getLayoutMetrics'), size = metrics.cssContentSize || metrics.contentSize;
                const shot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: Math.ceil(size.width), height: Math.ceil(size.height), scale: 1 } });
                await writeFile(path.join(artifacts, 'result-' + width + '.png'), Buffer.from(shot.data, 'base64'));
            }
            await go('/cliente/resultados');
            assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, 'Overflow ' + width + '/history');
            assert.equal(await evaluate("document.querySelectorAll('a[href*=\"/estimaciones/\"]').length >= 4"), true);
        }
        assert.equal(savedData(), beforeNavigation);
        await cdp('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await go('/cliente/resultados');
        await screenshot('history-1440.png');
        await go(favorPath);
        assert.equal(await evaluate("document.querySelector('.estimate-hero-favor') !== null"), true);
        await screenshot('result-favor-1440.png');
        await go(resultPath);
        assert.equal(await evaluate("document.querySelector('.estimate-hero-cargo') !== null"), true);
        await evaluate("document.querySelector('.estimate-tax-table').scrollIntoView()");
        const tariffShot = await cdp('Page.captureScreenshot', { format: 'png' });
        await writeFile(path.join(artifacts, 'tariff-1440.png'), Buffer.from(tariffShot.data, 'base64'));
        assert.deepEqual(failures, []);
        assert.equal(await evaluate('localStorage.length + sessionStorage.length'), 0);
        passed('Chrome: form/review/result/history at six widths, horizontal tariff scroll, fixed bar and keyboard access');
        passed('Form, guide, review, cargo/favor, tariff and history screenshots; private PDF and no unexpected JS/resource failures');
        await cdp('Browser.close').catch(() => {});
    }
    for (let i = 0; i < protectedPaths.length; i++) assert.deepEqual(await readFile(path.join(root, protectedPaths[i])), before[i]);
    passed('Normal .env, routes, bootstrap, auth and commercial access policy unchanged');
    if (process.argv.includes('--chrome')) await writeFile(path.join(artifacts, 'checks.json'), JSON.stringify({ results, isolated: true }, null, 2));
    console.log(`Passed: ${results.length} groups. MySQL not used.`);
} catch (error) {
    console.error(error);
    console.error(output.split('\n').slice(-20).join('\n'));
    throw error;
} finally {
    socket?.close(); chrome?.kill();
    const stopped = spawnSync(php, [launcher, 'stop'], { cwd: root, env, encoding: 'utf8', windowsHide: true });
    assert.equal(stopped.status, 0, stopped.stdout + stopped.stderr);
    const serverPid = output.match(/Servidor PHP PID: (\d+)/)?.[1];
    if (serverPid) { try { process.kill(Number(serverPid)); } catch { /* already closed */ } }
    if (child.exitCode === null) child.kill();
    await delay(300);
    const clean = spawnSync(php, [launcher, 'clean'], { cwd: root, env, encoding: 'utf8', windowsHide: true });
    assert.equal(clean.status, 0, clean.stdout + clean.stderr);
    // Contains only this run's known temp directory (including Chrome's disposable profile).
    await rm(temporary, { recursive: true, force: true, maxRetries: 10, retryDelay: 200 });
}
