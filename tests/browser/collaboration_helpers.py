import os,struct,zlib,time
BASE=os.environ['BOVISOFT_TEST_URL']
def login(page,email,ready=False):
 page.goto(BASE+'/login',wait_until='networkidle');page.locator('[name=email]').fill(email);page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD']);page.locator('form[action$="/login"] button[type=submit]').click();page.wait_for_url('**/dashboard')
 if ready:page.wait_for_function('document.body.dataset.offlineWarm==="true"',timeout=120000)
def local(page):
 page.wait_for_function('window.BoviOfflineStore && typeof BoviOfflineStore.automaticWorkspace === "function"',timeout=30000)
 return page.evaluate('''async()=>{const s=await BoviOfflineStore.security(),v=await BoviOfflineStore.automaticWorkspace(s.accountId);return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({name:'AES-GCM',iv:v.iv,additionalData:new TextEncoder().encode(`bovisoft:automatic:1:${v.accountId}:${v.generation}`)},v.automaticKey,v.ciphertext)))}''')
def png(color=120):
 def chunk(n,v):return struct.pack('!I',len(v))+n+v+struct.pack('!I',zlib.crc32(n+v)&0xffffffff)
 return b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('!2I5B',100,60,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\x00'+bytes([color,30,60])*100)*60))+chunk(b'IEND',b'')
def wait(page,predicate,message,seconds=60):
 end=time.monotonic()+seconds
 while not predicate():
  assert time.monotonic()<end,message
  page.wait_for_timeout(150)
def membership(owner,label):
 owner.goto(BASE+'/administracion',wait_until='networkidle');card=owner.locator('article').filter(has_text='vet@example.test').filter(has_text='COL-UI-A').first
 with owner.expect_response(lambda r:r.request.method=='POST' and r.url.endswith('/administracion/asignaciones')) as response:card.get_by_role('button',name=label,exact=True).click()
 assert response.value.status==302,response.value.status
