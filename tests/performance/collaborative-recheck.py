"""Repeat only the variable/high-cost routes identified by the full comparison."""
import json,os,subprocess
from pathlib import Path
env={**os.environ,'BOVISOFT_BENCH_REGISTRY':'bovisoft-collaborative-runtime.json','BOVISOFT_BENCH_SAMPLES':'5','BOVISOFT_BENCH_ROUTES':'/dashboard|/alertas|/reportes|/calendario|/perfil'}
rows=[]
for round,versions in enumerate([['current','stable'],['stable','current']],1):
 for version in versions:
  run=subprocess.run(['php','-d','extension=pdo_pgsql','tests/performance/stability-measure.php'],env={**env,'BOVISOFT_BENCH_VERSION':version,'BOVISOFT_BENCH_LABEL':f'collaborative-recheck-{round}-{version}'},capture_output=True,check=True)
  d=json.loads(run.stdout);assert d['animals']==2000;rows.append(d)
  print(json.dumps({'round':round,'version':version,'routes':{r['route']:r['median_ms'] for r in d['samples']}}),flush=True)
p=Path('docs/collaborative-performance.json');d=json.loads(p.read_text());d['recheck']={'reason':'dashboard sample dispersion; alert/report/calendar increase in initial run; profile has new authorized sections','samples':5,'warmup':1,'conditions':'same 2000-record fixture, sequential alternating order, no code changes','results':rows};p.write_text(json.dumps(d,indent=2)+'\n')
