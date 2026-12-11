"""Native financial form and account-scoped totals on a fictitious shared farm."""
import json,os,uuid
from playwright.sync_api import sync_playwright,expect

BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
with sync_playwright() as p:
    browser=p.chromium.launch()
    ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True)
    page=ctx.new_page();errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill('vet@example.test')
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap()
    page.wait_for_url('**/dashboard')
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    page.goto(BASE+'/finanzas/ingresos/nuevo',wait_until='networkidle')
    page.locator('[name=finca_id]').select_option(str(farm['id']))
    page.locator('[name=tipo]').select_option('otro')
    page.locator('[name=monto]').fill('18.75')
    label='Ingreso compartido '+uuid.uuid4().hex[:8]
    page.locator('[name=descripcion]').fill(label)
    page.locator('form[action$="/finanzas/ingresos"] button[type=submit]').tap()
    page.wait_for_url('**/finanzas')
    for width in [390,768,1440]:
        page.set_viewport_size({'width':width,'height':844})
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
        assert 'COL-UI-PRIVADA' not in page.locator('main').inner_text()
    page.locator('main a[href*="/finanzas/ingresos/"]').filter(has_text='Ver').first.click()
    expect(page.locator('main')).to_contain_text(label)
    assert not errors,errors
    print(json.dumps({'finanzas':'alta confirmada desde formulario nativo, filtros autorizados','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False))
    browser.close()
