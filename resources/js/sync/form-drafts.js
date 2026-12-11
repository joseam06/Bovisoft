const aad=(account,generation,id,scope)=>new TextEncoder().encode(`bovisoft:draft:1:${account}:${generation}:${id}:${JSON.stringify(scope)}`);
export async function sealDraft(key,actor,id,scope,fields,photo=null){
 const header=new TextEncoder().encode(JSON.stringify({fields,photo:photo?{keys:photo.keys,name:photo.file?.name||'foto.jpg',mime:photo.file?.type||'',remove:photo.remove}:null}));
 const file=photo?.file?new Uint8Array(await photo.file.arrayBuffer()):new Uint8Array();
 if(header.length>1024*1024||file.length>5*1024*1024)throw new Error('El borrador es demasiado grande para guardarlo. Conserva los datos antes de cerrar.');
 const bytes=new Uint8Array(4+header.length+file.length);new DataView(bytes.buffer).setUint32(0,header.length);bytes.set(header,4);bytes.set(file,4+header.length);
 const iv=crypto.getRandomValues(new Uint8Array(12));return {scope,savedAt:Date.now(),iv,ciphertext:await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:aad(actor.accountId,actor.generation,id,scope)},key,bytes)};
}
export async function readDraft(key,actor,id,payload){
 const bytes=await crypto.subtle.decrypt({name:'AES-GCM',iv:payload.iv,additionalData:aad(actor.accountId,actor.generation,id,payload.scope)},key,payload.ciphertext);
 const size=new DataView(bytes).getUint32(0);if(size>1024*1024||size+4>bytes.byteLength)throw new Error('El borrador no es válido.');
 const header=JSON.parse(new TextDecoder().decode(new Uint8Array(bytes,4,size)));
 if(header.photo&&bytes.byteLength>size+4)header.photo.file=new File([bytes.slice(size+4)],header.photo.name,{type:header.photo.mime});
 return {scope:payload.scope,...header};
}
export function captureFields(form){
 // Native domain forms only. Tokens, identity/security inputs and binary data
 // are never serialized here; photos use the binary encrypted payload above.
 return [...new FormData(form)].filter(([name,value])=>typeof value==='string'&&!/(^_|password|token|secret|email|google|role|photo|device_uuid|operation_uuid)/i.test(name));
}
