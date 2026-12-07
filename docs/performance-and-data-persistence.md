# Estabilización, rendimiento y persistencia de BoviSoft

Rama `fix/performance-and-data-persistence`, base `3b8bf8c`. Solo entornos locales desechables; no se modificó producción. Datos y mediciones: [artefacto JSON](performance-and-data-persistence.json).

## Persistencia de archivos

`ProfileController` y Jetstream escribían en `storage/app/public`; `FILESYSTEM_DISK` no cambiaba esa elección explícita. El enlace `/storage` no preserva los bytes al sustituir un contenedor. También se borraba la foto anterior antes de confirmar la nueva. La configuración inspeccionada no declaraba persistencia externa. **No se inspeccionó la foto concreta de producción**, por lo que no se puede afirmar si sus bytes desaparecieron, su referencia cambió o hubo otro error HTTP. No se encontraron originales en las carpetas locales revisadas; no se promete recuperar archivos sin copia.

Se centralizó la carga personalizada y Jetstream en `ProfilePhotos`: validación/recodificación de imagen, referencia UUID por propietario, descarga privada autenticada `no-store`, copia externa comprobada por SHA-256 antes de actualizar la referencia y limpieza posterior al commit. Una falla conserva la referencia anterior. Se admite disco privado local en desarrollo y se rechaza almacenamiento efímero de producción sin persistencia explícita. Google conserva su URL externa. No se encontraron otras cargas personales implementadas; los PDF son generados bajo demanda.

Configuración y migración de originales: [guía de Storage](storage-persistence.md). Hay que configurar manualmente un bucket privado y las variables de backend `USER_FILES_DRIVER`, `USER_FILES_LOCAL_PERSISTENT`, `SUPABASE_STORAGE_URL`, `SUPABASE_STORAGE_SERVICE_KEY`, `SUPABASE_STORAGE_BUCKET`; exportar los originales recuperables **antes** del próximo despliegue. No se creó ningún bucket/política, no se accedió a Supabase y no se cambiaron secretos locales. No hay migraciones nuevas de base de datos.

## Regresiones y correcciones medidas

- La plataforma inteligente añadió proyecciones completas del Dashboard y generación de agenda/reproducción. A 2.000 animales el Dashboard pasó de unos 745 ms en `a207d27` a 3.332 ms en `3b8bf8c`. Se reemplazó la serialización completa de dominio por una proyección de columnas para estadísticas, sin cambiar sus consultas de autorización ni las fórmulas monetarias. Los historiales se agrupan una vez por animal.
- Cada descarga incremental construía el catálogo completo aunque no hubiera cambios. Ahora se obtienen identificadores autorizados y se serializan únicamente registros modificados; se conserva la revisión de pertenencia incluso sin cambios en el diario. Los potreros de referencia continúan llegando completos.
- Workspace repetía descifrados, sellados sin operaciones, comprobaciones concurrentes de sesión y escritura de páginas iguales. Se reutiliza la copia descifrada únicamente si coinciden cuenta, época, generación y revisión; se conserva CAS, bloqueo, control de liderazgo y verificación de sesión antes de escribir. Las páginas de preparación se guardan por lote con la identidad original comprobada.
- Se quitaron la consulta AJAX inicial redundante de la campana y las solicitudes de Push desactivado. Las alertas reutilizan la proyección local; el fallback online continúa cuando Workspace está deshabilitado.
- Leaflet y Chart bloqueaban todas las páginas. Ahora solo se cargan donde son necesarios, conservando su copia estática offline y comprobando la cuenta/DOM antes de completar una carga diferida. Las páginas de Animales ya no solicitan esas bibliotecas.
- Animales enviaba todos los registros: se agregó paginación real de 50 filas y filtros SQL, con totales del conjunto autorizado. Offline se conserva el catálogo completo y la paginación/filtros locales.
- Fincas hacía conteos por tarjeta y al serializar: se agregaron conteos autorizados en la consulta. Calendario/Alertas evitan casts de fecha y serializaciones repetidas que no necesitan; PlanningAlerts deja de consultar Salud/Potreros que descartaba después.

## Método de comparación

PHP 8.2.4, Laravel 12.38.1, PostgreSQL 17.11 en loopback. Checkouts reales `0a19701`, `a207d27`, `3b8bf8c` y código corregido; dependencias PHP comunes para las rutas medidas. Fincas y datos proporcionales de salud, producción, finanzas, calendario y reproducción ficticios. El generador crece sin borrar conjuntos existentes y rechaza nombres de base habituales. Las mediciones finales usan otro conjunto equivalente para no reducir ni reconstruir los anteriores.

Backend: kernel HTTP local, una pasada de calentamiento y mediana de tres muestras por ruta, secuenciales. Se reutilizó la línea base y se fijó el conjunto posterior al 6 de diciembre de 2026 en Bogotá, día de las muestras anteriores: la ejecución cruzó medianoche y no se compararon períodos diferentes. La conexión PDO se mide separadamente en el JSON. Memoria: máximo del proceso CLI compartido, afectado por el asignador y las rutas anteriores; no equivale a un worker FPM/Apache. El heap de Chromium es una estimación de granularidad limitada. No hay muestras suficientes para publicar percentiles confiables. No se midieron arranque frío de Render, latencia Render–Supabase ni PWA instalada física.

### Dashboard y escala (ms, mediana)

| Animales | 0a19701 | a207d27 | 3b8bf8c | Corregido | Reducción frente a 3b8bf8c |
|---:|---:|---:|---:|---:|---:|
| 1 | 53.08 | 54.68 | 90.71 | 123.84 | -36.5 % |
| 25 | 53.52 | 55.75 | 158.81 | 101.86 | 35.9 % |
| 100 | 83.00 | 77.40 | 277.22 | 115.08 | 58.5 % |
| 500 | 276.54 | 240.38 | 935.01 | 365.79 | 60.9 % |
| 2000 | 756.75 | 744.77 | 3331.67 | 978.85 | 70.6 % |

Un porcentaje negativo significa mayor tiempo en esa captura; no se presenta como mejora. El costo añadido de paginar/contar puede superar el ahorro en conjuntos mínimos.

### Comparación por módulo con 2.000 animales

| Ruta | Antes ms | Después ms | Consultas antes → después | HTML/JSON bytes antes → después |
|---|---:|---:|---:|---:|
| `/dashboard` | 3331.67 | 978.85 | 31 → 27 | 1201138 → 1200958 |
| `/fincas` | 158.75 | 51.91 | 63 → 3 | 117285 → 116503 |
| `/animales` | 1240.42 | 121.68 | 5 → 8 | 11586837 → 342158 |
| `/animales/1` | 47.10 | 39.45 | 11 → 11 | 43842 → 43060 |
| `/potreros` | 40.58 | 51.19 | 10 → 10 | 96667 → 95833 |
| `/salud` | 67.72 | 129.29 | 11 → 11 | 46943 → 46161 |
| `/produccion` | 385.09 | 529.66 | 21 → 21 | 484105 → 483378 |
| `/finanzas` | 93.03 | 107.03 | 17 → 17 | 66644 → 65917 |
| `/alertas` | 2884.93 | 2160.16 | 14 → 12 | 4706124 → 4705342 |
| `/reportes` | 178.03 | 185.17 | 8 → 8 | 267914 → 267132 |
| `/perfil` | 25.53 | 21.44 | 4 → 3 | 50952 → 50188 |
| `/api/buscar?q=PERF-A-1&module=animales` | 61.22 | 66.09 | 7 → 7 | 7240 → 7240 |
| `/calendario` | 698.04 | 626.75 | 13 → 13 | 775652 → 774870 |
| `/reproduccion` | 906.47 | 1011.91 | 12 → 12 | 1401378 → 1400596 |

Estos son tiempos de servicio local activo y tamaños de cuerpo sin compresión; no se atribuyen a Render. Las variaciones de rutas sin cambios específicos no prueban una optimización de su lógica. No se agregaron índices: el procesamiento/serialización y el HTML completo eran el costo medido, no evidencia de planes SQL que justificara índices nuevos.

### Sincronización incremental sin cambios

Mismo conjunto de 2000 animales, misma pertenencia autorizada: **2776.09 → 389.15 ms** (86.0 %), **38 → 18 consultas**. Cuerpo 295231 → 295414 bytes: la mejora es de procesamiento, no una reducción inventada de transferencia. Los permisos continúan revisándose en cada pull.

### Navegación real en Chromium

Viewport 390 × 844, CPU ×4 y RTT 150 ms, 1 MiB/s de descarga y 256 KiB/s de subida. Dataset de 100 animales en ambos recorridos. Captura frontal posterior a la optimización del Workspace/paginación, anterior a las últimas reducciones de Calendario/Fincas/Alertas; esas últimas se miden en la tabla backend final. Una muestra por paso, no una mediana de navegación. El servidor PHP de desarrollo atiende solicitudes secuencialmente: la cola de tareas auxiliares afecta el TTFB.

| Paso | TTFB antes → después ms | Contenido visible antes → después ms | Cifrar/descifrar antes → después |
|---|---:|---:|---:|
| 1. `/dashboard` | 2611 → 1216 | 3368 → 1977 | 2/3 → 1/1 |
| 2. `/animales` | 1510 → 3286 | 3516 → 3876 | 2/3 → 2/1 |
| 3. `/animales/1` | 823 → 982 | 1476 → 1473 | 3/4 → 2/1 |
| 4. `/produccion` | 2776 → 824 | 3576 → 1810 | 1/2 → 2/1 |
| 5. `/perfil` | 895 → 772 | 1511 → 1416 | 0/0 → 3/1 |
| 6. `/dashboard` | 1892 → 1041 | 2698 → 1896 | 2/3 → 1/1 |

“Contenido visible” es DOMContentLoaded más visibilidad de `main`; no demuestra por sí solo que toda acción auxiliar terminó. Las cuentas criptográficas cubren cuatro segundos posteriores, por lo que una tarea que termina fuera de esa ventana puede no contarse.

| Recarga offline preparada | Antes ms | Después ms |
|---|---:|---:|
| `/animales` | 2297.41 | 1193.02 |
| `/animales/1` | 1141.80 | 929.88 |
| `/dashboard` | 1708.73 | 961.86 |

Se reducen consultas de sesión de 2–3 a normalmente 1 por navegación; no se consultan `/api/alertas/recientes` ni el estado Push deshabilitado en la captura posterior. Los conteos de solicitudes incluyen respuestas del SW, no necesariamente transferencias HTTP. `transferSize` devolvía cero detrás del SW y se excluyó de los resultados para no interpretarlo como ahorro real.

JS principal: 223,49 kB antes y aproximadamente 228,15 kB después (sin compresión); CSS 127,60 kB. No se afirma una reducción del bundle principal. Se elimina de páginas sin mapas/gráficas la carga de 147.552 bytes de Leaflet JS, 14.145 de su CSS y 210.082 de Chart, recursos que siguen disponibles para preparación offline. No se tocaron LICENSE ni leaflet.css por diferencias de finales de línea.

## Verificaciones y conservación

- PostgreSQL: `PersistentPhotosTest` 2 pruebas/32 aserciones; `WorkspaceIncrementalTest` 1/26; `AnimalPaginationTest` 1/14; `CalendarProjectionTest` 1/8; `ReadProjectionTest` 1/8. `SmartDashboardTest|CalendarTest` 4/72 y escenarios existentes selectivos de reenvío, dependencias/idempotencia y pausa de Workspace. No se ejecutó una suite completa.
- Chromium `online_confirmation.py`: creación/código definitivo, edición/buscador/eliminación online; pérdida de respuesta tras commit y reenvío idéntico con una sola fila; finca → animal offline, edición, deshacer eliminación, recarga/reapertura y orden de envío.
- `account_boundary.py`: pendientes de A, cierre offline, bloqueo de otra pestaña, acceso de B sin 419 y búsqueda aislada.
- `stability_upgrade.py` v2: versión real `a207d27` → corregida, mismo origen y perfil persistente de Chromium, navegador cerrado/reabierto y pendiente previo conservado; foto heredada comprobada por SHA-256, preferencias e ID interno conservados; cola vacía únicamente tras confirmación y una sola fila actualizada. No es una instalación limpia.
- `stability_pagination.py`: filtros online entre páginas, filtro local de un registro fuera de la primera página, gráfica financiera cargada sin Internet, mapa offline con preferencia habilitada y ausencia de desbordamiento a 390 px.
- `npm run build` correcto. Advertencias existentes de catálogos Browserslist/Baseline desactualizados; no se instalaron dependencias adicionales.

Incidencias del ejecutor: una primera llamada manual con `php -d extension=pdo_pgsql tests/run-pilot.php` no transmitía el flag al hijo; se utilizó el relanzamiento que ya incorpora el ejecutor (`php tests/run-pilot.php pgsql ...`). Se corrigieron datos ficticios inválidos y una aserción SQL que confundía subconsultas `exists` con selección completa. La primera foto del fixture de actualización tenía un nombre que el sistema antiguo no generaba; se corrigió el fixture al formato real `<usuario>_...jpg` y se repitió la actualización con otro perfil, preservando la evidencia anterior. El mapa inicialmente no se dibujó porque las preferencias de la prueba lo deshabilitaban; se habilitó mediante el flujo autorizado de preferencias.

La ejecución exploratoria de `WorkspaceSyncTest` detectó expectativas antiguas que suponían que Perfil no era un registro sincronizable; se ajustaron para comprobar los módulos de dominio sin depender de su posición en el diario. También se reprodujo **en HTTP real** el 404 posterior a un conflicto: `AuthenticationNavigation` usaba `RouteCollection::match()` para validar URLs anteriores y volvía a enlazar la ruta compartida, sustituyendo modelos ya resueltos por IDs. Ahora comprueba coincidencia sin enlazar parámetros. Las cuatro pruebas afectadas más `AuthenticationNavigationTest` pasan juntas: **8 pruebas/64 aserciones**. `stability_html_conflict.py` comprueba redirección, conflicto visible, versión/borrador conservados, edición accesible y registro sin sobrescritura. No se desactivaron CSRF, verificación ni autorizaciones.

## Infraestructura y actualización segura

Docker ahora compila recursos en una etapa Node separada (`npm ci`), instala Composer sin dependencias de desarrollo con autoload optimizado, habilita OPcache (96 MB, código inmutable), compresión y caché inmutable solo para assets versionados. Los scripts compartidos/SW revalidan. `.dockerignore` excluye secretos, archivos personales, caches, bases y herramientas de prueba; se crean los directorios Laravel necesarios. El entrypoint conserva migraciones incrementales y caches de configuración/rutas/vistas. **Docker no está instalado aquí: imagen, Apache y OPcache dentro del contenedor quedan pendientes de build/staging**.

No se cambia APP_KEY, identidad PWA, versión de IndexedDB, formato cifrado ni protocolo UUID/recibos/versiones. Se conservan caches completos anteriores; solo se descarta la nueva caché incompleta si falla su preparación. No se borran borradores, conflictos ni colas y no se fuerza recarga con formularios sucios. Las comprobaciones de sesión/autenticación permanecen `no-store`; no se almacenan tokens CSRF/OAuth en la nueva metadata de perfil de las respuestas incrementales.

Antes de desplegar: respaldar PostgreSQL **y bytes de archivos**, configurar/probar Storage privado con cuenta ficticia, migrar originales con verificación, construir imagen y comprobar sesiones/headers en staging. Mantener respaldo de objetos independiente de los metadatos de Storage y conservar originales hasta validar su lectura. Para rollback, usar una imagen compatible con el esquema incremental existente, sin revertir destructivamente tablas, APP_KEY ni almacenamiento del navegador. Las pestañas anteriores conservan su contrato de esquema 4 mientras drenan pendientes; los clientes nuevos usan el esquema ya existente 6.

## Estado y límites reales

Correcciones locales implementadas y verificadas para persistencia, inicialización/descarga incremental, recursos visuales, inventario y proyecciones inteligentes. No todos los objetivos orientativos se alcanzan: la recarga offline con CPU ×4 sigue por encima de 300 ms, algunos módulos con 2.000 registros mantienen cuerpos grandes y tiempos superiores a 500 ms, y el listado SSR de Alertas/Reproducción requiere más trabajo de volumen si se exige ese umbral. El pull conserva el listado completo de membresía autorizada y la copia cifrada sigue siendo un documento completo: no se sustituyó por un protocolo distinto ni se redujo el historial para mejorar números.

Pendientes externos: recuperación concreta de fotos de producción, envío real a Storage privado, recreación real del contenedor, arranque frío/latencia de Render–Supabase, Safari/Firefox, móviles físicos, presión de almacenamiento y PWA instalada. La prueba de fotografías simula cambio de instancia/discos con Storage remoto falso; no demuestra persistencia real en un bucket todavía no configurado. Mapas base/geocodificación y servicios externos siguen requiriendo Internet. Push continúa desactivado. No se ejecutaron migraciones contra `bovisoft_db` ni producción, no se modificó main y no hubo despliegue.

Las optimizaciones de PostgreSQL/MariaDB conservan Eloquent y SQL portable; se verificó esta entrega en PostgreSQL, no se repitió aquí la validación MariaDB. La rama está preparada para revisión y validación externa antes de autorizar su integración/despliegue.

## Estado por fase

| Fase | Resultado |
|---|---|
| 0 | Worktree y rama independiente conservados; comparaciones existentes reutilizadas. |
| 1 | Persistencia implementada y probada localmente; bucket real y recuperación de la foto concreta pendientes. |
| 2 | Tres versiones comparadas con cinco volúmenes; navegador online/offline medido. |
| 3 | Workspace y pull optimizados; garantías de escritura e aislamiento comprobadas. |
| 4 | Consultas/DTO y paginación corregidos donde hubo evidencia; no todos los módulos grandes alcanzan 500 ms. |
| 5 | Bibliotecas visuales condicionales y navegación local verificadas, sin rediseño. |
| 6 | Dashboard, agenda, reproducción y alertas optimizados; Push sigue desactivado. |
| 7 | Cambios Docker/Apache/OPcache preparados, pendientes de validación de imagen. |
| 8 | Actualización anterior → nueva con datos y pendientes probada; recreación Docker/Storage real pendiente. |
| 9 | Pruebas focalizadas PostgreSQL/Chromium y mediciones terminadas; físicos y producción pendientes. |
| 10 | Commits separados; el resultado de publicación se informa al cerrar la ejecución. |

## Commits de las correcciones

- `2a694ab` fix: garantizar almacenamiento persistente de archivos de usuarios
- `4fa632d` perf: optimizar inicialización y sincronización del workspace
- `c7d8059` perf: optimizar dashboard y módulos inteligentes
- `5965f3f` perf: paginar inventario online sin limitar la consulta offline
- `7d55d87` perf: preparar OPcache y recursos estáticos para producción
- `a6b0026` perf: reducir serialización y fechas repetidas del calendario
- `99f05f8` perf: agrupar conteos de fincas y simplificar fechas de alertas
- `f61ee16` fix: preservar parámetros resueltos al validar navegación y conflictos

El commit de pruebas y documentación que contiene este informe completa el respaldo de las evidencias. No se incluye ningún cambio ajeno del worktree habitual.
