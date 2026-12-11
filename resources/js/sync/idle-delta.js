import {validateDelta} from './protocol.js';
// Validate the entire response before recognizing a no-op. Revocation remains
// significant even when the journal is empty. Keep the old, still-valid cursor.
export function sameDownloadState(working,delta,accountId,profile=null){
    validateDelta(delta,accountId);
    if(delta.access&&JSON.stringify(working.access)!==JSON.stringify(delta.access))return false;
    if(delta.has_more||delta.changes.length||JSON.stringify(working.references)!==JSON.stringify(delta.references))return false;
    for(const [module,valid]of Object.entries(delta.valid)){
        const keys=Object.keys(working.base[module]||{}),allowed=new Set(valid);
        if(keys.length!==allowed.size||keys.some(id=>!allowed.has(id)))return false;
    }
    if(profile&&Object.entries(profile).some(([field,value])=>working.profile?.[field]!==value))return false;
    return true;
}
