import test from 'node:test';import assert from 'node:assert/strict';
import {modules,prepareOperation,nextOperation} from '../../resources/js/sync/protocol.js';
import {applyAccess,assetPolicy,quarantineCodec,resumeAuthorized,recoverArchives} from '../../resources/js/sync/collaboration.js';
import {assembleSnapshot} from '../../resources/js/sync/snapshot.js';
import {sameDownloadState} from '../../resources/js/sync/idle-delta.js';
const id=n=>`${String(n).padStart(8,'0')}-1111-4111-8111-111111111111`;
const farm=id(1),other=id(2),animal=id(3),operation=id(4),profile=id(5);
const valid=()=>({...Object.fromEntries(Object.keys(modules).map(m=>[m,[]])),fincas:[farm],animales:[animal],perfil:[profile]});
const delta=()=>({account_id:7,access:{version:1,revision:2,fingerprint:'a'.repeat(64),farms:[farm]},valid:valid()});
const queue=()=>({operation_uuid:operation,record_uuid:animal,module:'animales',type:'update',base_version:1,before:{finca_uuid:other,nombre:'Privado anterior'},data:{finca_uuid:other,nombre:'Borrador privado'},dependsOn:[],status:'pending',started:false});
const state=()=>({base:{...Object.fromEntries(Object.keys(modules).map(m=>[m,{}])),fincas:{[farm]:{nombre:'Permitida'},[other]:{nombre:'Privada'}},animales:{[animal]:{finca_uuid:other}}},queue:[queue()],archive:[{draft:{nombre:'Archivo privado'}}],pages:{'/animal':'HTML privado'},references:{potreros:[]},profile:{account_role:'veterinario'}});
const codec=async()=>quarantineCodec(await crypto.subtle.generateKey({name:'AES-GCM',length:256},false,['encrypt','decrypt']),'7','generation');
test('a complete manifest is checked before mutating or discarding any draft',async()=>{
 const c=await codec();for(const change of [{account_id:8},{access:{...delta().access,farms:[other]}},{valid:{...valid(),salud:['bad']}}]){const s=state(),before=structuredClone(s);await assert.rejects(()=>applyAccess(s,{...delta(),...change},7,c),{code:'BOVI_ACCESS_INVALID'});assert.deepEqual(s,before);}
});
test('revocation quarantines exact wire and descendants; explicit regrant resume preserves UUID',async()=>{
 const c=await codec(),s=state();const wire=prepareOperation(s.queue[0]).wire;
 s.queue.push({...queue(),operation_uuid:id(6),record_uuid:id(7),type:'create',data:{finca_uuid:farm,nombre:'Dependiente'},dependsOn:[operation]});
 const d=delta();d.valid.animales=[];await applyAccess(s,d,7,c);
 assert.equal(s.queue.length,2);assert.ok(s.queue.every(op=>op.status==='blocked'));assert.equal(nextOperation(s),undefined);assert.equal(JSON.stringify(s).includes('Borrador privado'),false);assert.deepEqual(s.pages,{});assert.equal(Object.keys(s.base.animales).length,0);assert.ok(s.base.fincas[farm]);assert.equal(s.base.fincas[other],undefined);
 assert.equal(await resumeAuthorized(s,c),0);
 const grant=delta();grant.access={...grant.access,revision:3,farms:[farm,other]};grant.valid.fincas=[farm,other];await applyAccess(s,grant,7,c);assert.equal(s.queue[0].status,'blocked');s.accessReset=true;assert.equal(await resumeAuthorized(s,c),0);s.accessReset=false;assert.equal(await resumeAuthorized(s,c),2);assert.deepEqual(s.queue[0].wire,wire);assert.equal(s.queue[0].operation_uuid,operation);assert.deepEqual(nextOperation(s).wire,wire);
});
test('new animals in an assigned farm and profile edits remain available; finca writes are blocked',async()=>{
 const s=state(),c=await codec();s.queue=[{...queue(),record_uuid:id(9),type:'create',data:{finca_uuid:farm,nombre:'Cría local'}}];s.queue.push({...s.queue[0],operation_uuid:id(10),type:'update',dependsOn:[operation],data:{...s.queue[0].data,photo_uuid:id(11)}});s.queue.push({...queue(),operation_uuid:id(12),module:'perfil',record_uuid:profile,data:{name:'Nombre propio'}});s.queue.push({...queue(),operation_uuid:id(13),module:'fincas',record_uuid:farm});await applyAccess(s,delta(),7,c);assert.deepEqual(s.queue.map(op=>op.status),['pending','pending','pending','blocked']);assert.ok(assetPolicy(s).assetAnimals.includes(id(9)));
});
test('quarantine authentication binds account, generation and operation; no raw file in domain wire',async()=>{
 const key=await crypto.subtle.generateKey({name:'AES-GCM',length:256},false,['encrypt','decrypt']),c=quarantineCodec(key,'7','g'),value=await c.seal(operation,queue());
 for(const otherCodec of [quarantineCodec(key,'8','g'),quarantineCodec(key,'7','changed')])await assert.rejects(()=>otherCodec.read(operation,value));await assert.rejects(()=>c.read(id(20),value));assert.deepEqual(await c.read(operation,JSON.parse(JSON.stringify(value))),queue());
});
test('chunk assembly preserves the multiple-owner access manifest, without changing old catalogs',async()=>{
 async function assemble(collaboration){const bytes=new TextEncoder().encode(JSON.stringify({records:[],references:{},...(collaboration?{collaboration}:{})}));const sha256=Buffer.from(await crypto.subtle.digest('SHA-256',bytes)).toString('hex');return assembleSnapshot({account_id:7,snapshot_uuid:id(40),format:'catalog-chunks-v1',parts:1,part:1,total_records:0,total_bytes:bytes.length,sha256,complete:true,next_page:null,cursor:'opaque',chunk:Buffer.from(bytes).toString('base64')},()=>assert.fail('No extra page'),7);}
 assert.deepEqual((await assemble({access:delta().access})).access,delta().access);assert.equal('access'in await assemble(),false);
});
test('an access-only revision is never discarded as an idle incremental response',()=>{
 const d={...delta(),cursor:'opaque',has_more:false,changes:[],references:{potreros:[],tipos:{},razas:{}}};const s={base:Object.fromEntries(Object.entries(d.valid).map(([module,ids])=>[module,Object.fromEntries(ids.map(id=>[id,{}]))])),references:d.references,access:structuredClone(d.access)};
 assert.equal(sameDownloadState(s,d,7),true);d.access.revision++;assert.equal(sameDownloadState(s,d,7),false);
});

test('archived comparisons return only after every original operation is authorized',async()=>{
 const c=await codec(),s=state();s.archive=[{operations:[queue()],draft:{nombre:'Privado'},remote:null,decision:'remote'}];
 await applyAccess(s,delta(),7,c);assert.equal(await recoverArchives(s,c),0);assert.equal(s.archive.length,0);
 const d=delta();d.access={...d.access,revision:3,farms:[farm,other]};d.valid.fincas=[farm,other];await applyAccess(s,d,7,c);
 s.accessReset=true;assert.equal(await recoverArchives(s,c),0);s.accessReset=false;
 assert.equal(await recoverArchives(s,c),1);assert.equal(s.archive[0].draft.nombre,'Privado');assert.equal(Object.keys(s.quarantinedArchives).length,0);
 assert.equal(await recoverArchives(s,c),0);
});

test('record withdrawal retires mixed HTML and comparisons even with an unchanged farm manifest',async()=>{
 const c=await codec(),s=state(),d=delta();s.access=structuredClone(d.access);s.queue=[];delete s.base.fincas[other];s.base.animales[animal].finca_uuid=farm;
 s.archive=[{operations:[{...queue(),data:{finca_uuid:farm},before:{finca_uuid:farm}}],draft:{nombre:'Retirado'},decision:'remote'}];d.valid.animales=[];
 assert.equal(await applyAccess(s,d,7,c),true);assert.deepEqual(s.pages,{});assert.equal(s.archive.length,0);assert.equal(await recoverArchives(s,c),0);
 const restored=delta();await applyAccess(s,restored,7,c);assert.equal(await recoverArchives(s,c),1);assert.equal(s.archive[0].draft.nombre,'Retirado');
});
