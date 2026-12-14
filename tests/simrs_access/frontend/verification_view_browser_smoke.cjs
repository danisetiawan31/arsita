"use strict";
// Rendered PHP 5.3 view and actual assets. Every application POST is synthetic.
const assert = require("node:assert/strict"), fs = require("node:fs"), path = require("node:path");
const port = Number(process.argv[2] || 19338), fixtureUrl = process.argv[3], fixtureGuard = process.argv[4];
const sourceRoot = process.env.SIMRS_SOURCE_ROOT || "\\\\192.168.1.2\\htdocs\\nsimrs_dev";
const script = fs.readFileSync(path.join(sourceRoot, "shared/arsita_qr_view.js"), "utf8");
const css = fs.readFileSync(path.join(sourceRoot, "shared/arsita_qr_view.css"), "utf8");
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
    const rendered = await fetch(fixtureUrl, { headers: { "X-Verify-Probe": fixtureGuard } });
    assert.equal(rendered.status, 200);
    assert.match(rendered.headers.get("X-Test-Runtime"), /^5\.3\./);
    const html = (await rendered.text()).replace(/<link rel="stylesheet" href="shared\/arsita_qr_view\.css[^>]*>/, "<style>" + css + "</style>")
        .replace(/<script src="shared\/arsita_qr_view\.js[^>]*><\/script>/, "");
    let target;
    for (let i = 0; i < 50; i++) {
        try { target = await (await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", { method: "PUT" })).json(); break; }
        catch (error) { if (i === 49) throw error; await pause(150); }
    }
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0;
    const pending = new Map(), exceptions = [], requests = [];
    ws.onmessage = event => {
        const message = JSON.parse(event.data);
        if (message.id) { const item = pending.get(message.id); if (item) { pending.delete(message.id); message.error ? item.reject(message.error) : item.resolve(message.result); } }
        else if (message.method === "Runtime.exceptionThrown") exceptions.push(message.params.exceptionDetails.text);
        else if (message.method === "Network.requestWillBeSent" && /^https?:/.test(message.params.request.url)) requests.push(message.params.request.url);
    };
    function send(method, params = {}) { const id = ++serial; return new Promise((resolve, reject) => { pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); }); }
    async function evaluate(expression) {
        const result = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    async function waitFor(expression) { for (let i = 0; i < 80; i++) { if (await evaluate(expression)) return; await pause(100); } throw Error("Browser state missing: " + expression); }
    async function clickWhenReady(id) {
        await evaluate(`new Promise((resolve,reject)=>{const deadline=Date.now()+8000;(function attempt(){const node=document.getElementById(${JSON.stringify(id)});if(node&&!node.disabled&&node.getClientRects().length){node.click();resolve();}else if(Date.now()>=deadline)reject(Error('Button is not ready: '+${JSON.stringify(id)}));else setTimeout(attempt,25);})();})`);
    }
    async function screenshot(name) { await pause(100); const shot = await send("Page.captureScreenshot", { format: "png", captureBeyondViewport: false }); fs.writeFileSync(path.join(__dirname, name), Buffer.from(shot.data, "base64")); }
    try {
        await send("Runtime.enable"); await send("Page.enable"); await send("Network.enable");
        await send("Network.setBlockedURLs", { urls: ["http://192.168.1.2/*", "http://192.168.1.5/*", "https://rsup-drsitanala.net/*"] });
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        const frame = await send("Page.getFrameTree");
        await send("Page.setDocumentContent", { frameId: frame.frameTree.frame.id, html });
        await evaluate(`(() => {
            window.module={exports:{}};window.__calls=[];window.__bodies=[];window.__navigations=[];window.__manual=false;window.__approved=false;window.__takeover=null;
            window.__fixtureMatrix=JSON.parse(atob(document.getElementById('arsita-verification').getAttribute('data-fixture-matrix')));
            window.__MockXHR=class {
                open(method,url){this.method=method;this.url=url;}setRequestHeader(){}
                abort(){if(this.onabort)this.onabort();}
                send(body){
                    const fields=Object.fromEntries(new URLSearchParams(body)),action=fields.arsita_qr_action;window.__calls.push(action);window.__bodies.push(fields);
                    setTimeout(()=>{
                        if(window.__abortNext){window.__abortNext=false;this.abort();return;}
                        const now=Math.floor(Date.now()/1000);let data={state:'pending',server_time:now,session_expires_at:now+590};
                        if(action==='manual_request')window.__manual=true;
                        if(action==='manual_confirm'&&window.__replaceOnConfirm){window.__takeover.id=window.__replaceOnConfirm;window.__replaceOnConfirm=null;}
                        if(action==='manual_confirm'&&window.__takeover&&fields.expected_session_id===window.__takeover.id&&fields.takeover_confirmed==='1')window.__approved=true;
                        if(window.__approved)data={state:'approved',redirect:'index.php'};
                        else if(window.__manual&&window.__takeover)data={...data,state:'needs_confirmation',manual:{status:'approved',decision_note:'Identitas diperiksa SDM.'},active_session:window.__takeover};
                        else if(window.__manual)data={...data,state:'manual_pending',manual:{status:'pending',decision_note:null}};
                        else if(action==='create')data={...data,matrix:window.__fixtureMatrix,expires_at:now+23};
                        this.status=200;this.responseText=JSON.stringify({status:'success',data});this.onload();
                    },20);
                }
            };
        })()`);
        await evaluate(script);
        await evaluate(`window.__app=module.exports.mount(document,{
            XMLHttpRequest:window.__MockXHR,setTimeout:window.setTimeout.bind(window),clearTimeout:window.clearTimeout.bind(window),
            setInterval:window.setInterval.bind(window),clearInterval:window.clearInterval.bind(window),addEventListener:()=>{},
            location:{replace:(url)=>window.__navigations.push(url)}
        })`);
        await waitFor("!document.getElementById('qr-canvas').hidden");
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        assert.equal(await evaluate("document.getElementById('qr-canvas').width===(window.__fixtureMatrix.length+8)*4&&window.__fixtureMatrix.length>=100"), true);
        await screenshot("verification-qr-desktop.png");
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("verification-qr-mobile.png");
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await clickWhenReady("manual-open");
        await waitFor("!document.getElementById('manual-panel').hidden");
        await screenshot("verification-manual-form-desktop.png");
        await evaluate("document.getElementById('manual-reason').value='HP tertinggal di rumah.'");
        await clickWhenReady("manual-submit");
        await waitFor("!document.getElementById('manual-wait').hidden&&!document.getElementById('manual-check').disabled");
        assert.equal(await evaluate("document.getElementById('qr-section').hidden"), true);
        await screenshot("verification-manual-wait-desktop.png");
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("verification-manual-wait-mobile.png");
        await evaluate("window.__abortNext=true");
        await clickWhenReady("manual-check");
        await waitFor("document.getElementById('qr-status').classList.contains('error')&&!document.getElementById('manual-check').disabled");
        assert.equal(await evaluate("window.__navigations.length"), 0);
        await evaluate(`window.__takeover={id:'9007199254740993',nama_modul:'Klinik',nama_unit:'Penyakit Dalam',nama_ruang:null,client_ip:'192.168.4.38',logged_in_at:'2026-10-23 10:59:09'};window.__app.poll()`);
        await waitFor("!document.getElementById('manual-takeover').hidden&&!document.getElementById('manual-takeover-confirm').disabled");
        assert.equal(await evaluate("document.getElementById('manual-takeover-title').textContent"), "Pindahkan akses ke perangkat ini?");
        assert.equal(await evaluate("document.getElementById('manual-takeover-module').textContent"), "Klinik · Penyakit Dalam");
        assert.equal(await evaluate("window.__navigations.length"), 0);
        assert.equal(await evaluate("window.__calls.filter(a=>a==='manual_confirm').length"), 0);
        assert.equal(await evaluate("document.activeElement.id"), "manual-takeover-cancel");
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("verification-manual-takeover-mobile.png");
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await screenshot("verification-manual-takeover-desktop.png");
        await evaluate("document.getElementById('manual-takeover-confirm').focus();window.__focusedPollTarget=window.__calls.length+1;window.__app.poll()");
        await waitFor("window.__calls.length>=window.__focusedPollTarget&&!document.getElementById('manual-takeover-confirm').disabled");
        assert.equal(await evaluate("document.activeElement.id"), "manual-takeover-confirm", "an identical poll must not steal focus");
        await evaluate("window.__replaceOnConfirm='9007199254740994'");
        await clickWhenReady("manual-takeover-confirm");
        await waitFor("!document.getElementById('manual-takeover-confirm').disabled&&document.activeElement.id==='manual-takeover-cancel'");
        assert.equal(await evaluate("window.__navigations.length"), 0, "a changed device must not inherit prior consent");
        assert.equal(await evaluate("window.__bodies.filter(b=>b.arsita_qr_action==='manual_confirm')[0].expected_session_id"), "9007199254740993");
        await evaluate("window.__takeover.nama_modul='<img id=unsafe-device-image src=x onerror=alert(1)>';window.__app.poll()");
        await waitFor("document.getElementById('manual-takeover-module').textContent.includes('<img')");
        assert.equal(await evaluate("document.getElementById('unsafe-device-image')===null"), true, "public metadata must be plain text");
        await clickWhenReady("manual-takeover-confirm");
        await waitFor("window.__navigations.length===1");
        assert.equal(await evaluate("window.__bodies.filter(b=>b.arsita_qr_action==='manual_confirm')[1].expected_session_id"), "9007199254740994");
        assert.equal(await evaluate("window.__bodies.filter(b=>b.arsita_qr_action==='manual_confirm').every(b=>b.takeover_confirmed==='1'&&b.csrf===document.getElementById('arsita-verification').getAttribute('data-csrf'))"), true);
        assert.equal(await evaluate("document.getElementById('manual-takeover').hidden"), true);
        assert.equal(await evaluate("window.__navigations[0]"), "index.php");
        assert.equal(await evaluate("document.getElementById('qr-status').classList.contains('success')"), true);
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        await screenshot("verification-manual-approved-mobile.png");
        await evaluate("window.__app.poll()"); assert.equal(await evaluate("window.__navigations.length"), 1);
        assert.deepEqual(exceptions, []);
        assert.equal(requests.every(url => url.startsWith("https://cdnjs.cloudflare.com/")), true);
        console.log(JSON.stringify({ passed: true, php_runtime: rendered.headers.get("X-Test-Runtime"), actual_view_and_assets: true,
            desktop: true, mobile: true, dense_qr: true, manual_submission: true, aborted_poll_recovers: true,
            doctor_desktop_takeover: true, repeated_poll_preserves_focus: true, changed_device_reconfirms: true, safe_device_labels: true,
            explicit_confirmation_csrf: true, approved_auto_navigation_once: true, application_posts_mocked: true, real_application_posts: 0, console_exceptions: 0 }));
    } finally { try { await send("Browser.close"); } catch (error) { /* Already closed. */ } ws.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
