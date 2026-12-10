"""Production through native shared forms; role isolation uses fictitious fixtures."""
import json, os, tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
with sync_playwright() as p:
    browser=p.chromium.launch()
    context=browser.new_context(viewport={'width':390,'height':844},has_touch=True)
    page=context.new_page(); errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill('vet@example.test')
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap()
    page.wait_for_url('**/dashboard')
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    animals=page.request.get(BASE+f'/fincas/{farm["id"]}/animales').json()
    assert animals, 'Ejecuta primero el fixture del recorrido colaborativo con un animal'
    animal=animals[0]
    page.goto(BASE+'/produccion/create',wait_until='networkidle')
    page.locator('[name=finca_id]').select_option(str(farm['id']))
    page.locator('[name=animal_id]').select_option(str(animal['id']))
    page.locator('[name=litros]').fill('12.35')
    page.locator('[name=sesion]').select_option('manana')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    page.locator('form[action$="/produccion"] button[type=submit]').tap()
    page.wait_for_url('**/produccion')
    row=page.locator('tbody tr').filter(has_text=animal['nombre']).first
    expect(row).to_be_visible()
    url=row.locator('a[href*="/produccion/"]').first.get_attribute('href')
    page.goto(url+'/edit',wait_until='networkidle')
    page.locator('[name=litros]').fill('18.75')
    page.locator('form').filter(has=page.locator('[name=litros]')).locator('button[type=submit]').tap()
    page.wait_for_url(url)
    # The established detail card displays one decimal; the edit form retains
    # the stored two-decimal measurement. Verify both without changing design.
    expect(page.locator('main')).to_contain_text('18.8')
    page.goto(url+'/edit',wait_until='networkidle')
    expect(page.locator('[name=litros]')).to_have_value('18.75')
    out=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence'
    page.screenshot(path=str(out/'shared-production-390.png'),full_page=True)
    assert not errors,errors
    print(json.dumps({'produccion':'alta y corrección con toque desde vistas originales','errores_js':errors},ensure_ascii=False))
    browser.close()
