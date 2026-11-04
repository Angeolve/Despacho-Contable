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
const artifacts = path.join(root, 'storage/app/private/previews/fiscal-demo');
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
async function save(route, data, intent = 'continue') {
    const page = await request(route);
    assert.equal(page.status, 200, route);
    const action = page.html.match(/<form class="fiscal-form"[\s\S]*?action="([^"]+)"/)[1];
    return request(action, { _token: hidden(page.html, '_token'), ...(hidden(page.html, 'revision') ? { revision: hidden(page.html, 'revision') } : {}), intent, ...data });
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
    const badHost = await new Promise((resolve, reject) => {
        const req = httpRequest(origin + '/login', { headers: { Host: 'wbalance.test' } }, res => { res.resume(); resolve(res.statusCode); });
        req.on('error', reject); req.end();
    });
    assert.equal(badHost, 404);
    assert.equal((await request('/.env')).status, 404);
    assert.equal((await request('/index.php')).status, 404);
    passed('Guest restriction, CSRF enforcement, Host boundary and private-file protection');
    let page = await request('/login');
    assert.equal((await request('/login', { _token: hidden(page.html, '_token') })).status, 302);
    page = await request('/capturas/nueva');
    assert.equal(page.status, 200);
    assert.equal((page.html.match(/<input[^>]*type="radio"[^>]*checked/g) || []).length, 0);
    assert.match(page.html, /option value="">Selecciona/);
    assert.match(page.html, /name="employer_count"[^>]*value=""|value=""[^>]*name="employer_count"/);
    passed('Isolated login and a new capture without preselected answers');
    let response = await save('/capturas/nueva', {}, 'draft');
    assert.equal(response.status, 302);
    const first = new URL(response.location).pathname.replace(/\/paso\/1$/, '');
    assert.equal((await request(first + '/paso/6', { _token: hidden((await request(first + '/paso/6')).html, '_token'), revision: hidden((await request(first + '/paso/6')).html, 'revision'), intent: 'finalize' })).status, 422);
    assert.match((await request('/capturas')).html, /Borrador/);
    passed('Empty drafts persist across requests and cannot finalize');
    response = await save(first + '/paso/1', { institution_type: 'both', employer_count: '2', scope_confirmed: '1' });
    assert.equal(response.status, 302);
    for (const step of [2, 4, 5]) {
        page = await request(first + '/paso/' + step);
        assert.equal((page.html.match(/<input[^>]*type="radio"[^>]*checked/g) || []).length, 0);
    }
    assert.equal((await save(first + '/paso/2', {})).status, 422);
    assert.equal((await save(first + '/paso/2', { worked_full_year: '0', simultaneous_employers: '1', changed_employment: '1' })).status, 302);
    assert.equal((await save(first + '/paso/3', { 'employers[0][taxable_income]': '-1' }, 'draft')).status, 422);
    assert.equal((await save(first + '/paso/3', {
        'employers[0][label]': 'Pagador ficticio A', 'employers[0][taxable_income]': '350000.25', 'employers[0][exempt_income]': '0',
        'employers[1][label]': 'Pagador ficticio B', 'employers[1][taxable_income]': '120000', 'employers[1][exempt_income]': '10000.01',
    })).status, 302);
    const retention = {
        'employers[0][isr_state]': 'known', 'employers[0][isr_withheld]': '0', 'employers[0][subsidy_state]': 'not_applicable',
        'employers[1][isr_state]': 'unknown', 'employers[1][subsidy_state]': 'unknown',
    };
    assert.equal((await save(first + '/paso/4', retention)).status, 302);
    assert.equal((await save(first + '/paso/5', {
        has_deductions: '1', 'selected_categories[0]': 'medical', 'selected_categories[1]': 'tuition',
        'deductions[0][category]': 'medical', 'deductions[0][amount]': '2000.50',
        'deductions[1][category]': 'tuition', 'deductions[1][amount]': '12000',
        'deductions[1][education_level]': 'Secundaria', 'deductions[1][beneficiary_reference]': 'Beneficiario ficticio 1',
    })).status, 302);
    assert.equal((await save(first + '/paso/6', {}, 'finalize')).status, 422);
    passed('All six steps and server validation without JavaScript; unknown amounts block ready');
    // Inspect the dedicated QA SQLite directly, without loading Laravel or any MySQL configuration.
    const sqlite = output.match(/SQLite: (.+)\r?\n/)[1].trim();
    function query(sql) {
        const code = '$db = new PDO("sqlite:".$argv[1]); echo json_encode($db->query($argv[2])->fetchAll(PDO::FETCH_ASSOC), JSON_THROW_ON_ERROR);';
        const check = spawnSync(php, ['-r', code, sqlite, sql], { env, encoding: 'utf8', windowsHide: true });
        assert.equal(check.status, 0, check.stderr);
        return JSON.parse(check.stdout);
    }
    const rows = query('SELECT isr_state, isr_withheld, subsidy_state, employment_subsidy FROM fiscal_employers ORDER BY position');
    assert.equal(Number(rows[0].isr_withheld), 0);
    assert.equal(rows[0].employment_subsidy, null);
    assert.equal(rows[1].isr_withheld, null);
    assert.equal(rows[1].employment_subsidy, null);
    assert.equal(query('SELECT status FROM fiscal_captures')[0].status, 'draft');
    passed('Known zero, unknown NULL and not-applicable NULL remain distinct in SQLite');
    assert.equal((await save(first + '/paso/4', { ...retention, 'employers[1][isr_state]': 'known', 'employers[1][isr_withheld]': '24000', 'employers[1][subsidy_state]': 'known', 'employers[1][employment_subsidy]': '0' })).status, 302);
    assert.equal((await save(first + '/paso/6', {}, 'finalize')).status, 302);
    assert.equal(query('SELECT status FROM fiscal_captures')[0].status, 'ready');
    // Correct a saved capture, recover its new value and finalize again.
    assert.equal((await save(first + '/paso/2', { worked_full_year: '1', simultaneous_employers: '1', changed_employment: '0' }, 'draft')).status, 302);
    assert.equal(query('SELECT status FROM fiscal_captures')[0].status, 'draft');
    assert.match((await request(first + '/paso/2')).html, /value="1"\s+checked/);
    assert.equal((await save(first + '/paso/6', {}, 'finalize')).status, 302);
    passed('Complete capture reaches ready; corrections persist and revalidate');
    assert.equal((await request('/logout', { _token: hidden((await request(first + '/paso/1')).html, '_token') })).status, 302);
    assert.equal((await request(first + '/paso/1')).status, 302);
    page = await request('/login');
    await request('/login', { _token: hidden(page.html, '_token') });
    assert.equal((await request(first + '/paso/1')).status, 200);
    passed('Logout/login preserves saved captures and requires authentication');

    if (process.argv.includes('--chrome')) {
        const chromePath = process.env.FISCAL_DEMO_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
        const profile = path.join(temporary, 'chrome');
        await mkdir(profile, { recursive: true });
        chrome = spawn(chromePath, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--disable-background-networking', '--disable-extensions', '--disable-sync', '--no-default-browser-check', 'about:blank'], { windowsHide: true, stdio: 'ignore' });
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
            const timer = setTimeout(() => { pending.delete(id); reject(Error('Timeout: ' + method)); }, 15000);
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
        await cdp('Page.enable'); await cdp('Runtime.enable'); await cdp('Network.enable');
        await cdp('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await go('/login');
        await evaluate("document.querySelector('button[type=submit]').click()");
        await until("location.pathname === '/capturas' && document.readyState === 'complete'");
        await go('/capturas/nueva');
        assert.equal(await evaluate("document.querySelectorAll('input[type=radio]:checked').length"), 0);
        await evaluate("document.querySelector('button[value=draft]').click()");
        await until("location.pathname.endsWith('/paso/1') && document.querySelector('[name=revision]') !== null");
        const browserCapture = await evaluate("location.pathname.slice(0, -'/paso/1'.length)");
        await go('/capturas');
        assert.equal(await evaluate(`Boolean(document.querySelector('a[href="${origin}${browserCapture}/paso/1"]'))`), true);
        await go(browserCapture + '/paso/1');
        passed('Chrome creates, saves and reopens a real draft through Laravel');
        await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 800, deviceScaleFactor: 1, mobile: true });
        const beforeValidation = savedData();
        expectedValidation.add(origin + browserCapture + '/paso/1');
        await evaluate("document.querySelector('button[value=continue]').click()");
        await until("document.querySelector('[data-fiscal-errors]') !== null && document.readyState === 'complete'");
        assert.equal(await evaluate("document.activeElement.matches('[data-fiscal-errors]')"), true);
        assert.equal(await evaluate("document.querySelector('[data-fiscal-errors]').getBoundingClientRect().top >= document.querySelector('.client-mobile-bar').getBoundingClientRect().bottom"), true);
        assert.ok(await contrast('.fiscal-error-summary') >= 4.5);
        assert.equal(savedData(), beforeValidation);
        passed('Mobile errors stay visible below the fixed bar and do not change saved data');
        await mkdir(artifacts, { recursive: true });
        const beforeNavigation = savedData();
        for (const width of [320, 375, 390, 430, 768, 1440]) {
            await cdp('Emulation.setDeviceMetricsOverride', { width, height: 800, deviceScaleFactor: 1, mobile: width < 768 });
            for (let step = 1; step <= 6; step++) {
                await go(first + '/paso/' + step);
                assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `Overflow ${width} / ${step}`);
                assert.equal(await evaluate("document.querySelector('progress').value"), step);
                assert.equal(await evaluate("document.querySelectorAll('.fiscal-progress li.is-complete').length"), 5);
                assert.equal(await evaluate("getComputedStyle(document.querySelector('.fiscal-progress .is-complete .fiscal-step-marker')).backgroundColor"), 'rgb(0, 46, 45)');
                assert.equal(await evaluate("getComputedStyle(document.querySelector('.client-button-primary')).backgroundColor"), 'rgb(129, 15, 31)');
                if (width < 1100) {
                    assert.equal(await evaluate("document.querySelector('.client-header-row').getBoundingClientRect().top >= document.querySelector('.client-mobile-bar').getBoundingClientRect().bottom"), true);
                    await evaluate('scrollTo(0, document.documentElement.scrollHeight)');
                    assert.equal(await evaluate("Math.abs(document.querySelector('.client-mobile-bar').getBoundingClientRect().top) < 1"), true);
                    assert.equal(await evaluate("getComputedStyle(document.querySelector('.client-mobile-bar')).position"), 'fixed');
                    assert.equal(await evaluate("document.querySelector('[data-client-menu]').open"), false);
                    await evaluate("document.querySelector('.fiscal-form input:not([type=hidden]):not(:disabled), .fiscal-form button').focus()");
                    assert.equal(await evaluate("document.activeElement.getBoundingClientRect().top >= document.querySelector('.client-mobile-bar').getBoundingClientRect().bottom"), true, `Hidden focus ${width}/${step}`);
                    await evaluate('scrollTo(0, 0)');
                } else {
                    assert.equal(await evaluate("getComputedStyle(document.querySelector('.client-mobile-bar')).display"), 'none');
                    assert.equal(await evaluate("getComputedStyle(document.querySelector('.client-sidebar')).position"), 'fixed');
                }
                if ([390, 1440].includes(width)) {
                    const metrics = await cdp('Page.getLayoutMetrics');
                    const size = metrics.cssContentSize || metrics.contentSize;
                    const shot = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: Math.ceil(size.width), height: Math.ceil(size.height), scale: 1 } });
                    await writeFile(path.join(artifacts, `step-${step}-${width}.png`), Buffer.from(shot.data, 'base64'));
                }
            }
            assert.ok(await contrast('.fiscal-feedback-success') >= 4.5);
            assert.ok(await contrast('.fiscal-feedback[role=note]') >= 4.5);
            assert.ok(await contrast('.fiscal-step-marker') >= 4.5);
            if (width < 1100) {
                await evaluate("scrollTo(0, document.documentElement.scrollHeight); document.querySelector('[data-client-menu] summary').focus({preventScroll:true})");
                if (width === 375) {
                    const shot = await cdp('Page.captureScreenshot', { format: 'png' });
                    await writeFile(path.join(artifacts, 'mobile-375-scrolled.png'), Buffer.from(shot.data, 'base64'));
                }
                await press('Enter');
                await until("document.querySelector('[data-client-menu]').open && document.querySelector('[data-client-menu] summary').getAttribute('aria-expanded') === 'true'");
                assert.equal(await evaluate(`(() => {
                    const links = document.querySelector('.client-mobile-links'), rect = links.getBoundingClientRect();
                    const link = links.querySelector('a').getBoundingClientRect();
                    return rect.top >= document.querySelector('.client-mobile-bar').getBoundingClientRect().bottom - 1
                        && rect.bottom <= innerHeight && links.contains(document.elementFromPoint(link.x + 10, link.y + 10));
                })()`), true, `Menu bounds/stacking ${width}`);
                if (width === 430) {
                    const shot = await cdp('Page.captureScreenshot', { format: 'png' });
                    await writeFile(path.join(artifacts, 'mobile-430-menu.png'), Buffer.from(shot.data, 'base64'));
                }
                await press('Escape');
                await until("!document.querySelector('[data-client-menu]').open");
                assert.equal(await evaluate("document.activeElement === document.querySelector('[data-client-menu] summary')"), true);
                await press('Enter');
                await until("document.querySelector('[data-client-menu]').open");
                // Observe close-on-link without leaving the form during this keyboard check.
                await evaluate(`(() => {
                    const menu = document.querySelector('[data-client-menu]');
                    window.demoLinkClosed = null;
                    menu.addEventListener('click', event => {
                        if (event.target.closest('a')) { event.preventDefault(); window.demoLinkClosed = !menu.open; }
                    }, {once:true});
                    menu.querySelector('a').focus();
                })()`);
                await press('Enter');
                await until('window.demoLinkClosed === true');
                assert.equal(await evaluate("document.querySelector('[data-client-menu] summary').getAttribute('aria-expanded')"), 'false');
                await evaluate('scrollTo(0, 0)');
            }
            await go('/cliente/perfil');
            assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true);
            assert.ok(await contrast('.client-profile-note') >= 4.5);
            if (width < 1100) {
                await evaluate('scrollTo(0, document.documentElement.scrollHeight)');
                assert.equal(await evaluate("Math.abs(document.querySelector('.client-mobile-bar').getBoundingClientRect().top) < 1"), true);
            }
        }
        assert.equal(savedData(), beforeNavigation);
        assert.deepEqual(failures, []);
        passed('Chrome: six steps at six widths; fixed mobile bar, keyboard menus, visible focus and unchanged saved data');
        passed('Green completion/success and distinct notices/errors meet 4.5:1 text contrast; primary buttons stay wine');
        passed('12 step screenshots and 2 mobile navigation screenshots; profile layout checked; no unexpected JS/resource failures');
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
