"""Native farm correction, owner audit comparison and confirmed reversal."""
import json,os,tempfile,uuid
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic,consolidation
BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112');automatic.BASE=BASE
with sync_playwright() as p:
    browser=p.chromium.launch();errors=[]
    page=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('owner@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard');consolidation.ready(page)
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    page.goto(BASE+f'/fincas/{farm["id"]}/edit',wait_until='networkidle')
    field=page.locator('[name=descripcion]');previous=field.input_value();label='Auditoría táctil '+uuid.uuid4().hex[:8];field.fill(label)
    page.locator('form').filter(has=field).locator('button[type=submit]').tap()
    for _ in range(200):
        pending=automatic.state(page)['queue']
        if not pending:break
        failures=[op.get('result') for op in pending if op.get('status') in ['error','conflict']]
        assert not failures,failures
        page.wait_for_timeout(100)
    automatic.wait_synced(page)
    page.goto(BASE+'/administracion/auditoria?module=fincas&action=update',wait_until='networkidle')
    page.locator('article a').first.tap();page.wait_for_url('**/administracion/auditoria/*')
    expect(page.locator('main')).to_contain_text(label)
    page.get_by_role('link',name='Revisar posible reversión',exact=True).tap();page.wait_for_url('**/revertir')
    expect(page.locator('main')).to_contain_text('Revisar reversión')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    evidence=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence';evidence.mkdir(exist_ok=True)
    page.screenshot(path=str(evidence/'audit-preview-390.png'),full_page=True)
    page.locator('[name=confirmar]').check()
    with page.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/revertir')) as reverted:
        page.get_by_role('button',name='Confirmar reversión',exact=True).tap()
    assert reverted.value.status==302;page.wait_for_url('**/administracion/auditoria')
    expect(page.locator('article').first).to_contain_text('Reversión')
    for width in [768,1440]:
        page.set_viewport_size({'width':width,'height':900});page.goto(BASE+'/administracion/auditoria',wait_until='networkidle')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    assert not errors,errors
    print(json.dumps({'auditoria':'corrección nativa, comparación, confirmación y nueva reversión','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False))
    browser.close()
