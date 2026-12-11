"""Persistent Chromium profile: concurrent actors, receipts, trash and accounts.

Only the explicitly fictitious collaboration runner may execute this scenario.
The temporary browser profile is retained as diagnostic evidence, never a user's.
"""
import os,re,tempfile,uuid
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
from collaboration_helpers import BASE,login,local,png,wait
import automatic
automatic.BASE=BASE

def open_context(p,directory,offline=False):
 c=p.chromium.launch_persistent_context(str(directory),headless=True,viewport={'width':390,'height':844},has_touch=True,service_workers='allow')
 c.set_offline(offline);return c

def edit(page,record,name):
 page.goto(BASE+f'/animales/{record["id"]}/edit',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"')
 page.locator('[name=nombre]').fill(name)

def save(page):page.get_by_role('button',name='Guardar Cambios',exact=True).click()
def logout(page):
 page.locator('#user-menu-btn').click();page.locator('form[action$="/logout"] button[type=submit]').click()

with sync_playwright() as p:
 directory=Path(tempfile.mkdtemp(prefix='bovisoft-collaborative-integrated-'));suffix=uuid.uuid4().hex[:7]
 ctx=open_context(p,directory);page=ctx.new_page();errors=[];failures=[]
 page.on('pageerror',lambda e:errors.append(str(e)));login(page,'vet@example.test',True)
 model=local(page);farm=next(f for f in model['base']['fincas'].values() if f['nombre']=='COL-UI-A')
 cow=next(a for a in model['base']['animales'].values() if a['finca_uuid']==farm['record_uuid'] and not a.get('venta_registrada'));animal=cow['record_uuid']
 if os.environ.get('BOVISOFT_INTEGRATION_STAGE') not in ['recovery','accounts','trash']:
  edit(page,cow,'Local conservado '+suffix);ctx.set_offline(True);page.locator('[data-photo-input]').first.set_input_files({'name':'persistente.png','mimeType':'image/png','buffer':png(90)});save(page)
  wait(page,lambda:len(local(page)['queue'])==1,'No se guardó el pendiente');op=local(page)['queue'][0];ctx.close()
  ctx=open_context(p,directory,True);page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)))
  page.goto(BASE+f'/animales/{cow["id"]}',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"');assert local(page)['queue'][0]['operation_uuid']==op['operation_uuid'];expect(page.get_by_role('img',name='Fotografía del animal',exact=True).first).to_be_visible()
  print('PASS cierre/reapertura real: pendiente y fotografía cifrada conservados.',flush=True)
  owner_ctx=p.chromium.launch().new_context();owner=owner_ctx.new_page();login(owner,'owner@example.test',True)
  edit(owner,cow,'Remoto propietario '+suffix);save(owner);automatic.wait_synced(owner)
  ctx.set_offline(False);wait(page,lambda:any(o['status']=='conflict' for o in local(page)['queue']),'No detectó el conflicto')
  expect(page.locator('main')).to_contain_text('Local conservado '+suffix)
  page.locator('[data-operation] summary').click();page.locator('[data-resolve=local]').click();automatic.wait_synced(page)
  current=local(page)['base']['animales'][animal];photo=current['photo_uuid'];assert current['nombre']=='Local conservado '+suffix and photo
  print('PASS edición concurrente: conflicto explícito y decisión revisada, sin sobrescritura silenciosa.',flush=True)
  attempts=[];lost=[]
  def transport(route):
   operation=route.request.post_data_json['operation'];attempts.append(operation)
   if not lost:
    response=route.fetch();reply=response.json();assert reply['status']==200;lost.append(reply);route.abort('failed');ctx.set_offline(True)
   else:route.continue_()
  ctx.route('**/api/offline/v1/workspace/operations',transport)
  edit(page,current,'Confirmación perdida '+suffix);save(page)
  wait(page,lambda:len(lost)==1 and len(local(page)['queue'])==1,'No conservó la escritura sin respuesta');pending=local(page)['queue'][0]
  page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"');assert local(page)['queue'][0]['operation_uuid']==pending['operation_uuid']
  second=ctx.new_page();second.goto(BASE+'/animales',wait_until='networkidle');ctx.set_offline(False);automatic.wait_synced(page)
  resent=[o for o in attempts if o['operation_uuid']==pending['operation_uuid']];assert len(resent)>=2 and all(o==resent[0] for o in resent)
  record=local(page)['base']['animales'][animal];assert record['version']==lost[0]['record']['version'];ctx.unroute('**/api/offline/v1/workspace/operations',transport)
  print('PASS respuesta perdida y dos pestañas: mismo wire/UUID y una sola versión confirmada.',flush=True)
 else:
  photo=cow.get('photo_uuid');owner_ctx=p.chromium.launch().new_context();owner=owner_ctx.new_page();login(owner,'owner@example.test',True)
 if os.environ.get('BOVISOFT_INTEGRATION_STAGE')!='accounts':
  local_name=local(page)['base']['animales'][animal]['nombre']
  page.goto(BASE+f'/animales/{cow["id"]}',wait_until='networkidle');page.on('dialog',lambda d:d.accept());page.wait_for_function('document.body.dataset.offlineReady==="true"');ctx.set_offline(True);page.get_by_role('button',name='Eliminar',exact=True).click();page.get_by_role('button',name='Deshacer eliminación',exact=True).click()
  wait(page,lambda:not local(page)['queue'],'Deshacer no terminó su commit local')
  page.goto(BASE+f'/animales/{cow["id"]}',wait_until='networkidle');expect(page.locator('[data-animal-photo-form]')).to_be_visible();page.get_by_role('button',name='Eliminar',exact=True).click();wait(page,lambda:any(o['type']=='delete' for o in local(page)['queue']),'No se guardó el borrado');ctx.set_offline(False);automatic.wait_synced(page)
  owner.goto(BASE+'/administracion/papelera?module=animales',wait_until='networkidle');owner.get_by_role('link').filter(has_text=local_name).click();form=owner.locator('form[action$="/restaurar"]');form.locator('[name=confirmar]').check();form.get_by_role('button',name='Restaurar registro').click()
  page.reload(wait_until='networkidle');wait(page,lambda:animal in local(page)['base']['animales'],'No propagó la restauración');assert local(page)['base']['animales'][animal]['photo_uuid']==photo
  print('PASS eliminar/deshacer, papelera y restauración remota: UUID y foto conservados.',flush=True)
  if os.environ.get('BOVISOFT_INTEGRATION_STAGE')=='trash':
   assert not errors,errors;ctx.close();owner_ctx.browser.close();raise SystemExit(0)
 second=ctx.new_page();second.goto(BASE+'/perfil',wait_until='networkidle');second.wait_for_function('document.body.dataset.offlineReady==="true"')
 # A pending own-profile operation cannot be sent or exposed by another account.
 account_posts=[];ctx.on('request',lambda r:account_posts.append(r.post_data_json) if r.method=='POST' and r.url.endswith('/api/offline/v1/workspace/operations') else None)
 ctx.set_offline(True);page.goto(BASE+'/perfil',wait_until='networkidle');page.locator('[name=name]').fill('Veterinario pendiente '+suffix);page.locator('main form').filter(has=page.locator('[name=name]')).locator('button[type=submit]').click()
 wait(page,lambda:len(local(page)['queue'])==1,'No conservó el nombre');original=page.evaluate('BoviOfflineStore.security().then(s=>s.accountId)');pending_uuid=local(page)['queue'][0]['operation_uuid'];pending_base=local(page)['queue'][0]['base_version']
 logout(page);page.wait_for_function('BoviOfflineStore.security().then(s=>s.accountId===null&&s.pendingLogout)');expect(second.locator('body')).not_to_contain_text('Veterinario pendiente '+suffix)
 ctx.set_offline(False);page.wait_for_function('window.BoviOfflineStore && BoviOfflineStore.security().then(s=>!s.pendingLogout&&s.accountId===null)',timeout=30000)
 ctx.on('response',lambda r:failures.append(r.status) if r.status==419 and '/login' in r.url else None)
 login(page,'owner@example.test',True);assert page.evaluate('BoviOfflineStore.security().then(s=>s.accountId)')!=original
 denied=page.evaluate('''async id=>{try{await BoviOfflineStore.protectedDraft({...await BoviOfflineStore.security(),accountId:id});return false}catch{return true}}''',original);assert denied
 logout(page);page.wait_for_url(BASE+'/');page.goto(BASE+'/login',wait_until='networkidle')
 identity=page.request.get(BASE+'/offline/session').json();assert page.request.post(BASE+'/logout',headers={'Accept':'application/json','X-CSRF-TOKEN':identity['csrf_token']}).status==204
 page.locator('[name=email]').fill('vet@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineReady==="true"');automatic.wait_synced(page)
 assert local(page)['profile']['account_role']=='veterinario';assert not failures,failures
 assert next(iter(local(page)['base']['perfil'].values()))['name']=='Veterinario pendiente '+suffix
 attempts=[r for r in account_posts if r['operation']['operation_uuid']==pending_uuid]
 assert attempts and all(str(r['account_id'])==str(original) and r['operation']==attempts[0]['operation'] for r in attempts)
 assert next(iter(local(page)['base']['perfil'].values()))['version']==pending_base+1
 print('Confirmación de perfil: '+str(len(attempts))+' intento(s), mismo UUID/cuenta y una sola versión aplicada.',flush=True)
 assert not any(o['operation_uuid']==pending_uuid for o in local(page)['queue']);assert not errors,errors
 print('PASS cambio de cuenta, logout offline y formulario vencido: pendientes propios recuperados, sin 419.',flush=True)
 ctx.close();owner_ctx.browser.close()
