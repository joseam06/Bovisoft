"""Real, separate Laravel requests, without Workspace intercepting the HTML form."""
import os
from html.parser import HTMLParser
from playwright.sync_api import sync_playwright
BASE='http://127.0.0.1:8101'
class Inputs(HTMLParser):
    def __init__(self,html):super().__init__();self.values={};self.feed(html)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='input' and a.get('name'):self.values[a['name']]=a.get('value','')
with sync_playwright() as p:
    request=p.request.new_context(base_url=BASE)
    login=request.get('/login');token=Inputs(login.text()).values['_token']
    assert request.post('/login',form={'_token':token,'email':'performance@example.test','password':os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']}).status==200
    original=request.get('/fincas/1/edit');assert original.status==200;fields=Inputs(original.text()).values
    payload={k:fields[k] for k in ['_token','base_version','nombre','latitud','longitud']}
    headers={'Accept':'text/html','Referer':BASE+'/fincas/1/edit'}
    assert request.put('/fincas/1',form=payload,headers=headers,max_redirects=0).status==302
    stale={**payload,'nombre':'No sobrescribir desde version antigua'}
    assert request.put('/fincas/1',form=stale,headers=headers,max_redirects=0).status==302
    edit=request.get('/fincas/1/edit');assert edit.status==200;assert 'Revisa los cambios antes de continuar' in edit.text()
    assert Inputs(edit.text()).values['base_version']==payload['base_version']
    show=request.get('/fincas/1');assert show.status==200 and 'No sobrescribir desde version antigua' not in show.text()
    print('PASS formulario HTML: conflicto visible, borrador conservado, edicion accesible y registro intacto.');request.dispose()
