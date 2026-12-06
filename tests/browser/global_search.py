"""One grouped search journey: server, pagination, offline writes, reload, logout/account switch."""
import os,re,json
from playwright.sync_api import sync_playwright,expect
import automatic,consolidation
BASE=os.environ.get('BOVISOFT_TEST_URL','http://127.0.0.1:8097');automatic.BASE=consolidation.BASE=BASE
with sync_playwright() as p:
    engine=os.environ.get('BOVISOFT_TEST_BROWSER','chromium');assert engine in ['chromium','firefox']
    browser=getattr(p,engine).launch(headless=True);ctx=browser.new_context(viewport={'width':1440,'height':900},service_workers='allow')
    ctx.route(re.compile(r'^https?://(?!'+re.escape(BASE.split('://',1)[1])+r'(?:/|$))'),lambda r:r.abort())
    page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard')
    page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=150000)
    search=page.locator('#global-search-input');results=page.locator('[data-search-list] [role=option]')
    search.fill('PERF-A-100');expect(results.first).to_contain_text('PERF-A-100',timeout=20000);search.press('ArrowDown');search.press('Enter');page.wait_for_url('**/animales/100?encontrado=*');expect(page.locator('.global-search-found')).to_be_visible(timeout=20000)
    page.goto(BASE+'/dashboard',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=30000);search=page.locator('#global-search-input');search.fill('PERF');expect(page.locator('[data-search-more]')).to_be_visible(timeout=20000);page.locator('[data-search-more]').click();page.locator('[data-search-module]').select_option('animales');expect(results).to_have_count(20,timeout=20000);first=results.first.text_content();page.locator('[data-search-next]').click();expect(results.first).not_to_have_text(first,timeout=20000)
    print('Online: vistas previas, selección por teclado, destino y paginación verificados.',flush=True)
    page.set_viewport_size({'width':390,'height':820});ctx.set_offline(True);search.fill('PERF-A-100');expect(results.first).to_contain_text('PERF-A-100',timeout=20000);results.first.click();expect(page.locator('.global-search-found')).to_be_visible();automatic.offline_link(page,'/animales/100/edit');page.locator('[name=nombre]').fill('Luna nueva offline');page.get_by_role('button',name='Guardar Cambios').click()
    search.fill('luna nueva');expect(results.first).to_contain_text('Pendiente de sincronizar',timeout=20000);results.first.click();page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=30000);search.fill('luna nueva');expect(results.first).to_contain_text('Luna nueva offline');assert not page.evaluate('document.documentElement.scrollWidth>innerWidth+2')
    print('Offline: búsqueda de edición pendiente, navegación y recarga móvil verificadas.',flush=True)
    # Log out offline through the existing authenticated logout form, preserving A's vault.
    page.locator('form[action$="/logout"]').first.evaluate('(form)=>form.requestSubmit()');page.wait_for_url('**/dashboard');page.wait_for_function('BoviOfflineStore.security().then(s=>s.accountId===null&&s.pendingLogout)');ctx.set_offline(False)
    page.wait_for_function('BoviOfflineStore.security().then(s=>s.accountId===null&&!s.pendingLogout)',timeout=30000);page.goto(BASE+'/login',wait_until='networkidle')
    page.locator('[name=email]').fill('search-other@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=30000)
    search=page.locator('#global-search-input');search.fill('Luna nueva');expect(page.locator('[data-search-status]')).to_contain_text('Sin coincidencias',timeout=20000);expect(results).to_have_count(0);search.fill('OTRO-A');expect(results.first).to_contain_text('Animal privado de otra cuenta',timeout=20000)
    assert not errors,errors
    print(json.dumps({'online':True,'offline_pending':True,'reload':True,'keyboard':True,'mobile':True,'account_isolation':True,'js_errors':errors}),flush=True);browser.close()
