"use strict";
// Protected synthetic PHP template only. All monitoring requests are mocked as read-only GETs.
// This never signs in, changes employee records or reads real doctor session rows.
const assert = require("node:assert/strict"), fs = require("node:fs"), path = require("node:path");
const context = JSON.parse(process.env.MONITOR_SMOKE_PROBE || "{}");
const port = Number(process.argv[2] || 19338), pause = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
    assert.ok(context.url && context.guard && context.fixture, "Protected synthetic monitoring template required");
    let target;
    for (let i = 0; i < 50; i++) { try { target = await (await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", { method: "PUT" })).json(); break; } catch (error) { if (i === 49) throw error; await pause(200); } }
    const ws = new WebSocket(target.webSocketDebuggerUrl); await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0; const pending = new Map(), exceptions = [];
    ws.onmessage = event => { const message = JSON.parse(event.data); if (message.id) { const p = pending.get(message.id); if (p) { pending.delete(message.id); message.error ? p.reject(message.error) : p.resolve(message.result); } } else if (message.method === "Runtime.exceptionThrown") exceptions.push(message.params.exceptionDetails.text); };
    function send(method, params = {}) { const id = ++serial; return new Promise((resolve, reject) => { pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); }); }
    async function evaluate(expression) { const result = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true }); if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails)); return result.result.value; }
    async function loaded() { for (let i = 0; i < 60; i++) { if (await evaluate("document.readyState==='complete' && !!document.getElementById('loginRows') && document.getElementById('loginRows').children.length>0")) return; await pause(150); } throw Error("Monitoring template did not load"); }
    async function screenshot(filename) { const result = await send("Page.captureScreenshot", { format: "png", captureBeyondViewport: false }); fs.writeFileSync(path.join(__dirname, filename), Buffer.from(result.data, "base64")); }
    try {
        await send("Page.enable"); await send("Runtime.enable"); await send("Network.enable");
        await send("Network.setExtraHTTPHeaders", { headers: { "X-Simrs-Probe": context.guard } });
        await send("Page.addScriptToEvaluateOnNewDocument", { source: [
            "window.__fixture=" + JSON.stringify(context.fixture) + ";window.__monitorCalls=[];window.__monitorFail=false;",
            "window.fetch=async function(url,options){const method=options&&options.method||'GET';window.__monitorCalls.push({method,url:String(url)});if(method!=='GET')throw Error('Unexpected write');if(window.__monitorFail)throw TypeError('Offline fixture');const u=new URL(url,location.href),data=JSON.parse(JSON.stringify(window.__fixture));data.filters=Object.fromEntries(u.searchParams);data.filters.page=Number(data.filters.page||1);data.filters.per_page=Number(data.filters.per_page||20);if(data.filters.page===2){data.rows=[Object.assign({},data.rows[0],{nama_dokter:'Dokter Halaman Dua Fixture'})];data.pagination={page:2,per_page:data.filters.per_page,total:21,total_pages:2,has_more:false,has_next:false,has_previous:true};}return new Response(JSON.stringify({status:true,data}),{status:200,headers:{'Content-Type':'application/json'}});};"
        ].join("\n") });
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1050, deviceScaleFactor: 1, mobile: false });
        await send("Page.navigate", { url: context.url }); await loaded(); await evaluate("document.fonts.ready");
        assert.equal(await evaluate("document.fonts.check('900 14px \"Font Awesome 6 Free\"')"), true);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        assert.equal(await evaluate("document.getElementById('loginRows').children.length"), context.fixture.rows.length);
        const body = await evaluate("document.body.textContent");
        for (const expected of ["QR ARSITA", "Persetujuan SDM", "Batas sesi terlewati", "Keluar: Belum tercatat"]) assert.ok(body.includes(expected), expected + " visible");
        assert.equal(await evaluate("document.getElementById('autoRefresh').checked"), false);
        assert.deepEqual(await evaluate("window.__monitorCalls"), []);
        assert.equal(await evaluate("document.querySelectorAll('tbody button').length"), 0);
        assert.equal(await evaluate("document.querySelectorAll('tbody img,tbody script').length"), 0);
        await screenshot("monitoring-access-desktop.png");
        await evaluate("document.querySelector('#loginRows details summary').click()");
        assert.equal(await evaluate("document.querySelector('#loginRows details').open"), true);
        await evaluate("document.getElementById('searchQuery').value='Dokter & Fixture';document.getElementById('methodFilter').value='manual';document.getElementById('filterForm').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))");
        await pause(120); let calls = await evaluate("window.__monitorCalls");
        assert.equal(calls[0].method, "GET"); const query = new URL(calls[0].url).searchParams; assert.equal(query.get("q"), "Dokter & Fixture"); assert.equal(query.get("method"), "manual");
        await evaluate("document.getElementById('nextPage').click()"); await pause(120);
        assert.equal(await evaluate("document.getElementById('pageNumber').textContent"), "Halaman 2");
        assert.match(await evaluate("document.getElementById('loginRows').textContent"), /Dokter Halaman Dua Fixture/);
        await evaluate("window.__monitorFail=true;document.getElementById('refreshButton').click()"); await pause(120);
        assert.equal(await evaluate("document.getElementById('errorNotice').hidden"), false);
        assert.match(await evaluate("document.getElementById('loginRows').textContent"), /Dokter Halaman Dua Fixture/);
        await evaluate("window.__monitorFail=false;document.getElementById('retryButton').click()"); await pause(120);
        assert.equal(await evaluate("document.getElementById('errorNotice').hidden"), true);
        await evaluate("document.getElementById('previousPage').click()"); await pause(120);
        assert.equal(await evaluate("document.getElementById('pageNumber').textContent"), "Halaman 1");
        const previous = new URL((await evaluate("window.__monitorCalls")).at(-1).url).searchParams;
        assert.equal(previous.get("page"), "1"); assert.equal(previous.get("method"), "manual");
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        await evaluate("document.getElementById('resetButton').click()"); await pause(120);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        assert.equal(await evaluate("getComputedStyle(document.querySelector('#loginRows tr')).display"), "block");
        assert.equal(await evaluate("document.querySelector('#loginRows td:nth-child(2)').getAttribute('data-label')"), "Dokter");
        await screenshot("monitoring-access-mobile.png");
        assert.deepEqual(exceptions, []);
        calls = await evaluate("window.__monitorCalls"); assert.ok(calls.every(call => call.method === "GET"));
        console.log(JSON.stringify({ passed: true, actual_php_template: true, desktop: true, mobile_cards: true, local_fontawesome: true, filters: true, server_pagination: true, stale_data_preserved: true, read_only_gets: calls.length, real_session_reads: false, console_exceptions: exceptions.length }));
    } finally { try { await send("Page.close"); } catch (error) {} ws.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
