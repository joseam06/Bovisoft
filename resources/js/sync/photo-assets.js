// Binary encryption uses a distinct AAD from the workspace JSON. No base64,
// credentials, public URLs or unencrypted file contents are persisted.
const aad=m=>new TextEncoder().encode(`bovisoft:animal-photo:1:${m.accountId}:${m.generation}:${m.animal}:${m.photo}:${m.kind}`);
export async function sealPhoto(bytes,key,meta){
    const iv=crypto.getRandomValues(new Uint8Array(12));
    return {...meta,iv,ciphertext:await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:aad(meta)},key,bytes)};
}
export async function readPhoto(envelope,key,meta){
    for(const field of ['accountId','generation','animal','photo','kind'])if(envelope[field]!==meta[field])throw new Error('La fotografía no pertenece a esta copia.');
    return crypto.subtle.decrypt({name:'AES-GCM',iv:envelope.iv,additionalData:aad(meta)},key,envelope.ciphertext);
}
export function photoValues(row,photo){
    const values={};
    for(const field of ['finca_uuid','potrero_uuid','tipo','sexo','numero','nombre','raza','fecha_nacimiento','peso_actual','color','observaciones','estado'])if(field in row)values[field]=row[field];
    return {...values,photo_uuid:photo};
}
export function validatePhotoReply(reply,animal,photo){
    if(reply?.photo_uuid!==photo||reply?.animal_uuid!==animal||!Number.isSafeInteger(reply.main_size)||reply.main_size<=0||!Number.isSafeInteger(reply.thumb_size)||reply.thumb_size<=0||!['main_sha256','thumb_sha256'].every(k=>/^[a-f0-9]{64}$/.test(reply[k])))throw new Error('El servidor no confirmó la fotografía. La operación pendiente se conserva.');
    return reply;
}
