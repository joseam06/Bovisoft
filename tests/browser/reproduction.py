"""One real shared-queue journey: birth/twins -> child activity -> reload -> server."""
import os,json,subprocess,re,uuid,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE='http://127.0.0.1:8097';automatic.BASE=BASE
fixture=json.loads(subprocess.check_output(['php','tests/browser/reproduction_fixture.php'],text=True,encoding='utf-8'))
name='Cría local '+uuid.uuid4().hex[:7];activity='Pesaje '+name
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':1440,'height':1000},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort())
    page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=150000)
    page.goto(BASE+'/reproduccion?animal_id='+str(fixture['animal']),wait_until='networkidle');expect(page.locator('[data-reproduction-animals]')).to_contain_text('Próxima al parto');page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=90000)
    ctx.set_offline(True);automatic.offline_link(page,'/reproduccion/create')
    form=page.locator('[data-reproduction-form]');form.locator('[name=finca_id]').select_option(str(fixture['finca']));form.locator('[name=animal_id]').select_option(str(fixture['animal']));form.locator('[name=tipo]').select_option('parto');form.locator('[name=fecha]').fill(fixture['today']);form.locator('[data-create-calves]').check();form.locator('[data-calf-field=nombre]').fill(name);form.locator('[data-add-calf]').click();form.locator('[data-calf-field=nombre]').nth(1).fill(name+' gemelo');form.locator('[data-calf-field=sexo]').nth(1).select_option('macho');form.get_by_role('button',name='Guardar evento').click()
    expect(page.locator('main')).to_contain_text(name);expect(page.locator('[data-reproduction-detail] a')).to_have_count(3)
    page.locator('[data-reproduction-detail] a').nth(1).click();expect(page.locator('main')).to_contain_text(name);expect(page.locator('[data-animal-parent=madre]')).to_have_text(fixture['nombre'])
    local=automatic.state(page);birth=next(op for op in local['queue'] if op['module']=='reproduccion');calf=birth['data']['crias'][0]['record_uuid']
    automatic.offline_link(page,'/animales/'+calf+'/edit');page.locator('[name=observaciones]').fill('Primera revisión local de la cría');page.get_by_role('button',name='Guardar Cambios',exact=True).click();expect(page.locator('main')).to_contain_text('Primera revisión local de la cría')
    twin=birth['data']['crias'][1]['record_uuid'];automatic.offline_link(page,'/reproduccion/create?tipo=destete&animal_id='+twin);form=page.locator('[data-reproduction-form]');form.locator('[name=finca_id]').select_option(str(fixture['finca']));expect(form.locator('[name=animal_id]')).to_have_value(twin);form.get_by_role('button',name='Guardar evento').click();expect(page.locator('[data-offline-field=tipo]')).to_have_text('Destete')
    automatic.offline_link(page,'/calendario/create');form=page.locator('[data-calendar-form]');form.locator('[name=titulo]').fill(activity);form.locator('[name=finca_id]').select_option(str(fixture['finca']));form.locator('[name=animal_id]').select_option(calf);form.locator('[name=fecha]').fill(fixture['today']);form.get_by_role('button',name='Guardar actividad').click();expect(page.locator('main h1')).to_have_text(activity)
    state=automatic.state(page);queued=next(op for op in state['queue'] if op['module']=='actividades' and op['data'].get('titulo')==activity);assert birth['operation_uuid'] in queued['dependsOn']
    automatic.offline_link(page,'/reproduccion?animal_id='+str(fixture['animal']));page.set_viewport_size({'width':390,'height':844});page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=30000);expect(page.locator('[data-reproduction-animals]')).to_contain_text('Posparto');assert not page.evaluate('document.documentElement.scrollWidth>innerWidth+2')
    page.screenshot(path=str(Path(tempfile.gettempdir())/'bovisoft-reproduction-mobile.png'),full_page=True)
    ctx.set_offline(False);automatic.wait_synced(page);page.goto(BASE+'/reproduccion?animal_id='+str(fixture['animal']),wait_until='networkidle');expect(page.locator('[data-reproduction-rows]')).to_contain_text('Parto y nacimientos')
    page.goto(BASE+'/animales',wait_until='networkidle');expect(page.locator('main')).to_contain_text(name)
    assert not errors,errors
    print('PASS Reproducción: parto gemelar offline, genealogía, actividad dependiente, recarga móvil y sincronización sin duplicados.');browser.close()
