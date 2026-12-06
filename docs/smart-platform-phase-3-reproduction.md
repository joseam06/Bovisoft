# Reproducción bovina — fase 3

`/reproduccion` incorpora celo, monta, inseminación, diagnóstico positivo/negativo, controles, parto, aborto, destete y descanso. Usa el layout y formularios habituales, WorkspaceRecords/WorkspaceJournal, la bóveda y cola existentes. El calendario, la campana, la búsqueda, la ficha del animal y el reporte reproductivo consumen los mismos registros autorizados.

## Integridad

- `ReproductionService` valida propiedad, finca, sexo, tipo, actividad y fechas; conserva finca/animal originales del historial. No se reprograma un animal trasladado o inactivo.
- `ReproductionCycle` reproduce cronológicamente el historial. Sin registros se muestra **sin historial suficiente**, nunca se supone una hembra vacía. Se rechazan servicios durante gestación o durante otro servicio pendiente y diagnósticos/partos/abortos contradictorios. Un registro inicial sin servicio anterior requiere indicarlo expresamente; no inventa fechas ni calcula gestación/parto estimados sin una fecha de servicio. Editar/eliminar un antecedente no puede invalidar los eventos posteriores. Los destetes se registran sobre la cría, de cualquier sexo, y no cambian el estado de gestación de la madre.
- Las escrituras se ejecutan bajo la transacción y el bloqueo por propietario existentes, más bloqueo del animal, versiones y recibos idempotentes. No se cambia automáticamente el estado comercial, el tipo o el inventario del animal madre.
- Un parto puede crear hasta diez fichas de crías, cada una con UUID, identificador, sexo, raza, peso y potrero opcional. Se reutilizan validación, autorización y capacidad de Animales. Genealogía y nacimiento se guardan en una sola transacción; cualquier error revierte también las crías. La confirmación incorpora los animales y ocupación relacionados.
- El parto con fichas vinculadas conserva fecha, tipo y parentesco y no puede eliminarse, evitando huérfanos o borrados de animales implícitos. Se pueden corregir observaciones. No se editan genealogías históricas arbitrariamente. Las crías nuevas no pueden ser sus propios ascendientes ni crear ciclos.

## Estimaciones e indicadores

La gestación inicial usa 283 días, ajustable entre 240 y 310; es un parámetro de cálculo, no una conclusión clínica. [Referencia del promedio: extensión de la Universidad de Tennessee](https://grainger.tennessee.edu/wp-content/uploads/sites/153/2025/02/Calving-in-General-pubication.pdf). El diagnóstico sugerido a los 30 días y la proximidad al parto a 14 días son recordatorios administrativos, no recomendaciones veterinarias. Se permite programar un control explícito.

Los estados se calculan a fecha actual sobre hembras activas vaca/novilla. Preñez = gestantes (incluidas próximas a parto) / hembras elegibles con historial conocido; no equivale a una tasa por cohorte de servicios. Intervalo entre partos = media de diferencias entre partos consecutivos por animal. Días abiertos = días desde el último parto hasta el servicio actual o hasta hoy si no hay servicio actual. Sin antecedentes suficientes se muestra «sin datos». El rango filtra eventos, partos y abortos por su finca histórica; los estados corresponden a hoy y a la finca actual del animal.

`/reportes/reproduccion` reutiliza filtros, historial e indicadores y permite imprimir/guardar PDF mediante el navegador, también con datos locales pendientes. No añade un segundo motor PDF ni sustituye los seis reportes existentes. La descarga PDF servidor de esos reportes conserva sus restricciones anteriores.

## Offline y compatibilidad

El contrato descargable 6 añade `reproduccion`; versiones anteriores conservan sus módulos y pendientes. Los nacimientos aparecen inmediatamente en la proyección local. Una actividad o edición de una cría pendiente depende de la operación del parto, y se envía después de su confirmación. Las versiones iniciales coinciden con el servidor; no se genera un conflicto artificial al editar una cría antes de sincronizarla. Se mantienen errores/conflictos hasta resolverlos explícitamente.

Migración incremental `2026_12_06_000002_create_reproducciones_table.php`: eventos, UUID/versiones, claves foráneas e índice propietario-animal-fecha; `madre_id`/`padre_id` nullable en Animales. Solo se aplicó en bases de pruebas desechables; antes de utilizar el módulo en otro entorno se requieren sus migraciones.

La migración `2026_12_06_000005_add_reproduction_baseline.php` incorpora el antecedente explícito `sin_servicio_registrado`, con valor inicial falso. También se corrigió la selección de padres sin ID numérico: no se selecciona accidentalmente una cría pendiente cuando el padre es desconocido.

## Verificación

- PostgreSQL 17.11: ReproductionTest, **2 pruebas/46 aserciones**; autorización, estados, fechas, edición obsoleta, calendario, parto idempotente, genealogía, rollback tras crear parcialmente las crías y prevención de borrado inseguro.
- MariaDB 10.4.28: mismo grupo con 45 aserciones antes de añadir la aserción explícita de versión inicial; la comprobación de versión y el recorrido completo siguiente se verificaron después sobre MariaDB.
- Integración ReproductionTest + CalendarTest + GlobalSearchTest: **5 pruebas/119 aserciones por motor** antes de ampliar las aserciones de rollback/versión.
- Node `reproduction.mjs`: estados, estimaciones, datos insuficientes y proyección de crías.
- Chromium `reproduction.py`: parto gemelar offline, consulta de genealogía, edición de una cría antes del envío, actividad dependiente, recarga a 390 px y sincronización automática sin duplicados. Revisión visual de captura móvil. No equivale a pruebas en dispositivos físicos ni a validar impresión en cada navegador.
- Ampliación focalizada posterior: PostgreSQL, **3 pruebas/56 aserciones**; gestación inicial sin fechas inventadas y destete de macho. Chromium repitió el recorrido porque cambió el selector, añadiendo destete de la cría macho antes de sincronizar el nacimiento. Node añadió ambos casos.

## Pendientes ajenos a esta fase

Web Push y el Dashboard avanzado corresponden a las fases siguientes. La entrega física de notificaciones aún no existe. No se modificaron las dependencias durante esta fase. La comprobación preparatoria de Composer encontró avisos existentes en Laravel y otras dependencias; el crítico GHSA-f9x3-7vq9-cph6 se refiere al guard `token`, ausente en `config/auth.php` (solo `session`, más Sanctum en rutas). No se afirma explotación ni ausencia de otros riesgos de esas dependencias; conviene tratarlos en una actualización de seguridad acotada, antes de publicar una nueva versión.
