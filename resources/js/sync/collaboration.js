import {modules,syncError} from './protocol.js';
const uuid=value=>typeof value==='string'&&/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(value);
const invalid=()=>{throw syncError('BOVI_ACCESS_INVALID','El manifiesto de acceso no es válido. Los pendientes se conservan.');};
export function validateAccess(delta,account){
    const access=delta?.access;
    if(String(delta?.account_id)!==String(account)||access?.version!==1||!Number.isSafeInteger(access.revision)||access.revision<0||!/^[a-f0-9]{64}$/.test(access.fingerprint)||!Array.isArray(access.farms)||!access.farms.every(uuid)||new Set(access.farms).size!==access.farms.length||!delta.valid)invalid();
    for(const name of Object.keys(modules))if(!Array.isArray(delta.valid[name])||!delta.valid[name].every(uuid)||new Set(delta.valid[name]).size!==delta.valid[name].length)invalid();
    if(access.farms.length!==delta.valid.fincas.length||access.farms.some(id=>!delta.valid.fincas.includes(id)))invalid();
    return access;
}
// Ciphertext remains serializable inside the existing encrypted workspace. The
// normal projected model never receives the private drafts held here.
export function quarantineCodec(key,account,generation){
    const aad=id=>new TextEncoder().encode(`bovisoft:revoked:1:${account}:${generation}:${id}`);
    return {
        seal:async(id,value)=>{const iv=crypto.getRandomValues(new Uint8Array(12));const bytes=await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:aad(id)},key,new TextEncoder().encode(JSON.stringify(value)));return {iv:[...iv],ciphertext:[...new Uint8Array(bytes)]};},
        read:async(id,value)=>JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({name:'AES-GCM',iv:new Uint8Array(value.iv),additionalData:aad(id)},key,new Uint8Array(value.ciphertext)))),
    };
}
export function permittedOperation(op,access,valid,queue){
    if(op.module==='perfil')return valid.perfil.includes(op.record_uuid);
    if(op.module==='fincas')return false;
    const farm=op.data?.finca_uuid||op.before?.finca_uuid;
    if(!access.farms.includes(farm))return false;
    const local=queue.some(parent=>parent.module===op.module&&parent.record_uuid===op.record_uuid&&parent.type==='create'&&parent.data?.finca_uuid===farm);
    return op.type==='create'||valid[op.module]?.includes(op.record_uuid)||local;
}
export async function applyAccess(working,delta,account,codec){
    const access=validateAccess(delta,account),changed=JSON.stringify(working.access)!==JSON.stringify(access);
    // A move or recoverable deletion can withdraw a record without changing
    // farm memberships. Mixed HTML and old comparisons need the same barrier.
    const retired=changed||Object.keys(modules).some(name=>{const allowed=new Set(delta.valid[name]);return Object.keys(working.base[name]||{}).some(id=>!allowed.has(id));});
    const blocked=new Set(working.queue.filter(op=>op.status==='blocked'||!permittedOperation(op,access,delta.valid,working.queue)).map(op=>op.operation_uuid));
    for(let previous=-1;previous!==blocked.size;){previous=blocked.size;for(const op of working.queue)if(op.dependsOn.some(id=>blocked.has(id)))blocked.add(op.operation_uuid);}
    working.quarantine ||= {};working.quarantinedArchives ||= {};
    for(let index=0;index<working.queue.length;index++){
        const op=working.queue[index];if(!blocked.has(op.operation_uuid)||op.status==='blocked')continue;
        working.quarantine[op.operation_uuid]=await codec.seal(op.operation_uuid,op);
        working.queue[index]={operation_uuid:op.operation_uuid,record_uuid:op.record_uuid,module:op.module,type:op.type,status:'blocked',started:op.started,data:{},dependsOn:op.dependsOn};
    }
    // Cached HTML and archived comparisons can contain names from several farms.
    // Retire them before exposing the new allowlist, even with no journal events.
    if(retired){
        if(working.archive?.length){const id=crypto.randomUUID();working.quarantinedArchives[id]=await codec.seal(id,working.archive);working.archive=[];}
        working.pages={};
    }
    working.removals ||= {};
    for(const name of Object.keys(modules)){
        const allowed=new Set(delta.valid[name]);working.removals[name] ||= {};
        for(const id of Object.keys(working.base[name]||{}))if(!allowed.has(id)){delete working.base[name][id];working.removals[name][id]=true;}
    }
    if(working.references?.potreros)working.references.potreros=working.references.potreros.filter(p=>delta.valid.potreros.includes(p.record_uuid));
    working.production=[];working.productionBatches=[];delete working.productionReferences;
    working.access=structuredClone(access);working.accessValid=structuredClone(delta.valid);
    return retired;
}
export async function resumeAuthorized(working,codec){
    if(!working.access||!working.accessValid||working.accessReset)return 0;
    const candidates=[];
    for(const op of working.queue)if(op.status==='blocked'&&working.quarantine?.[op.operation_uuid])candidates.push(await codec.read(op.operation_uuid,working.quarantine[op.operation_uuid]));
    const allowed=candidates.filter(op=>permittedOperation(op,working.access,working.accessValid,[...working.queue.filter(op=>op.status!=='blocked'),...candidates]));
    const accepted=new Set(allowed.map(op=>op.operation_uuid));
    for(let n=-1;n!==accepted.size;){n=accepted.size;for(const op of allowed)if(op.dependsOn.some(id=>working.queue.some(q=>q.operation_uuid===id&&q.status==='blocked')&&!accepted.has(id)))accepted.delete(op.operation_uuid);}
    for(const op of allowed)if(accepted.has(op.operation_uuid)){
        // Preserve the original wire and UUID, including an unconfirmed send.
        const index=working.queue.findIndex(q=>q.operation_uuid===op.operation_uuid);working.queue[index]=op;delete working.quarantine[op.operation_uuid];
    }
    return accepted.size;
}
export function assetPolicy(working){
    if(!working.access)return {};
    const animals=new Set(Object.keys(working.base.animales||{}));
    for(const op of working.queue)if(op.module==='animales'&&op.status!=='blocked'&&op.type!=='delete'&&working.access.farms.includes(op.data.finca_uuid||op.before?.finca_uuid))animals.add(op.record_uuid);
    return {assetAnimals:[...animals].sort(),assetFarms:[...working.access.farms].sort(),accessRevision:working.access.revision,accessHash:working.access.fingerprint};
}
export async function recoverArchives(working,codec){
    if(!working.access||working.accessReset)return 0;let count=0;
    for(const [id,payload]of Object.entries(working.quarantinedArchives||{})){
        const entries=await codec.read(id,payload),keep=[];
        for(const entry of entries){if(Array.isArray(entry.operations)&&entry.operations.every(op=>permittedOperation(op,working.access,working.accessValid,entry.operations))){working.archive.push(entry);count++;}else keep.push(entry);}
        if(keep.length)working.quarantinedArchives[id]=await codec.seal(id,keep);else delete working.quarantinedArchives[id];
    }
    return count;
}
