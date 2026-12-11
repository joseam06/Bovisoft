"""Real collaborative client; isolated fixture gate, no production services."""
import json,os,uuid,time,struct,zlib,tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
import automatic
BASE=os.environ['BOVISOFT_TEST_URL'];automatic.BASE=BASE
def login(page,email,ready=False):
 page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard')
 if ready:page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=120000)
def local(page):
 return page.evaluate('''async()=>{const s=await BoviOfflineStore.security(),v=await BoviOfflineStore.automaticWorkspace(s.accountId);return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({name:'AES-GCM',iv:v.iv,additionalData:new TextEncoder().encode(`bovisoft:automatic:1:${v.accountId}:${v.generation}`)},v.automaticKey,v.ciphertext)))}''')
def png():
 def chunk(n,v):return struct.pack('!I',len(v))+n+v+struct.pack('!I',zlib.crc32(n+v)&0xffffffff)
 return b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('!2I5B',100,60,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\x00'+bytes([120,30,60])*100)*60))+chunk(b'IEND',b'')
with sync_playwright() as p:
 browser=p.chromium.launch();ctx=browser.new_context(viewport={'width':390,'height':844},has_touch=True);vet=ctx.new_page();errors=[];vet.on('pageerror',lambda e:errors.append(str(e)));login(vet,'vet@example.test',True)
 data=local(vet);farms=list(data['base']['fincas'].values());assert {f['nombre'] for f in farms}=={'COL-UI-A','COL-UI-B'};farm=next(f for f in farms if f['nombre']=='COL-UI-A');print('PASS preparación: dos propietarios, sin finca privada.',flush=True)
 vet.goto(BASE+'/animales/create',wait_until='networkidle');vet.wait_for_function('document.body.dataset.offlineReady==="true"');ctx.set_offline(True);name='Colaboración offline '+uuid.uuid4().hex[:7]
 vet.locator('main [name=nombre]').fill(name);vet.locator('main [name=tipo]').select_option('vaca');vet.locator('main [name=sexo]').select_option('hembra');vet.locator('main [name=finca_id]').select_option(str(farm['id']));vet.locator('[data-photo-input]').first.set_input_files({'name':'ficticia.png','mimeType':'image/png','buffer':png()})
 vet.locator('main form button[type=submit]').tap();expect(vet.locator('[data-animal-photo-form]')).to_be_visible();data=local(vet);queue=data['queue'];assert len(queue)==2,[(o['module'],o['status']) for o in queue];animal=queue[0]['record_uuid'];image=queue[1]['data']['photo_uuid'];vet.reload(wait_until='networkidle');expect(vet.locator('[data-photo-preview]')).to_be_visible(timeout=30000)
 ctx.set_offline(False);automatic.wait_synced(vet);record=local(vet)['base']['animales'][animal];assert record['version']==2 and record['photo_uuid']==image;print('PASS alta animal/foto offline, recarga y confirmación.',flush=True)
 owner=browser.new_context().new_page();owner.on('pageerror',lambda e:errors.append(str(e)));login(owner,'owner@example.test');response=owner.request.get(BASE+'/animales/'+str(record['id']));assert response.status==200 and name in response.text()
 owner.goto(BASE+'/administracion/auditoria?module=animales&q='+animal,wait_until='networkidle');expect(owner.locator('main')).to_contain_text('veterinario');print('PASS propietario recibe animal y auditoría veterinaria.',flush=True)
 assert not errors,errors
 print(json.dumps({'grupo':'base colaborativa y fotografía','errores_js':errors},ensure_ascii=False));browser.close()
