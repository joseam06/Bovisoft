# Correcciones de PWA, búsqueda y escrituras online

Rama independiente `fix/pwa-search-online-sync`, basada en `origin/main` (`0a19701`). Worktree separado: no incluye Calendario, Reproducción, Web Push ni Dashboard avanzado. No se modifica el entorno habitual ni producción.

## 1. Identidad PWA

Los cinco PNG se regeneran directamente de `public/images/logored.png` (1024×1024), conservando alfa y colores, con Lanczos y recorte exclusivo del margen transparente. Los iconos normales tienen transparencia real; maskable y Apple usan blanco opaco. La silueta maskable queda dentro del círculo seguro de diámetro 80%. La fuente y los favicons SEO permanecen intactos.

`background_color` cambia a blanco; identidad `/`, inicio, alcance, colores corporativos y metadatos se conservan. El mismo SW consulta iconos y manifest por red cuando está disponible; conserva la copia completa anterior para offline. El manifiesto de preparación ya calcula las huellas de estos archivos y produce una nueva versión sin borrar versiones anteriores, IndexedDB, sesiones ni pendientes. No hay recarga automática de formularios ni pantalla artificial de espera.

Generación: `python tests/tools/build_pwa_icons.py`. Validación: `python tests/tools/check_pwa_icons.py`. Vista previa: `docs/images/pwa-icons-preview.png`.

El sistema operativo controla cuándo actualiza el icono y la apertura de una PWA instalada. Si exige reinstalación, primero sincronizar todos los pendientes; no desinstalar con cambios sin confirmar. La apertura final e instalación física deben validarse en los dispositivos del usuario.

Validación focalizada: `PwaTest`, PostgreSQL 17.11, 1 prueba/33 aserciones; script gráfico, dimensiones/alfa/blanco/centrado/círculo seguro correctos. Compilación Vite correcta. Vista previa inspeccionada.

## 2. Búsqueda

Causas observadas: se reconstruía la proyección y los documentos por consulta; con conexión y sin cola se esperaba exclusivamente la respuesta remota; las consultas SQL correlacionaban búsquedas de nombres de fincas y animales para cada fila y serializaban entidades completas para una vista previa.

Ahora se reutilizan proyección y documentos preparados por revisión/día, con debounce de 180 ms. Las coincidencias locales aparecen antes de esperar al servidor. La consulta remota complementa el resultado, se cancela cuando cambia la búsqueda, tiene plazo de 8 s y caché breve en memoria por consulta; se invalida tras cambios o cierre de cuenta. Los pendientes locales prevalecen sobre vistas previas remotas, incluidas eliminaciones. Las copias parciales se identifican. No se vuelve a descargar ni descifrar la bóveda por pulsación; la identidad se sigue comprobando en IndexedDB.

El servidor mantiene permisos y paginación, usa subconsultas no correlacionadas para coincidencias en padres, normalización nativa en PostgreSQL y solo selecciona campos de vista previa. No se añadieron índices ni migraciones.

Medianas de tres muestras tras calentamiento, mismo generador ficticio, PHP 8.2.4/PostgreSQL 17.11 local; tiempo del servicio (no HTTP ni infraestructura externa):

| Animales | Todos los módulos antes/después (ms) | Animal antes/después (ms) | Consultas todos antes/después |
|---|---:|---:|---:|
| 1 | 102,68 / 33,77 | 14,41 / 5,39 | 17 / 9 |
| 25 | 73,98 / 30,28 | 27,43 / 6,46 | 7 / 5 |
| 100 | 83,41 / 40,37 | 17,91 / 7,27 | 7 / 5 |
| 500 | 384,30 / 159,01 | 26,91 / 11,98 | 7 / 5 |
| 2.000 | 1.594,24 / 181,14 | 66,68 / 39,44 | 7 / 5 |

El caso de 2.000 animales reduce el tiempo del servicio entre módulos un 88,6% en estas condiciones. Node: índice de 6.020 documentos en 50,17 ms y búsqueda preparada mediana 0,68 ms; no equivale al rendimiento de un Android físico.

Chromium, ancho 390 px, 100 animales y 800 ms de demora remota añadida: primer resultado antes 3.098/2.451/2.500 ms, después 330/275/283 ms (incluye debounce y automatización). La búsqueda local deja de esperar al resultado remoto. Las mediciones de servicio están separadas de estos tiempos percibidos; no se midieron latencia Render–Supabase ni arranque en frío de producción.

Pruebas de permisos, acentos, comodines literales, fechas inválidas y paginación: PostgreSQL 2 pruebas/52 aserciones incluyendo medición; MariaDB 10.4.28, 1 prueba/42 aserciones. La primera iteración detectó una diferencia de mayúsculas acentuadas en PostgreSQL, corregida antes de estos resultados.

## Verificación conjunta focalizada

La nueva ejecución de `global_search.py` comprobó búsqueda online, teclado, paginación, edición pendiente, navegación y recarga móvil. Se detuvo una vez porque no encontró el formulario al cambiar de cuenta; no se atribuyó la causa al servidor sin evidencia. El tramo se aisló en `account_boundary.py`: pasó en escritorio y en móvil de 390 px con recarga offline, pendientes, bloqueo de otra pestaña, acceso de B sin HTTP 419 y ausencia de resultados de A. Se conserva la detención del recorrido combinado como observación para seguimiento, sin declarar que esa ejecución completa pasó ni repetir las secciones satisfactorias.

Se reutilizan las pruebas anteriores de manifest, iconos, instalabilidad y protección de formularios porque esos cambios no se modificaron en esta continuación. La instalación y actualización física de iconos, Safari/Firefox y condiciones reales de Android quedan pendientes; no se afirma validación física nueva.

## 3. Confirmación online y sincronización

La navegación local dejaba `localView` activo después de recuperar Internet. El formulario utilizaba correctamente la cola persistente, pero navegaba inmediatamente a la ficha proyectada, antes de recibir el código oficial. La misma escritura se presentaba como una sincronización pendiente.

Se conserva un único mecanismo de escritura: operación durable con UUID de registro y operación, versión, dependencias, liderazgo y recibo validado. Con la copia automática disponible, los formularios online envían inmediatamente mediante ese protocolo y esperan el recibo antes de abrir el registro definitivo. El botón muestra «Guardando…» y conserva su iconografía al restaurarse. El acceso online inicial anterior a la preparación sigue utilizando los formularios Laravel habituales; no se introduce un segundo protocolo.

La espera termina al aplicar el recibo, sin esperar la descarga incremental de cambios ajenos. Esta descarga continúa en segundo plano y no activa el indicador de envío. Los envíos antiguos pendientes sí muestran «Sincronizando cambios…». Si falta comunicación se conserva la operación exacta y se permite continuar con UUID; el código y la URL se actualizan al confirmar sin recargar manualmente. Los reintentos desde un formulario conservan el identificador del envío, incluso si la confirmación llegó en segundo plano. No se eliminan operaciones sin aplicar una respuesta válida.

Los errores de validación y conflicto permanecen visibles con los valores del formulario y el borrador persistente; no se anuncian como guardado exitoso. Un error HTTP 500 no se convierte en un falso estado offline. Los envíos simultáneos dentro de la pestaña comparten la ejecución en curso, además de los mecanismos existentes entre pestañas. Cambiar el estado de una finca reutiliza el mismo flujo.

Verificado en Chromium con PostgreSQL 17.11 y datos ficticios: creación con código oficial, edición y eliminación online; buscador actualizado; servidor guarda y se pierde la respuesta, recarga offline, mismo UUID/wire en el reintento y una sola fila; finca y animal creados offline, edición, eliminación/deshacer, recarga/reapertura de pestaña conservando IndexedDB y sincronización ordenada. No equivale a cerrar físicamente el navegador ni a pruebas Android físicas. El caso de finca se corrigió para aportar las coordenadas obligatorias, sin cambiar validaciones de negocio.

No hay migraciones nuevas ni cambios de `.env`. Se excluye `public/vendor/leaflet/` de esta rama: es una copia auxiliar no referenciada por estas correcciones y pertenece al mapa de la plataforma inteligente.

`online_rejections.py` comprobó respuestas reales 422/409, conservación del formulario y del borrador, resolución explícita archivada y ausencia de sobrescritura. También simuló un HTTP 500 temporal en el transporte: se conservó el envío sin anunciar desconexión, se confirmó al recuperar el servicio y volver a pulsar Guardar no creó un duplicado. Los errores del ejecutor por intentar pulsar una acción dentro de un detalle cerrado se corrigieron para utilizar primero el control visible. La proyección en memoria se libera al bloquear o abandonar la cuenta, además del índice de búsqueda.

## Integración en la plataforma inteligente

La integración conserva las asociaciones y fechas de las vistas previas de Calendario/Reproducción, las dependencias de crías y sus validaciones, el esquema 6, las rutas del Calendario, los indicadores del Dashboard y la privacidad de Push. El borrado de actividades sigue regresando a `/calendario`.

Comprobaciones posteriores a resolver los solapamientos: PostgreSQL 17.11, `CalendarTest|SmartDashboardTest`, **4 pruebas/72 aserciones**; Node `reproduction.mjs` y `dashboard-insights.mjs`, correctos; Vite de ambas ramas y `git diff --check`, correctos. Se conservan las verificaciones anteriores de los módulos no modificados, sin repetir suites completas.
