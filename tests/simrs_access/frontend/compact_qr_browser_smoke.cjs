"use strict";
// Actual PHP view/token/encoder and JS assets; synthetic accounts and API only.
const assert = require("node:assert/strict"), fs = require("node:fs"), path = require("node:path");
const [port = "19338", fixtureUrl, guard] = process.argv.slice(2);
const simrsRoot = process.env.SIMRS_SOURCE_ROOT || "\\\\192.168.1.2\\htdocs\\nsimrs_dev";
const arsitaRoot = path.resolve(__dirname, "../../..");
const read = file => fs.readFileSync(file, "utf8");
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
    const rendered = await fetch(fixtureUrl, { headers: { "X-Verify-Probe": guard } });
    assert.equal(rendered.status, 200); assert.match(rendered.headers.get("X-Test-Runtime"), /^5\.3\./);
    const html = (await rendered.text()).replace(/<link\b[^>]*>/g, "").replace(/<script\b[^>]*>[\s\S]*?<\/script>/g, "")
        .replace("</head>", "<style>" + read(path.join(simrsRoot, "shared/arsita_qr_view.css")) + "</style></head>");
    let target;
    for (let n = 0; n < 40; n++) {
        try { target = await (await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", { method: "PUT" })).json(); break; }
        catch (error) { if (n === 39) throw error; await wait(150); }
    }
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0; const pending = new Map(), exceptions = [], requests = [];
    ws.onmessage = event => {
        const data = JSON.parse(event.data);
        if (data.id) { const task = pending.get(data.id); if (task) { pending.delete(data.id); data.error ? task.reject(data.error) : task.resolve(data.result); } }
        else if (data.method === "Runtime.exceptionThrown") exceptions.push(data.params.exceptionDetails.text);
        else if (data.method === "Network.requestWillBeSent" && /^https?:/.test(data.params.request.url)) requests.push(data.params.request.url);
    };
    const send = (method, params = {}) => new Promise((resolve, reject) => { const id = ++serial; pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); });
    async function evaluate(expression) { const result = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true }); if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails)); return result.result.value; }
    async function content(value) { const frame = await send("Page.getFrameTree"); await send("Page.setDocumentContent", { frameId: frame.frameTree.frame.id, html: value }); }
    async function screenshot(name) { const shot = await send("Page.captureScreenshot", { format: "png", captureBeyondViewport: false }); fs.writeFileSync(path.join(__dirname, name), Buffer.from(shot.data, "base64")); }
    try {
        await send("Runtime.enable"); await send("Page.enable"); await send("Network.enable");
        await send("Network.setBlockedURLs", { urls: ["http://*", "https://*"] });
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await content(html);
        await evaluate("window.module={exports:{}};window.__response={state:'pending',matrix:JSON.parse(atob(document.getElementById('arsita-verification').dataset.fixtureMatrix)),expires_at:Math.floor(Date.now()/1000)+23};window.__token=atob(document.getElementById('arsita-verification').dataset.fixtureToken);window.__navigations=[];");
        await evaluate(read(path.join(simrsRoot, "shared/arsita_qr_view.js")));
        await evaluate(`window.__desktop=module.exports.mount(document,{XMLHttpRequest:class{open(){}setRequestHeader(){}send(){this.status=200;this.responseText=JSON.stringify({status:'success',data:window.__response});this.onload();}},setTimeout:setTimeout.bind(window),clearTimeout:clearTimeout.bind(window),setInterval:setInterval.bind(window),clearInterval:clearInterval.bind(window),addEventListener(){},location:{replace:url=>window.__navigations.push(url)}});`);
        const worker = "data:text/javascript;base64," + Buffer.from(read(path.join(arsitaRoot, "client_web/js/qr-scanner-worker.min.js"))).toString("base64");
        const decoder = read(path.join(arsitaRoot, "client_web/js/qr-scanner.min.js")).replace('import("./qr-scanner-worker.min.js")', "import(" + JSON.stringify(worker) + ")");
        const decoderUrl = "data:text/javascript;base64," + Buffer.from(decoder).toString("base64");
        const decode = await evaluate(`(async()=>{const Scanner=(await import(${JSON.stringify(decoderUrl)})).default;Scanner._disableBarcodeDetector=true;const decoded=await Scanner.scanImage(document.getElementById('qr-canvas'),{returnDetailedScanResult:true});return {correct:decoded.data===window.__token,fields:Object.keys(JSON.parse(atob(window.__token.split('.')[0].replace(/-/g,'+').replace(/_/g,'/')))).length,modules:window.__response.matrix.length,width:document.getElementById('qr-canvas').width};})()`);
        assert.equal(decode.correct, true); assert.equal(decode.fields, 7); assert.equal(decode.width, (decode.modules + 8) * 4);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("compact-verification-qr-desktop.png");
        await evaluate("window.__response={state:'needs_confirmation'};window.__desktop.poll();");
        assert.equal(await evaluate("document.getElementById('manual-open').disabled&&document.getElementById('qr-canvas').hidden&&window.__navigations.length===0"), true);
        await evaluate("window.__desktop.dispose()");
        let phone = read(path.join(arsitaRoot, "client_web/scan_simrs.html")).replace(/<link\b[^>]*>/g, "").replace(/<script\b[^>]*>[\s\S]*?<\/script>/g, "");
        phone = phone.replace("</head>", "<style>" + read(path.join(arsitaRoot, "client_web/css/scan_simrs.css")) + "</style></head>");
        await content(phone);
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        await evaluate("window.module={exports:{}};window.__calls=[];window.__locked=true;window.__complete=false;");
        await evaluate(read(path.join(arsitaRoot, "client_web/js/scan_simrs.js")));
        await evaluate(`(async()=>{window.__phone=module.exports.mount(window,{schedule:()=>1,unschedule(){},api:async()=>({eligible:true,nama:'Dokter Pengujian',location_required:false}),doctorApi:async(route,body)=>{window.__calls.push({route,body});if(route==='inspect')return {purpose:'simrs_doctor_login',login_ref:'a'.repeat(64),location_required:false,desktop:{ip:'192.0.2.20'}};if(route==='claim')return {purpose:'simrs_doctor_login',login_ref:'a'.repeat(64),claim_expires_at:Math.floor(Date.now()/1000)+590};if(route==='accounts')return {purpose:'simrs_doctor_login',account_locked:window.__locked,location_required:false,accounts:[{simrs_user_id:33,nama_user:'Dokter Pengujian',nama_modul:'Klinik',nama_unit:'Penyakit Dalam'}],active_session:{id:'71',nama_modul:'Pendaftaran',client_ip:'192.0.2.10',logged_in_at:'2026-10-23 09:55:00'}};if(route==='authorize')return {state:'approved'};return {state:window.__complete?'completed':'approved'};}});await window.__phone.doctorFlow.run(window.__token);})()`);
        assert.equal(await evaluate("document.getElementById('doctorTakeoverOverlay').hidden"), false);
        assert.equal(await evaluate("document.getElementById('takeoverHeading').textContent"), "Pindahkan akses ke perangkat ini?");
        assert.equal(await evaluate("window.__calls.some(call=>call.route==='authorize')"), false);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("compact-qr-takeover-mobile.png");
        await evaluate("document.getElementById('confirmDoctorTakeover').click()"); await wait(50);
        const approval = await evaluate("window.__calls.find(call=>call.route==='authorize').body");
        assert.equal(approval.simrs_user_id, 33); assert.equal(approval.expected_session_id, "71"); assert.equal(approval.takeover_confirmed, true);
        assert.notEqual(await evaluate("document.getElementById('simrsStatus').dataset.kind"), "success");
        await evaluate("window.__phone.doctorFlow.cancel();window.__locked=false;window.__calls=[];"); await wait(20);
        await evaluate("window.__phone.doctorFlow.run(window.__token)");
        assert.equal(await evaluate("document.getElementById('doctorTakeoverOverlay').hidden"), true);
        await evaluate("window.__phone.doctorFlow.select(33);window.__phone.doctorFlow.authorize()");
        assert.equal(await evaluate("document.getElementById('doctorTakeoverOverlay').hidden"), false);
        assert.equal(await evaluate("window.__calls.some(call=>call.route==='authorize')"), false);
        await evaluate("window.__phone.doctorFlow.cancel()");
        assert.deepEqual(exceptions, []); assert.deepEqual(requests, []);
        console.log(JSON.stringify({ passed: true, runtime: rendered.headers.get("X-Test-Runtime"), qr: decode, actual_decoder_worker: true,
            desktop_claim_state: true, both_login_paths_prompt: true, exact_consent: true, waits_for_desktop_completion: true, real_application_requests: 0 }));
    } finally { try { await send("Browser.close"); } catch (error) {} ws.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
