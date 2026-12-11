"""Offline revocation, quota failure, two tabs, draft photo and explicit regrant."""
import json,os,uuid
from playwright.sync_api import sync_playwright,expect
from collaboration_helpers import BASE,login,local,png,wait,membership
import automatic
automatic.BASE=BASE
with sync_playwright() as p:
 browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);vet=ctx.new_page();errors=[];vet.on('pageerror',lambda e:errors.append(str(e)));login(vet,'vet@example.test',True)
 data=local(vet);farm=next(f for f in data['base']['fincas'].values() if f['nombre']=='COL-UI-A');cow=next(a for a in data['base']['animales'].values() if a['finca_uuid']==farm['record_uuid'] and not a.get('venta_registrada'));animal=cow['record_uuid'];suffix=uuid.uuid4().hex[:6]
 vet.goto(BASE+f'/animales/{cow["id"]}/edit',wait_until='networkidle');vet.wait_for_function('document.body.dataset.offlineReady==="true"');ctx.set_offline(True)
 vet.locator('[name=observaciones]').fill('Pendiente revocado '+suffix);vet.locator('[data-photo-input]').first.set_input_files({'name':'pendiente.png','mimeType':'image/png','buffer':png()});vet.get_by_role('button',name='Guardar Cambios',exact=True).tap();expect(vet.locator('[data-animal-photo-form]')).to_be_visible();op=local(vet)['queue'][0];image=op['data']['photo_uuid'];assert op['operation_uuid']
 tab=ctx.new_page();tab.on('pageerror',lambda e:errors.append(str(e)));tab.goto(BASE+f'/animales/{cow["id"]}/edit',wait_until='networkidle');tab.locator('[name=nombre]').fill('Borrador secreto '+suffix);tab.locator('[data-photo-input]').first.set_input_files({'name':'borrador.png','mimeType':'image/png','buffer':png(180)})
 wait(tab,lambda:tab.locator('[data-restore-draft]').count()>0,'Borrador no confirmado en IndexedDB');print('PASS pendientes y borrador binario antes de la revocación.',flush=True)
 owner=browser.new_context().new_page();login(owner,'owner@example.test');membership(owner,'Revocar')
 failure='''(()=>{window.__failAccessPersistence=true;const original=IDBObjectStore.prototype.put;IDBObjectStore.prototype.put=function(value,...rest){if(window.__failAccessPersistence&&value?.accountId?.startsWith('automatic:')&&value.payload?.assetFarms&&!value.payload.assetFarms.includes(FARM))throw new DOMException('Cuota ficticia al retirar acceso','QuotaExceededError');return original.call(this,value,...rest)}})()'''.replace('FARM',json.dumps(farm['record_uuid']))
 ctx.add_init_script(failure);vet.evaluate(failure);tab.evaluate(failure);posts=[];ctx.on('request',lambda r:posts.append(r.post_data_json['operation']) if r.method=='POST' and r.url.endswith('/api/offline/v1/workspace/operations') else None)
 ctx.set_offline(False)
 vet.wait_for_function('''()=>{const s=Object.keys(localStorage).find(k=>k.startsWith('bovisoft-access-fence:'));return s&&JSON.parse(localStorage.getItem(s)).blocked===1}''',timeout=30000)
 wait(vet,lambda:'permis' in vet.locator('main').inner_text().lower() or 'acceso' in vet.locator('main').inner_text().lower(),'La barrera no bloqueó la ficha')
 expect(tab.locator('main')).not_to_contain_text('Borrador secreto '+suffix);assert not posts,posts
 ctx.set_offline(True);vet.reload(wait_until='networkidle');expect(vet.locator('main')).not_to_contain_text('Pendiente revocado '+suffix)
 denied=vet.evaluate('''async photo=>{const s=await BoviOfflineStore.security(),v=await BoviOfflineStore.automaticWorkspace(s.accountId);try{await BoviOfflineStore.animalPhotoAsset({...s,generation:v.generation},photo+':source');return false}catch{return true}}''',image);assert denied
 print('PASS cuota: ficha y otras pestañas bloqueadas; recarga offline y lector privado denegados.',flush=True)
 vet.evaluate('window.__failAccessPersistence=false');tab.evaluate('window.__failAccessPersistence=false');ctx.set_offline(False)
 wait(vet,lambda:len(local(vet)['base']['fincas'])==1 and local(vet)['queue'][0]['status']=='blocked','No terminó el retiro autorizado',90)
 d=local(vet);assert next(iter(d['base']['fincas'].values()))['nombre']=='COL-UI-B';assert animal not in d['base']['animales'];assert d['queue'][0]['data']=={} and 'wire' not in d['queue'][0] and op['operation_uuid'] in d['quarantine'];assert not posts,posts
 vet.goto(BASE+'/fincas',wait_until='networkidle');expect(vet.locator('main')).to_contain_text('COL-UI-B');expect(vet.locator('main')).not_to_contain_text('COL-UI-A');print('PASS revocación individual: otra finca disponible, pendiente cifrado sin enviar.',flush=True)
 membership(owner,'Asignar nuevamente');vet.reload(wait_until='networkidle');wait(vet,lambda:len(local(vet)['base']['fincas'])==2,'No recibió la concesión renovada',90);assert local(vet)['queue'][0]['status']=='blocked'
 vet.locator('[data-resume-authorized]').first.tap();automatic.wait_synced(vet);record=local(vet)['base']['animales'][animal];assert record['photo_uuid']==image and any(o['operation_uuid']==op['operation_uuid'] for o in posts)
 vet.locator('[data-restore-draft]').first.tap();expect(vet.locator('[name=nombre]')).to_have_value('Borrador secreto '+suffix);expect(vet.locator('[data-photo-preview]')).to_be_visible();vet.get_by_role('button',name='Guardar Cambios',exact=True).tap();automatic.wait_synced(vet)
 record=local(vet)['base']['animales'][animal];assert record['nombre']=='Borrador secreto '+suffix and record['photo_uuid']!=image;assert not errors,errors
 print(json.dumps({'revocacion':'individual, offline, cuota, dos pestañas, recarga y otra finca disponible','recuperacion':'mismo UUID pendiente, borrador y foto; concesión explícita','errores_js':errors},ensure_ascii=False));browser.close()
