"use strict";
// Isolated about:blank page, actual account assets, synthetic employee and mocked API.
// Only the existing SweetAlert CDN is read; no real employee API is called.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const port = Number(process.argv[2] || 19337);
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const root = path.resolve(__dirname, "../../..");
const script = fs.readFileSync(path.join(root, "client_web/js/account.js"), "utf8");
const css = fs.readFileSync(path.join(root, "client_web/css/account.css"), "utf8");

(async () => {
    let target;
    for (let attempt = 0; attempt < 50; attempt++) {
        try {
            target = await (await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", { method: "PUT" })).json();
            break;
        } catch (error) { if (attempt === 49) throw error; await pause(200); }
    }
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let serial = 0;
    const pending = new Map(), exceptions = [], externalRequests = [];
    ws.onmessage = event => {
        const message = JSON.parse(event.data);
        if (message.id) {
            const item = pending.get(message.id);
            if (item) { pending.delete(message.id); message.error ? item.reject(message.error) : item.resolve(message.result); }
        } else if (message.method === "Runtime.exceptionThrown") exceptions.push(message.params.exceptionDetails.text);
        else if (message.method === "Network.requestWillBeSent" && /^https?:/.test(message.params.request.url)) externalRequests.push(message.params.request.url);
    };
    function send(method, params = {}) {
        const id = ++serial;
        return new Promise((resolve, reject) => { pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); });
    }
    async function evaluate(expression) {
        const result = await send("Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    async function waitFor(expression) {
        for (let i = 0; i < 60; i++) { if (await evaluate(expression)) return; await pause(100); }
        throw Error("Browser fixture did not reach expected state");
    }
    async function screenshot(filename, focusId) {
        await evaluate("document.getElementById(" + JSON.stringify(focusId) + ").scrollIntoView({block:'center'})");
        await pause(100);
        const shot = await send("Page.captureScreenshot", { format: "png", captureBeyondViewport: false });
        fs.writeFileSync(path.join(__dirname, filename), Buffer.from(shot.data, "base64"));
    }
    async function closeAlert() {
        await evaluate("Swal.clickConfirm()");
        await waitFor("!document.querySelector('.swal2-container')");
    }
    try {
        await send("Page.enable"); await send("Runtime.enable"); await send("Network.enable");
        await send("Network.setBlockedURLs", { urls: ["http://192.168.1.2/*", "http://192.168.1.5/*", "https://rsup-drsitanala.net/*"] });
        await send("Emulation.setDeviceMetricsOverride", { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        const frame = await send("Page.getFrameTree");
        await send("Page.setDocumentContent", { frameId: frame.frameTree.frame.id,
            html: "<!doctype html><html><head><meta name='viewport' content='width=device-width,initial-scale=1'><style>body{margin:0;background:#faf2e9;font-family:Arial,sans-serif}main{padding:35px;color:#5a2d12}" + css + "</style></head><body><main><h1>ARSITA · Pengujian Profil Pegawai</h1><p>Data sintetis, bukan akun pegawai asli.</p><span id='headerUser'>Dokter Pengujian</span></main></body></html>" });
        await evaluate("new Promise((resolve,reject)=>{const script=document.createElement('script');script.src='https://cdn.jsdelivr.net/npm/sweetalert2@11';script.onload=resolve;script.onerror=()=>reject(Error('SweetAlert fixture asset unavailable'));document.head.append(script)})");
        await evaluate(`(() => {
            window.__calls=[]; window.__storageWrites=[];
            Object.defineProperty(window,'localStorage',{value:{getItem:k=>k==='user_name'?'Dokter Pengujian':null,setItem:(k,v)=>window.__storageWrites.push([k,v])},configurable:true});
            Object.defineProperty(window,'sessionStorage',{value:{getItem:()=>null,removeItem:()=>{}},configurable:true});
            window.API_BASE='/isolated-fixture/'; window.getToken=()=> 'synthetic.jwt.token'; window.saveToken=()=>{};
            window.__profile={karyawanid:41,nama:'dr. Dokter Pengujian',nama_asli:'Dokter Pengujian',tgllahir:'1980-01-01',jeniskelamin:'L',email:'fixture@example.invalid',telpon:'',nik:'0123456789012345',nik_available:false,jabatan:'Dokter',nip:'001234',divisiid:1,status_pegawai:'PNS',tipe_pegawai_id:1,requires_sip:true,sip_available:true,sip_source:'simrs',sip_simrs_available:true,sip_simrs_message:'',sip_expected:'SIP/CONTOH/2026',sip_mirror_synced:true,nomor_sip:'SIP/CONTOH/2026',sip_berlaku_sampai:'2028-12-31',user_photo:null,photo_url:'data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#f4e6d8"/><circle cx="50" cy="38" r="18" fill="#9f6a40"/><path d="M15 100V85a35 35 0 0170 0v15" fill="#9f6a40"/></svg>')};
            window.fetch=async function(url,options={}){
                const method=options.method||'GET',upload=options.body instanceof FormData, body=upload?{photo_size:options.body.get('photo').size,photo_type:options.body.get('photo').type}:options.body?JSON.parse(options.body):null;
                window.__calls.push({url:String(url),method,body}); let data;
                if(method==='POST'&&String(url).endsWith('/upload_profile_photo')){
                    window.__profile.user_photo='a'.repeat(32)+'.jpg';data={status:true,message:'Foto profil berhasil diperbarui.',photo_url:window.__profile.photo_url,user_photo:window.__profile.user_photo};
                }else if(method==='POST'&&String(url).endsWith('/delete_profile_photo')){
                    window.__profile.user_photo=null;data={status:true,message:'Foto profil dihapus.',photo_url:window.__profile.photo_url,user_photo:null};
                }else if(method==='POST'&&String(url).endsWith('/update_simrs_sip')){
                    if(window.__failNextSip){window.__failNextSip=false;return new Response(JSON.stringify({status:false,code:'DATA_CHANGED',message:'Nomor SIP berubah. Muat ulang profil.'}),{status:409,headers:{'Content-Type':'application/json'}});}
                    window.__profile.nomor_sip=body.nomor_sip;window.__profile.sip_expected=body.nomor_sip;
                    data={status:true,message:'Nomor SIP berhasil disimpan di SIMRS dan ARSITA.',data:{nomor_sip:body.nomor_sip,sip_expected:body.nomor_sip,sip_mirror_synced:true},warning:null};
                }else{
                    if(method==='POST'){Object.assign(window.__profile,body);window.__profile.tipe_pegawai_id=Number(window.__profile.tipe_pegawai_id);}
                    data={status:true,message:'Profil berhasil diperbarui.',data:window.__profile,token:'synthetic.updated.token',options:{divisi:[{divisiid:1,namadiv:'Pelayanan'}],tipe_pegawai:[{tipe_pegawai_id:1,ket_tipe_pegawai:'Dokter'},{tipe_pegawai_id:2,ket_tipe_pegawai:'Perawat'}],status_pegawai:['PNS']}};
                }
                return new Response(JSON.stringify(data),{status:200,headers:{'Content-Type':'application/json'}});
            };
        })()`);
        await evaluate(script);
        await evaluate("window.openArsitaAccountSettings();document.getElementById('arsitaAccountEditButton').click()");
        await waitFor("document.getElementById('account-field-nik').value==='0123456789012345'&&!document.getElementById('arsitaAccountSave').disabled");
        assert.equal(await evaluate("document.getElementById('account-field-nik').type==='text'&&document.getElementById('account-field-nik').inputMode==='numeric'"), true);
        assert.equal(await evaluate("document.getElementById('account-field-nik').disabled"), false);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("account-nik-desktop.png", "account-field-nik");
        await screenshot("account-sip-desktop.png", "arsitaAccountSipSave");
        await evaluate("document.getElementById('account-field-nama').value='Nama belum disimpan';document.getElementById('account-field-nomor_sip').value='SIP/BARU/2026';document.getElementById('arsitaAccountSipSave').click()");
        await waitFor("!!document.querySelector('.swal2-container')");
        await closeAlert();
        await waitFor("window.__calls.some(c=>c.url.endsWith('/update_simrs_sip'))&&!document.getElementById('arsitaAccountSipSave').disabled");
        const sipPost = await evaluate("window.__calls.find(c=>c.url.endsWith('/update_simrs_sip'))");
        assert.deepEqual(sipPost.body, { nomor_sip: "SIP/BARU/2026", expected_sip: "SIP/CONTOH/2026" });
        assert.equal(await evaluate("document.getElementById('account-field-nama').value"), "Nama belum disimpan");
        for (const invalid of ["123", "0000000000000000"]) {
            await evaluate("document.getElementById('account-field-nik').value=" + JSON.stringify(invalid) + ";document.getElementById('account-field-nik').dispatchEvent(new Event('input'));document.getElementById('arsitaAccountSave').click()");
            await pause(100);
            assert.equal(await evaluate("window.__calls.filter(c=>c.url.endsWith('/update_profile')).length"), 0);
        }
        await evaluate("document.getElementById('account-field-nik').value='0123456789012345';document.getElementById('account-field-nik').dispatchEvent(new Event('input'));document.getElementById('arsitaAccountSave').click()");
        await waitFor("!!document.querySelector('.swal2-container')");
        assert.equal(await evaluate("Swal.getTitle().textContent"), "Profil berhasil disimpan");
        assert.equal(await evaluate("Number(getComputedStyle(document.querySelector('.swal2-container')).zIndex)>Number(getComputedStyle(document.getElementById('arsitaAccountEdit')).zIndex)"), true);
        await pause(250);
        await screenshot("account-profile-success-desktop.png", "arsitaAccountSave");
        await closeAlert();
        await waitFor("window.__calls.some(c=>c.url.endsWith('/update_profile'))&&!document.getElementById('arsitaAccountSave').disabled");
        const generalPost = await evaluate("window.__calls.find(c=>c.url.endsWith('/update_profile'))");
        assert.equal(generalPost.body.nik, "0123456789012345");
        assert.equal(Object.hasOwn(generalPost.body, "nomor_sip"), false);
        assert.equal(Object.hasOwn(generalPost.body, "expected_sip"), false);
        await send("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"), true);
        await screenshot("account-nik-mobile.png", "account-field-nik");
        await screenshot("account-sip-mobile.png", "arsitaAccountSipSave");
        assert.equal(await evaluate("(()=>{const r=document.getElementById('arsitaAccountSipSave').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&r.bottom<=innerHeight})()"), true);
        await evaluate("window.__failNextSip=true;document.getElementById('arsitaAccountSipSave').click()");
        await waitFor("!!document.querySelector('.swal2-container')");
        await closeAlert();
        await waitFor("document.getElementById('arsitaAccountSipSave').disabled&&!document.getElementById('arsitaAccountSipReload').hidden");
        await evaluate("document.getElementById('arsitaAccountSipReload').click()");
        await waitFor("!document.getElementById('arsitaAccountSipSave').disabled");
        await evaluate("(async()=>{const canvas=document.createElement('canvas');canvas.width=400;canvas.height=400;const ctx=canvas.getContext('2d');ctx.fillStyle='#b47742';ctx.fillRect(0,0,400,400);const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg'));const file=new File([blob],'synthetic-photo.jpg',{type:'image/jpeg'});const files=new DataTransfer();files.items.add(file);const input=document.querySelector('.arsita-account-photo-input');input.files=files.files;input.dispatchEvent(new Event('change'));})()");
        await waitFor("!document.getElementById('arsitaPhotoCrop').hidden");
        await evaluate("document.querySelector('.arsita-photo-crop-footer button').click()");
        await waitFor("!!document.querySelector('.swal2-container')&&Swal.getTitle().textContent==='Foto profil diperbarui'");
        assert.equal(await evaluate("Swal.getTitle().textContent"), "Foto profil diperbarui");
        const upload = await evaluate("window.__calls.find(call=>call.url.endsWith('/upload_profile_photo'))");
        assert.equal(upload.body.photo_type, "image/jpeg"); assert.ok(upload.body.photo_size <= 204800);
        await pause(250); await screenshot("account-photo-success-mobile.png", "arsitaAccountSave");
        await closeAlert();
        await waitFor("!document.querySelector('.arsita-account-photo-remove').disabled");
        await evaluate("document.querySelector('.arsita-account-photo-remove').click()");
        await waitFor("!!document.querySelector('.swal2-container')");
        assert.equal(await evaluate("Swal.getTitle().textContent"), "Foto profil dihapus");
        await closeAlert();
        await waitFor("!document.getElementById('arsitaAccountSave').disabled");
        assert.equal(await evaluate("window.__storageWrites.some(([k,v])=>k==='nik'||String(v).includes('0123456789012345'))"), false);
        assert.deepEqual(exceptions, []); assert.equal(externalRequests.every(url=>url.startsWith('https://cdn.jsdelivr.net/npm/sweetalert2@11')), true);
        console.log(JSON.stringify({ passed: true, actual_account_assets: true, desktop: true, mobile: true,
            native_nik_validation: true, separate_sip_save: true, source_version_bound: true, stale_requires_reload: true,
            nik_self_edit: true, profile_sweetalert: true, photo_upload_sweetalert: true, photo_delete_sweetalert: true,
            writes_mocked: true, external_api_requests: 0, console_exceptions: 0 }));
    } finally {
        try { await send("Browser.close"); } catch (error) { /* Browser already closed. */ }
        ws.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
