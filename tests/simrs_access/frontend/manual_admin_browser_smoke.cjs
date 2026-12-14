"use strict";
// Actual PHP admin view, synthetic rows, all feature GET/POST calls mocked.
const assert=require("node:assert/strict"),fs=require("node:fs"),path=require("node:path");
const context=JSON.parse(process.env.MANUAL_ADMIN_SMOKE_PROBE||"{}"),port=Number(process.argv[2]||19338);
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
(async()=>{
    assert.ok(context.url&&context.guard&&context.fixture);
    let target;for(let i=0;i<50;i++){try{target=await(await fetch("http://127.0.0.1:"+port+"/json/new?about:blank",{method:"PUT"})).json();break;}catch(error){if(i===49)throw error;await pause(150);}}
    const ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject;});
    let serial=0;const pending=new Map(),exceptions=[];
    ws.onmessage=event=>{const message=JSON.parse(event.data);if(message.id){const item=pending.get(message.id);if(item){pending.delete(message.id);message.error?item.reject(message.error):item.resolve(message.result);}}else if(message.method==="Runtime.exceptionThrown")exceptions.push(message.params.exceptionDetails.text);};
    function send(method,params={}){const id=++serial;return new Promise((resolve,reject)=>{pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});}
    async function evaluate(expression){const result=await send("Runtime.evaluate",{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
    async function waitFor(expression){for(let i=0;i<100;i++){if(await evaluate(expression))return;await pause(100);}throw Error("Browser state missing: "+expression);}
    async function screenshot(file){await pause(100);const shot=await send("Page.captureScreenshot",{format:"png",captureBeyondViewport:false});fs.writeFileSync(path.join(__dirname,file),Buffer.from(shot.data,"base64"));}
    try{
        await send("Page.enable");await send("Runtime.enable");await send("Network.enable");
        await send("Network.setExtraHTTPHeaders",{headers:{"X-Simrs-Probe":context.guard}});
        const mock=`window.__fixture=${JSON.stringify(context.fixture)};window.__calls=[];window.fetch=async function(url,options={}){
            window.__calls.push({url:String(url),method:options.method||'GET',body:options.body?String(options.body):''});
            if(options.method==='POST'){
                const row=window.__fixture.requests.shift();row.status='approved';row.display_status='approved';row.decided_by_name='Admin Pengujian';row.decision_note='Identitas diperiksa';window.__fixture.history.unshift(row);
                return new Response(JSON.stringify({status:true,data:{id:row.id,status:'approved'}}),{status:200,headers:{'Content-Type':'application/json'}});
            }
            return new Response(JSON.stringify({status:true,data:window.__fixture}),{status:200,headers:{'Content-Type':'application/json'}});
        };`;
        await send("Page.addScriptToEvaluateOnNewDocument",{source:mock});
        await send("Emulation.setDeviceMetricsOverride",{width:1440,height:1080,deviceScaleFactor:1,mobile:false});
        await send("Page.navigate",{url:context.url});
        await waitFor("document.readyState==='complete'&&document.querySelector('#pending button[data-action=approve]')");
        await evaluate("document.fonts.ready");
        assert.equal(await evaluate("document.fonts.check('900 14px \"Font Awesome 6 Free\"')"),true);
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"),true);
        assert.equal(await evaluate("document.querySelectorAll('#pending button i').length"),2);
        assert.equal(await evaluate("document.getElementById('summaryPending').textContent"),"1");
        await screenshot("manual-admin-desktop.png");
        await evaluate("document.querySelector('#pending button[data-action=approve]').click()");
        await waitFor("!document.getElementById('decisionOverlay').hidden");
        assert.equal(await evaluate("document.getElementById('identityConfirmed').required"),true);
        assert.equal(await evaluate("document.getElementById('doctorSessionNotice').hidden"),false);
        assert.equal(await evaluate("document.getElementById('takeoverConfirmed')===null"),true);
        assert.equal(await evaluate("document.querySelectorAll('#submitDecision i').length"),1);
        await screenshot("manual-admin-dialog-desktop.png");
        await send("Emulation.setDeviceMetricsOverride",{width:390,height:844,deviceScaleFactor:1,mobile:true});
        assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"),true);
        await screenshot("manual-admin-dialog-mobile.png");
        await evaluate("document.getElementById('dialogClose').click()");
        await waitFor("document.getElementById('decisionOverlay').hidden");
        await screenshot("manual-admin-mobile.png");
        await evaluate("document.getElementById('historySearch').value='operasi';document.getElementById('historySearch').dispatchEvent(new Event('input'))");
        assert.equal(await evaluate("document.querySelectorAll('#history tr').length"),1);
        assert.equal(await evaluate("document.getElementById('history').textContent.includes('Kamar Operasi')"),true);
        assert.equal(await evaluate("window.__calls.length"),0);
        await evaluate("document.getElementById('historySearch').value='';document.getElementById('historySearch').dispatchEvent(new Event('input'));document.querySelector('#pending button[data-action=approve]').click();document.getElementById('decisionNote').value='Identitas diperiksa';document.getElementById('identityConfirmed').checked=true;document.getElementById('decisionForm').requestSubmit()");
        await waitFor("document.getElementById('decisionOverlay').hidden&&window.__calls.length>=2");
        const calls=await evaluate("window.__calls");const payload=new URLSearchParams(calls[0].body);
        assert.equal(calls[0].method,"POST");assert.equal(calls[1].method,"GET");
        assert.deepEqual([...payload.keys()].sort(),["csrf_token","decision","decision_note","identity_confirmed","request_id"]);
        assert.equal(payload.has("expected_session_id"),false);assert.equal(payload.has("takeover_confirmed"),false);
        assert.equal(await evaluate("document.getElementById('takeoverConfirmed')===null"),true);
        assert.equal(payload.get("identity_confirmed"),"1");assert.equal(payload.get("request_id"),"301");
        assert.equal(await evaluate("document.getElementById('summaryPending').textContent"),"0");
        assert.equal(await evaluate("document.getElementById('notice').classList.contains('success')"),true);
        assert.deepEqual(exceptions,[]);
        console.log(JSON.stringify({passed:true,rendered_view:"actual PHP7.4 view",desktop:true,mobile:true,icons:true,decision_dialog:true,local_history_search:true,authorization_payload_preserved:true,all_feature_requests_mocked:true,console_exceptions:0}));
    }finally{try{await send("Browser.close");}catch(error){}ws.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
