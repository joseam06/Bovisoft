"""Chromium UI/gesture test. Push API/provider are mocked; the real crypto is tested in PHP."""
import os,json,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
BASE='http://127.0.0.1:8097'
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True);ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='allow');ctx.route('https://**/*',lambda r:r.abort())
    ctx.add_init_script('''window.__pushRequests=0;window.__pushUnsubscribes=0;window.__pushSubscription=null;
        Notification.requestPermission=async()=>{window.__pushRequests++;return 'granted'};
        PushManager.prototype.getSubscription=async()=>window.__pushSubscription;
        PushManager.prototype.subscribe=async()=>window.__pushSubscription={endpoint:'https://fcm.googleapis.com/fcm/send/ui-fixture',toJSON(){return {endpoint:this.endpoint,keys:{p256dh:'fixture',auth:'fixture'}}},async unsubscribe(){window.__pushUnsubscribes++;window.__pushSubscription=null;return true}};''')
    page=ctx.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill('performance@example.test');page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard');page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=150000)
    session=page.request.get(BASE+'/offline/session').json();account=session['account_id'];preferences={'enabled':False,'categories':['personalizada','sanidad'],'lead_minutes':1440,'timezone':'America/Bogota','preferred_time':None,'quiet_start':'21:00','quiet_end':'07:00','discreet':True};subscriptions=[];counts={};requests=[]
    def route(r):
        path=r.request.url.split('/perfil/notificaciones/')[1];requests.append(path)
        assert r.request.headers.get('x-bovi-push-account')==str(account)
        if path=='estado':body={'account_id':account,'configured':True,'public_key':'B'+('A'*86),'preferences':preferences,'subscriptions':subscriptions,'delivery_counts':counts}
        elif path=='preferencias':preferences.update(r.request.post_data_json);body={'message':'Guardadas'}
        elif path=='dispositivos':
            data=r.request.post_data_json;subscriptions.append({'id':'11111111-1111-4111-8111-111111111111','device_uuid':data['device_uuid'],'label':data['label'],'last_accepted_at':None});body={'id':subscriptions[-1]['id']}
        elif path.startswith('prueba/'):
            counts['accepted']=1;body={'status':'accepted','message':'El servicio push aceptó el aviso. Esto no confirma que el dispositivo lo haya mostrado.'}
        elif path.startswith('dispositivos/'):
            subscriptions.clear();body={'message':'Revocado'}
        else:raise AssertionError(path)
        r.fulfill(status=201 if path=='dispositivos' else 200,content_type='application/json',body=json.dumps(body))
    ctx.route(BASE+'/perfil/notificaciones/**',route)
    page.goto(BASE+'/perfil',wait_until='networkidle');expect(page.locator('[data-push-message]')).to_contain_text('desactivados');assert page.evaluate('window.__pushRequests')==0
    page.locator('[data-push-enable]').click();expect(page.locator('[data-push-message]')).to_contain_text('quedó activado');assert page.evaluate('window.__pushRequests')==1
    page.get_by_role('button',name='Probar',exact=True).click();expect(page.locator('[data-push-message]')).to_contain_text('no confirma');page.get_by_role('button',name='Revocar',exact=True).click();expect(page.locator('[data-push-devices] article')).to_have_count(0);assert page.evaluate('window.__pushUnsubscribes')==1
    assert not page.evaluate('document.documentElement.scrollWidth>innerWidth+2');page.screenshot(path=str(Path(tempfile.gettempdir())/'bovisoft-push-mobile.png'),full_page=True)
    page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=90000);ctx.set_offline(True);page.reload(wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady==="true"',timeout=30000);expect(page.locator('[data-push-settings]')).to_contain_text('Conéctate');expect(page.locator('[data-push-enable]')).to_have_count(0)
    assert not errors,errors;print('PASS Chromium: permiso solo tras clic, preferencias, suscripción/revocación UI, mensaje de aceptación y perfil offline. Proveedor simulado.');browser.close()
