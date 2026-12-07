"""Native DTO/filter/print checks; no complete Workspace preparation required."""
import os
from playwright.sync_api import sync_playwright,expect
BASE='http://127.0.0.1:8101'
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort());ctx.route('**/api/offline/v1/workspace/**',lambda r:r.abort());page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard')
    page.goto(BASE+'/reproduccion',wait_until='networkidle');expect(page.locator('[data-reproduction-animals] article')).to_have_count(50);assert page.locator('[data-reproduction-filter=animales] option').count()>100
    page.evaluate("dispatchEvent(new Event('beforeprint'))");assert page.locator('[data-reproduction-animals] article').count()>50;page.evaluate("dispatchEvent(new Event('afterprint'))");expect(page.locator('[data-reproduction-animals] article')).to_have_count(50)
    page.goto(BASE+'/reproduccion?animal_id=10',wait_until='networkidle');expect(page.locator('[data-reproduction-animals] article')).to_have_count(1);expect(page.locator('[data-reproduction-rows] tr')).to_have_count(1)
    page.goto(BASE+'/reproduccion/1',wait_until='networkidle');expect(page.locator('[data-offline-field=codigo]')).to_contain_text('MEASURE-R-10');assert not errors,errors
    print('PASS native compact reproduction: all filter options, filtered population/history, detail code and full print.');browser.close()
