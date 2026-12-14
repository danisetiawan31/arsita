"use strict";
// Chrome CDP test. Application POST requests are mocked; no real login/DB writes.
const assert=require("node:assert/strict"),fs=require("node:fs"),path=require("node:path");
const port=Number(process.argv[2]||19337),pause=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{
 const target=await(await fetch("http://127.0.0.1:"+port+"/json/new?about:blank",{method:"PUT"})).json();
 const ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject;});
 const pending=new Map();let serial=0;const exceptions=[];
 ws.onmessage=e=>{const msg=JSON.parse(e.data);if(msg.id){const p=pending.get(msg.id);if(p){pending.delete(msg.id);msg.error?p.reject(msg.error):p.resolve(msg.result);}}else if(msg.method==="Runtime.exceptionThrown")exceptions.push(msg.params.exceptionDetails.text);};
 function send(method,params={}){const id=++serial;return new Promise((resolve,reject)=>{pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const result=await send("Runtime.evaluate",{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
 try{
  await send("Runtime.enable");await send("Page.enable");await send("Emulation.setDeviceMetricsOverride",{width:1920,height:1080,deviceScaleFactor:1,mobile:false});
  await send("Page.navigate",{url:"http://192.168.1.2/nsimrs_dev/index.php"});
  for(let i=0;i<80;i++){if(await evaluate("document.readyState==='complete' && !!document.getElementById('simrs-doctor-switch')"))break;await pause(150);}
  const base=await evaluate("({url:location.href,panel:getComputedStyle(document.getElementById('simrs-doctor-panel')).display,fields:document.getElementById('simrs-account-fields').hidden})");
  assert.equal(base.panel,"none");assert.equal(base.fields,false);
  const mock=[
   'window.__ssoState="waiting";window.__ssoCalls=[];window.__originalFetch=window.fetch;',
   'window.fetch=async function(url,init){',
   'if(init&&init.method==="POST"){',
   'const action=new URLSearchParams(init.body).get("arsita_sso_action");window.__ssoCalls.push(action);',
   'const now=Math.floor(Date.now()/1000);',
   'const data=action==="cancel"?{state:"cancelled"}:{state:window.__ssoState,server_time:now,expires_at:now+23,session_expires_at:now+600};',
   'if(data.state==="waiting"&&(action==="start"||action==="create"))data.matrix=Array(21).fill("101010101010101010101");',
   'return new Response(JSON.stringify({status:"success",data}),{status:200,headers:{"Content-Type":"application/json"}});',
   '}return window.__originalFetch.apply(this,arguments);};',
   'document.getElementById("simrs-doctor-switch").click();'
  ].join("\n");
  await evaluate(mock);await pause(150);
  const qr=await evaluate("(()=>{const p=document.getElementById('simrs-doctor-panel'),c=document.getElementById('sso-qr'),r=c.getBoundingClientRect(),pr=p.getBoundingClientRect();return {url:location.href,heading:document.getElementById('simrs-login-heading').textContent,fields:document.getElementById('simrs-account-fields').hidden,canvas:c.hidden,width:r.width,inside:r.left>=pr.left&&r.right<=pr.right,white:c.getContext('2d').getImageData(0,0,1,1).data[0]}})()");
  assert.equal(qr.url,base.url);assert.equal(qr.heading,"Login Dokter");assert.equal(qr.fields,true);assert.equal(qr.canvas,false);assert.equal(qr.width,210);assert.equal(qr.inside,true);assert.equal(qr.white,255);
  const image=await send("Page.captureScreenshot",{format:"png",captureBeyondViewport:false});
  fs.writeFileSync(path.join(__dirname,"desktop-card-smoke.png"),Buffer.from(image.data,"base64"));
  await evaluate('window.__ssoState="claimed"');await pause(2100);
  const claimed=await evaluate("({hidden:document.getElementById('sso-qr').hidden,message:document.getElementById('sso-status').textContent,refresh:document.getElementById('sso-refresh').disabled})");
  assert.equal(claimed.hidden,true);assert.equal(claimed.refresh,true);assert.match(claimed.message,/Pilih akun/);
  await evaluate('window.__ssoState="needs_confirmation"');await pause(2100);
  assert.match(await evaluate("document.getElementById('sso-status').textContent"),/Konfirmasikan/);
  await evaluate('document.getElementById("sso-back").click()');await pause(150);
  const end=await evaluate("({hidden:document.getElementById('simrs-doctor-panel').hidden,fields:document.getElementById('simrs-account-fields').hidden,url:location.href,calls:window.__ssoCalls})");
  assert.equal(end.hidden,true);assert.equal(end.fields,false);assert.equal(end.url,base.url);assert.equal(end.calls.at(-1),"cancel");assert.deepEqual(exceptions,[]);
  console.log(JSON.stringify({passed:true,browser:"Chrome CDP",same_card:true,qr_canvas_width:qr.width,claim_and_takeover_states:true,cancel_back:true,application_posts_mocked:true,console_exceptions:exceptions.length,screenshot:"desktop-card-smoke.png"}));
 }finally{try{await send("Page.close");}catch(e){}ws.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});