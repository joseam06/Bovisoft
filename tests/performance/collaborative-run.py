"""Compare the existing stable checkout and current code on one disposable PG DB.

Sequential warmup + three samples, fixed clock and identical growing dataset.
Run only when other test/benchmark processes have finished.
"""
import json,os,subprocess,tempfile
from pathlib import Path
env={**os.environ,'BOVISOFT_BENCH_REGISTRY':'bovisoft-collaborative-runtime.json'}
php=['php','-d','extension=pdo_pgsql']
def run(script,args=(),extra=None):
 result=subprocess.run(php+[script,*map(str,args)],env={**env,**(extra or {})},capture_output=True)
 if result.returncode:raise RuntimeError(result.stdout.decode(errors='replace')[:1500]+result.stderr.decode(errors='replace')[:1500])
 return json.loads(result.stdout)
rows=[]
for volume in [1,100,500,2000]:
 run('tests/performance/stability-fixture.php',[volume])
 # Alternate order to avoid always giving either checkout a warm OS cache.
 for version in (['stable','current'] if volume in [1,500] else ['current','stable']):
  extra={'BOVISOFT_BENCH_VERSION':version,'BOVISOFT_BENCH_LABEL':'collaborative-'+version}
  result=run('tests/performance/stability-measure.php',extra=extra)
  assert result['animals']==volume
  result['sync']=run('tests/performance/collaborative-sync.php',extra=extra)
  rows.append(result)
  print(json.dumps({'version':version,'animals':volume,'dashboard_ms':result['samples'][0]['median_ms'],'sync':result['sync']},ensure_ascii=True),flush=True)
artifact={'conditions':{'clock':'2026-12-11 12:00 America/Bogota','engine':'PostgreSQL 17.11','samples':3,'warmup':1,'stable':'4f39d18 (code identical to f3fda41)','concurrency':'sequential','scope':'owner, fictitious data, local PHP kernel; not network or physical mobile'},'results':rows}
Path('docs/collaborative-performance.json').write_text(json.dumps(artifact,indent=2)+'\n',encoding='utf-8')
