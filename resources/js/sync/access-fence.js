// No records, credentials or keys in localStorage: only a fixed-size denial
// marker. It is independent of a large IndexedDB commit that may run out of
// quota. Missing/unreadable markers deny collaborative offline access.
export function accessFence(account,storage=localStorage){
 const name='bovisoft-access-fence:'+account;
 const read=()=>{try{return JSON.parse(storage.getItem(name)||'null');}catch{return null;}};
 const write=value=>{try{storage.setItem(name,JSON.stringify(value).padEnd(256,' '));}catch(error){try{storage.removeItem(name);}catch{}throw error;}};
 return {
  allowed:(generation,access)=>{const v=read();return !!v&&v.blocked===0&&v.generation===generation&&v.revision===access?.revision&&v.hash===access?.fingerprint;},
  block:(generation,access)=>{const nonce=crypto.randomUUID();write({generation,revision:access.revision,hash:access.fingerprint,blocked:1,nonce});return nonce;},
  release:(generation,access,nonce)=>{const v=read();if(!v||v.generation!==generation||v.nonce!==nonce||v.revision!==access.revision||v.hash!==access.fingerprint)throw new Error('Los permisos cambiaron durante la actualización.');write({...v,blocked:0});},
 };
}
