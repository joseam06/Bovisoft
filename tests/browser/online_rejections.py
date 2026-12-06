"""Focused real 422/409 handling and a temporary transport 500, same durable queue."""
import os,re,uuid
from playwright.sync_api import sync_playwright,expect
import automatic,consolidation
BASE='http://127.0.0.1:8099';automatic.BASE=consolidation.BASE=BASE
suffix=uuid.uuid4().hex[:8]
def ready(page):page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=90000)
def save(page):page.locator('main form button[type=submit]').first.click()
def form(page,name):
    page.goto(BASE+'/animales/create',wait_until='networkidle');ready(page);page.locator('main [name=nombre]').fill(name);page.locator('[name=tipo]').select_option('vaca');page.locator('[name=sexo]').select_option('hembra');page.locator('[name=finca_id]').select_option('1')
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');ready(page)
    form(page,'Validación '+suffix)
    # Deliberately bypass the browser constraint to exercise server validation.
    page.locator('[name=numero]').evaluate('(el)=>{el.value="X".repeat(101);el.form.noValidate=true;}');save(page)
    expect(page.locator('#offline-changes')).to_contain_text('No se pudo sincronizar',timeout=45000);assert page.url.endswith('/create');expect(page.locator('[name=nombre]')).to_have_value('Validación '+suffix)
    assert automatic.state(page)['queue'][0]['result']['status']==422
    expect(page.locator('main form button[type=submit]').first).to_be_enabled()
    page.locator('#offline-changes summary').click();page.get_by_role('button',name='Usar versión del servidor',exact=True).click();consolidation.wait_until(page,lambda:not automatic.state(page)['queue'],'El rechazo no se archivó tras la decisión explícita')

    page.goto(BASE+'/animales/1/edit',wait_until='networkidle');ready(page);row=next(r for r in automatic.catalog(page) if r['module']=='animales' and r['id']==1)
    page.locator('[name=nombre]').fill('Borrador que debe conservarse '+suffix);consolidation.update_remote(page,row,'Cambio remoto '+suffix);save(page)
    expect(page.locator('#offline-changes')).to_contain_text('cambió en otro dispositivo',timeout=45000);expect(page.locator('[name=nombre]')).to_have_value('Borrador que debe conservarse '+suffix)
    assert automatic.state(page)['queue'][0]['status']=='conflict';assert next(r for r in automatic.catalog(page) if r['module']=='animales' and r['id']==1)['nombre']!=('Borrador que debe conservarse '+suffix)
    expect(page.locator('main form button[type=submit]').first).to_be_enabled()
    page.locator('#offline-changes summary').click();page.get_by_role('button',name='Usar versión del servidor',exact=True).click();consolidation.wait_until(page,lambda:not automatic.state(page)['queue'],'El conflicto no se archivó')
    print('PASS rechazos reales 422/409: formulario y borrador conservados, sin falso éxito ni sobrescritura.',flush=True)

    attempts=[]
    def fail(route):attempts.append(route.request.post_data_json['operation']);route.fulfill(status=500,json={'message':'Fallo temporal ficticio'})
    ctx.route('**/api/offline/v1/workspace/operations',fail);form(page,'Reintento seguro '+suffix);save(page)
    expect(page.locator('#offline-error')).to_contain_text('No se pudo confirmar',timeout=45000);assert page.url.endswith('/create');assert automatic.state(page)['queue'];expect(page.locator('#offline-indicator-text')).not_to_have_text('Estás usando BoviSoft sin conexión')
    ctx.unroute('**/api/offline/v1/workspace/operations',fail);automatic.wait_synced(page)
    # A confirmation received in the background must not turn the same form
    # submission into a new create operation when the user presses Save again.
    save(page);page.wait_for_url(re.compile(r'.*/animales/\d+$'),timeout=45000);expect(page.locator('main')).not_to_contain_text('Código al sincronizar')
    records=[r for r in automatic.catalog(page) if r.get('nombre')=='Reintento seguro '+suffix];assert len(records)==1;assert len({op['operation_uuid'] for op in attempts})==1
    assert not errors,errors;print('PASS HTTP 500: conserva el envío, distingue error de desconexión y no duplica al confirmar tarde.');browser.close()
