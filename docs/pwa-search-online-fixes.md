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
