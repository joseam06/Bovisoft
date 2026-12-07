@php
    $f=$summary['filters'];$c=$summary['counts'];$selectedWidgets=$dashboardPreferences['widgets']??\App\Services\DashboardPreferences::DEFAULT;
    $shown=fn($key)=>in_array($key,$selectedWidgets,true);$ready=fn($module)=>$summary['availability'][$module]??false;
    $money=fn($value)=>\App\Services\Money::format($value);
@endphp
@if(!auth()->user()->hasVerifiedEmail())
<aside data-unverified-account-warning role="status" class="mb-5 p-4 bg-amber-50 border border-amber-200 rounded-xl text-amber-950 text-sm">Tu correo aún no está verificado. Podrías perder acceso si olvidas tu contraseña. <a href="{{ route('profile.edit') }}#seguridad" class="font-bold underline inline-flex items-center min-h-[44px]">Proteger mi cuenta en Mi perfil</a></aside>
@endif
@if(session('success'))<p role="status" class="bg-green-50 text-green-900 p-4 rounded-xl mb-5">{{ session('success') }}</p>@endif
<section class="smart-dashboard" data-smart-dashboard>
    <header class="smart-dashboard-heading"><div><p class="smart-eyebrow">Panel de control</p><h1>Resumen de tu operación</h1><p>Tu ganado, tus actividades y los resultados del periodo.</p></div><a href="#personalizar-tablero" class="smart-heading-link">Personalizar tablero <i class="fa-solid fa-sliders" aria-hidden="true"></i></a></header>
    <form method="GET" action="{{ route('dashboard') }}" class="smart-dashboard-filters" data-dashboard-filters>
        <label>Finca<select name="finca_id"><option value="">Todas mis fincas</option>@foreach($fincas as $farm)<option value="{{ $farm['id'] }}" @selected($f['finca_uuid']===$farm['record_uuid'])>{{ $farm['nombre'] }}</option>@endforeach</select></label>
        <label>Periodo<select name="periodo">@foreach(['dia'=>'Hoy','semana'=>'Esta semana','mes'=>'Este mes','anio'=>'Este año','custom'=>'Rango personalizado'] as $value=>$label)<option value="{{ $value }}" @selected($f['periodo']===$value)>{{ $label }}</option>@endforeach</select></label>
        <label>Desde<input type="date" name="desde" value="{{ $f['desde'] }}" max="{{ $f['today'] }}" required></label><label>Hasta<input type="date" name="hasta" value="{{ $f['hasta'] }}" max="{{ $f['today'] }}" required></label><button type="submit" class="calendar-primary">Aplicar filtros</button>
    </form>
    <p class="smart-data-status" data-smart-source role="status">Datos del servidor · {{ $f['desde'] }} a {{ $f['hasta'] }}.</p><p class="smart-data-note">Los inventarios y estados corresponden a hoy. El periodo filtra producción, movimientos financieros, nacimientos y eventos sanitarios.</p>
    <nav class="smart-quick-actions" aria-label="Acciones rápidas"><a href="{{ route('animales.create') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Registrar animal</a><a href="{{ route('salud.create') }}">Evento sanitario</a><a href="{{ route('produccion.create') }}">Producción</a><a href="/finanzas/ingresos/nuevo">Ingreso</a><a href="/finanzas/egresos/nuevo">Egreso</a><a href="{{ route('reproduccion.create') }}">Evento reproductivo</a><a href="{{ route('reproduccion.create',['tipo'=>'parto']) }}">Nacimiento</a><a href="{{ route('calendario.create') }}">Crear actividad</a></nav>
    <div class="dashboard-overview smart-overview">
        @foreach([
            'animales'=>['Animales activos','fa-cow','/animales','animales','Inventario actual','red'],
            'fincas'=>['Fincas activas','fa-map-location-dot','/fincas','fincas_activas','Fincas operativas','orange'],
            'alertas'=>['Alertas activas','fa-bell','/alertas','alertas','Revisa las prioritarias','amber'],
            'produccion'=>['Producción (L)','fa-chart-line','/produccion','produccion','Periodo seleccionado','purple'],
            'potreros'=>['Potreros','fa-map','/potreros','potreros','Ocupación actual','green'],
            'salud'=>['Eventos de Salud','fa-heart-pulse','/salud','salud','Periodo seleccionado','teal']
        ] as $key=>[$label,$icon,$href,$field,$caption,$tone])
        <x-dashboard-metric :label="$label" :icon="$icon" :href="$href" :tone="$tone" data-dashboard-widget="{{ $key }}" :hidden="!$shown($key)">
            <x-slot:value><span data-dashboard-stat="{{ $field }}">{{ $field==='produccion'?$money($c[$field]):$c[$field] }}</span></x-slot:value>
            <x-slot:summary>
                {{ $caption }}
                @if($key==='fincas')
                    · <span data-dashboard-stat="fincas">{{ $c['fincas'] }}</span> en total
                @endif
                @if($key==='potreros')
                    · <span data-dashboard-stat="ocupacion">{{ $c['ocupacion'] }}</span> animales asignados
                @endif
            </x-slot:summary>
        </x-dashboard-metric>
        @endforeach
    </div>

    <section class="smart-panel" data-dashboard-widget="finanzas" @if(!$shown('finanzas')) hidden @endif>
        <header><div><p class="smart-eyebrow">Resultado del periodo</p><h2>Ingresos y egresos, sin perder el detalle</h2></div><a href="{{ route('finanzas.index') }}">Ver Finanzas <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></header>
        <dl class="smart-money-row">@foreach(['ingresos'=>'Ingresos','egresos'=>'Egresos','neto'=>'Resultado neto'] as $field=>$label)<div><dt>{{ $label }}</dt><dd data-smart-money="{{ $field }}">$ {{ $money($summary['money'][$field]) }}</dd></div>@endforeach</dl>
        <p class="smart-panel-note" data-smart-comparison>{{ $summary['previous']['has_data']?'Hay información del periodo anterior equivalente para comparar.':'Sin datos suficientes del periodo anterior para calcular una variación.' }}</p>
    </section>

    <div class="smart-two-columns">
        <section class="smart-panel" data-dashboard-widget="agenda" @if(!$shown('agenda')) hidden @endif><header><div><p class="smart-eyebrow">Planificación</p><h2>Tu agenda ganadera</h2></div><a href="{{ route('calendario.index') }}">Abrir calendario</a></header><p class="smart-panel-note">Próximos 14 días y actividades vencidas de los últimos 30 días. Consulta otros rangos en Calendario.</p>
            @foreach(['hoy'=>'Hoy','proximos'=>'Próximas actividades','vencidas'=>'Vencidas'] as $group=>$label)<div class="smart-agenda-group"><h3>{{ $label }} <span data-smart-agenda-count="{{ $group }}">{{ $summary['agenda_counts'][$group] ?? count($summary['agenda'][$group]) }}</span></h3><div data-smart-agenda="{{ $group }}">@forelse(array_slice($summary['agenda'][$group],0,4) as $event)<a href="{{ $event['url'] }}"><strong>{{ $event['titulo'] }}</strong><span>{{ $event['fecha'] }}{{ $event['hora']?' · '.$event['hora']:'' }}</span></a>@empty<p class="smart-empty">No hay actividades en este grupo.</p>@endforelse</div></div>@endforeach
        </section>
        <section class="smart-panel" aria-label="Alertas prioritarias"><header><div><p class="smart-eyebrow">Atención</p><h2>Alertas prioritarias</h2></div><a href="{{ route('alertas.index') }}">Ver todas</a></header><div data-smart-alerts>@forelse($summary['alerts'] as $alert)<a class="smart-alert" href="{{ $alert['url']??'/salud/'.$alert['salud_id'] }}"><strong>{{ $alert['titulo'] }}</strong><span>{{ $alert['descripcion'] }}</span></a>@empty<p class="smart-empty">No hay alertas en las reglas y fechas consultadas.</p>@endforelse</div><div class="smart-herd-note"><p><strong data-dashboard-stat="potreros">{{ $c['potreros'] }}</strong> potreros · <strong data-dashboard-stat="ocupacion">{{ $c['ocupacion'] }}</strong> animales activos asignados.</p><a href="{{ route('potreros.index') }}">Revisar ocupación</a></div></section>
        <section class="smart-panel" data-dashboard-widget="sanidad" @if(!$shown('sanidad')) hidden @endif><header><div><p class="smart-eyebrow">Estado actual</p><h2>Sanidad del ganado</h2></div><a href="{{ route('salud.index') }}">Ver Salud</a></header><dl class="smart-detail-list">@foreach(['en_tratamiento'=>'Animales en tratamiento','vacunaciones'=>'Vacunaciones próximas (14 días)','pendientes'=>'Tratamientos pendientes','carencia'=>'Eventos con carencia activa','controles'=>'Controles próximos (14 días)'] as $field=>$label)<div><dt>{{ $label }}</dt><dd data-smart-sanitary="{{ $field }}">{{ $summary['sanitary'][$field] }}</dd></div>@endforeach</dl></section>
        <section class="smart-panel" data-dashboard-widget="reproduccion" @if(!$shown('reproduccion')) hidden @endif><header><div><p class="smart-eyebrow">Seguimiento</p><h2>Reproducción y nacimientos</h2></div><a href="{{ route('reproduccion.index') }}">Ver Reproducción</a></header><dl class="smart-detail-list">@foreach(['elegibles'=>'Hembras activas elegibles','gestantes'=>'Hembras gestantes','vacias'=>'Vacías confirmadas','diagnosticos'=>'Diagnósticos pendientes','proximos_partos'=>'Próximas a parir (14 días)','partos'=>'Partos registrados en el periodo','nacimientos'=>'Crías registradas en el periodo','tasa'=>'Preñez / hembras con historial'] as $field=>$label)<div><dt>{{ $label }}</dt><dd data-smart-reproduction="{{ $field }}">{{ !$ready('reproduccion')?'No disponible':($summary['reproduction'][$field]===null?'Sin datos':$summary['reproduction'][$field].($field==='tasa'?' %':'')) }}</dd></div>@endforeach</dl><p class="smart-panel-note">Las fechas son estimaciones. No se presume vacía una hembra sin historial. La tasa no es una tasa por cohorte de servicios.</p></section>
    </div>

    <section class="smart-panel" data-dashboard-widget="graficas" @if(!$shown('graficas')) hidden @endif><header><div><p class="smart-eyebrow">Evolución y comparación</p><h2>Los datos de tu operación</h2></div><a href="{{ route('reportes.index') }}">Abrir reportes</a></header>
        <div class="smart-chart-grid">
            @foreach(['distribution'=>'Distribución del ganado activo','production'=>'Producción del periodo (L)','finance'=>'Ingresos frente a egresos','inventory'=>'Altas de fichas disponibles','reproduction'=>'Estado reproductivo actual','health'=>'Eventos sanitarios del periodo'] as $id=>$title)<figure data-smart-chart="{{ $id }}"><figcaption>{{ $title }}</figcaption><div class="smart-chart-container"><canvas data-smart-canvas="{{ $id }}" aria-label="{{ $title }}" role="img"></canvas></div><p data-smart-chart-note class="smart-panel-note">{{ $id==='inventory'?'Las bajas históricas no están completas: esta gráfica no reconstruye el inventario de otras fechas.':'La gráfica se prepara al visualizar esta sección.' }}</p></figure>@endforeach
        </div>
        <h3 class="font-bold text-lg mt-6 mb-3">Comparación entre fincas · periodo seleccionado</h3><div class="overflow-x-auto"><table class="w-full text-left text-sm smart-comparison-table"><thead><tr><th>Finca</th><th>Producción (L)</th><th>Ingresos</th><th>Egresos</th><th>Resultado neto</th></tr></thead><tbody data-smart-farm-comparison>@foreach($summary['farm_comparison'] as $row)<tr><td>{{ $row['nombre'] }}</td><td>{{ $money($row['litros']) }}</td><td>$ {{ $money($row['ingresos']) }}</td><td>$ {{ $money($row['egresos']) }}</td><td>$ {{ $money($row['neto']) }}</td></tr>@endforeach</tbody></table></div>
    </section>

    <section class="smart-panel" id="mapa-fincas" data-dashboard-widget="mapa" @if(!$shown('mapa')) hidden @endif><header><div><p class="smart-eyebrow">Territorio</p><h2>Ubicación de tus fincas</h2></div><a href="{{ route('fincas.index') }}">Ver fincas</a></header><p class="smart-panel-note">Ubicaciones registradas · <span id="contador-fincas">Cargando ubicaciones…</span></p><div id="map" class="smart-dashboard-map"></div><p id="mapa-info-titulo" class="font-semibold mt-4">Ubicaciones registradas</p><p id="mapa-info-desc" class="smart-panel-note">Preparando la información de tus fincas.</p></section>

    <details class="smart-panel" id="personalizar-tablero"><summary class="font-bold cursor-pointer min-h-[44px]">Personaliza lo que ves en tu tablero</summary><form method="POST" action="{{ route('dashboard.preferences') }}" data-dashboard-preferences class="mt-5">@csrf<input type="hidden" name="base_version" value="{{ $dashboardProfile->version }}"><label class="block font-semibold mb-4">Enfoque de tu explotación<select name="dashboard_preferences[focus]" class="block mt-2 w-full rounded-lg border-gray-300 min-h-[44px]">@foreach(['general'=>'Vista general','leche'=>'Producción lechera','reproduccion'=>'Reproducción','finanzas'=>'Finanzas','salud'=>'Sanidad'] as $key=>$label)<option value="{{ $key }}" @selected(($dashboardPreferences['focus']??'general')===$key)>{{ $label }}</option>@endforeach</select></label><fieldset class="smart-preference-options"><legend class="font-semibold mb-3">Indicadores y secciones</legend>@foreach($widgetLabels as $key=>$label)<label><input type="checkbox" name="dashboard_preferences[widgets][]" value="{{ $key }}" @checked($shown($key))> {{ $label }}</label>@endforeach</fieldset><button type="submit" class="calendar-primary mt-5">Guardar mi tablero</button><p class="smart-panel-note mt-3" data-dashboard-pref-status>La selección se conserva en tu cuenta. Sin Internet se guarda en este dispositivo y queda pendiente de sincronizar.</p></form></details>
</section>
<script type="application/json" data-smart-dashboard-initial>{!! json_encode(['summary'=>$summary,'preferences'=>$dashboardPreferences,'fincas'=>$fincas,'profile'=>['record_uuid'=>$dashboardProfile->client_uuid,'version'=>$dashboardProfile->version]],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
