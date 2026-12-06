"""Focused keyboard/race regression checks for the real shared search component.

Routes are intercepted locally; no server, credentials or database required.
"""
import os
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

ROOT = Path(__file__).resolve().parents[2]
HTML = (ROOT / 'resources/views/components/global-search.blade.php').read_text(encoding='utf-8')
with sync_playwright() as p:
    engine = os.environ.get('BOVISOFT_TEST_BROWSER', 'chromium')
    assert engine in ['chromium', 'firefox']
    browser = getattr(p, engine).launch(headless=True)
    page = browser.new_page()
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))

    def serve(route):
        path = route.request.url.split('search.test', 1)[-1]
        if path in ['/global-search.js', '/search-records']:
            name = 'global-search.js' if path.endswith('.js') else 'search-records.js'
            route.fulfill(content_type='text/javascript', body=(ROOT / 'resources/js' / name).read_text(encoding='utf-8'))
        else:
            route.fulfill(content_type='text/html', body=HTML)

    page.route('http://search.test/**', serve)
    page.goto('http://search.test/', wait_until='networkidle')
    page.evaluate('''async()=>{
        const {globalSearch}=await import('/global-search.js');
        const state={model:{fincas:{f:{record_uuid:'f',nombre:'Campo'}},animales:{
            a:{record_uuid:'a',finca_uuid:'f',nombre:'Luna uno'},
            b:{record_uuid:'b',finca_uuid:'f',nombre:'Luna dos'}
        }},queue:[]};
        window.denied=false;window.delay=0;window.chosen=null;
        globalSearch({local:async()=>{await new Promise(r=>setTimeout(r,window.delay));if(window.denied)throw new Error('Cuenta bloqueada');return state;},
            online:()=>false,validate:async()=>{if(window.denied)throw new Error('Cuenta bloqueada');},navigate:async row=>{window.chosen=row.uuid;}});
    }''')
    search = page.locator('input')
    rows = page.locator('[role=option]')
    panel = page.locator('[data-search-panel]')
    search.fill('luna')
    expect(rows).to_have_count(2)
    search.press('ArrowUp')
    expect(rows.last).to_have_attribute('aria-selected', 'true')
    search.press('ArrowDown')
    expect(rows.first).to_have_attribute('aria-selected', 'true')
    rows.first.focus()
    rows.first.press('Escape')
    expect(search).to_be_focused()
    expect(panel).to_be_hidden()
    # A focus-return search would reopen the panel asynchronously.
    page.wait_for_timeout(300)
    expect(panel).to_be_hidden()
    search.fill('luna uno')
    expect(rows).to_have_count(1)
    search.press('ArrowDown')
    search.press('Enter')
    page.wait_for_function('window.chosen==="a"')
    page.evaluate('window.delay=200')
    search.fill('luna')
    search.press('Enter')
    expect(page.locator('[data-search-next]')).to_be_disabled()
    search.fill('sin coincidencias')
    expect(page.locator('[data-search-status]')).to_contain_text('Sin coincidencias')
    expect(rows).to_have_count(0)
    search.fill('luna')
    page.evaluate('window.denied=true;window.dispatchEvent(new Event("bovi:security"))')
    expect(search).to_have_value('')
    expect(panel).to_be_hidden()
    page.wait_for_timeout(550)
    expect(rows).to_have_count(0)
    assert not errors, errors
    print(f'PASS {engine}: teclado, Escape, navegación, respuestas obsoletas y bloqueo de cuenta.')
    browser.close()
