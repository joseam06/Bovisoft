"""Narrow CDP retained-heap check after the coarse performance.memory discrepancy.

Reuse ONLY the fictitious persistent profile created by the successful upgrade
tool. GC is diagnostic, after rendering; its timings are not UX benchmarks.
"""
import json,os,tempfile,statistics
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
root=Path(tempfile.gettempdir());candidates=[p for p in root.glob('bovisoft-owner-upgrade-*') if p.is_dir() and (root/(p.name+'-proof.json')).is_file()]
assert candidates,'Run the isolated stable-to-current upgrade first'
profile=max(candidates,key=lambda p:p.stat().st_mtime);assert profile.resolve().parent==root.resolve()
BASE=os.environ['BOVISOFT_TEST_URL'];version=os.environ['BOVISOFT_BENCH_VERSION'];assert version in ['stable','current']
with sync_playwright() as p:
 ctx=p.chromium.launch_persistent_context(str(profile),headless=True,viewport={'width':390,'height':844},has_touch=True,service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());page=ctx.new_page()
 page.goto(BASE+'/login',wait_until='networkidle')
 if page.locator('[name=email]').count():
  page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click()
 page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=180000)
 cdp=ctx.new_cdp_session(page);rows=[]
 for path in ['/dashboard','/animales','/dashboard']:
  page.goto(BASE+path,wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"');expect(page.locator('main')).to_be_visible();before=cdp.send('Runtime.getHeapUsage');samples=[]
  for _ in range(3):
   cdp.send('HeapProfiler.collectGarbage');page.wait_for_timeout(100);samples.append(cdp.send('Runtime.getHeapUsage')['usedSize'])
  rows.append({'path':path,'before_gc_bytes':before['usedSize'],'retained_median_bytes':statistics.median(samples),'retained_samples_bytes':samples})
 data={'version':version,'method':'CDP Runtime.getHeapUsage, median of 3 explicit GC samples, same existing test profile, 2000 animals; diagnostic only','rows':rows}
 (root/f'bovisoft-collaborative-heap-{version}.json').write_text(json.dumps(data,indent=2));print(json.dumps(data),flush=True);ctx.close()
