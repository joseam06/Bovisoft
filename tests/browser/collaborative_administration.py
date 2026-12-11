"""Normal touch invitation, acceptance and per-farm suspension/reactivation."""
import json,os,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
def login(page,email):
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')
with sync_playwright() as p:
    browser=p.chromium.launch();errors=[];evidence=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence';evidence.mkdir(exist_ok=True)
    owner=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();owner.on('pageerror',lambda e:errors.append(str(e)))
    login(owner,'owner@example.test');owner.goto(BASE+'/administracion',wait_until='networkidle')
    form=owner.locator('form[action$="/administracion/invitaciones"]')
    form.locator('[name=email]').fill('vet@example.test');form.get_by_label('COL-UI-A',exact=True).check()
    form.locator('button[type=submit]').tap();owner.wait_for_url('**/administracion')
    expect(owner.locator('main')).to_contain_text('Invitación creada')
    vet=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();vet.on('pageerror',lambda e:errors.append(str(e)))
    login(vet,'vet@example.test');vet.goto(BASE+'/invitaciones',wait_until='networkidle')
    expect(vet.locator('main')).to_contain_text('COL-UI-A')
    with vet.expect_response(lambda r:r.request.method=='POST' and '/invitaciones/' in r.url) as accepted:
        vet.get_by_role('button',name='Aceptar invitación',exact=True).first.tap()
    assert accepted.value.status==302
    expect(vet.locator('main')).to_contain_text('No tienes invitaciones pendientes')
    assert any(f['nombre']=='COL-UI-A' for f in vet.request.get(BASE+'/api/fincas/mapa').json())
    owner.bring_to_front();owner.goto(BASE+'/administracion',wait_until='networkidle')
    member=owner.locator('article').filter(has_text='Prueba ficticia vet').filter(has_text='COL-UI-A').first
    with owner.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/administracion/asignaciones')) as suspended:
        member.get_by_role('button',name='Suspender',exact=True).tap()
    assert suspended.value.status==302
    farms=vet.request.get(BASE+'/api/fincas/mapa').json()
    assert not any(f['nombre']=='COL-UI-A' for f in farms)
    assert any(f['nombre']=='COL-UI-B' for f in farms)
    with owner.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/administracion/asignaciones')) as reactivated:
        owner.locator('article').filter(has_text='Prueba ficticia vet').filter(has_text='COL-UI-A').first.get_by_role('button',name='Reactivar',exact=True).tap()
    assert reactivated.value.status==302
    for width in [390,768,1440]:
        owner.set_viewport_size({'width':width,'height':900});owner.goto(BASE+'/administracion',wait_until='networkidle')
        assert owner.evaluate('document.documentElement.scrollWidth<=innerWidth')
        if width!=768:owner.screenshot(path=str(evidence/f'administration-{width}.png'),full_page=True)
    assert vet.request.get(BASE+'/administracion').status==404
    assert not errors,errors
    print(json.dumps({'flujo':'invitación, aceptación, suspensión individual y reactivación nativas','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False))
    browser.close()
