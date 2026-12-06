# Plataforma inteligente — Fase 5: Dashboard

## Implementación

El Dashboard habitual conserva el layout, los menús y el diseño responsive. Incorpora filtros por finca y periodo (día, semana, mes, año o rango hasta 367 días), comparación con el periodo anterior cuando existe una base válida, agenda, alertas prioritarias, sanidad, reproducción, seis gráficas y comparación entre fincas. Los accesos rápidos reutilizan los formularios existentes.

Las preferencias permiten elegir secciones y prioridades general, lechera, reproductiva, financiera o sanitaria. Se guardan mediante el perfil del protocolo compartido: versión, recibo idempotente, IndexedDB y sincronización entre dispositivos. Un formulario con filtros sin aplicar se conserva al recibir cambios remotos.

`DashboardInsights` agrega datos autorizados con cantidad constante de consultas; `dashboard-insights.js` proyecta las operaciones locales usando las mismas poblaciones y rangos. Los importes se suman en centavos, sin aritmética monetaria de punto flotante. Las gráficas se inicializan cuando entran en pantalla. No se interpreta un conjunto local incompleto como total definitivo.

Se incorporan las dependencias locales del mapa que estaban pendientes: Leaflet y su licencia, ciclo de vida del mapa por cuenta y marcadores guardados sobre fondo neutro cuando faltan teselas. No se descarga cartografía masiva ni se promete geocodificación offline.

## Interpretación de indicadores

- Inventario, ocupación y estados sanitarios/reproductivos corresponden al estado actual; el periodo filtra producción, movimientos financieros, nacimientos y eventos sanitarios.
- La tasa de preñez usa hembras elegibles con historial interpretable. Una hembra sin historial no se presume vacía. No equivale a una tasa por cohorte de servicios.
- Partos y número de crías se muestran por separado. Las fechas reproductivas son estimaciones.
- La gráfica de altas representa fichas disponibles; no reconstruye inventario histórico porque faltan bajas históricas completas.
- La agenda resume hoy, próximos 14 días y vencidas de los últimos 30 días; Calendario permite consultar otros rangos.
- Las estadísticas financieras siguen las reglas existentes. Sin datos previos o con denominador cero no se inventa un porcentaje de variación.

## Base de datos y archivos

Migración incremental `2026_12_06_000006_add_dashboard_preferences.php`: campo JSON nullable en `workspace_profiles`. Validada en PostgreSQL 17.11 y MariaDB 10.4.28, únicamente en bases desechables. Debe aplicarse junto con las migraciones 000001–000005 en el entorno elegido antes de utilizar los módulos nuevos; no se migró la base habitual ni producción.

Archivos principales: `DashboardController`, `DashboardFilters`, `DashboardInsights`, `DashboardPreferences`, `WorkspaceProfile`, `WorkspaceRecords`, `WorkspaceJournal`, `PlanningAlerts`, `resources/views/dashboard/smart-content.blade.php`, `dashboard-insights.js`, `smart-dashboard.js`, `sync/dashboard.js`, `workspace.js` y estilos compartidos. También se rechazan identificadores malformados en las rutas de detalle de Calendario y Reproducción para evitar errores SQL en PostgreSQL.

## Evidencia focalizada

- `SmartDashboardTest`: **2 pruebas, 35 aserciones en cada motor**. Autorización y finca ajena, rangos e identificadores manipulados, 13,20 L, resultado exacto 100,10 − 40,02 = 60,08, preferencias con versión e idempotencia; consultas constantes al pasar de 2 a 27 animales.
- Node `dashboard-insights.mjs`: filtros, cálculo monetario, proyección local y datos insuficientes.
- Chromium `smart_dashboard.py`: 360, 390, 768 y 1440 px; las seis gráficas se dibujan al desplazarse. Producción y actividad offline, personalización, recarga, reconexión con una sola escritura y cambio desde otra pestaña conservando el filtro en edición. Capturas revisadas; no es una validación en equipos físicos.
- Chromium `global_search.py`: navegación, búsqueda online/offline, edición pendiente, recarga móvil y aislamiento al cerrar sesión offline e ingresar con otra cuenta; sin errores JavaScript.
- Chromium `calendar.py`: creación, recurrencia, edición offline, recarga móvil y sincronización; eliminación local de una actividad y deshacer antes del envío. El ejecutor espera la navegación y la escritura asíncrona antes de comprobar la cola.
- Node `push-worker.mjs`: además de idempotencia y destino seguro, retira avisos de otras cuentas y rechaza un cambio de propietario durante la recepción. La ausencia de una API de notificaciones no impide el cambio de sesión.
- Compilación Vite completada y `git diff --check` sin errores. No se repitieron las suites completas anteriores.

## Estado y límites

La fase 5 está implementada y verificada dentro de los escenarios locales descritos. PWA, Calendario, Reproducción y Web Push se documentan en los informes de las fases 1–4. Los cambios se versionan localmente en `feature/bovisoft-smart-platform`, sin push, despliegue ni acceso a producción.

Quedan pendientes instalación y entrega push en dispositivos físicos, Safari/Firefox, configuración real de VAPID/Cron y validación del servicio externo. No se prometen avisos sin conectividad. Los mapas necesitan Internet para teselas nuevas. Persisten avisos previos de dependencias documentados en la fase 3; una actualización de seguridad acotada es recomendable antes de publicar una nueva versión. No se instalaron actualizaciones generales de Laravel ni se alteró la autenticación.
