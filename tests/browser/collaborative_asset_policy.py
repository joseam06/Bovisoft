"""Isolated storage contract. Does not enable the veterinary client."""
import os,json
from playwright.sync_api import sync_playwright
BASE=os.environ['BOVISOFT_TEST_URL']
with sync_playwright() as p:
 browser=p.chromium.launch();ctx=browser.new_context(has_touch=True);page=ctx.new_page();page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('owner@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineReady === "true"',timeout=120000);ctx.set_offline(True)
 result=page.evaluate('''async()=>navigator.locks.request('bovisoft-workspace-edit',async()=>{
  const store=BoviOfflineStore,s=await store.security();let v=await store.automaticWorkspace(s.accountId);
  const actor={...s,generation:v.generation},animal=crypto.randomUUID(),farm=crypto.randomUUID(),photo=crypto.randomUUID();
  const policy=async animals=>{const old=await store.automaticWorkspace(s.accountId);await store.commitAutomaticWorkspace({...old,revision:crypto.randomUUID(),assetAnimals:animals,assetFarms:animals.length?[farm]:[]},s.epoch,old.revision)};
  await policy([animal]);
  const iv=crypto.getRandomValues(new Uint8Array(12)),ciphertext=await crypto.subtle.encrypt({name:'AES-GCM',iv},v.automaticKey,new Uint8Array([1,2,3]));
  const payload={animal,farm,photo,kind:'source',iv,ciphertext};await store.animalPhotoAsset(actor,photo+':source',payload);await store.animalPhotoAsset(actor,photo+':thumb',{...payload,kind:'thumb'});
  await policy([]);const unavailable=!(await store.animalPhotoAsset(actor,photo+':source'));
  const keys=async()=>{const db=await store.open();return await new Promise((resolve,reject)=>{const r=db.transaction('vaults').objectStore('vaults').getAllKeys();r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error)})};
  const retired=await keys(),blocked=retired.includes('blocked-animal-photo:'+s.accountId+':'+photo+':source');
  const removedThumb=!retired.includes('animal-photo:'+s.accountId+':'+photo+':thumb');
  let denied=false;try{await store.animalPhotoAsset({...actor,accountId:'other'},photo+':source',payload)}catch{denied=true}
  await policy([animal]);const restored=await store.animalPhotoAsset(actor,photo+':source');
  const exact=restored&&new Uint8Array(restored.ciphertext).join(',')===new Uint8Array(ciphertext).join(',');
  // Restore the original envelope policy; no account data/pending queue erased.
  const current=await store.automaticWorkspace(s.accountId);await store.commitAutomaticWorkspace({...v,revision:crypto.randomUUID()},s.epoch,current.revision);
  return {unavailable,blocked,removedThumb,denied,exact};
 })''')
 assert all(result.values()),result;print(json.dumps(result));browser.close()
