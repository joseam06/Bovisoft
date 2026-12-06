"""Focused calendar journey, shared queue and disposable runtime only."""
import os, re, uuid
from playwright.sync_api import sync_playwright, expect
import automatic
BASE='http://127.0.0.1:8097';automatic.BASE=BASE
title='Control calendario '+uuid.uuid4().hex[:8]
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':1440,'height':1000},service_workers='allow')
    ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard')
    page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=150000)
    page.goto(BASE+'/calendario/create',wait_until='networkidle')
    form=page.locator('[data-calendar-form]');form.locator('[name=titulo]').fill(title);form.locator('[name=finca_id]').select_option('1');form.locator('[name=animal_id]').select_option('1');form.locator('[name=fecha]').fill('2027-01-31');form.locator('[name=repeticion]').select_option('mensual');form.locator('[name=hasta]').fill('2027-03-31');form.get_by_role('button',name='Guardar actividad').click();page.wait_for_url(re.compile(r'.*/calendario/\d+$'))
    expect(page.locator('main h1')).to_have_text(title)
    page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=90000)
    page.goto(BASE+'/calendario?vista=dia&fecha=2027-02-28',wait_until='networkidle');expect(page.locator('[data-calendar-grid]')).to_contain_text(title)
    page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=90000)
    ctx.set_offline(True);automatic.offline_link(page,'/calendario?vista=dia&fecha=2027-02-28')
    expect(page.locator('[data-calendar-grid]')).to_contain_text(title)
    page.locator('.calendar-event',has_text=title).click();expect(page.locator('main h1')).to_have_text(title)
    page.locator('[data-calendar-occurrence-link]').click();expect(page.locator('[name=ocurrencia_fecha]')).to_have_value('2027-02-28');page.locator('[name=estado_ocurrencia]').select_option('completada');page.get_by_role('button',name='Guardar actividad').click()
    automatic.offline_link(page,'/calendario?vista=dia&fecha=2027-02-28');expect(page.locator('.calendar-event',has_text=title)).to_have_attribute('data-state','completada')
    page.set_viewport_size({'width':390,'height':844});page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=30000);expect(page.locator('.calendar-event',has_text=title)).to_have_attribute('data-state','completada')
    assert not page.evaluate('document.documentElement.scrollWidth>innerWidth+2')
    assert any(op['module']=='actividades' for op in automatic.state(page)['queue'])
    ctx.set_offline(False);automatic.wait_synced(page)
    page.goto(BASE+'/calendario?vista=dia&fecha=2027-02-28',wait_until='networkidle');expect(page.locator('.calendar-event',has_text=title)).to_have_attribute('data-state','completada')
    page.locator('.calendar-event',has_text=title).click();page.wait_for_url(re.compile(r'.*/calendario/\d+(?:\?.*)?$'));record_url=page.url
    page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=90000)
    ctx.set_offline(True);page.get_by_role('button',name='Eliminar actividad personalizada').click()
    expect(page.get_by_role('button',name='Deshacer eliminación',exact=True)).to_be_visible()
    assert any(op['module']=='actividades' and op['type']=='delete' for op in automatic.state(page)['queue'])
    page.get_by_role('button',name='Deshacer eliminación',exact=True).click()
    expect(page.get_by_role('button',name='Deshacer eliminación',exact=True)).to_have_count(0)
    assert not any(op['module']=='actividades' and op['type']=='delete' for op in automatic.state(page)['queue'])
    automatic.offline_link(page,record_url.replace(BASE,''));expect(page.locator('main h1')).to_have_text(title)
    ctx.set_offline(False);automatic.wait_synced(page)
    assert not errors,errors
    print('PASS Calendario: creación, recurrencia, edición offline, recarga móvil, sincronización y eliminación local deshecha.')
    browser.close()
