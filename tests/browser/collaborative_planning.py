"""Native planning/reproduction forms and historical selection after an owner move."""
import json,os,uuid,re
from playwright.sync_api import sync_playwright,expect
import automatic,consolidation

BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112');automatic.BASE=BASE
def login(page,email):
    page.bring_to_front()
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')

with sync_playwright() as p:
    browser=p.chromium.launch();errors=[]
    ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)))
    login(page,'vet@example.test')
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    animal=page.request.get(BASE+f'/fincas/{farm["id"]}/animales').json()[0]
    label='Agenda veterinaria '+uuid.uuid4().hex[:8]
    page.goto(BASE+'/calendario/create',wait_until='networkidle')
    page.locator('[name=titulo]').fill(label);page.locator('[name=finca_id]').select_option(str(farm['id']));page.locator('[name=animal_id]').select_option(str(animal['id']))
    page.locator('form[data-calendar-form] button[type=submit]').tap();page.wait_for_url(re.compile(re.escape(BASE)+r'/calendario/\d+$'));activity_url=page.url
    expect(page.locator('main')).to_contain_text(label)
    page.goto(BASE+'/reproduccion/create?tipo=celo',wait_until='networkidle')
    page.locator('[name=tipo]').select_option('celo');page.locator('[name=finca_id]').select_option(str(farm['id']));page.locator('[name=animal_id]').select_option(str(animal['id']));page.locator('[name=observaciones]').fill(label)
    expect(page.locator('[name=animal_id]')).to_have_value(str(animal['id']))
    page.locator('form[data-reproduction-form] button[type=submit]').tap()
    page.wait_for_url(re.compile(re.escape(BASE)+r'/reproduccion/\d+$'));reproduction_url=page.url
    expect(page.locator('main')).to_contain_text(label)
    owner_ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);owner=owner_ctx.new_page();owner.on('pageerror',lambda e:errors.append(str(e)))
    login(owner,'owner@example.test');consolidation.ready(owner)
    private=next(f for f in owner.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-PRIVADA')
    owner.goto(BASE+f'/animales/{animal["id"]}/edit',wait_until='networkidle');owner.wait_for_function('document.body.dataset.offlineReady==="true"')
    owner.locator('[name=finca_id]').select_option(str(private['id']));owner.locator('[name=nombre]').fill('Nombre privado '+label)
    owner.locator('form').filter(has=owner.locator('[name=nombre]')).locator('button[type=submit]').tap();automatic.wait_synced(owner)
    consolidation.wait_until(owner,lambda:any(a['id']==animal['id'] for a in owner.request.get(BASE+f'/fincas/{private["id"]}/animales').json()),'No se confirmó el traslado propietario',seconds=20)
    page.bring_to_front()
    page.goto(reproduction_url+'/edit',wait_until='networkidle')
    expect(page.locator('[name=animal_id]')).to_have_value(str(animal['id']))
    assert 'Nombre privado '+label not in page.locator('main').inner_text()
    page.locator('[name=observaciones]').fill(label+' histórico')
    page.locator('form[data-reproduction-form] button[type=submit]').tap();page.wait_for_url(reproduction_url)
    expect(page.locator('main')).to_contain_text(label+' histórico')
    page.goto(activity_url+'/edit',wait_until='networkidle')
    expect(page.locator('[name=animal_id]')).to_have_value(str(animal['id']))
    page.locator('[name=titulo]').fill(label+' corregida')
    page.locator('form[data-calendar-form] button[type=submit]').tap();page.wait_for_url(activity_url)
    expect(page.locator('main')).to_contain_text(label+' corregida')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    assert not errors,errors
    print(json.dumps({'calendario_reproduccion':'altas y correcciones nativas con toque','traslado_remoto':'referencia histórica preservada sin nombre privado','errores_js':errors},ensure_ascii=False))
    browser.close()
