"""Bounded presentation and idle-pull checks on the existing fictitious dataset."""
import os
from playwright.sync_api import sync_playwright,expect
import automatic
BASE='http://127.0.0.1:8101';automatic.BASE=BASE
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
    page.wait_for_timeout(2000);revision=page.evaluate('async()=>{const s=await BoviOfflineStore.security();return (await BoviOfflineStore.automaticWorkspace(s.accountId)).revision;}');pulls=[]
    page.on('response',lambda r:pulls.append(r.status) if '/workspace/changes?' in r.url else None);page.wait_for_timeout(17000)
    assert pulls and all(s==200 for s in pulls);assert revision==page.evaluate('async()=>{const s=await BoviOfflineStore.security();return (await BoviOfflineStore.automaticWorkspace(s.accountId)).revision;}')
    page.goto(BASE+'/alertas',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"');assert 0<page.locator('[data-alert-list=critico] [data-alert-row]').count()<=40
    first=page.locator('[data-alert-list=critico] [data-alert-row]').first.inner_text();page.goto(BASE+'/alertas?critico_page=2',wait_until='networkidle');assert first!=page.locator('[data-alert-list=critico] [data-alert-row]').first.inner_text()
    page.goto(BASE+'/reproduccion',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"');expect(page.locator('[data-reproduction-animals] article')).to_have_count(50)
    page.evaluate("dispatchEvent(new Event('beforeprint'))");assert page.locator('[data-reproduction-animals] article').count()>50;page.evaluate("dispatchEvent(new Event('afterprint'))");expect(page.locator('[data-reproduction-animals] article')).to_have_count(50)
    ctx.set_offline(True);automatic.offline_link(page,'/alertas');before=page.locator('[data-alert-list=critico] [data-alert-row]').first.inner_text();page.locator('[data-alert-list=critico] + nav').get_by_role('button',name='Siguiente').click();assert before!=page.locator('[data-alert-list=critico] [data-alert-row]').first.inner_text()
    automatic.offline_link(page,'/reproduccion');expect(page.locator('[data-reproduction-animals] article')).to_have_count(50);page.locator('[data-reproduction-animals] + nav').get_by_role('button',name='Siguiente').click();assert page.locator('[data-reproduction-animals] article').count()>0
    page.reload(wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"',timeout=30000);expect(page.locator('[data-reproduction-animals] article')).to_have_count(50)
    assert not errors,errors;assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1');print('PASS idle pull without rewriting vault; online/offline paging, full print and offline reload at 390px.');browser.close()
