"""Photo embedded in ordinary owner create/edit forms; atomic dependent queue."""
import json,os,uuid,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ['BOVISOFT_TEST_URL'];automatic.BASE=BASE
with sync_playwright() as p:
    browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('owner@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineWarm === "true"',timeout=120000)
    records=automatic.catalog(page);fixture=next(r for r in records if r['module']=='animales' and r.get('nombre')=='Miniatura ficticia de referencia');farm=next(r for r in records if r['module']=='fincas' and r['record_uuid']==fixture['finca_uuid'])
    jpg=page.request.get(BASE+f'/animales/{fixture["record_uuid"]}/fotografias/{fixture["photo_uuid"]}/main').body()
    page.goto(BASE+'/animales/create',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"',timeout=120000);ctx.set_offline(True)
    name='Foto en formulario '+uuid.uuid4().hex[:8];page.locator('main [name=nombre]').fill(name);page.locator('main [name=tipo]').select_option('vaca');page.locator('main [name=sexo]').select_option('hembra');page.locator('main [name=finca_id]').select_option(str(farm['id']))
    page.locator('[data-photo-input][capture]').set_input_files({'name':'camara-ficticia.jpg','mimeType':'image/jpeg','buffer':jpg});expect(page.locator('[data-photo-preview]')).to_be_visible()
    assert page.locator('main form').count()==1
    page.locator('main form button[type=submit]').tap();expect(page.locator('[data-animal-photo-form]')).to_be_visible();queue=automatic.state(page)['queue'];assert len(queue)==2,queue
    parent,photo=queue;assert parent['type']=='create' and not parent['data'].get('photo_uuid');assert photo['base_version']==1 and photo['dependsOn']==[parent['operation_uuid']]
    animal=photo['record_uuid'];image=photo['data']['photo_uuid'];page.reload(wait_until='networkidle');expect(page.locator('[data-photo-preview]')).to_be_visible(timeout=30000)
    ctx.set_offline(False);automatic.wait_synced(page);record=next(r for r in automatic.catalog(page) if r['module']=='animales' and r['record_uuid']==animal);assert record['version']==2 and record['photo_uuid']==image
    page.goto(BASE+'/animales/'+str(record['id'])+'/edit',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"');page.locator('[name=observaciones]').fill('Corrección ficticia junto con fotografía');page.locator('[data-photo-input]').first.set_input_files({'name':'galeria-ficticia.jpg','mimeType':'image/jpeg','buffer':jpg});page.get_by_role('button',name='Guardar Cambios',exact=True).tap();automatic.wait_synced(page)
    record=next(r for r in automatic.catalog(page) if r['module']=='animales' and r['record_uuid']==animal);assert record['version']==3 and record['photo_uuid']!=image and record['observaciones']=='Corrección ficticia junto con fotografía'
    page.goto(BASE+'/animales/'+str(record['id'])+'/edit',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"');ctx.set_offline(True);page.locator('[data-photo-remove]').tap();page.get_by_role('button',name='Guardar Cambios',exact=True).tap();expect(page.locator('[data-animal-photo-form]')).to_be_visible();expect(page.locator('[data-photo-preview]')).to_be_hidden()
    ctx.set_offline(False);automatic.wait_synced(page);record=next(r for r in automatic.catalog(page) if r['module']=='animales' and r['record_uuid']==animal);assert record['version']==4 and record['photo_uuid'] is None
    for width in [390,768,1440]:page.set_viewport_size({'width':width,'height':900});assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    assert not errors,errors
    print(json.dumps({'alta':'animal y foto en la misma confirmación local; dependencia conservada tras recarga','edicion':'datos y foto en una versión','retiro':'offline recuperable, confirmado a versión 4','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False));browser.close()
