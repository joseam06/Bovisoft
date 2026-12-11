"""Vet soft delete; owner native restore/review/strong permanent confirmation."""
import json,os,re,tempfile,uuid
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
def login(page,email):
    page.bring_to_front();page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')
with sync_playwright() as p:
    browser=p.chromium.launch();errors=[]
    vet=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();vet.on('pageerror',lambda e:errors.append(str(e)));vet.on('dialog',lambda d:d.accept())
    login(vet,'vet@example.test');farm=next(f for f in vet.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    name='Potrero recuperable '+uuid.uuid4().hex[:8];vet.goto(BASE+'/potreros/create',wait_until='networkidle')
    vet.locator('[name=nombre]').fill(name);vet.locator('[name=finca_id]').select_option(str(farm['id']))
    with vet.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/potreros')) as created:vet.locator('form[action$="/potreros"] button[type=submit]').tap()
    assert created.value.status==302
    record=next(r for r in vet.request.get(BASE+f'/api/fincas/{farm["id"]}/potreros').json() if r['nombre']==name)
    def remove():
        vet.bring_to_front();vet.goto(BASE+f'/potreros/{record["id"]}',wait_until='networkidle')
        with vet.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/potreros/'+str(record['id']))) as deleted:
            vet.locator('form').filter(has=vet.locator('[name=_method][value=DELETE]')).locator('button[type=submit]').tap()
        assert deleted.value.status==302
    remove()
    owner=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();owner.on('pageerror',lambda e:errors.append(str(e)))
    login(owner,'owner@example.test');owner.goto(BASE+'/administracion/papelera?module=potreros',wait_until='networkidle');owner.get_by_role('link').filter(has_text=name).tap()
    expect(owner.locator('main')).to_contain_text('Relaciones originales')
    evidence=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence';evidence.mkdir(exist_ok=True);owner.screenshot(path=str(evidence/'trash-390.png'),full_page=True)
    form=owner.locator('form[action$="/restaurar"]');form.locator('[name=confirmar]').check()
    with owner.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/restaurar')) as restored:form.get_by_role('button',name='Restaurar registro').tap()
    assert restored.value.status==302
    assert vet.request.get(BASE+f'/potreros/{record["id"]}').status==200
    remove();owner.bring_to_front();owner.goto(BASE+'/administracion/papelera?module=potreros',wait_until='networkidle');owner.get_by_role('link').filter(has_text=name).tap()
    expect(owner.locator('h1')).to_have_text(re.compile(r'Revisar POT-\d+'));target=owner.url
    with owner.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/revisar')) as reviewed:owner.get_by_role('button',name='Revisado: conservar en papelera').tap()
    assert reviewed.value.status==302;owner.goto(target,wait_until='networkidle')
    code=re.search(r'POT-\d+',owner.locator('h1').inner_text()).group()
    purge=owner.locator('form').filter(has=owner.locator('[name=codigo_confirmacion]'));purge.locator('[name=codigo_confirmacion]').fill(code);purge.locator('[name=current_password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);purge.locator('[name=confirmar]').check()
    with owner.expect_response(lambda r:r.request.method=='POST' and r.url==target) as purged:purge.get_by_role('button',name='Eliminar definitivamente').tap()
    assert purged.value.status==302
    assert vet.request.get(BASE+f'/potreros/{record["id"]}').status==404
    for width in [390,768,1440]:
        owner.set_viewport_size({'width':width,'height':900});owner.goto(BASE+'/administracion/papelera?module=potreros',wait_until='networkidle')
        assert owner.evaluate('document.documentElement.scrollWidth<=innerWidth')
    assert not errors,errors
    print(json.dumps({'papelera':'borrado veterinario, restauración, revisión y purga con contraseña/código nativos','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False));browser.close()
