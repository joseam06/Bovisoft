"""Opt-in, reproducible perceived search latency; disposable local server only."""
import json,os,time,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
BASE='http://127.0.0.1:8099'
label=os.environ['BOVISOFT_MEASURE_SEARCH'];assert label in ['before','after']
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page()
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
    requests=[]
    def delay(route):
        requests.append(route.request.url);response=route.fetch();time.sleep(.8);route.fulfill(response=response)
    ctx.route('**/api/buscar?*',delay)
    samples=[]
    for term in ['PERF-A-100','PERF-A-99','PERF-A-98']:
        start=time.perf_counter();page.locator('#global-search-input').fill(term);expect(page.locator('[data-search-list] [role=option]').first).to_contain_text(term,timeout=15000);samples.append(round((time.perf_counter()-start)*1000,2));page.wait_for_timeout(1800)
    data={'label':label,'animals':100,'viewport':390,'remote_delay_ms':800,'first_result_ms':samples,'requests':len(requests)}
    Path(tempfile.gettempdir(),f'bovisoft-search-browser-{label}.json').write_text(json.dumps(data,indent=2));print(json.dumps(data));browser.close()
