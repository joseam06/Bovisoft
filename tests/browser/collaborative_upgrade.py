"""Old owner bundle -> current server with its actual persistent IndexedDB queue.

Run prepare against stable and verify against current on the same loopback origin.
No storage clearing, synthetic queue, migrated wire or exported encryption key.
"""
import json,os,tempfile,time,uuid
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
from collaboration_helpers import wait
BASE=os.environ.get('BOVISOFT_TEST_URL','http://127.0.0.1:8101');automatic.BASE=BASE
profile=Path(os.environ['BOVISOFT_UPGRADE_PROFILE']);stage=os.environ['BOVISOFT_UPGRADE_STAGE'];assert stage in ['prepare','verify']
proof=profile.parent/(profile.name+'-proof.json')
with sync_playwright() as p:
 ctx=p.chromium.launch_persistent_context(str(profile),headless=True,viewport={'width':390,'height':844},has_touch=True,service_workers='allow')
 ctx.route('https://**/*',lambda r:r.abort());ctx.set_offline(stage=='verify');page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
 if stage=='prepare':
  page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);start=time.monotonic();page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=180000);prepare_ms=round((time.monotonic()-start)*1000)
  ctx.set_offline(True);page.goto(BASE+'/animales/1/edit',wait_until='networkidle');expect(page.locator('[name=nombre]')).to_be_visible();name='Actualización conservada '+uuid.uuid4().hex[:6];page.locator('[name=nombre]').fill(name);page.get_by_role('button',name='Guardar Cambios',exact=True).click()
  page.wait_for_function('document.body.dataset.offlineReady==="true"');wait(page,lambda:len(automatic.state(page)['queue'])==1,'Old pending not persisted')
  value=automatic.state(page);op=value['queue'][0];proof.write_text(json.dumps({'name':name,'operation':op,'generation':page.evaluate('BoviOfflineStore.security().then(s=>BoviOfflineStore.automaticWorkspace(s.accountId)).then(v=>v.generation)'),'prepare_ms':prepare_ms}),encoding='utf-8')
  print(json.dumps({'stable_prepare_ms':prepare_ms,'pending':'real native form, UUID persisted in old client'}),flush=True)
 else:
  before=json.loads(proof.read_text(encoding='utf-8'));page.goto(BASE+'/animales/1',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"');expect(page.locator('main')).to_contain_text(before['name']);after=automatic.state(page);assert after['queue'][0]==before['operation']
  assert page.evaluate('BoviOfflineStore.security().then(s=>BoviOfflineStore.automaticWorkspace(s.accountId)).then(v=>v.generation)')==before['generation']
  ctx.set_offline(False);automatic.wait_synced(page);page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"');expect(page.locator('main')).to_contain_text(before['name']);assert not automatic.state(page)['queue']
  assert not errors,errors;print('PASS actualización estable → colaborativa: cuenta, generación, wire y pendiente intactos; confirmación sin recrear IndexedDB.',flush=True)
 ctx.close()
