"""Focused list/read/cache test; uses the isolated thumbnail fixture."""
import json,os,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ['BOVISOFT_TEST_URL'];automatic.BASE=BASE
def login(page,email,ready=False):
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')
    if ready:page.wait_for_function('document.body.dataset.offlineWarm === "true"',timeout=120000)
with sync_playwright() as p:
    browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    login(page,'owner@example.test',True);records=automatic.catalog(page);record=next(r for r in records if r['module']=='animales' and r.get('nombre')=='Miniatura ficticia de referencia' and r.get('photo_uuid'))
    requests=[];page.on('request',lambda r:requests.append(r.url) if '/fotografias/' in r.url else None)
    page.goto(BASE+'/animales',wait_until='networkidle');target=page.locator('[data-animal-thumb="'+record['record_uuid']+'"]');target.scroll_into_view_if_needed();expect(target.locator('img')).to_be_visible(timeout=30000)
    assert requests and all(url.endswith('/thumb') for url in requests),requests
    page.wait_for_function('document.body.dataset.offlineReady === "true"');ctx.set_offline(True);page.reload(wait_until='networkidle');target=page.locator('[data-animal-thumb="'+record['record_uuid']+'"]');target.scroll_into_view_if_needed();expect(target.locator('img')).to_be_visible(timeout=30000)
    ctx.set_offline(False);page.goto(BASE+'/animales/'+str(record['id']),wait_until='networkidle');expect(page.locator('[data-photo-preview]')).to_be_visible(timeout=30000)
    # A targeted quota failure must preserve the selection and never enqueue a
    # domain operation pointing at a missing local file. Retry uses the same UI.
    photo_bytes=page.request.get(BASE+f'/animales/{record["record_uuid"]}/fotografias/{record["photo_uuid"]}/main').body()
    page.locator('[data-photo-input]').first.set_input_files({'name':'quota-ficticia.jpg','mimeType':'image/jpeg','buffer':photo_bytes})
    page.evaluate('''()=>{const original=IDBObjectStore.prototype.put;IDBObjectStore.prototype.put=function(value,...args){if(value?.accountId?.startsWith('animal-photo:')&&value.payload?.kind==='source'){IDBObjectStore.prototype.put=original;throw new DOMException('Simulated local quota','QuotaExceededError')}return original.call(this,value,...args)}}''')
    page.locator('[data-photo-save]').tap();expect(page.locator('[data-photo-feedback]')).to_contain_text('No hay espacio',timeout=30000);assert not automatic.state(page)['queue'];expect(page.locator('[data-photo-save]')).to_be_enabled()
    page.locator('[data-photo-save]').tap();expect(page.locator('[data-photo-feedback]')).to_contain_text('confirmada por el servidor',timeout=30000)
    evidence=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence';evidence.mkdir(exist_ok=True);page.screenshot(path=str(evidence/'animal-photo-present-390.png'),full_page=True)
    # Re-authentication may clear private object URLs; the ordinary veterinary
    # detail must populate them again after verifying the current session.
    vet=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();vet.on('pageerror',lambda e:errors.append(str(e)));login(vet,'vet@example.test');vet.goto(BASE+'/animales/'+str(record['id']),wait_until='networkidle');expect(vet.locator('[data-photo-preview]')).to_be_visible(timeout=30000)
    assert not errors,errors
    print(json.dumps({'listado':'miniaturas diferidas, sin originales','offline':'miniatura cifrada visible después de recargar','cuota':'fallo simulado sin cola inválida, selección conservada y reintento confirmado','ficha':'propietario y veterinario online visibles tras sesión','errores_js':errors},ensure_ascii=False));browser.close()
