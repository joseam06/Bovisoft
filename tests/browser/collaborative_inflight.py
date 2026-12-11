"""A successful private-image response held across an individual revocation."""
from playwright.sync_api import sync_playwright,expect
from collaboration_helpers import BASE,login,local,wait,membership
with sync_playwright() as p:
 browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)));login(page,'vet@example.test',True)
 d=local(page);farm=next(f for f in d['base']['fincas'].values() if f['nombre']=='COL-UI-A');cow=next(a for a in d['base']['animales'].values() if a['finca_uuid']==farm['record_uuid'] and a.get('photo_uuid'));held=[]
 def hold(route):
  response=route.fetch()
  if response.status!=200:route.fulfill(response=response);return
  held.append((route,response))
 ctx.route('**/animales/'+cow['record_uuid']+'/fotografias/*/thumb',hold)
 page.goto(BASE+f'/animales/{cow["id"]}',wait_until='domcontentloaded');wait(page,lambda:bool(held),'No se interceptó la imagen privada')
 owner=browser.new_context().new_page();login(owner,'owner@example.test');membership(owner,'Revocar')
 page.evaluate('window.dispatchEvent(new Event("online"))');wait(page,lambda:len(local(page)['base']['fincas'])==1,'No se aplicó la revocación')
 for route,response in held:route.fulfill(response=response)
 page.wait_for_timeout(300);expect(page.locator('main')).not_to_contain_text(cow['nombre']);assert not page.locator('[data-photo-preview][src^="blob:"]').count()
 denied=page.evaluate('''async photo=>{const s=await BoviOfflineStore.security(),v=await BoviOfflineStore.automaticWorkspace(s.accountId);try{return !await BoviOfflineStore.animalPhotoAsset({...s,generation:v.generation},photo+':thumb')}catch{return true}}''',cow['photo_uuid']);assert denied
 assert not errors,errors;membership(owner,'Asignar nuevamente')
 print('PASS respuesta privada 200 en vuelo: revocación retira la ficha, no vuelve a mostrar ni guardar la miniatura.',flush=True);browser.close()
