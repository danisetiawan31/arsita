"use strict";
// Actual dev page/assets, synthetic account and API. All real API writes are blocked.
const assert = require("node:assert/strict"), fs = require("node:fs"), path = require("node:path");
const port = Number(process.argv[2] || 19337), pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const base = "https://rsup-drsitanala.net/absen_qr_dev/client_web/";
const source = fs.readFileSync(path.resolve(__dirname, "../../../client_web/js/scan_simrs.js"), "utf8");
const signed = Buffer.from(JSON.stringify({ purpose: "simrs_doctor_login", login_ref: "a".repeat(64) })).toString("base64url") + "." + "b".repeat(64);

(async () => {
    let target;
    for (let attempt = 0; attempt < 50; attempt++) {
        try { target = await (await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", { method: "PUT" })).json(); break; }
        catch (error) { if (attempt === 49) throw error; await pause(200); }
    }
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0, redirected = false;
    const pending = new Map(), exceptions = [], blockedApi = [], interceptionFailures = [];
    function send(method, params = {}) { const id = ++serial; return new Promise((resolve, reject) => { pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); }); }
    async function fulfill(requestId, text, mime = "text/html") {
        await send("Fetch.fulfillRequest", { requestId, responseCode: 200, responseHeaders: [{ name: "Content-Type", value: mime }, { name: "Cache-Control", value: "no-store" }], body: Buffer.from(text).toString("base64") });
    }
    async function intercepted(params) {
        const request = params.request, url = new URL(request.url);
        if (url.pathname.includes("/index.php/api/") || request.method !== "GET") {
            blockedApi.push(url.pathname);
            await fulfill(params.requestId, JSON.stringify({ status: false, code: "FIXTURE_BLOCKED", message: "Real API blocked by isolated browser test." }), "application/json");
        } else if (url.pathname.endsWith("/js/scan_simrs.js")) {
            await fulfill(params.requestId, source.replace("else application.mount(root);", "else {root.ArsitaSimrsScan=application;root.__simrsUiController=application.mount(root);}"), "text/javascript");
        } else if (url.pathname.endsWith("/js/qr-scanner.min.js")) {
            await fulfill(params.requestId, `export default class Scanner {
                constructor(video,callback){this.video=video;this.callback=callback;this.flash=false;window.__testCamera=this;}
                async start(){this.stream=await navigator.mediaDevices.getUserMedia({video:true,audio:false});this.video.srcObject=this.stream;await this.video.play();}
                destroy(){if(this.stream)this.stream.getTracks().forEach(t=>t.stop());this.video.srcObject=null;window.__cameraStopped=true;}
                async hasFlash(){return true;}async toggleFlash(){this.flash=!this.flash;}isFlashOn(){return this.flash;}
            }`, "text/javascript");
        } else if (url.pathname.endsWith("/client_web/scan.html")) {
            redirected = true;
            await fulfill(params.requestId, "<!doctype html><html><body><h1 id='returnedToAttendance'>Kembali ke Absen</h1><p>Tujuan navigasi pengujian; tidak memuat aplikasi absen.</p></body></html>");
        } else await send("Fetch.continueRequest", { requestId: params.requestId });
    }
    ws.onmessage = event => {
        const message = JSON.parse(event.data);
        if (message.id) { const item = pending.get(message.id); if (item) { pending.delete(message.id); message.error ? item.reject(message.error) : item.resolve(message.result); } }
        else if (message.method === "Runtime.exceptionThrown") exceptions.push(message.params.exceptionDetails.text);
        else if (message.method === "Fetch.requestPaused") void intercepted(message.params).catch(error => interceptionFailures.push(String(error)));
    };
    async function evaluate(expression) {
        const result = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    async function waitFor(expression, label) { for (let i = 0; i < 150; i++) { if (await evaluate(expression)) return; await pause(100); } throw Error("Browser did not reach: " + label); }
    async function screenshot(filename) { const result = await send("Page.captureScreenshot", { format: "png", captureBeyondViewport: false }); fs.writeFileSync(path.join(__dirname, filename), Buffer.from(result.data, "base64")); }
    const fixture = `(() => {
        const fixed=Date.parse('2026-10-22T10:08:26+07:00');Date.now=()=>fixed;
        localStorage.setItem('jwt','synthetic.jwt.token');window.__apiCalls=[];window.__pcComplete=false;window.__cameraStopped=false;
        const accounts=[
            {simrs_user_id:101,nama_user:'dokter.admin',modul_id:1,nama_modul:'Admin',nama_unit:null,nama_ruang:null},
            {simrs_user_id:102,nama_user:'dokter.operasi',modul_id:20,nama_modul:'Kamar Operasi',nama_unit:null,nama_ruang:null},
            {simrs_user_id:103,nama_user:'dokter.klinik',modul_id:4,nama_modul:'Klinik',nama_unit:'Penyakit Dalam',nama_ruang:null},
            {simrs_user_id:104,nama_user:'dokter.klinik.2',modul_id:4,nama_modul:'Klinik',nama_unit:'Penyakit Dalam',nama_ruang:'Poli 2'},
            {simrs_user_id:105,nama_user:'dokter.igd',modul_id:15,nama_modul:'IGD',nama_unit:null,nama_ruang:null},
            {simrs_user_id:106,nama_user:'dokter.ranap',modul_id:11,nama_modul:'Rawat Inap',nama_unit:'Bangsal',nama_ruang:null}
        ];
        const history=Array.from({length:32},(_,i)=>{const day=i<23?'22':i<26?'21':i<28?'03':'04';return{id:i+1,nama_modul:['Klinik','Kamar Operasi','Admin'][i%3],nama_unit:i%3===0?'Penyakit Dalam':null,nama_ruang:null,nama_user:'dokter.pengujian',login_at:'2026-10-'+day+' 09:'+String(i%60).padStart(2,'0')+':00',access_method:i%2?'qr':'password',location_required:!!(i%2),session_status:i===0?'active':'closed',client_ip:'192.0.2.20',logout_at:i===0?null:'2026-10-'+day+' 10:00:00',logout_reason:i===0?null:'logout_manual'};});
        window.fetch=async function(url,options={}){
            const parsed=new URL(url,location.href),route=parsed.pathname.split('/').pop(),body=options.body?JSON.parse(options.body):null;
            window.__apiCalls.push({service:parsed.pathname.includes('simrs_doctor_login')?'doctor':'access',route,query:parsed.search,body});let data;
            if(route==='me')data={eligible:true,nama:'dr. Dokter Pengujian',photo_url:location.origin+'/absen_qr_dev/assets/image/icon_cowo.png',qr_required:true,location_required:true,st_akses_simrs:null};
            else if(route==='history'){
                const month=parsed.searchParams.get('month'),date=parsed.searchParams.get('date'),page=Number(parsed.searchParams.get('page')||1),monthly=month==='2026-10'?history:[],items=date?monthly.filter(r=>r.login_at.startsWith(date)):monthly;
                data={items:items.slice((page-1)*20,page*20),page,page_size:20,total:items.length,has_more:page*20<items.length,selected_date:date||null,calendar:{month,total_access:monthly.length,days:month==='2026-10'?[{date:'2026-10-03',count:2},{date:'2026-10-04',count:4},{date:'2026-10-21',count:3},{date:'2026-10-22',count:23}]:[]}};
            }else if(route==='inspect')data={purpose:'simrs_doctor_login',login_ref:'a'.repeat(64),location_required:false,desktop:{ip:'192.0.2.20'}};
            else if(route==='claim')data={purpose:'simrs_doctor_login',login_ref:'a'.repeat(64),state:'claimed',claim_expires_at:fixed/1000+600};
            else if(route==='accounts')data={purpose:'simrs_doctor_login',login_ref:'a'.repeat(64),state:'claimed',accounts,location_required:false,active_session:null};
            else if(route==='authorize')data={state:'approved'};
            else if(route==='status')data={state:window.__pcComplete?'completed':'approved'};
            else if(route==='cancel')data={state:'cancelled'};
            else throw Error('Unexpected fixture API route');
            return new Response(JSON.stringify({status:true,data}),{status:200,headers:{'Content-Type':'application/json'}});
        };
    })()`;
    try {
        await send("Page.enable"); await send("Runtime.enable"); await send("Network.enable");
        await send("Fetch.enable", { patterns: [{ urlPattern: "*" }] });
        await send("Page.addScriptToEvaluateOnNewDocument", { source: fixture });
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        await send("Page.navigate", { url: base + "scan_simrs.html" });
        await waitFor("window.__simrsUiController&&!document.getElementById('startSimrsScan').disabled&&typeof Swal==='function'", "loaded scan and SweetAlert");
        await evaluate("document.fonts.ready");
        assert.equal(await evaluate("document.getElementById('userHeaderName').textContent"), "dr. Dokter Pengujian");
        assert.match(await evaluate("document.getElementById('userHeaderClock').textContent"), /22 Oktober 2026/);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        assert.equal(await evaluate("document.querySelectorAll('nav.bottom-nav,.bottom-nav').length"), 0);
        await screenshot("scan-redesign-home-mobile.png");
        await evaluate("document.getElementById('openSimrsHistory').click()");
        await waitFor("document.querySelectorAll('#simrsCalendar button.calendar-day').length===31", "monthly calendar");
        assert.equal(await evaluate("document.querySelectorAll('#simrsCalendar .has-access').length"), 4);
        assert.match(await evaluate("document.getElementById('historyMonthTotal').textContent"), /32 akses/);
        await screenshot("scan-redesign-calendar-mobile.png");
        await evaluate("document.querySelector('#simrsCalendar button[data-date=\"2026-10-22\"]').click()");
        await waitFor("document.getElementById('historySelectedDate').textContent.includes('23 akses')", "selected day");
        assert.equal(await evaluate("document.getElementById('historyPagination').hidden"), false);
        await evaluate("document.getElementById('nextSimrsHistory').click()");
        await waitFor("document.getElementById('simrsHistoryPage').textContent.includes('Halaman 2')", "day page two");
        assert.equal(await evaluate("document.getElementById('simrsHistory').children.length"), 3);
        assert.equal(await evaluate("document.getElementById('previousSimrsHistory').disabled"), false);
        await evaluate("document.getElementById('historyPreviousMonth').click()");
        await waitFor("document.getElementById('historyMonthLabel').textContent==='September 2026'", "previous month");
        assert.match(await evaluate("document.getElementById('historyMonthTotal').textContent"), /^0 akses/);
        await evaluate("document.getElementById('closeSimrsHistory').click();document.getElementById('startSimrsScan').click()");
        await waitFor("window.__testCamera&&document.getElementById('simrsPreview').videoWidth>0&&!document.getElementById('cameraBadge').hidden", "fake camera started");
        assert.equal(await evaluate("(()=>{const r=document.getElementById('cameraOverlay').getBoundingClientRect();return r.top===0&&r.left===0&&Math.abs(r.height-innerHeight)<2})()"), true);
        await screenshot("scan-redesign-camera-mobile.png");
        await evaluate("document.getElementById('toggleSimrsTorch').click()");
        await waitFor("document.getElementById('toggleSimrsTorch').getAttribute('aria-pressed')==='true'", "torch control");
        await evaluate("(()=>{const v=document.getElementById('simrsPreview'),x=v.videoWidth/2,y=v.videoHeight/2,s=Math.min(v.videoWidth,v.videoHeight)*.15;window.__testCamera.callback({data:" + JSON.stringify(signed) + ",cornerPoints:[{x:x-s,y:y-s},{x:x+s,y:y-s},{x:x+s,y:y+s},{x:x-s,y:y+s}]});})()");
        assert.equal(await evaluate("document.getElementById('scanReticle').classList.contains('is-found')&&!document.getElementById('cameraSnapshot').hidden"), true);
        await screenshot("scan-redesign-found-mobile.png");
        await waitFor("!document.getElementById('doctorLoginPanel').hidden&&document.getElementById('cameraOverlay').hidden", "module choices");
        assert.equal(await evaluate("window.__cameraStopped"), true);
        assert.equal(await evaluate("document.querySelectorAll('#doctorAccountList .doctor-account-choice').length"), 6);
        await screenshot("scan-redesign-modules-mobile.png");
        await evaluate("const search=document.getElementById('doctorAccountSearch');search.value='operasi';search.dispatchEvent(new Event('input'));document.querySelector('#doctorAccountList button:not([hidden])').click()");
        assert.equal(await evaluate("document.querySelectorAll('#doctorAccountList button:not([hidden])').length"), 1);
        assert.equal(await evaluate("document.getElementById('authorizeDoctorLogin').disabled"), false);
        await evaluate("document.getElementById('authorizeDoctorLogin').click()");
        await waitFor("window.__apiCalls.some(c=>c.route==='authorize')", "explicit authorization");
        assert.equal(await evaluate("!!document.querySelector('.swal2-container')"), false);
        await evaluate("window.__pcComplete=true;window.__simrsUiController.doctorFlow.poll()");
        await waitFor("!!document.querySelector('.swal2-container')", "confirmed login popup");
        assert.equal(await evaluate("document.querySelector('.swal2-title').textContent"), "Login SIMRS berhasil");
        await pause(220);
        await screenshot("scan-redesign-success-mobile.png");
        await waitFor("!!document.getElementById('returnedToAttendance')", "return to attendance");
        assert.equal(redirected, true);
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await send("Page.navigate", { url: base + "scan_simrs.html" });
        await waitFor("window.__simrsUiController&&!document.getElementById('startSimrsScan').disabled", "desktop landing");
        await evaluate("document.fonts.ready");
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("scan-redesign-home-desktop.png");
        assert.deepEqual(blockedApi, []); assert.deepEqual(exceptions, []); assert.deepEqual(interceptionFailures, []);
        console.log(JSON.stringify({ passed: true, actual_dev_assets: true, mobile: true, desktop: true, fontawesome: true,
            monthly_calendar: true, day_pagination: true, fullscreen_camera: true, qr_found_animation: true,
            module_search: true, confirmed_success_only: true, sweetalert: true, returns_to_attendance: true,
            api_mocked: true, real_api_requests: 0, console_exceptions: 0 }));
    } finally {
        try { await send("Browser.close"); } catch (error) { /* Browser already closed. */ }
        ws.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
