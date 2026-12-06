import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
const listeners={},shown=[],opened=[],values=new Map();let state={accountId:'1',pendingLogout:false};
const cache={match:async path=>{const value=values.get(typeof path==='string'?path:new URL(path.url).pathname);return value===undefined?undefined:new Response(value);},put:async(k,r)=>values.set(k,await r.text()),keys:async()=>[...values.keys()].map(k=>({url:'https://bovi.example.test'+k})),delete:async k=>values.delete(new URL(k.url).pathname)};
const context={URL,Response,Date,Promise,caches:{open:async()=>cache},self:{location:{origin:'https://bovi.example.test'},BoviOfflineStore:{security:async()=>state},addEventListener:(type,fn)=>listeners[type]=fn,registration:{showNotification:async(title,options)=>shown.push({title,options}),getNotifications:async()=>shown.map(n=>({data:n.options.data,close(){n.closed=true;}}))},clients:{matchAll:async()=>[],openWindow:async url=>opened.push(url)}}};vm.runInNewContext(fs.readFileSync('public/push-worker.js','utf8'),context);
const id='11111111-1111-4111-8111-111111111111',payload={id,account_id:'1',title:'BoviSoft',body:'Aviso ficticio',url:'/calendario/7'};
async function push(p){let work;listeners.push({data:{json:()=>p},waitUntil:p=>work=p});await work;}
await Promise.all([push(payload),push(payload)]);assert.equal(shown.length,1);assert.equal(shown[0].options.tag,'bovisoft-'+id);
state={accountId:'2',pendingLogout:false};await push({...payload,id:'22222222-2222-4222-8222-222222222222'});assert.equal(shown.length,1);
let isolated;listeners.message({data:{type:'BOVI_PUSH_ACCOUNT_CHANGED'},waitUntil:p=>isolated=p});await isolated;assert.equal(shown[0].closed,true);
state={accountId:'1',pendingLogout:true};await push({...payload,id:'33333333-3333-4333-8333-333333333333'});assert.equal(shown.length,1);
async function click(data){let work;listeners.notificationclick({notification:{data,close(){}},waitUntil:p=>work=p});await work;}
await click({account_id:'1',url:'/calendario/7'});assert.equal(opened.at(-1),'https://bovi.example.test/dashboard');state={accountId:'1',pendingLogout:false};await click({account_id:'1',url:'//evil.example.test/secret'});assert.equal(opened.at(-1),'https://bovi.example.test/dashboard');await click({account_id:'1',url:'/reproduccion/9'});assert.equal(opened.at(-1),'https://bovi.example.test/reproduccion/9');
assert.equal([...values.values()].every(value=>/^\d+$/.test(value)),true);
const match=cache.match;cache.match=async key=>{state={accountId:'2',pendingLogout:false};return match(key);};state={accountId:'1',pendingLogout:false};await push({...payload,id:'44444444-4444-4444-8444-444444444444'});assert.equal(shown.length,1);cache.match=match;
const getNotifications=context.self.registration.getNotifications;delete context.self.registration.getNotifications;await context.self.BoviPushNotifications.isolate();context.self.registration.getNotifications=getNotifications;
console.log('PASS Service Worker: aviso único, cuenta activa, cierre offline, enlaces seguros y recibos sin contenido sensible.');
