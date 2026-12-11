import json,os,tempfile,uuid,time
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ['BOVISOFT_TEST_URL'];automatic.BASE=BASE
def login(page,email):
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')
with sync_playwright() as p:
    browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)));login(page,'owner@example.test');page.goto(BASE+'/perfil',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"',timeout=120000)
    for width in [390,768,1440]:
        page.set_viewport_size({'width':width,'height':900});page.get_by_role('link',name='Seguridad y acceso',exact=True).click();expect(page.locator('[data-profile-security]')).to_have_attribute('open','');assert page.evaluate('document.documentElement.scrollWidth<=innerWidth');assert page.locator('.profile-heading h1').bounding_box()['height']<80
    if os.getenv('BOVISOFT_PROFILE_LAYOUT_ONLY'):
        page.set_viewport_size({'width':390,'height':844});page.goto(BASE+'/perfil',wait_until='networkidle');page.screenshot(path=str(Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence/profile-390.png'),full_page=True);print('PASS distribución de perfil 390/768/1440, sin repetir escrituras.');browser.close();raise SystemExit(0)
    page.set_viewport_size({'width':390,'height':844});page.get_by_role('link',name='Información personal',exact=True).tap();ctx.set_offline(True);name='Perfil offline ficticio '+uuid.uuid4().hex[:6];page.locator('[name=name]').fill(name);page.locator('form').filter(has=page.locator('[name=name]')).get_by_role('button',name='Guardar cambios').tap();deadline=time.monotonic()+30
    while not automatic.state(page)['queue']:
        assert time.monotonic()<deadline;page.wait_for_timeout(100)
    page.reload(wait_until='networkidle');expect(page.locator('[name=name]')).to_have_value(name,timeout=30000);expect(page.locator('[data-account-role]').first).to_have_text('Propietario');ctx.set_offline(False);automatic.wait_synced(page)
    evidence=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence';evidence.mkdir(exist_ok=True);page.goto(BASE+'/perfil',wait_until='networkidle');page.screenshot(path=str(evidence/'profile-390.png'),full_page=True)
    vet=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();vet.on('pageerror',lambda e:errors.append(str(e)));login(vet,'vet@example.test');vet.goto(BASE+'/perfil',wait_until='networkidle');vet.get_by_role('link',name='Mis vinculaciones').tap();expect(vet.locator('#vinculaciones')).to_contain_text('COL-UI-A');expect(vet.locator('#vinculaciones')).not_to_contain_text('COL-UI-PRIVADA');expect(vet.locator('[data-account-role]').first).to_have_text('Veterinario');assert not errors,errors
    print(json.dumps({'perfil':'secciones accesibles, nombre offline persistente y sincronizado, vinculaciones por rol','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False));browser.close()
