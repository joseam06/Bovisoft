"""Shared health native form plus owner offline edit/reload/reconnect regression."""
import json, os, uuid
from playwright.sync_api import sync_playwright, expect
import automatic, consolidation

BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
automatic.BASE=BASE

def login(page,email):
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill(email)
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap()
    page.wait_for_url('**/dashboard')

with sync_playwright() as p:
    browser=p.chromium.launch()
    context=browser.new_context(viewport={'width':390,'height':844},has_touch=True)
    page=context.new_page(); errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    login(page,'vet@example.test')
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    animal=page.request.get(BASE+f'/fincas/{farm["id"]}/animales').json()[0]
    name='Vacuna compartida '+uuid.uuid4().hex[:8]
    page.goto(BASE+'/salud/create',wait_until='networkidle')
    page.locator('[name=finca_id]').select_option(str(farm['id']))
    page.locator('[name=animal_id]').select_option(str(animal['id']))
    page.locator('[name=tipo]').select_option('vacunacion')
    page.locator('[name=nombre_producto]').fill(name)
    page.locator('[name=estado]').select_option('completado')
    page.locator('form[action$="/salud"] button[type=submit]').tap()
    page.wait_for_url('**/salud')
    page.goto(BASE+'/salud/preventivo',wait_until='networkidle')
    row=page.locator('tbody tr').filter(has_text=name)
    expect(row).to_be_visible()
    url=row.locator('a[href*="/salud/"]').first.get_attribute('href')
    if url.endswith('/edit'): url=url[:-5]
    page.goto(url+'/edit',wait_until='networkidle')
    expect(page.locator('[name=animal_id]')).to_have_value(str(animal['id']))
    expect(page.locator('[name=finca_id]')).to_have_value(str(farm['id']))
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    context.close()
    context=browser.new_context(viewport={'width':390,'height':844},has_touch=True)
    page=context.new_page()
    page.on('pageerror',lambda e: errors.append(str(e)))
    login(page,'owner@example.test')
    consolidation.ready(page)
    page.goto(url+'/edit',wait_until='networkidle')
    page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=90000)
    context.set_offline(True)
    page.reload(wait_until='networkidle')
    page.wait_for_function('document.body.dataset.offlineReady==="true"')
    expect(page.locator('[name=animal_id]')).to_have_value(str(animal['id']))
    expect(page.locator('[name=finca_id]')).to_have_value(str(farm['id']))
    note='Corrección offline '+uuid.uuid4().hex[:8]
    page.locator('[name=observaciones]').fill(note)
    page.locator('form').filter(has=page.locator('[name=observaciones]')).locator('button[type=submit]').tap()
    consolidation.wait_until(page,lambda:len(automatic.state(page)['queue'])==1,'No se guardó el cambio local')
    operation=automatic.state(page)['queue'][0]
    assert operation['data']['animal_uuid']==animal['client_uuid']
    page.reload(wait_until='networkidle')
    page.wait_for_function('document.body.dataset.offlineReady==="true"')
    assert automatic.state(page)['queue'][0]['operation_uuid']==operation['operation_uuid']
    context.set_offline(False)
    automatic.wait_synced(page)
    response=page.request.get(url+'/edit')
    assert response.status==200 and note in response.text()
    assert 'name="base_version" value="2"' in response.text(), 'La corrección debe confirmarse una sola vez'
    assert not errors,errors
    print(json.dumps({'sanidad_compartida':'alta nativa y asociaciones correctas','offline_propietario':'edición, recarga y confirmación única','errores_js':errors},ensure_ascii=False))
    browser.close()
