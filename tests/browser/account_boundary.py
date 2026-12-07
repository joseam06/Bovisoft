"""Only the affected logout/relogin boundary, preserving pending records in two tabs."""
import os,json
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ.get('BOVISOFT_TEST_URL','http://127.0.0.1:8099');automatic.BASE=BASE
with sync_playwright() as p:
    mobile=os.environ.get('BOVISOFT_BOUNDARY_MOBILE')=='1'
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(service_workers='allow',viewport={'width':390 if mobile else 1440,'height':844});ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page();events=[]
    page.on('response',lambda r:events.append({'path':r.url.split(BASE)[-1],'status':r.status}) if any(x in r.url for x in ['/login','/logout','/offline/session']) else None)
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
    other=ctx.new_page();other.goto(BASE+'/dashboard',wait_until='networkidle');other.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=60000)
    ctx.set_offline(True);automatic.offline_link(page,'/animales/100/edit');page.locator('[name=nombre]').fill('Pendiente privado de A');page.get_by_role('button',name='Guardar Cambios').click();page.wait_for_url(BASE+'/animales/100');assert automatic.state(page)['queue']
    if mobile:
        page.reload(wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=30000);page.locator('#global-search-input').fill('Pendiente privado de A');expect(page.locator('[data-search-list]')).to_contain_text('Pendiente privado de A')
    page.locator('form[action$="/logout"]').first.evaluate('(form)=>form.requestSubmit()');page.wait_for_url('**/dashboard');page.wait_for_function('BoviOfflineStore.security().then(s=>s.accountId===null&&s.pendingLogout)');expect(other.locator('body')).to_contain_text('bloqueado',timeout=30000)
    ctx.set_offline(False);page.wait_for_function('BoviOfflineStore.security().then(s=>s.accountId===null&&!s.pendingLogout)',timeout=60000);page.goto(BASE+'/login',wait_until='networkidle')
    if not page.locator('[name=email]').count():
        print(json.dumps({'url':page.url,'title':page.title(),'text':page.locator('body').inner_text()[:800],'events':events},ensure_ascii=True));raise AssertionError('El formulario de acceso no quedó disponible')
    page.locator('[name=email]').fill('search-other@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=60000)
    page.locator('#global-search-input').fill('Pendiente privado de A');expect(page.locator('[data-search-status]')).to_contain_text('Sin coincidencias',timeout=30000);expect(page.locator('[data-search-list] [role=option]')).to_have_count(0)
    assert not any(e['status']==419 for e in events),events
    print('PASS cierre offline con pendientes, bloqueo en otra pestaña, acceso de B sin 419 y búsqueda aislada; recarga móvil: '+str(mobile));browser.close()
