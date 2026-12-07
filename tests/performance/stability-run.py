"""Sequential comparable backend measurements; no shared CPU competition."""
import json,os,subprocess,sys,tempfile
from pathlib import Path
stage=sys.argv[1];assert stage in ['before','after','final','fixed']
env={**os.environ,'BOVISOFT_BENCH_REGISTRY':{'before':'bovisoft-stability-volumes-runtime.json','after':'bovisoft-stability-after-runtime.json','final':'bovisoft-stability-final-runtime.json','fixed':'bovisoft-stability-fixed-runtime.json'}[stage]}
registry=Path(tempfile.gettempdir())/env['BOVISOFT_BENCH_REGISTRY']
start=int(sys.argv[2]) if len(sys.argv)>2 else 1
stop=int(sys.argv[3]) if len(sys.argv)>3 else 2000
for volume in [n for n in [1,25,100,500,2000] if start<=n<=stop]:
    subprocess.run(['php','-d','extension=pdo_pgsql','tests/performance/stability-fixture.php',str(volume)],env=env,check=True,capture_output=True)
    for version in (['0a19701','a207d27','current'] if stage=='before' else ['current']):
        label=('after' if stage in ['final','fixed'] else stage) if version=='current' else version
        run=subprocess.run(['php','-d','extension=pdo_pgsql','tests/performance/stability-measure.php'],env={**env,'BOVISOFT_BENCH_VERSION':version,'BOVISOFT_BENCH_LABEL':label},capture_output=True)
        if run.returncode or not run.stdout.lstrip().startswith(b'{'):
            print(run.stdout.decode(errors='replace')[:1200],run.stderr.decode(errors='replace')[:800]);raise SystemExit(1)
        data=json.loads(run.stdout);assert data['animals']==volume
        routes={r['route']:r for r in data['samples']}
        print(json.dumps({'version':label,'animals':volume,'dashboard_ms':routes['/dashboard']['median_ms'],'animals_ms':routes['/animales']['median_ms'],'queries':routes['/dashboard']['queries']},ensure_ascii=True),flush=True)
