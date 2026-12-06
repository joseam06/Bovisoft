"""Real manifest/worker checks plus explicit browser-event UI tests; no native install claimed."""
import json, tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
BASE='http://127.0.0.1:8098'
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True)
    ctx=browser.new_context(viewport={'width':1440,'height':1000})
    ctx.route('https://**/*',lambda r:r.abort())
    page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE,wait_until='networkidle');page.wait_for_function('navigator.serviceWorker.controller!==null',timeout=30000)
    registrations=page.evaluate('async()=>await navigator.serviceWorker.getRegistrations().then(rs=>rs.map(r=>({scope:r.scope,script:r.active?.scriptURL})))')
    assert len(registrations)==1 and registrations[0]['script']==BASE+'/sw.js',registrations
    cdp=ctx.new_cdp_session(page);manifest=cdp.send('Page.getAppManifest')
    assert not manifest['errors'],manifest['errors']
    assert json.loads(manifest['data'])['id']=='/'
    print('Manifest y único worker raíz verificados; errores de instalabilidad:',cdp.send('Page.getInstallabilityErrors'),flush=True)
    page.evaluate('''()=>{const e=new Event('beforeinstallprompt',{cancelable:true});e.prompt=async()=>{window.installPromptCalled=true;};e.userChoice=Promise.resolve({outcome:'accepted'});window.dispatchEvent(e);}''')
    install=page.locator('[data-pwa-install]').first;expect(install).to_be_visible();install.click();page.wait_for_function('window.installPromptCalled===true');expect(install).to_be_hidden()
    # Test update UI without modifying the real worker or reloading a dirty form.
    page.evaluate('''()=>{navigator.serviceWorker.dispatchEvent(new Event('controllerchange'));const f=document.createElement('form');const i=document.createElement('input');i.name='fictional';f.append(i);document.body.append(f);}''')
    page.locator('input[name=fictional]').fill('Borrador ficticio')
    page.locator('.pwa-update-notice').get_by_role('button',name='Actualizar ahora').click()
    expect(page.locator('.pwa-update-notice')).to_contain_text('Termina o guarda')
    assert page.locator('input[name=fictional]').input_value()=='Borrador ficticio'
    ios=browser.new_context(viewport={'width':390,'height':844},user_agent='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1')
    ios.route('https://**/*',lambda r:r.abort());mobile=ios.new_page();mobile.goto(BASE,wait_until='networkidle');mobile.locator('[data-pwa-install]').first.click()
    expect(mobile.locator('dialog')).to_be_visible();expect(mobile.locator('dialog')).to_contain_text('Agregar a inicio')
    assert not mobile.evaluate('document.documentElement.scrollWidth>innerWidth+2')
    mobile.screenshot(path=str(Path(tempfile.gettempdir())/'bovisoft-pwa-ios-help.png'))
    mobile.get_by_role('button',name='Entendido').click();expect(mobile.locator('dialog')).not_to_be_visible()
    installed=browser.new_context();installed.add_init_script('Object.defineProperty(navigator,"standalone",{value:true})');installed.route('https://**/*',lambda r:r.abort());ip=installed.new_page();ip.goto(BASE,wait_until='networkidle');expect(ip.locator('[data-pwa-install]').first).to_be_hidden()
    assert not errors,errors
    print('PASS PWA: manifiesto real, worker único, instalación por gesto (evento de prueba), ayuda iOS, standalone y protección de formulario.')
    browser.close()
