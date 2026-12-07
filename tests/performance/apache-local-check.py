"""Validate available Apache against synthetic static files, never a real site/config."""
from pathlib import Path
import ctypes,json,os,subprocess,tempfile,time,urllib.request
apache=Path('C:/xampp/apache');root=Path(__file__).resolve().parents[2]
if not (apache/'bin/httpd.exe').is_file():raise SystemExit('PENDING: local Apache unavailable; no installation attempted.')
folder=Path(tempfile.mkdtemp(prefix='bovisoft-apache-check-'));public=folder/'public';assets=public/'build/assets';assets.mkdir(parents=True);(assets/'app-check.css').write_text('body {color:red;}\n'*1000);(public/'sw.js').write_text('/* synthetic worker */')
def short(path):
    buffer=ctypes.create_unicode_buffer(32768);assert ctypes.windll.kernel32.GetShortPathNameW(str(path),buffer,len(buffer));return buffer.value.replace('\\','/')
lines=[f'ServerRoot "{apache.as_posix()}"','ServerName localhost','Listen 127.0.0.1:8231',f'PidFile "{short(folder)}/check.pid"',f'ErrorLog "{short(folder)}/check.log"',f'TypesConfig "{apache.as_posix()}/conf/mime.types"',f'DocumentRoot "{short(public)}"',f'<Directory "{short(public)}">\nRequire all granted\n</Directory>']
for name in ['authz_core','mime','filter','deflate','headers']:lines.append(f'LoadModule {name}_module modules/mod_{name}.so')
lines.append((root/'docker/performance.conf').read_text().replace('/var/www/html/public/build/assets',short(assets)))
config=folder/'check.conf';config.write_text('\n'.join(lines),encoding='utf-8');cmd=[str(apache/'bin/httpd.exe'),'-f',str(config)]
subprocess.run(cmd+['-t'],check=True)
flags=getattr(subprocess,'CREATE_NO_WINDOW',0);process=subprocess.Popen(cmd+['-DFOREGROUND'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=flags)
response=worker=None
try:
    for _ in range(50):
        try:
            response=urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8231/build/assets/app-check.css',headers={'Accept-Encoding':'gzip'}),timeout=1);break
        except OSError:time.sleep(.1)
    else:raise AssertionError('Local synthetic server did not start')
    assert response.headers['Content-Encoding']=='gzip';assert 'immutable' in response.headers['Cache-Control'];assert len(response.read())<(assets/'app-check.css').stat().st_size
    worker=urllib.request.urlopen('http://127.0.0.1:8231/sw.js');assert worker.headers['Cache-Control']=='no-cache'
    print(json.dumps({'apache_syntax':True,'static_gzip':True,'hashed_assets_immutable':True,'worker_revalidation':True,'docker_validated':False}))
finally:
    if response:response.close()
    if worker:worker.close()
    # Windows console Apache is not a registered service. Stop only the exact
    # process tree created here, never the machine's existing Apache service.
    if process.poll() is None:subprocess.run(['taskkill','/PID',str(process.pid),'/T','/F'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=flags,check=True)
    process.wait(timeout=10)
