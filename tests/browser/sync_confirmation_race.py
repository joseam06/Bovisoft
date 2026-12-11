"""Reproduce the empty-queue interval BEFORE a native write commits to IDB."""
import json,os,time,uuid
from playwright.sync_api import sync_playwright,expect
import automatic,consolidation
BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112');automatic.BASE=BASE
with sync_playwright() as p:
    browser=p.chromium.launch();page=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page()
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('owner@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard');consolidation.ready(page)
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    page.goto(BASE+f'/fincas/{farm["id"]}/edit',wait_until='networkidle')
    page.evaluate('''()=>{
        const original=crypto.subtle.encrypt.bind(crypto.subtle);
        crypto.subtle.encrypt=async(...args)=>{
            if(!window.__heldWrite&&[...document.querySelectorAll('button:disabled')].some(n=>/^Guardando/.test(n.textContent.trim()))){
                window.__heldWrite=true;
                // Controlled encryption/storage latency, not an enlarged test timeout.
                await new Promise(resolve=>setTimeout(resolve,1000));
            }
            return original(...args);
        };
    }''')
    label='Confirmación real '+uuid.uuid4().hex[:8];field=page.locator('[name=descripcion]');field.fill(label)
    page.locator('form').filter(has=field).locator('button[type=submit]').tap()
    page.wait_for_function('window.__heldWrite===true')
    initial=automatic.state(page);busy=page.locator('button:disabled').evaluate_all("nodes=>nodes.some(n=>/^Guardando/.test(n.textContent.trim()))")
    assert not initial['queue'] and busy,'No se reprodujo el intervalo previo a persistir'
    start=time.monotonic();automatic.wait_synced(page)
    assert not automatic.state(page)['queue']
    page.goto(BASE+'/administracion/auditoria?module=fincas&action=update',wait_until='networkidle');page.locator('article a').first.tap()
    expect(page.locator('main')).to_contain_text(label)
    print(json.dumps({'causa':'cola vacía antes del commit local con formulario todavía guardando','cola_inicial':len(initial['queue']),'guardando_inicial':busy,'confirmacion_real_ms':round((time.monotonic()-start)*1000)},ensure_ascii=False))
    browser.close()
