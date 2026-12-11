import test from 'node:test';
import assert from 'node:assert/strict';
import {sealPhoto,readPhoto,validatePhotoReply} from '../../resources/js/sync/photo-assets.js';
test('binary photo binds account, vault generation, animal, photo and variant',async()=>{
    const key=await crypto.subtle.generateKey({name:'AES-GCM',length:256},false,['encrypt','decrypt']);
    const meta={accountId:'1',generation:'g',animal:'a',photo:'p',kind:'source'},bytes=new Uint8Array([0,1,255]);
    const envelope=await sealPhoto(bytes,key,meta);assert.equal(key.extractable,false);
    assert.deepEqual(new Uint8Array(await readPhoto(envelope,key,meta)),bytes);
    for(const field of Object.keys(meta))await assert.rejects(()=>readPhoto(envelope,key,{...meta,[field]:'different'}));
    new Uint8Array(envelope.ciphertext)[0]^=1;await assert.rejects(()=>readPhoto(envelope,key,meta));
    const reply={photo_uuid:'p',animal_uuid:'a',main_size:20,thumb_size:10,main_sha256:'a'.repeat(64),thumb_sha256:'b'.repeat(64)};
    assert.equal(validatePhotoReply(reply,'a','p'),reply);
    for(const changed of [{photo_uuid:'other'},{animal_uuid:'other'},{main_sha256:'bad'},{main_size:0}])assert.throws(()=>validatePhotoReply({...reply,...changed},'a','p'));
});
