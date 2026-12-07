"""Grouped browser checks for paged native screens, local filters and visual libraries."""
import os,re
from playwright.sync_api import sync_playwright,expect
import automatic
BASE='http://127.0.0.1:8101';automatic.BASE=BASE
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
    state=page.evaluate("async()=>await(await fetch('/offline/session',{cache:'no-store'})).json()")
    profile=next(r for r in automatic.catalog(page) if r['module']=='perfil')
    preferences=profile['dashboard_preferences'];preferences['widgets']=list(dict.fromkeys(preferences['widgets']+['mapa','graficas']))
    result=page.request.post(BASE+'/dashboard/preferencias',data={'base_version':profile['version'],'dashboard_preferences':preferences},headers={'Accept':'application/json','X-CSRF-TOKEN':state['csrf_token']});assert result.status==200
    page.reload(wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
    page.goto(BASE+'/animales',wait_until='networkidle');page.wait_for_function('document.body?.dataset.offlineReady==="true"');assert page.locator('#tabla-animales tbody tr').count()<=50
    page.locator('#busqueda').fill('PERF-A-1');page.wait_for_url(re.compile('.*q=PERF-A-1.*'));expect(page.locator('#tabla-animales')).to_contain_text('PERF-A-100')
    ctx.set_offline(True);automatic.offline_link(page,'/animales');page.locator('#busqueda').fill('PERF-A-100');expect(page.locator('#tabla-animales tbody tr')).to_have_count(1);expect(page.locator('#tabla-animales')).to_contain_text('PERF-A-100')
    automatic.offline_link(page,'/finanzas');page.wait_for_function("!!window.Chart?.getChart(document.querySelector('#flujoCajaChart'))",timeout=30000)
    automatic.offline_link(page,'/dashboard');page.wait_for_function("document.querySelector('#map')?.dataset.mapReady==='true'",timeout=30000)
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1');assert not errors,errors
    print('PASS paginacion, busqueda entre paginas, filtros offline, grafica financiera diferida, mapa offline y viewport movil.');browser.close()
