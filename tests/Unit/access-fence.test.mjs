import test from 'node:test';import assert from 'node:assert/strict';import {File} from 'node:buffer';
import {accessFence} from '../../resources/js/sync/access-fence.js';import {sealDraft,readDraft} from '../../resources/js/sync/form-drafts.js';
globalThis.File ||= File;
const access={revision:1,fingerprint:'a'.repeat(64)};
test('a failed large-store write cannot make an old grant readable; fixed-size fence fails closed',()=>{
 const memory=new Map(),storage={getItem:k=>memory.get(k)||null,setItem:(k,v)=>memory.set(k,v),removeItem:k=>memory.delete(k)};const f=accessFence('1',storage);assert.equal(f.allowed('g',access),false);
 let nonce=f.block('g',access);f.release('g',access,nonce);assert.equal(f.allowed('g',access),true);assert.equal([...memory.values()][0].length,256);
 const updated={...access,revision:2};nonce=f.block('g',updated);assert.equal(f.allowed('g',access),false);assert.throws(()=>f.release('g',access,nonce));f.release('g',updated,nonce);assert.equal(f.allowed('g',updated),true);
 storage.setItem=()=>{throw new DOMException('quota','QuotaExceededError')};assert.throws(()=>f.block('g',updated));assert.equal(f.allowed('g',updated),false);assert.equal(memory.size,0);
});
test('another refresh cannot release the newer revocation barrier',()=>{
 const m=new Map(),s={getItem:k=>m.get(k),setItem:(k,v)=>m.set(k,v),removeItem:k=>m.delete(k)},f=accessFence('1',s);
 const old=f.block('g',access),next=f.block('g',access);assert.throws(()=>f.release('g',access,old));assert.equal(f.allowed('g',access),false);f.release('g',access,next);assert.equal(f.allowed('g',access),true);assert.equal(accessFence('2',s).allowed('g',access),false);
});
test('draft fields and a binary photo survive JSON-free encrypted storage bound to account/scope',async()=>{
 const key=await crypto.subtle.generateKey({name:'AES-GCM',length:256},false,['encrypt','decrypt']),actor={accountId:'1',generation:'g'},scope={module:'animales',farm_uuid:'f',record_uuid:'a',kind:'edit',path:'/animales/1/edit'};
 const photo={file:new File([new Uint8Array([0,1,255])],'foto.jpg',{type:'image/jpeg'}),keys:{photo_uuid:'photo',operation_uuid:'op'}};
 const payload=await sealDraft(key,actor,'id',scope,[['nombre','Nombre ficticio']],photo),result=await readDraft(key,actor,'id',payload);
 assert.deepEqual(result.fields,[['nombre','Nombre ficticio']]);assert.deepEqual(new Uint8Array(await result.photo.file.arrayBuffer()),new Uint8Array([0,1,255]));assert.equal('fields'in payload,false);
 await assert.rejects(()=>readDraft(key,{...actor,accountId:'2'},'id',payload));await assert.rejects(()=>readDraft(key,actor,'id',{...payload,scope:{...scope,farm_uuid:'other'}}));
});
