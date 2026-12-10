"""Shared farm/animal native screens, with actual touch form submission."""
import json, os, tempfile, uuid
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

BASE=os.getenv('BOVISOFT_TEST_URL','http://127.0.0.1:8112')
OUT=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence'

with sync_playwright() as p:
    browser=p.chromium.launch()
    context=browser.new_context(viewport={'width':390,'height':844},has_touch=True)
    page=context.new_page(); errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill('vet@example.test')
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap()
    page.wait_for_url('**/dashboard')
    session=page.request.get(BASE+'/offline/session').json()
    assert session['profile']['account_role']=='veterinario'
    assert not session['workspace_enabled'], 'El contrato colaborativo offline sigue pendiente de fase 9'
    farms=page.request.get(BASE+'/api/fincas/mapa').json()
    assert sorted(f['nombre'] for f in farms)==['COL-UI-A','COL-UI-B']
    farm=next(f for f in farms if f['nombre']=='COL-UI-A')
    page.goto(BASE+'/fincas',wait_until='networkidle')
    expect(page.get_by_role('link',name='Nueva Finca')).to_have_count(0)
    assert 'COL-UI-PRIVADA' not in page.locator('main').inner_text()
    for width in [390,768,1440]:
        page.set_viewport_size({'width':width,'height':844})
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
        page.screenshot(path=str(OUT/f'shared-farms-{width}.png'),full_page=True)
    page.set_viewport_size({'width':390,'height':844})
    page.goto(BASE+'/animales/create',wait_until='networkidle')
    name='Animal compartido '+uuid.uuid4().hex[:8]
    page.locator('[name=finca_id]').select_option(str(farm['id']))
    page.locator('[name=nombre]').fill(name)
    page.locator('[name=tipo]').select_option('vaca')
    page.locator('[name=sexo]').select_option('hembra')
    page.locator('form[action$="/animales"] button[type=submit]').tap()
    page.wait_for_url('**/animales')
    row=page.locator('tr').filter(has_text=name)
    expect(row).to_be_visible()
    detail=row.locator('a[href]').filter(has=page.locator('i.fa-eye')).first
    if not detail.count(): detail=row.locator('a[href*="/animales/"]').first
    url=detail.get_attribute('href')
    page.goto(url+'/edit',wait_until='networkidle')
    page.locator('[name=nombre]').fill(name+' corregido')
    page.locator('form').filter(has=page.locator('[name=nombre]')).locator('button[type=submit]').tap()
    page.wait_for_url(url)
    expect(page.locator('main')).to_contain_text(name+' corregido')
    assert not errors,errors
    print(json.dumps({'fincas_autorizadas':len(farms),'crud_animal':'creación y edición nativas con toque','anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False))
    browser.close()
