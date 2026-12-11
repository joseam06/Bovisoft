"""Consolidate the existing measurements, without executing or repeating tests."""
import gzip,json,tempfile
from pathlib import Path
root=Path(__file__).resolve().parents[2];path=root/'docs/collaborative-performance.json';data=json.loads(path.read_text());temporary=Path(tempfile.gettempdir())
data['browser']=[json.loads((temporary/f'bovisoft-stability-browser-collaborative-{v}.json').read_text()) for v in ['stable','current']]
data['retained_heap']=[json.loads((temporary/f'bovisoft-collaborative-heap-{v}.json').read_text()) for v in ['stable','current']]
data['assets']={}
for version,directory in [('stable',root.parent/'Bovisoft-stability'),('current',root)]:
 manifest=json.loads((directory/'public/build/manifest.json').read_text());assets={}
 for kind in ['js','css']:
  files={entry['file'] for entry in manifest.values() if entry.get('file','').endswith('.'+kind)}
  assets[kind]={'bytes':sum((directory/'public/build'/f).stat().st_size for f in files),'gzip_bytes':sum(len(gzip.compress((directory/'public/build'/f).read_bytes(),mtime=0)) for f in files)}
 data['assets'][version]=assets
data['conditions']['current']='a27fffa server code; 2d2793b client plus tested record-withdrawal guard; no production configuration'
path.write_text(json.dumps(data,indent=2)+'\n',encoding='utf-8')
lines=['<!-- collaborative-measurements:start -->','### Mediciones comparables de fase 10','',
 'Datos completos y muestras: `docs/collaborative-performance.json`. PHP 8.2.4, Laravel 12.38.1, PostgreSQL 17.11 local; reloj fijo 11 diciembre 2026, misma base ficticia incremental y orden alternado, sin competir con otras pruebas. Checkout estable existente `4f39d18`, código idéntico a `f3fda41`; dependencias iguales. No se reconstruyeron los worktrees anteriores. Las medianas CLI usan calentamiento y tres muestras; SQL/bytes corresponden a la última muestra, memoria al pico del asignador PHP del proceso, no RSS aislada por petición.', '',
 '| Animales | Dashboard ms estable → actual | SQL estable → actual | HTML bytes estable → actual | Catálogo total ms estable → actual | Delta ocioso ms estable → actual | Pico catálogo MiB estable → actual |','|---:|---:|---:|---:|---:|---:|---:|']
for n in [1,100,500,2000]:
 a,b=[next(r for r in data['results'] if r['animals']==n and r['source']==v) for v in ['stable','current']];x,y=a['samples'][0],b['samples'][0]
 lines.append(f"| {n} | {x['median_ms']} → {y['median_ms']} | {x['queries']} → {y['queries']} | {x['bytes']} → {y['bytes']} | {a['sync']['catalog_ms']} → {b['sync']['catalog_ms']} | {a['sync']['idle_ms']} → {b['sync']['idle_ms']} | {a['sync']['peak_mib']} → {b['sync']['peak_mib']} |")
lines+=['','| Ruta · 2.000 animales | ms estable → actual | SQL estable → actual | bytes estable → actual |','|---|---:|---:|---:|']
for x,y in zip(a['samples'],b['samples']):lines.append(f"| `{x['route']}` | {x['median_ms']} → {y['median_ms']} | {x['queries']} → {y['queries']} | {x['bytes']} → {y['bytes']} |")
lines+=['','Ante dispersión del Dashboard e incrementos iniciales en Alertas/Reportes/Calendario se repitieron **solo esas rutas y Perfil**, con cinco muestras y orden invertido. No se modificó código para perseguir cifras.','', '| Ronda | Ruta | mediana ms estable → actual |','|---:|---|---:|']
results=data['recheck']['results']
for i in [0,2]:
 pair=results[i:i+2];a=next(r for r in pair if r['source']=='stable');b=next(r for r in pair if r['source']=='current')
 for x,y in zip(a['samples'],b['samples']):lines.append(f"| {i//2+1} | `{x['route']}` | {x['median_ms']} → {y['median_ms']} |")
lines+=['','La primera repetición dio Dashboard 566,65 → 564,71 ms y Alertas 663,86 → 673,76 ms; la segunda volvió a variar ampliamente incluso en la estable. No hay evidencia suficiente para atribuir todos los cambios al código ni garantizar ausencia de regresiones de latencia. Perfil incorpora cuatro consultas autorizadas nuevas para vinculaciones/actividad; su incremento tiene contenido funcional nuevo. Se conservan los filtros de seguridad. Queda pendiente contrastar latencias en infraestructura controlada; no se extrapolan estas cifras a Render.','',
 'El catálogo de 2.000 animales usa 31 partes en ambas versiones: 5.263.053 → 5.311.053 bytes JSON/base64 (+48.000; +0,91%, metadatos de foto). La primera página mantiene 67 consultas y el delta ocioso 14. Tiempo total observado 9.766,44 → 8.865,06 ms, sin afirmar que ese -9,23% sea una optimización causal. No se redujeron historiales ni se precargaron originales de fotos.','',
 '### Navegación móvil emulada y memoria','',
 'Se reutilizó `stability_flow.py` con dos contextos nuevos, 390 px, CPU ×4, latencia 150 ms y 1 MiB/s de descarga, 256 KiB/s de subida después de preparar. Seis navegaciones online y tres offline por versión; misma base de 2.000 animales. Preparación antes del throttle: una observación por versión, no medianas. Servicios externos bloqueados; no equivale a móvil físico ni a prueba de mapas online.','',
 '| Medida | Estable | Actual |','|---|---:|---:|']
a,b=data['browser']
for label,get in [('Preparación inicial ms',lambda r:r['preparation']['elapsed_ms']),('Almacenamiento estimado bytes',lambda r:r['preparation']['storage']['usage']),('Bóveda cifrada bytes',lambda r:r['preparation']['ciphertext_bytes'])]:lines.append(f'| {label} | {get(a)} | {get(b)} |')
for x,y in zip(a['online'],b['online']):lines.append(f"| Online `{x['path']}`, main visible ms | {x['useful_ms']} | {y['useful_ms']} |")
for x,y in zip(a['offline'],b['offline']):lines.append(f"| Offline `{x['path']}`, listo/renderizado ms | {x['ready_ms']} | {y['ready_ms']} |")
lines+=['','Los tiempos incluyen navegación real y tareas auxiliares, no solo backend. Las muestras online varían y no son percentiles. `transferSize` devolvió cero al intervenir el SW: **no significa transferencia nula**; se mantienen solicitudes y tamaños del catálogo como evidencia independiente. `performance.memory` fue cuantizado (42,1 frente a 139 MB), por lo que se investigó con CDP en el mismo perfil ficticio de actualización ya existente, sin repetir el recorrido completo. GC explícito se usa solo para diagnóstico de retención; no se agregó a BoviSoft ni a tiempos UX.','',
 '| Ruta | Heap retenido CDP bytes estable → actual (mediana 3 GC) |','|---|---:|']
a,b=data['retained_heap']
for x,y in zip(a['rows'],b['rows']):lines.append(f"| `{x['path']}` | {x['retained_median_bytes']} → {y['retained_median_bytes']} |")
lines+=['','Los resultados precisos reemplazan la interpretación del contador cuantizado, no demuestran ausencia de cualquier fuga bajo uso prolongado.','', '| Recurso compilado | Bytes estable → actual | gzip bytes estable → actual |','|---|---:|---:|']
for kind in ['js','css']:
 x,y=[data['assets'][v][kind] for v in ['stable','current']];lines.append(f"| {kind} | {x['bytes']} → {y['bytes']} | {x['gzip_bytes']} → {y['gzip_bytes']} |")
lines+=['','Los compilados siguen excluidos de Git. No se instalaron dependencias nuevas. No se midieron PDF masivos, 10.000 registros por módulo, muchas fotografías, consumo energético ni dispositivos reales.','<!-- collaborative-measurements:end -->']
p=root/'docs/collaborative-farm-management.md';s=p.read_text(encoding='utf-8');start='<!-- collaborative-measurements:start -->';end='<!-- collaborative-measurements:end -->'
if start in s:s=s[:s.index(start)]+s[s.index(end)+len(end):]
p.write_text(s.rstrip()+'\n\n'+'\n'.join(lines)+'\n',encoding='utf-8')
print('Existing backend/browser/heap evidence consolidated; no tests rerun.')
