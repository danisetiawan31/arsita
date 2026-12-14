'use strict';
// Real dev templates/assets with synthetic data. No real authentication, decisions or API traffic.
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path');
const context = JSON.parse(process.env.SIMRS_TOLERANCE_SMOKE_PROBE || '{}'), port = Number(process.argv[2] || 19345);
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
    assert.ok(context.admin_url && context.phone_url && context.guard);
    const target = await (await fetch('http://127.0.0.1:' + port + '/json/new?about:blank', { method: 'PUT' })).json();
    const ws = new WebSocket(target.webSocketDebuggerUrl); await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0; const pending = new Map(), exceptions = [], blocked = [];
    ws.onmessage = event => {
        const value = JSON.parse(event.data);
        if (value.id) { const waiter = pending.get(value.id); if (waiter) { pending.delete(value.id); value.error ? waiter.reject(value.error) : waiter.resolve(value.result); } }
        else if (value.method === 'Runtime.exceptionThrown') exceptions.push(value.params.exceptionDetails.text);
        else if (value.method === 'Fetch.requestPaused') {
            const item = value.params, url = new URL(item.request.url);
            if (url.pathname.includes('/index.php/api/') || item.request.method !== 'GET') {
                blocked.push(url.pathname); void send('Fetch.fulfillRequest', { requestId: item.requestId, responseCode: 403, responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from('{"status":false,"message":"Synthetic test blocks real API traffic"}').toString('base64') });
            } else {
                const params = { requestId: item.requestId };
                // Send the temporary fixture guard only to the local app origin.
                // Cross-origin fonts must not receive a guard header or trigger CORS preflights.
                if (url.origin === new URL(context.admin_url).origin) {
                    params.headers = Object.entries(item.request.headers).map(([name, value]) => ({ name, value: String(value) }));
                    params.headers.push({ name: 'X-Simrs-Probe', value: context.guard });
                }
                void send('Fetch.continueRequest', params);
            }
        }
    };
    function send(method, params = {}) { const id = ++serial; return new Promise((resolve, reject) => { pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); }); }
    async function evaluate(expression) { const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails)); return result.result.value; }
    async function until(expression) { for (let i = 0; i < 100; ++i) { if (await evaluate(expression)) return; await pause(100); } throw Error('Timed out: ' + expression); }
    async function screenshot(filename) { const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); fs.writeFileSync(path.join(__dirname, filename), Buffer.from(shot.data, 'base64')); }
    try {
        await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable'); await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] });
        await send('Page.addScriptToEvaluateOnNewDocument', { source: `(() => {
            const states={used5:{available:true,limit_days:7,used_days:5,remaining_days:2,usage_percent:71,period:'2026-10',today_used:false,manual_allowed:true},same7:{available:true,limit_days:7,used_days:7,remaining_days:0,usage_percent:100,period:'2026-10',today_used:true,manual_allowed:true},blocked7:{available:true,limit_days:7,used_days:7,remaining_days:0,usage_percent:100,period:'2026-10',today_used:false,manual_allowed:false},unknown:{available:false}};
            window.__toleranceStates=states;window.__toleranceCalls=[];localStorage.setItem('jwt','synthetic.jwt.token');
            window.fetch=async function(url,options={}){const method=options.method||'GET',parsed=new URL(url,location.href);window.__toleranceCalls.push({url:String(url),method});if(method!=='GET')throw Error('No mutation permitted in tolerance browser fixture');
                if(parsed.pathname.endsWith('/me'))return new Response(JSON.stringify({status:true,data:{eligible:true,nama:'dr. Dokter Pengujian',location_required:true,qr_required:true,tolerance:states[new URL(location.href).searchParams.get('fixture')||'used5']}}),{status:200,headers:{'Content-Type':'application/json'}});
                throw Error('Unexpected synthetic request: '+parsed.pathname);
            };
        })();` });
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1050, deviceScaleFactor: 1, mobile: false });
        for (const [state, allowed, expected] of [['used5', true, '5/7 hari'], ['same7', true, 'tetap dapat digunakan hari ini'], ['blocked7', false, 'Gunakan scan QR ARSITA'], ['unknown', false, 'Informasi toleransi belum tersedia']]) {
            await send('Page.navigate', { url: context.admin_url + '?fixture=' + state });
            await until("document.readyState==='complete' && document.querySelector('#pending button[data-action=approve]')");
            assert.equal(await evaluate("document.querySelector('#pending button[data-action=approve]').disabled"), !allowed, state);
            assert.equal(await evaluate("document.querySelector('#pending button[data-action=reject]').disabled"), false, state);
            assert.ok((await evaluate("document.getElementById('pending').textContent")).includes(expected), state);
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
            if (allowed) {
                await evaluate("document.querySelector('#pending button[data-action=approve]').click()");
                await until("!document.getElementById('decisionOverlay').hidden");
                assert.ok((await evaluate("document.getElementById('decisionTolerance').textContent")).includes(expected));
                assert.equal(await evaluate("document.getElementById('identityConfirmed').required"), true);
                assert.equal(await evaluate("document.getElementById('takeoverConfirmed')===null"), true);
                if (state === 'same7') { await screenshot('tolerance-admin-dialog-desktop.png'); await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true }); assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true); await screenshot('tolerance-admin-dialog-mobile.png'); await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1050, deviceScaleFactor: 1, mobile: false }); }
            }
            assert.equal(await evaluate('window.__toleranceCalls.length'), 0);
        }
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        for (const [state, expected] of [['used5', '5/7 hari'], ['same7', 'tetap dapat digunakan hari ini'], ['blocked7', 'Gunakan scan QR ARSITA'], ['unknown', 'Informasi toleransi belum tersedia']]) {
            await send('Page.navigate', { url: context.phone_url + '?fixture=' + state });
            await until("document.readyState==='complete' && document.getElementById('simrsTolerance') && !document.getElementById('simrsTolerance').hidden && !document.getElementById('startSimrsScan').disabled");
            assert.ok((await evaluate("document.getElementById('simrsTolerance').textContent")).includes(expected), state);
            assert.equal(await evaluate("document.getElementById('simrsToleranceProgress').hidden"), state === 'unknown');
            assert.equal(await evaluate("document.getElementById('startSimrsScan').disabled"), false);
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
            assert.equal((await evaluate('window.__toleranceCalls')).every(call => call.method === 'GET' && new URL(call.url).pathname.endsWith('/me')), true);
            if (state === 'used5') { await evaluate("document.getElementById('simrsTolerance').scrollIntoView({block:'center'})"); await screenshot('tolerance-phone-mobile.png'); }
            if (state === 'blocked7') { await evaluate("document.getElementById('simrsTolerance').scrollIntoView({block:'center'})"); await screenshot('tolerance-phone-limit-mobile.png'); }
        }
        assert.deepEqual(exceptions, []); assert.deepEqual(blocked, []);
        console.log(JSON.stringify({ passed: true, actual_php_admin_view: true, actual_phone_html_assets: true, variants_each: 4, admin_desktop_mobile: true, phone_mobile: true, QR_available_at_limit: true, no_real_api_requests_or_mutations: true, exceptions: 0 }));
    } finally { try { await send('Target.closeTarget', { targetId: target.id }); } catch (error) {} ws.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
