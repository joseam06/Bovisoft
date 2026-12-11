"""Assigned-farm dashboard, alert and report navigation in the normal UI."""
import json,os
from playwright.sync_api import sync_playwright,expect

BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
with sync_playwright() as p:
    browser=p.chromium.launch();errors=[]
    ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True)
    page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill('vet@example.test')
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    for path in ['/dashboard','/dashboard?finca_id='+str(farm['id']),'/alertas','/reportes']:
        response=page.goto(BASE+path,wait_until='networkidle');assert response.status==200
        expect(page.locator('main')).not_to_contain_text('COL-UI-PRIVADA')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),path
    for width in [768,1440]:
        page.set_viewport_size({'width':width,'height':900})
        page.goto(BASE+'/dashboard',wait_until='networkidle')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    assert not errors,errors
    print(json.dumps({'pantallas':['dashboard','filtro finca','alertas','reportes'],'anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False))
    browser.close()
