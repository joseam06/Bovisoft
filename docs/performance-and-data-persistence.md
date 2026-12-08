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

## Continuación desde e2f34bf — 7 de diciembre de 2026

Esta sección actualiza los resultados y pendientes anteriores; la evidencia original del JSON se conserva íntegra y la nueva está en `followup`. No se recrearon los worktrees ni las bases anteriores, no se modificó producción y Push continúa desactivado.

### Cambios implementados

- **Alertas:** páginas de 40 filas por nivel, totales completos y páginas siguientes accesibles. El catálogo offline no se recorta; el renderizado local utiliza el mismo paginador de presentación.
- **Reproducción:** DTO de lectura con los campos necesarios, sin serializar fichas completas. Se omiten únicamente atributos opcionales nulos y no se duplican en HTML las opciones que el modelo autorizado ya rellena. Se paginan tanto eventos como estados por animal. La impresión materializa todos los resultados filtrados y después restaura la página; no se imprime solo la primera página.
- **Dashboard:** se envían las cuatro vistas previas que ya se mostraban por grupo de agenda, junto con sus totales exactos; el Calendario conserva todos los eventos. La agenda reutiliza Salud/Potreros/Reproducción ya autorizados en la misma solicitud, conserva filtros por finca original y orden cronológico y rechaza fuentes de otra cuenta. Un comparador directo evita el costo del ordenamiento genérico de historiales.
- **Workspace:** los pulls vacíos se validan íntegramente (cuenta, referencias y membresía). Si nada cambia y el sello de sincronización es reciente, se evita recifrar, publicar una nueva revisión y reconstruir la vista; el sello persistido se renueva como máximo una vez por minuto en reposo. Esta frecuencia no limita el acceso offline. Una revocación, cambio de referencias, perfil, datos o paginación se sigue aplicando. Cursor y pendientes se mantienen; no se cambió el protocolo criptográfico.
- **HTML local:** se conservan patrones y se eliminan copias redundantes de filas/paginadores que se reconstruyen desde el catálogo completo. La gráfica financiera conserva su canvas dinámico. No se vuelve a crear la imagen del avatar si sus bytes ya están visibles.
- **Fotografías:** caché efímera cifrada en el servidor, por destino/propietario/referencia, máximo 60 segundos y 1 MiB por entrada. No se amplía Cache API ni la caché HTTP; `no-store, private` continúa. La verificación de cargas siempre descarga de Storage. Fallos de caché no reemplazan ni borran originales. [Configuración y límites](storage-persistence.md#caché-privada-de-lectura-continuación-de-rendimiento).

### Mediciones nuevas con 2.000 animales

Mismo conjunto PostgreSQL existente, misma cuenta y fecha de referencia fijada al 6 de diciembre en Bogotá. Una pasada de calentamiento y cinco muestras por ruta; sin suites ni workloads de medición simultáneos. El JSON incluye las muestras individuales. El Dashboard se volvió a medir solo tras cambiar su comparador; las rutas no afectadas reutilizan la ronda anterior. Las cifras históricas de tres muestras no se presentan como un nuevo experimento pareado ni como prueba de significación estadística.

| Ruta | Referencia e2f34bf ms | Nueva mediana ms | Consultas antes → ahora | Bytes antes → ahora |
|---|---:|---:|---:|---:|
| `/alertas` | 2160.16 | 750.38 | 12 → 12 | 4705342 → 298906 |
| `/reproduccion` | 1011.91 | 327.22 | 12 → 7 | 1400596 → 533610 |
| `/dashboard` | 978.85 | 473.56 | 27 → 22 | 1200958 → 75056 |
| `/salud` | 129.29 | 52.94 | 11 → 11 | 46161 → 46161 |
| `/produccion` | 529.66 | 307.42 | 21 → 21 | 483378 → 483378 |
| `/potreros` | 51.19 | 27.50 | 10 → 10 | 95833 → 95833 |
| `/finanzas` | 107.03 | 85.51 | 17 → 17 | 65917 → 65917 |
| `/reportes` | 185.17 | 160.57 | 8 → 8 | 267132 → 267132 |
| `/api/buscar?q=PERF-A-1&module=animales` | 66.09 | 42.12 | 7 → 7 | 7240 → 7240 |

La reducción del cuerpo es determinista en estos escenarios: no depende de compresión ni de ocultar registros. Los controladores/consultas de Salud, Producción, Potreros, Finanzas, Reportes y GlobalSearch no se cambiaron en esta continuación. Mantienen sus conteos SQL; la subida anterior no se reprodujo de forma sostenida en estas cinco muestras. Se evita atribuir variaciones de calentamiento, SQL/host y ejecución a una regresión nueva sin evidencia. No se introdujeron índices ni cambios comerciales para ajustar métricas.

El JS principal compilado queda en aproximadamente 229,96 kB (77,00 kB gzip según Vite), CSS 127,60 kB; no se afirma que el bundle disminuya.

### Dashboard pequeño y comprobación pareada del servicio

En una cuenta ficticia de un animal, misma base y datos, se alternó código exacto de `e2f34bf` y código nuevo: **37.58 → 29.87 ms**, **24 → 19 consultas**. Es tiempo de `DashboardInsights::forUser`, no TTFB ni la página completa. La cuenta se agregó en la base desechable existente; no se redujo ni borró el conjunto grande.
Con 2.000 animales, la comprobación alternada del mismo servicio dio **480.55 → 407.8 ms**, 24 → 19 consultas. Se exige igualdad estricta de los indicadores/agenda completos antes y después, además de medir tiempo. El primer comparador genérico no mejoró el caso grande de manera consistente; se reemplazó por ordenamiento directo y se volvió a comprobar únicamente ese componente.

### Navegación móvil y offline

Chromium, 390 × 844, CPU ×4, RTT 150 ms, misma limitación de red. Se reutilizó el conjunto ficticio del navegador, con las adiciones de las pruebas funcionales; no es una comparación pareada exacta con las 100 filas de la captura anterior. Una muestra por paso, sin porcentajes ni percentiles extrapolados. La nueva captura incluye Server-Timing para separar Laravel del TTFB.

| Ruta | Referencia anterior: contenido visible ms | Nueva captura: contenido visible ms | TTFB nuevo ms | Server-Timing nuevo |
|---|---:|---:|---:|---|
| `/dashboard` | 1977 | 1149 | 644 | laravel;dur=291.07, sql;dur=155.17 |
| `/animales` | 3876 | 1205 | 555 | laravel;dur=200.62, sql;dur=87.38 |
| `/animales/1` | 1473 | 1006 | 556 | laravel;dur=202.21, sql;dur=112.92 |
| `/produccion` | 1810 | 1328 | 683 | laravel;dur=271.93, sql;dur=132.92 |
| `/perfil` | 1416 | 958 | 620 | laravel;dur=206.8, sql;dur=124.85 |
| `/dashboard` | 1896 | 1233 | 754 | laravel;dur=340.99, sql;dur=188.52 |

En Animales, el nuevo TTFB supera el tiempo Laravel: la diferencia incluye RTT, arranque del request y cola/intermediación del servidor PHP de desarrollo/SW. No corresponde a tiempo SQL ni demuestra que el HTML más pequeño empeorara el backend. La captura anterior no tenía ese desglose y era una sola observación; no permite atribuir todo su empeoramiento a un cambio específico de código. La captura actual vuelve a mostrar contenido utilizable más pronto, con menos trabajo auxiliar.

| Recarga offline | Referencia anterior ms | Nueva captura ms |
|---|---:|---:|
| `/animales` | 1193.02 | 896.69 |
| `/animales/1` | 929.88 | 623.51 |
| `/dashboard` | 961.86 | 710.60 |

La recarga sigue por encima del objetivo de 300 ms con CPU ×4. Se conserva un descifrado del documento al abrir una página nueva; compartir claves/texto descifrado entre contextos o cambiar el formato del vault requiere una migración compatible que no se improvisó. El heap informado por Chromium es aproximado y no permite afirmar una reducción de memoria. No se interpreta `transferSize=0` detrás del SW como transferencia gratuita.

### Validaciones focalizadas

- PostgreSQL: `AlertPagingTest|ReproductionTest|SmartDashboardTest`, 6 pruebas/99 aserciones. `CompactPresentationTest`, 1/8. Tras reutilizar fuentes, `CalendarProjectionTest|CompactPresentationTest|SmartDashboardTest`, 4/51. `CalendarReadSourcesTest`, 1/4 (equivalencia de filtros y rechazo de otro propietario), repetido solo tras cambiar su ordenamiento.
- Fotografías: pruebas anteriores más `ProfilePhotoCacheTest`, 3/45 al introducir la caché; ampliación posterior del caso de aislamiento de destino, 1/14. HTTP Storage ficticio, sin peticiones reales.
- Node: 2 pruebas del no-op incremental, incluidas respuesta de otra cuenta, revocación sin cambios de diario, referencias y respuestas inválidas.
- Chromium `followup_presentation.py`: pull real sin nueva revisión de la bóveda, páginas siguientes online/offline, impresión completa/restaurada, recarga offline y ancho de 390 px. Se corrigió un listener que eliminaba el estado de impresión incluso al confirmar la misma cuenta; sigue limpiándose al cambiarla/cerrar sesión.
- `followup_native_reproduction.py`: opciones completas de filtro, población/historial filtrados, código del detalle e impresión, usando las vistas normales con el DTO compacto.
- `online_confirmation.py`: escritura online con código oficial; pérdida de respuesta después del commit, recarga y reenvío sin duplicar; finca → animal offline, edición, eliminar/deshacer y reapertura. Se repitió porque se modificó el bucle de sincronización.
- `npm run build`, `composer validate --no-check-publish` y sintaxis de archivos modificados. Se reutilizan las pruebas satisfactorias de los componentes no afectados.

### Infraestructura y límites externos

Apache de XAMPP estaba instalado aunque no figuraba en PATH. Con una configuración independiente y archivos sintéticos se comprobó sintaxis, gzip efectivo, caché inmutable únicamente en assets versionados y revalidación del SW. Se apagó solo el árbol de procesos creado por la prueba; no se modificó el servicio habitual ni sus archivos. OPcache de PHP 8.2 acepta los valores previstos (96 MiB y validación de timestamps desactivada para código inmutable). **Esto no valida la imagen Linux ni un despliegue**: Docker continúa ausente y no se instaló.

Siguen pendientes build/staging Docker, Storage real, recreación de contenedor, móviles físicos, Safari/Firefox y latencia/arranque frío de producción. La caché de fotografías evita descargas repetidas en el contrato probado; no se inventan milisegundos de Supabase. Algunos módulos grandes siguen por encima de 500 ms y las recargas offline por encima de 300 ms. No se fragmentó ni cambió el formato cifrado, no se recortó historial y no se perdieron colas para perseguir un umbral. No se alteraron Render, Supabase, main, APP_KEY ni el estado de activación de Push.

### Commits de esta continuación

- `a05c0b6` perf: paginar alertas sin perder totales ni datos offline
- `8584e54` perf: compactar reproducción y paginar su presentación
- `8120fc2` perf: enviar solo las vistas previas de la agenda del dashboard
- `fe7a546` perf: reutilizar consultas autorizadas al calcular la agenda del dashboard
- `456fa96` perf: reutilizar lecturas privadas de fotografías sin omitir su verificación
- `5d45820` perf: evitar cifrados y reconstrucciones en consultas sin cambios
- `2ac47b4` perf: evitar atributos vacíos y opciones duplicadas en reproducción
- `fb61758` perf: ordenar historiales reutilizados sin comparadores genéricos
- `1f728c2` fix: aislar la caché privada por destino de almacenamiento

El commit de evidencias que contiene esta actualización completa la publicación de la continuación. El resultado de push y el hash final se informan en el cierre.
