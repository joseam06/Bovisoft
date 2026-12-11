"""Full-page timings and auxiliary cost; local disposable server, no user data in output."""
import os,json,time,tempfile
from collections import Counter
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
BASE=os.environ.get('BOVISOFT_TEST_URL','http://127.0.0.1:8101');label=os.environ['BOVISOFT_BENCH_LABEL'];assert label in ['before','after','followup','collaborative-stable','collaborative-current']
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort())
    ctx.add_init_script('''(()=>{window.boviMeasure={encrypt:0,decrypt:0,crypto_ms:0,crypto_bytes:0,long_tasks_ms:0};for(const method of ['encrypt','decrypt']){const original=crypto.subtle[method].bind(crypto.subtle);crypto.subtle[method]=async(...args)=>{const t=performance.now();boviMeasure[method]++;boviMeasure.crypto_bytes+=args.at(-1)?.byteLength||0;try{return await original(...args);}finally{boviMeasure.crypto_ms+=performance.now()-t;}};}try{new PerformanceObserver(l=>{for(const e of l.getEntries())boviMeasure.long_tasks_ms+=e.duration;}).observe({type:'longtask',buffered:true});}catch{};})();''')
    page=ctx.new_page();page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);preparing=time.perf_counter();page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body?.dataset.offlineWarm==="true"',timeout=180000)
    preparation={'elapsed_ms':round((time.perf_counter()-preparing)*1000,2),'storage':page.evaluate('navigator.storage.estimate()'),'ciphertext_bytes':page.evaluate('BoviOfflineStore.security().then(s=>BoviOfflineStore.automaticWorkspace(s.accountId)).then(v=>v.ciphertext.byteLength)')}
    cdp=ctx.new_cdp_session(page);cdp.send('Network.emulateNetworkConditions',{'offline':False,'latency':150,'downloadThroughput':1024*1024,'uploadThroughput':256*1024});cdp.send('Emulation.setCPUThrottlingRate',{'rate':4})
    results=[]
    for path in ['/dashboard','/animales','/animales/1','/produccion','/perfil','/dashboard']:
        calls=[]
        def track(r):calls.append(r.url.split('?',1)[0].replace(BASE,''))
        page.on('request',track)
        start=time.perf_counter();response=page.goto(BASE+path,wait_until='domcontentloaded');expect(page.locator('main')).to_be_visible();useful=(time.perf_counter()-start)*1000;page.wait_for_timeout(4000)
        measure=page.evaluate('''()=>{const n=performance.getEntriesByType('navigation')[0],r=performance.getEntriesByType('resource');return {ttfb_ms:n.responseStart-n.startTime,http_ms:n.responseEnd-n.startTime,dom_ms:n.domContentLoadedEventEnd-n.startTime,fcp_ms:performance.getEntriesByName('first-contentful-paint')[0]?.startTime,transferred_bytes:r.reduce((s,e)=>s+e.transferSize,0),heap_bytes:performance.memory?.usedJSHeapSize,...boviMeasure};}''')
        measure.update({'path':path,'useful_ms':round(useful,2),'requests':dict(Counter(calls)),'server_timing':response.headers.get('server-timing'),'server_queries':response.headers.get('x-bovi-test-queries')});results.append(measure)
        page.remove_listener('request',track)
    ctx.set_offline(True);offline=[]
    for path in ['/animales','/animales/1','/dashboard']:
        start=time.perf_counter();page.goto(BASE+path,wait_until='domcontentloaded');page.wait_for_function('document.body?.dataset.offlineReady==="true"&&document.body?.dataset.offlineRendered==="true"',timeout=30000);expect(page.locator('main')).to_be_visible();offline.append({'path':path,'ready_ms':round((time.perf_counter()-start)*1000,2)})
    out={'label':label,'viewport':390,'latency_ms':150,'cpu_rate':4,'preparation':preparation,'online':results,'offline':offline};Path(tempfile.gettempdir(),f'bovisoft-stability-browser-{label}.json').write_text(json.dumps(out,indent=2));print(json.dumps(out));browser.close()
