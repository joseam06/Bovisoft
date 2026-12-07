import test from 'node:test';
import assert from 'node:assert/strict';
import {sameDownloadState} from '../../resources/js/sync/idle-delta.js';
import {modules} from '../../resources/js/sync/protocol.js';
const id='11111111-1111-4111-8111-111111111111';
function fixture(){const base=Object.fromEntries(Object.keys(modules).map(m=>[m,{}])),valid=Object.fromEntries(Object.keys(modules).map(m=>[m,[]]));base.fincas[id]={id:1,record_uuid:id};valid.fincas=[id];const references={potreros:[],tipos:{},razas:{}};return [{base,references,profile:{name:'A'}},{account_id:1,changes:[],has_more:false,cursor:'new-random-token',valid,references}];}
test('idle validates identity and membership and does not mutate cursor or records',()=>{const [w,d]=fixture(),copy=structuredClone(w);assert.equal(sameDownloadState(w,d,1,{name:'A'}),true);assert.deepEqual(w,copy);assert.throws(()=>sameDownloadState(w,d,2));d.valid.fincas=[];assert.equal(sameDownloadState(w,d,1),false);});
test('reference/profile changes, pagination and invalid records cannot be discarded',()=>{const [w,d]=fixture();assert.equal(sameDownloadState(w,d,1,{name:'B'}),false);d.has_more=true;assert.equal(sameDownloadState(w,d,1),false);d.has_more=false;d.references={...d.references,razas:{nueva:'Nueva'}};assert.equal(sameDownloadState(w,d,1),false);d.changes=[{module:'fincas',action:'remove',record_uuid:id}];assert.throws(()=>sameDownloadState(w,d,1));});
