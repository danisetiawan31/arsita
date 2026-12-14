"use strict";
const test = require("node:test");
const assert = require("node:assert/strict");
const { createCard } = require("//192.168.1.2/htdocs/nsimrs_dev/shared/arsita_sso_card.js");
const matrix = Array(21).fill("101010101010101010101");
const ok = data => ({status:"success",data});
const waiting = () => ok({state:"waiting",matrix,expires_at:1023,session_expires_at:1600,server_time:1000});
const flush = () => new Promise(resolve=>setImmediate(resolve));
function harness(handler) {
    const nodes = {}, calls = [], timers = [];
    for(const key of ["account","heading","open","panel","canvas","placeholder","status","timer","refresh","back"]) {
        nodes[key] = {hidden:false,disabled:false,textContent:"",setAttribute(){},addEventListener(){},
            getContext(){return {fillRect(){},fillStyle:""};}};
    }
    let time = 1000000, redirects = 0, cleared=0;
    const card = createCard({nodes,now:()=>time,request:async action=>{
        calls.push(action);return handler?handler(action):action==="cancel"?ok({state:"cancelled"}):waiting();
    },setInterval:fn=>{timers.push(fn);return timers.length;},clearInterval:()=>cleared++,onLogin:()=>redirects++});
    return {card,nodes,calls,timers,advance:seconds=>time+=seconds*1000,redirects:()=>redirects,cleared:()=>cleared};
}
test("doctor login replaces fields in the existing card",async()=>{
 const h=harness(); await h.card.openDoctor();
 assert.equal(h.nodes.account.hidden,true);assert.equal(h.nodes.panel.hidden,false);
 assert.equal(h.nodes.heading.textContent,"Login Dokter"); assert.equal(h.nodes.canvas.hidden,false);
 assert.deepEqual(h.calls,["start"]);
});
test("duplicate clicks cannot create two browser attempts",async()=>{
 let resolve; const h=harness(()=>new Promise(r=>resolve=r));
 const pending=h.card.openDoctor();await h.card.openDoctor();assert.deepEqual(h.calls,["start"]);
 resolve(waiting());await pending;
});
test("QR rotates once its server expiry arrives",async()=>{
 const h=harness(); await h.card.openDoctor();h.advance(23);h.card.tick();await flush();
 assert.deepEqual(h.calls,["start","create"]);assert.equal(h.nodes.canvas.hidden,false);
});
test("claimed QR stops rotating and waits for ARSITA choice",async()=>{
 const h=harness(action=>action==="start"?waiting():ok({state:"claimed",session_expires_at:1600}));
 await h.card.openDoctor();await h.card.poll();h.advance(30);h.card.tick();await h.card.refresh();
 assert.equal(h.nodes.canvas.hidden,true);assert.match(h.nodes.status.textContent,/Pilih akun/);
 assert.deepEqual(h.calls,["start","poll"]); assert.equal(h.redirects(),0);
});
test("needs_confirmation keeps the browser waiting",async()=>{
 const h=harness(action=>action==="start"?waiting():ok({state:"needs_confirmation"}));
 await h.card.openDoctor();await h.card.poll();assert.match(h.nodes.status.textContent,/Konfirmasikan/);
 assert.equal(h.nodes.refresh.disabled,true);assert.equal(h.redirects(),0);
});
test("approval without finalized redirect does not open SIMRS",async()=>{
 const h=harness(action=>action==="start"?waiting():ok({state:"approved"}));
 await h.card.openDoctor();await h.card.poll();assert.equal(h.redirects(),0);
});
test("completed server login redirects in the same window and stops timers",async()=>{
 const h=harness(action=>action==="start"?waiting():ok({state:"approved",redirect:"index.php"}));
 await h.card.openDoctor();await h.card.poll();assert.equal(h.redirects(),1);assert.equal(h.cleared(),2);
});
test("untrusted redirect and unsuccessful payload cannot trigger login",async()=>{
 for(const result of [ok({state:"approved",redirect:"https://invalid.example"}),{status:"error",data:{state:"approved",redirect:"index.php"}}]){
 const h=harness(action=>action==="start"?waiting():result);
 await h.card.openDoctor();await h.card.poll();assert.equal(h.redirects(),0);
 }
});
test("return to account requires acknowledged server cancellation",async()=>{
 const h=harness();await h.card.openDoctor();assert.equal(await h.card.returnToAccount(),true);
 assert.equal(h.nodes.account.hidden,false);assert.equal(h.nodes.panel.hidden,true);assert.deepEqual(h.calls,["start","cancel"]);
});
test("failed cancellation preserves doctor mode and old server request",async()=>{
 const h=harness(action=>action==="start"?waiting():{status:"error",message:"Coba lagi",data:{state:"error"}});
 await h.card.openDoctor();assert.equal(await h.card.returnToAccount(),false);
 assert.equal(h.nodes.account.hidden,true);assert.equal(h.card.getState().mode,"doctor");
});
test("setup failure can return to account without a pending DB request",async()=>{
 const h=harness(action=>action==="start"?{status:"error",message:"Belum siap",data:{state:"error"}}:ok({state:"cancelled"}));
 await h.card.openDoctor();assert.match(h.nodes.status.textContent,/Belum siap/);
 assert.equal(await h.card.returnToAccount(),true);
});
test("expired process is cancelled before a new QR attempt",async()=>{
 const h=harness();await h.card.openDoctor();h.advance(601);h.card.tick();
 assert.equal(h.card.getState().state,"expired");await h.card.refresh();
 assert.deepEqual(h.calls,["start","cancel","start"]);
});
test("resume after lost start response fetches a fresh matrix automatically",async()=>{
 let attempts=0;const h=harness(action=>action==="create"?waiting():++attempts===1?Promise.reject(new Error("timeout")):ok({state:"waiting"}));
 await h.card.openDoctor();await h.card.refresh();assert.deepEqual(h.calls,["start","start","create"]);
 assert.equal(h.nodes.canvas.hidden,false);
});
test("malformed QR data is never rendered",async()=>{
 const h=harness(()=>ok({state:"waiting",matrix:["<script>"]}));await h.card.openDoctor();
 assert.equal(h.nodes.canvas.hidden,true);assert.match(h.nodes.status.textContent,/QR belum dapat/);
});
test("stale in-flight poll cannot reopen QR after returning to account",async()=>{
 let finish;const h=harness(action=>action==="start"?waiting():action==="cancel"?ok({state:"cancelled"}):new Promise(r=>finish=r));
 await h.card.openDoctor();const pending=h.card.poll();await h.card.returnToAccount();finish(waiting());await pending;
 assert.equal(h.nodes.panel.hidden,true);assert.equal(h.card.getState().mode,"account");
});
test("finalizing cannot be cancelled from the card",async()=>{
 const h=harness(action=>action==="start"?waiting():ok({state:"finalizing"}));
 await h.card.openDoctor();await h.card.poll();assert.equal(h.nodes.back.disabled,true);
 assert.equal(await h.card.returnToAccount(),false);assert.deepEqual(h.calls,["start","poll"]);
});
