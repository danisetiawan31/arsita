'use strict';
// Real protected report templates. Every report request is mocked; no real login, API writes or downloads.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
function fixtures(){
 const base=require('./doctor_attendance_browser_smoke.cjs').fixtures(),daily=base.daily,monthly=base.monthly;
 const row=daily.rows[0],date='2026-10-25';
 row.days[date].attendance_method_status='qr';row.days[date].qr_session_count=4;row.days[date].assistance_day_number=null;row.days[date].tolerance_used=false;
 row.days['2026-10-26']={...row.days[date],date:'2026-10-26',first_login_at:'2026-10-26 07:20:00',departure_at:'2026-10-26 16:00:00',session_count:3,qr_session_count:0,manual_session_count:3,tolerance_used:true,attendance_method_status:'manual_within',assistance_day_number:7};
 row.days['2026-10-27']={...row.days['2026-10-26'],date:'2026-10-27',first_login_at:'2026-10-27 07:25:00',departure_at:'2026-10-27 16:10:00',attendance_method_status:'manual_over',assistance_day_number:8};
 Object.assign(row,{attendance_days:3,total_sessions:11,qr_days:1,tolerance_days:1,violation_days:1});
 Object.assign(row.tolerance,{used_days:8,remaining_days:0,usage_percent:100,violation_days:1,over_limit_days:1,manual_allowed:true});
 Object.assign(daily.rows[1],{qr_days:0,tolerance_days:0,violation_days:0});
 Object.assign(daily.rows[1].days[date],{attendance_method_status:'password',password_session_count:1,qr_session_count:0,manual_session_count:0});
 daily.filters.date_from=date;daily.filters.date_to='2026-10-27';
 daily.summary.attendance_days=4;daily.summary.total_sessions=12;
 monthly.rows=JSON.parse(JSON.stringify(daily.rows));
 base.detail.attendance=row.days[date];
 return base;
}
module.exports={fixtures};
async function run(){
 const context=JSON.parse(process.env.DOCTOR_ATTENDANCE_SMOKE_PROBE||'{}'),data={...fixtures(),daily:context.daily||fixtures().daily,monthly:context.monthly||fixtures().monthly,detail:context.detail||fixtures().detail};
 assert.ok(context.url_daily&&context.url_monthly&&context.guard,'Protected synthetic report URLs required');
 const port=Number(process.argv[2]||19345),pause=ms=>new Promise(r=>setTimeout(r,ms));
 const target=await(await fetch('http://127.0.0.1:'+port+'/json/new?about:blank',{method:'PUT'})).json(),ws=new WebSocket(target.webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject;});
 let serial=0;const pending=new Map(),exceptions=[],blocked=[];
 ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){pending.delete(m.id);m.error?p.reject(m.error):p.resolve(m.result);}}else if(m.method==='Runtime.exceptionThrown')exceptions.push(m.params.exceptionDetails.text);else if(m.method==='Fetch.requestPaused'){
  const r=m.params,url=new URL(r.request.url);if(r.request.method!=='GET'||url.pathname.includes('/index.php/api/')){blocked.push(url.pathname);void send('Fetch.fulfillRequest',{requestId:r.requestId,responseCode:403,body:''});}
  else{const headers=Object.entries(r.request.headers).map(([name,value])=>({name,value:String(value)}));if(url.origin===new URL(context.url_daily).origin)headers.push({name:'X-Simrs-Probe',value:context.guard});void send('Fetch.continueRequest',{requestId:r.requestId,headers});}
 }};
 function send(method,params={}){const id=++serial;return new Promise((resolve,reject)=>{pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function until(expr){for(let i=0;i<100;i++){if(await evaluate(expr))return;await pause(100);}throw Error('Browser condition timed out: '+expr);}
 async function screenshot(name){const r=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(__dirname,name),Buffer.from(r.data,'base64'));}
 function install(fixture,loginTarget){
  window.__softCalls=[];window.__softDownloads=[];window.__softAuth=false;
  HTMLAnchorElement.prototype.click=function(){if(this.download)window.__softDownloads.push(this.download);};
  window.fetch=async(url,options={})=>{
   const u=new URL(url,location.href);window.__softCalls.push({url:String(url),method:options.method||'GET'});if((options.method||'GET')!=='GET')throw Error('No mutation allowed');
   if(window.__softAuth)return new Response(JSON.stringify({status:false,code:'AUTH_REQUIRED',data:{login_url:loginTarget}}),{status:401,headers:{'Content-Type':'application/json'}});
   if(u.pathname.endsWith('/export_excel'))return new Response(new Uint8Array([80,75,3,4,0,0]),{status:200,headers:{'Content-Type':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}});
   const detail=u.pathname.endsWith('/detail'),result=JSON.parse(JSON.stringify(detail?fixture.detail:(u.searchParams.get('mode')==='bulanan'?fixture.monthly:fixture.daily)));
   if(!detail)result.filters={...result.filters,...Object.fromEntries(u.searchParams)};
   return new Response(JSON.stringify({status:true,data:result}),{status:200,headers:{'Content-Type':'application/json'}});
  };
 }
 try{
  await send('Page.enable');await send('Runtime.enable');await send('Network.enable');await send('Fetch.enable',{patterns:[{urlPattern:'*'}]});
  const loginTarget=context.url_daily+(context.url_daily.includes('?')?'&':'?')+'auth_fixture=1';
  await send('Page.addScriptToEvaluateOnNewDocument',{source:'('+install.toString()+')('+JSON.stringify(data)+','+JSON.stringify(loginTarget)+');'});
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
  await send('Page.navigate',{url:context.url_daily});await until("document.readyState==='complete'&&document.querySelector('#attendanceRows .access-manual-over')");
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true);
  assert.equal(await evaluate("document.getElementById('periodInput').value"),'2026-10-25');assert.equal(await evaluate("document.getElementById('periodToInput').value"),'2026-10-27');
  assert.equal(await evaluate("document.querySelectorAll('#attendanceRows tr').length"),5);
  assert.equal(await evaluate("document.querySelectorAll('#attendanceRows .access-qr').length"),1);
  assert.equal(await evaluate("document.querySelectorAll('#attendanceRows .access-manual-within').length"),1);
  assert.equal(await evaluate("document.querySelectorAll('#attendanceRows .access-manual-over').length"),1);
  assert.equal(await evaluate("document.querySelectorAll('#attendanceRows .access-direct').length"),1);
  assert.ok((await evaluate("document.getElementById('periodLabel').textContent")).includes('25 Oktober 2026 – 27 Oktober 2026'));
  assert.equal(await evaluate("document.querySelectorAll('#attendanceRows img,#attendanceRows script').length"),0);
  assert.ok(!(await evaluate("document.body.textContent")).includes('SECRET_SHOULD_NOT_RENDER'));
  await screenshot('doctor-assistance-daily-desktop.png');
  await evaluate("document.getElementById('filterForm').requestSubmit()");await until("document.getElementById('loadingState').hidden");
  let q=new URL((await evaluate('window.__softCalls')).at(-1).url).searchParams;assert.equal(q.get('date_from'),'2026-10-25');assert.equal(q.get('date_to'),'2026-10-27');
  await evaluate("document.getElementById('exportButton').click()");await until('window.__softDownloads.length===1');
  q=new URL((await evaluate('window.__softCalls')).at(-1).url).searchParams;assert.equal(q.get('date_to'),'2026-10-27');assert.equal(q.has('page'),false);
  assert.equal(await evaluate('window.__softDownloads[0]'),'Absensi_Dokter_harian_2026-10-25_sd_2026-10-27.xlsx');
  await evaluate("document.querySelector('#attendanceRows button').click()");await until("!document.getElementById('detailOverlay').hidden&&document.getElementById('detailRows').children.length>0");
  assert.ok((await evaluate("document.getElementById('detailRows').textContent")).includes('Bantuan petugas'));
  await evaluate("document.getElementById('detailDone').click()");
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true);await screenshot('doctor-assistance-daily-mobile.png');
  await send('Page.navigate',{url:context.url_monthly});await until("document.readyState==='complete'&&document.querySelector('#attendanceRows .access-manual-over')");
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true);
  const colors=await evaluate("['access-qr','access-manual-within','access-manual-over'].map(c=>getComputedStyle(document.querySelector('#attendanceRows .'+c)).color)");
  assert.equal(new Set(colors).size,3);
  assert.equal(await evaluate("document.querySelector('#attendanceRows .access-qr .day-ordinal')===null"),true);
  assert.equal(await evaluate("document.querySelector('#attendanceRows .access-manual-within .day-ordinal').textContent"),'7');
  assert.equal(await evaluate("document.querySelector('#attendanceRows .access-manual-over .day-ordinal').textContent"),'8');
  assert.match(await evaluate("document.querySelector('#attendanceRows .tolerance-column').textContent"),/Pelanggaran 1 hari/);
  assert.equal(await evaluate("getComputedStyle(document.querySelector('.doctor-column')).position"),'sticky');
  await evaluate("document.querySelector('.results-panel').scrollIntoView({block:'start'})");await screenshot('doctor-assistance-monthly-mobile.png');
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});await evaluate('scrollTo(0,0)');await screenshot('doctor-assistance-monthly-desktop.png');
  await evaluate("window.__softAuth=true;document.getElementById('refreshButton').click()");await until("new URL(location.href).searchParams.get('auth_fixture')==='1'&&document.readyState==='complete'");
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true);
  assert.deepEqual(blocked,[]);assert.deepEqual(exceptions,[]);
  console.log(JSON.stringify({passed:true,actual_php_view:true,three_colors:true,qr_wins_same_day:true,daily_range:true,excel_applied_range:true,manual_violation_login_unblocked:true,detail:true,desktop_mobile_no_overflow:true,auth_redirect_same_origin:true,actual_employee_writes:false,real_downloads:false,console_exceptions:0}));
 }finally{try{await send('Page.close');}catch(error){}ws.close();}
}
if(require.main===module)run().catch(e=>{console.error(e);process.exitCode=1;});

