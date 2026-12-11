"""Native photo UI; pending binary encryption, dependency, reload and account boundary."""
import json,os,struct,tempfile,uuid,zlib
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ['BOVISOFT_TEST_URL'];automatic.BASE=BASE
def png(red):
    def chunk(name,value):return struct.pack('!I',len(value))+name+value+struct.pack('!I',zlib.crc32(name+value)&0xffffffff)
    return b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('!2I5B',100,60,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\x00'+bytes([red,50,30])*100)*60))+chunk(b'IEND',b'')
def login(page,email,ready=False):
    page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap();page.wait_for_url('**/dashboard')
    if ready:page.wait_for_function('document.body.dataset.offlineWarm === "true"',timeout=120000)
with sync_playwright() as p:
    browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);page=ctx.new_page();errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)));page.on('dialog',lambda d:d.accept());login(page,'owner@example.test',True)
    page.goto(BASE+'/animales/create',wait_until='networkidle');page.wait_for_function('document.body.dataset.offlineReady === "true"',timeout=120000)
    farm=next(f for f in page.request.get(BASE+'/api/fincas/mapa').json() if f['nombre']=='COL-UI-A')
    ctx.set_offline(True);name='Foto offline '+uuid.uuid4().hex[:8]
    page.locator('main [name=nombre]').fill(name);page.locator('main [name=tipo]').select_option('vaca');page.locator('main [name=sexo]').select_option('hembra');page.locator('main [name=finca_id]').select_option(str(farm['id']))
    page.locator('main form button[type=submit]').tap();expect(page.locator('[data-animal-photo-form]')).to_be_visible()
    page.locator('[data-photo-input]').first.set_input_files({'name':'ficticia.png','mimeType':'image/png','buffer':png(120)})
    page.locator('[data-photo-save]').tap();expect(page.locator('[data-photo-feedback]')).to_contain_text('Pendiente de sincronizar')
    queue=automatic.state(page)['queue'];assert len(queue)==2,queue
    create,photo=queue;assert photo['photo_upload']['photo_uuid']==photo['data']['photo_uuid'] and create['operation_uuid'] in photo['dependsOn']
    animal=photo['record_uuid'];image=photo['data']['photo_uuid']
    page.reload(wait_until='networkidle');expect(page.locator('[data-photo-preview]')).to_be_visible(timeout=30000)
    assert page.locator('[data-photo-input]').count()==2
    asset=page.evaluate('''async photo=>{const s=await BoviOfflineStore.security(),v=await BoviOfflineStore.automaticWorkspace(s.accountId),a={...s,generation:v.generation};const entry=await BoviOfflineStore.animalPhotoAsset(a,photo+':source');let denied=false;try{await BoviOfflineStore.animalPhotoAsset({...a,accountId:'999999'},photo+':source')}catch{denied=true}return {encrypted:entry.ciphertext instanceof ArrayBuffer,raw:'bytes'in entry||'blob'in entry,denied};}''',image)
    assert asset=={'encrypted':True,'raw':False,'denied':True},asset
    ctx.set_offline(False);automatic.wait_synced(page)
    records=automatic.catalog(page);record=next(r for r in records if r['module']=='animales' and r['record_uuid']==animal);assert record['photo_uuid']==image and record['version']==2
    page.goto(BASE+'/animales/'+str(record['id']),wait_until='networkidle');expect(page.locator('[data-photo-preview]')).to_be_visible();page.locator('[data-photo-full]').tap();expect(page.locator('[data-photo-dialog]')).to_be_visible();page.locator('[data-photo-close]').tap()
    # A veterinary online upload shares the operation API; no veterinary vault is enabled.
    vet=browser.new_context(viewport={'width':390,'height':844},has_touch=True).new_page();vet.on('pageerror',lambda e:errors.append(str(e)));login(vet,'vet@example.test');vet.goto(BASE+'/animales/'+str(record['id']),wait_until='networkidle')
    vet.locator('[data-photo-input]').first.set_input_files({'name':'segunda.png','mimeType':'image/png','buffer':png(180)});vet.locator('[data-photo-save]').tap();expect(vet.locator('[data-photo-feedback]')).to_contain_text('confirmada por el servidor',timeout=30000)
    updated=json.loads(vet.locator('[data-animal-photo]').get_attribute('data-animal-photo'));assert updated['photo_uuid']!=image and updated['version']==3
    other=browser.new_context(has_touch=True).new_page();login(other,'other-owner@example.test');assert other.request.get(BASE+f'/animales/{animal}/fotografias/{image}/thumb').status==404
    page.goto(BASE+'/animales/'+str(record['id']),wait_until='networkidle');expect(page.locator('[data-photo-preview]')).to_be_visible();page.locator('[data-photo-remove]').tap();expect(page.locator('[data-photo-feedback]')).to_contain_text('confirmada por el servidor',timeout=30000)
    assert page.request.get(BASE+f'/animales/{animal}/fotografias/{image}/thumb').status==200
    for width in [390,768,1440]:page.set_viewport_size({'width':width,'height':900});assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    evidence=Path(tempfile.gettempdir())/'bovisoft-collaborative-evidence';evidence.mkdir(exist_ok=True);page.set_viewport_size({'width':390,'height':844});page.screenshot(path=str(evidence/'animal-photo-390.png'),full_page=True)
    assert not errors,errors
    print(json.dumps({'offline':'alta animal → fotografía cifrada → recarga → confirmación única','online':'veterinario sustituye y propietario retira sin borrar versiones','aislamiento':asset,'anchos':[390,768,1440],'errores_js':errors},ensure_ascii=False));browser.close()
