"""Consecutive version upgrade with the SAME origin and persistent browser directory."""
import os,json,tempfile,hashlib,re
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE='http://127.0.0.1:8104';automatic.BASE=BASE
mode=os.environ['BOVISOFT_UPGRADE_MODE'];assert mode in ['prepare','recover-prepare','verify']
run=os.environ.get('BOVISOFT_UPGRADE_RUN','');assert re.fullmatch(r'[a-z0-9-]*',run)
folder=Path(tempfile.gettempdir())/('bovisoft-stability-upgrade-browser'+run)
statefile=Path(tempfile.gettempdir())/('bovisoft-stability-upgrade-evidence'+run+'.json')
with sync_playwright() as p:
    ctx=p.chromium.launch_persistent_context(str(folder),headless=True,service_workers='allow',viewport={'width':390,'height':844});ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page()
    if mode in ['prepare','recover-prepare']:
        assert not statefile.exists(),'Preserve the prior evidence; do not overwrite a prepared upgrade.'
        if mode=='prepare':
            page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
            ctx.set_offline(True);automatic.offline_link(page,'/animales/100/edit');page.locator('[name=nombre]').fill('Actualizacion conservada ficticia');page.get_by_role('button',name='Guardar Cambios').click();page.wait_for_url(BASE+'/animales/100')
        else:
            ctx.set_offline(True);page.goto(BASE+'/animales/100',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=60000)
        value=automatic.state(page);assert value['queue'];operation=value['queue'][-1]
        saved={'operation_uuid':operation['operation_uuid'],'record_uuid':operation['record_uuid'],'queue_before':len(value['queue'])}
        statefile.write_text(json.dumps(saved));print('PASS anterior: datos existentes, cambio pendiente cifrado y cierre completo del navegador.',flush=True)
    else:
        saved=json.loads(statefile.read_text());ctx.set_offline(True);page.goto(BASE+'/animales/100',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=60000);expect(page.locator('main')).to_contain_text('Actualizacion conservada ficticia')
        assert any(op['operation_uuid']==saved['operation_uuid'] for op in automatic.state(page)['queue'])
        ctx.set_offline(False);page.reload(wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=180000);automatic.wait_synced(page)
        rows=automatic.catalog(page);assert sum(r.get('nombre')=='Actualizacion conservada ficticia' for r in rows)==1
        photo=page.request.get(BASE+'/perfil/foto');assert photo.status==200 and photo.headers['cache-control'].find('no-store')>=0
        expected=json.loads(Path(tempfile.gettempdir(),'bovisoft-stability-upgrade-fixture.json').read_text());assert hashlib.sha256(photo.body()).hexdigest()==expected['photo_sha256']
        profile=next(r for r in rows if r['module']=='perfil');assert profile['dashboard_preferences']==expected['preferences']
        assert str(expected['user_id'])==page.locator('body').get_attribute('data-bovi-account')
        assert not automatic.state(page)['queue'];saved.update({'verified':True,'photo_preserved':True,'preferences_preserved':True,'queue_after':0});statefile.write_text(json.dumps(saved));print('PASS nueva: misma cuenta, foto, preferencias y pendiente anterior; una escritura y cola confirmada vacia.',flush=True)
    ctx.close()
