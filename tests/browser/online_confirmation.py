"""Real PostgreSQL writes, interrupted confirmations, offline dependencies and reopen."""
import json,os,re,tempfile,uuid
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ.get('BOVISOFT_TEST_URL','http://127.0.0.1:8099');automatic.BASE=BASE
suffix=uuid.uuid4().hex[:8]
def login(page):
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
def fill_animal(page,name,farm='1'):
    page.locator('main [name=nombre]').fill(name);page.locator('main [name=tipo]').select_option('vaca');page.locator('main [name=sexo]').select_option('hembra');page.locator('main [name=finca_id]').select_option(farm)
def save(page):page.locator('main form button[type=submit]').first.click()
def code(page):
    expect(page.locator('main')).not_to_contain_text('Código al sincronizar');assert re.search(r'ANI-\d+',page.locator('main').inner_text())
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':1440,'height':950},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)));page.on('dialog',lambda d:d.accept());login(page)
    sent=[];lost=[];lose_next=[False];foreground_check=[True]
    def transport(route):
        operation=route.request.post_data_json['operation'];sent.append(operation)
        if lose_next[0]:
            lose_next[0]=False;response=route.fetch();reply=response.json();assert reply['status']==201;lost.append(reply);route.abort('failed');ctx.set_offline(True);return
        if operation['type']=='create' and foreground_check[0]:
            assert 'Sincronizando' not in page.locator('#offline-indicator-text').inner_text() or not page.locator('#offline-indicator').is_visible()
        route.continue_()
    ctx.route('**/api/offline/v1/workspace/operations',transport)
    if os.environ.get('BOVISOFT_CONFIRMATION_SCENARIO')!='offline':
        page.goto(BASE+'/animales/create',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"');fill_animal(page,'Luna online '+suffix);save(page);page.wait_for_url(re.compile(r'.*/animales/\d+$'),timeout=45000);code(page);animal_url=page.url
        assert not automatic.state(page)['queue'];expect(page.locator('#offline-indicator')).to_be_hidden()
        page.goto(animal_url+'/edit',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"');page.locator('[name=nombre]').fill('Luna corregida '+suffix);save(page);page.wait_for_url(animal_url,timeout=45000);expect(page.locator('main')).to_contain_text('Luna corregida '+suffix);code(page)
        page.locator('#global-search-input').fill('Luna corregida '+suffix);expect(page.locator('[data-search-list]')).to_contain_text('Luna corregida '+suffix);page.keyboard.press('Escape')
        page.locator('main form').filter(has=page.locator('[name=_method][value=DELETE]')).locator('button[type=submit]').click();page.wait_for_url(BASE+'/animales',timeout=45000);assert not automatic.state(page)['queue']
        print('PASS online: creación/código oficial, edición, buscador y eliminación confirmados.',flush=True);foreground_check[0]=False

        page.goto(BASE+'/animales/create',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"');fill_animal(page,'Luna respuesta perdida '+suffix);lose_next[0]=True;save(page)
        page.wait_for_url(re.compile(r'.*/animales/[a-f0-9-]{36}$'),timeout=45000);expect(page.locator('main')).to_contain_text('Código al sincronizar');operation=automatic.state(page)['queue'][0];assert operation['started'];assert operation['operation_uuid']==lost[0]['operation_uuid']
        page.reload(wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=30000);assert automatic.state(page)['queue'][0]['operation_uuid']==operation['operation_uuid']
        ctx.set_offline(False);automatic.wait_synced(page);page.wait_for_url(re.compile(r'.*/animales/\d+$'));code(page)
        assert len([r for r in automatic.catalog(page) if r.get('nombre')=='Luna respuesta perdida '+suffix])==1
        attempts=[op for op in sent if op['operation_uuid']==operation['operation_uuid']];assert len(attempts)>=2 and all(op==attempts[0] for op in attempts)
        print('PASS respuesta perdida: misma operación/UUID, recarga offline, una fila y ficha actualizada sin recarga manual.',flush=True)

    foreground_check[0]=False
    page.set_viewport_size({'width':390,'height':844});ctx.set_offline(True);automatic.offline_link(page,'/fincas/create');page.locator('main [name=nombre]').fill('Finca dependiente '+suffix);page.locator('main [name=latitud]').fill('4.551');page.locator('main [name=longitud]').fill('-74.123');save(page);page.wait_for_url(re.compile(r'.*/fincas/[a-f0-9-]{36}$'));farm=page.url.split('/')[-1]
    automatic.offline_link(page,'/animales/create?finca='+farm);fill_animal(page,'Cría dependiente '+suffix,farm);save(page);page.wait_for_url(re.compile(r'.*/animales/[a-f0-9-]{36}$'));child=page.url.split('/')[-1]
    automatic.offline_link(page,'/animales/'+child+'/edit');page.locator('[name=nombre]').fill('Cría editada '+suffix);save(page);page.wait_for_url(BASE+'/animales/'+child)
    page.get_by_role('button',name='Eliminar',exact=True).click();expect(page.get_by_role('button',name='Deshacer eliminación',exact=True)).to_be_visible();page.get_by_role('button',name='Deshacer eliminación',exact=True).click();expect(page.get_by_role('button',name='Deshacer eliminación',exact=True)).to_have_count(0)
    automatic.offline_link(page,'/animales/'+child);page.get_by_role('button',name='Eliminar',exact=True).click();expect(page.get_by_role('button',name='Deshacer eliminación',exact=True)).to_be_visible()
    page.reload(wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=30000);assert any(op['type']=='delete' for op in automatic.state(page)['queue'])
    # Close/reopen the page with the same origin storage, not a clean context.
    page.close();page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)));page.goto(BASE+'/animales',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=30000);assert len(automatic.state(page)['queue'])>=4
    ctx.set_offline(False);automatic.wait_synced(page);rows=automatic.catalog(page);assert any(r.get('nombre')=='Finca dependiente '+suffix for r in rows);assert not any(r['record_uuid']==child for r in rows)
    child_ops=[op for op in sent if op['record_uuid']==child];assert [op['type'] for op in child_ops]==['create','update','delete'];assert next(i for i,op in enumerate(sent) if op['record_uuid']==farm)<next(i for i,op in enumerate(sent) if op['record_uuid']==child)
    assert not errors,errors
    print('PASS offline móvil: finca/animal dependientes, edición, eliminación/deshacer, recarga/reapertura y orden de sincronización.');browser.close()
