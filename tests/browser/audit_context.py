"""New envelope context survives reload; legacy wire stays unchanged."""
import json,os,uuid
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ['BOVISOFT_TEST_URL'];automatic.BASE=BASE
with sync_playwright() as p:
    browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('owner@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineWarm === "true"',timeout=120000)
    record=next(r for r in automatic.catalog(page) if r['module']=='animales' and r.get('nombre')=='Miniatura ficticia de referencia')
    page.goto(BASE+'/animales/'+str(record['id'])+'/edit',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"');ctx.set_offline(True)
    note='Auditoría offline ficticia '+uuid.uuid4().hex[:8];page.locator('[name=observaciones]').fill(note);page.get_by_role('button',name='Guardar Cambios',exact=True).tap();expect(page.locator('[data-animal-photo-form]')).to_be_visible()
    op=automatic.state(page)['queue'][0];assert op['client_context']['origin']=='offline' and op['client_context']['version']==1
    page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"');assert automatic.state(page)['queue'][0]['client_context']==op['client_context']
    ctx.set_offline(False);automatic.wait_synced(page)
    def detail():
        page.goto(BASE+'/administracion/auditoria?module=animales&q='+record['record_uuid'],wait_until='networkidle');page.locator('main a[href*="/administracion/auditoria/"]').first.tap()
    detail();expect(page.locator('main')).to_contain_text('Sin conexión, según lo declarado por el navegador');expect(page.locator('main')).to_contain_text('Momento local declarado:');expect(page.locator('main')).to_contain_text(note)
    page.goto(BASE+'/animales/'+str(record['id'])+'/edit',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"');page.locator('[name=observaciones]').fill(note+' online');page.get_by_role('button',name='Guardar Cambios',exact=True).tap();automatic.wait_synced(page);detail();expect(page.locator('main')).to_contain_text('Online, según lo declarado por el navegador')
    assert not errors,errors
    print(json.dumps({'contexto':'offline persistido tras recarga y online; visibles como declaraciones en auditoría','errores_js':errors},ensure_ascii=False));browser.close()
