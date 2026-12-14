"use strict";
// Browser smoke: protected synthetic PHP view; all feature fetches are mocked.
// Never authenticates an admin or calls the real verification write endpoint.
const assert=require("node:assert/strict"),fs=require("node:fs"),path=require("node:path");
const context=JSON.parse(process.env.VERIFICATION_SMOKE_PROBE||"{}");
const port=Number(process.argv[2]||19337),pause=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{
 assert.ok(context.url&&context.guard&&context.fixture,"Protected synthetic view fixture required");
 let target;
 for(let attempt=0;attempt<50;attempt++){
  try{target=await(await fetch("http://127.0.0.1:"+port+"/json/new?about:blank",{method:"PUT"})).json();break;}
  catch(error){if(attempt===49)throw error;await pause(200);}
 }
 const ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject;});
 let serial=0;const pending=new Map(),exceptions=[];
 ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){pending.delete(m.id);m.error?p.reject(m.error):p.resolve(m.result);}}else if(m.method==="Runtime.exceptionThrown")exceptions.push(m.params.exceptionDetails.text);};
 function send(method,params={}){const id=++serial;return new Promise((resolve,reject)=>{pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await send("Runtime.evaluate",{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function loaded(){for(let i=0;i<60;i++){if(await evaluate("document.readyState==='complete'&&!!document.getElementById('doctorRows')&&document.getElementById('doctorRows').children.length>0"))return;await pause(150);}throw Error("Fixture did not load");}
 async function screenshot(filename){const r=await send("Page.captureScreenshot",{format:"png",captureBeyondViewport:false});fs.writeFileSync(path.join(__dirname,filename),Buffer.from(r.data,"base64"));}
 try{
  await send("Page.enable");await send("Runtime.enable");await send("Network.enable");
  await send("Network.setExtraHTTPHeaders",{headers:{"X-Simrs-Probe":context.guard}});
  const mock=[
   "window.__fixture="+JSON.stringify(context.fixture)+";window.__featureCalls=[];",
   "window.fetch=async function(url,options){const method=options&&options.method||'GET';",
   "window.__featureCalls.push({method,url:String(url),body:options&&options.body?String(options.body):''});",
   "if(method==='POST'&&String(url).endsWith('/policy')){const values=new URLSearchParams(options.body);const row=window.__fixture.rows.find(r=>String(r.karyawan_id)===values.get('karyawan_id'));row.qr_required=values.get('qr_required')==='yes';row.policy_version=row.qr_required?'required':'bypass';return new Response(JSON.stringify({status:true,message:'Pengaturan kewajiban QR berhasil disimpan.',data:{status:'updated',item:row}}),{status:200,headers:{'Content-Type':'application/json'}});}",
   "if(method==='POST'){window.__fixture.rows[0].can_verify=false;window.__fixture.rows[0].status='already_mapped';window.__fixture.rows[0].status_label='Sudah terhubung';window.__fixture.rows[0].pegawai_id_simrs=201;window.__fixture.summary.mapped=2;window.__fixture.summary.unmapped=2;",
   "return new Response(JSON.stringify({status:true,message:'Akun dokter berhasil diverifikasi.',data:{status:'verified',item:window.__fixture.rows[0]}}),{status:200,headers:{'Content-Type':'application/json'}});}",
   "return new Response(JSON.stringify({status:true,message:'Data',data:window.__fixture}),{status:200,headers:{'Content-Type':'application/json'}});};"
  ].join("\n");
  await send("Page.addScriptToEvaluateOnNewDocument",{source:mock});
  await send("Emulation.setDeviceMetricsOverride",{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await send("Page.navigate",{url:context.url});await loaded();
  await evaluate("document.fonts.ready");
  assert.equal(await evaluate("document.fonts.check('900 14px \"Font Awesome 6 Free\"')"),true);
  assert.equal(await evaluate("document.getElementById('doctorRows').children.length"),4);
  assert.equal(await evaluate("document.querySelectorAll('#doctorRows button[data-action=verify]:not(:disabled)').length"),1);
  assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"),true);
  assert.equal(await evaluate("document.body.textContent.includes('012345678901234567')"),false);
  await screenshot("account_verification-desktop.png");
  await evaluate("document.querySelector('#doctorRows button[data-action=verify]').click()");
  assert.equal(await evaluate("document.getElementById('verifyOverlay').hidden"),false);
  await evaluate("document.getElementById('verifyForm').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))");
  await pause(150);
  const calls=await evaluate("window.__featureCalls");
  assert.equal(calls[0].method,"POST");const body=new URLSearchParams(calls[0].body);
  assert.deepEqual([...body.keys()].sort(),["csrf_token","karyawan_id"]);assert.equal(body.get("karyawan_id"),"101");
  assert.equal(calls[1].method,"GET");assert.match(await evaluate("document.getElementById('notice').textContent"),/berhasil/);
  assert.equal(await evaluate("document.querySelectorAll('#doctorRows button[data-action=verify]:not(:disabled)').length"),0);
  await evaluate("document.querySelector('#doctorRows button[data-action=policy]').click()");
  assert.equal(await evaluate("document.getElementById('policyOverlay').hidden"),false);
  await screenshot("account-verification-policy-desktop.png");
  await evaluate("document.getElementById('policyChoice').value='no';document.getElementById('policyChoice').dispatchEvent(new Event('change'))");
  assert.equal(await evaluate("document.getElementById('savePolicy').disabled"),false);
  await evaluate("document.getElementById('policyForm').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))");
  await pause(150);
  const policyCalls=await evaluate("window.__featureCalls");
  const policyBody=new URLSearchParams(policyCalls[2].body);
  assert.deepEqual([...policyBody.keys()].sort(),["csrf_token","expected_policy","karyawan_id","qr_required"]);
  assert.equal(policyBody.get("qr_required"),"no");assert.equal(policyBody.get("expected_policy"),"required");
  assert.equal(await evaluate("document.querySelector('#doctorRows .policy-label').textContent"),"Tidak — tanpa scan QR");
  assert.equal(await evaluate("document.getElementById('policyOverlay').hidden"),true);
  await send("Emulation.setDeviceMetricsOverride",{width:390,height:844,deviceScaleFactor:1,mobile:true});
  await screenshot("account_verification-mobile.png");
  assert.equal(await evaluate("document.documentElement.scrollWidth<=innerWidth"),true);
  await send("Page.navigate",{url:context.url+"?missing=1"});await loaded();
  assert.equal(await evaluate("document.getElementById('schemaNotice').hidden"),false);
  assert.equal(await evaluate("document.querySelectorAll('#doctorRows button[data-action=verify]:not(:disabled)').length"),0);
  assert.deepEqual(exceptions,[]);
  console.log(JSON.stringify({passed:true,rendered_view:"actual PHP 7.4 template with synthetic data",desktop:true,mobile:true,masked_nik:true,post_identity_fields_only:true,policy_ui_and_payload:true,write_requests_mocked:true,missing_schema_disabled:true,console_exceptions:exceptions.length}));
 }finally{try{await send("Page.close");}catch(e){}ws.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
