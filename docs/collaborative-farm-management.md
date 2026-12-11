# Gestión colaborativa de fincas

## Punto de partida y estado

Inicio: 10 de diciembre de 2026. Rama `feature/collaborative-farm-management`, worktree `../Bovisoft-collaborative`, desde `origin/main` `f3fda416c554b9fd74274b4ca10ac1eca8e0a9d5`. Incluye `4f39d18` y las optimizaciones anteriores. Los otros worktrees y sus modificaciones se conservan.

| Fase | Estado |
|---|---|
| 0 · Arquitectura y aislamiento del trabajo | Completa |
| 1 · Roles y membresías | Completa |
| 2 · Registro y selección inicial | Completa |
| 3 · Autorización transversal | Completa en servidor; integración offline de cliente corresponde a fase 9 |
| 4 · Administración e invitaciones | Implementada y validada localmente; correo real y concurrencia integrada pendientes de fase 10 |
| 5 · Auditoría y reversión | Núcleo operativo/administrativo y reversión validados; integración de eventos futuros y metadatos locales pendiente |
| 6 · Papelera y restauración | Implementada y validada localmente; conservación y limpieza de fotos integradas |
| 7 · Fotografías de animales | Servidor y ficha normal online; ficha offline del propietario validada. Formularios, miniaturas de listados y cliente veterinario pendientes |
| 8 · Mi perfil | Pendiente |
| 9 · Colaboración offline | Pendiente |
| 10 · Validación integrada y actualización | Pendiente |
| 11 · Cierre y publicación | En ejecución incremental |

## Arquitectura de implementación

- **Identidad:** `users.id` y todos los `user_id` existentes conservan su significado. Solo dos roles, `propietario` y `veterinario`. Los usuarios anteriores reciben propietario; selección inicial confirmada e inmutable en el servidor. Google requiere completar la selección antes de las rutas operativas. No se infiere propiedad por el rol.
- **Membresía:** una relación única finca/veterinario con estado activo, suspendido o revocado, actor que concede y revisión. La invitación es un agregado independiente con fincas propias, token hash, vencimiento y resolución única por destinatario verificado; no concede acceso antes de aceptación. Revocar una finca no afecta otras.
- **Autorización:** un servicio central `FarmAccess` compone consultas SQL por propiedad o membresía vigente, comprueba las referencias relacionadas y separa operar de configurar la finca. No se utilizará un alcance global implícito dependiente de `Auth` ni se sustituirá al usuario autenticado por el propietario. Adaptación explícita de controladores, proyecciones, servicios, relaciones, búsquedas y endpoints offline. El propietario canónico de un registro nunca cambia al editarlo un veterinario.
- **Escrituras:** actor autenticado y propietario del agregado son identidades diferentes. La autorización del actor debe preceder a los servicios de dominio y volver a comprobarse dentro de la transacción. Se preservan las validaciones de producción histórica, ventas, ocupación, genealogía y versiones. No habilitar acceso operativo colaborativo hasta validar sus fronteras.
- **Sincronización:** conservar UUID, recibos por actor, versiones por registro y confirmación definitiva. El diario de dominio queda asociado al propietario y se filtra por fincas autorizadas para cada consumidor; no replicar entidades. Los cursores deben incorporar las revisiones de acceso y comprobar permisos al descargar cada página, incluso snapshots anteriores. Las revocaciones se entregan aunque no haya mutaciones ganaderas. El cliente retira datos revocados y bloquea pendientes sin descartarlos; no cambia de bóveda al cambiar correo o vincular Google. Compatibilidad con clientes antiguos de propietarios mediante contrato versionado.
- **Auditoría:** registro append-only transaccional, actor resuelto en servidor, propietario/finca, módulo/UUID, versión, diferencias permitidas y UUID de operación. Whitelist de campos; excluir secretos. Reenvíos devuelven recibo sin un segundo evento. Reversión mediante los mismos servicios con previsualización y versión actual; no SQL directo ni reescritura del pasado.
- **Papelera:** aprovechar `SoftDeletes` existentes; revisar dependencias antes de restaurar o purgar y no generalizar el borrado en cascada. Ventas, egresos sanitarios, ocupación y genealogía requieren operaciones explícitas atómicas. Purga solo propietario, confirmación reforzada; sin caducidad automática. La traza mínima sobrevive sin conservar indefinidamente snapshots de datos purgados.
- **Fotografías:** reutilizar transporte privado verificado de `ProfilePhotos`, separando autorización y nombres de objetos de animales por finca/animal/UUID. Archivo y miniatura recodificados sin metadatos; referencia confirmada solo tras checksum remoto. Versiones antiguas recuperables hasta purga segura. Blobs pendientes cifrados en IndexedDB, cuota controlada, sin base64 en entidades ni precarga masiva de originales.
- **Interfaz:** mismas rutas y vistas; administración accesible solo propietario, veterinario sin asignaciones con estado vacío. Mi perfil conserva los controles de seguridad actuales y añade únicamente acciones implementadas. Sin descarga manual, módulos offline separados ni activación Web Push.
- **Protección de PostgreSQL:** nuevas tablas con RLS habilitada y sin políticas públicas; revocar permisos `PUBLIC`, `anon` y `authenticated` cuando existan. Laravel usa su conexión backend, no `auth.uid()` de Supabase Auth. Migraciones también compatibles con MariaDB. No modificar producción.

## Matriz de permisos objetivo

| Operación | Propietario | Veterinario |
|---|---|---|
| Consultar finca | Solo propia | Solo asignación aceptada y activa |
| Crear/configurar/eliminar finca | Solo propia | Denegada |
| CRUD operativo y fotografías | Solo propia | Solo fincas asignadas, reglas de integridad |
| Invitar/revocar/auditar/revertir/restaurar/purgar | Solo propia, online | Denegada |
| Perfil y seguridad personal | Cuenta activa | Cuenta activa |

## Validación prevista y política offline

Pruebas focalizadas en bases desechables: migración con cuentas anteriores; roles y manipulación; dos propietarios/tres fincas/veterinarios compartidos; referencias cruzadas y acceso directo/listados/snapshots/archivos; invitaciones y concurrencia; auditoría/rollback/reenvíos; restauración/purga/conflictos; fotografías/errores/cuota; revocación y reconexión; pestañas/cuentas/actualización de bóvedas. PostgreSQL para transacciones y RLS, MariaDB para compatibilidad y Chromium para recorridos representativos. Reutilizar entornos y evidencia previa cuando no se modifique el código afectado.

Una desconexión impide conocer una revocación nueva: no prometer bloqueo remoto instantáneo de un navegador desconectado. Al reconectar, validar identidad y permisos antes de enviar y aplicar el manifiesto de acceso antes de exponer datos descargados. Las operaciones administrativas requieren Internet. La política específica de acceso veterinario desconectado se cerrará con la fase 9 sin imponer caducidades arbitrarias al propietario.

## Continuación exacta

Las fases 3 de servidor, 4 y 6 están implementadas y verificadas localmente. La fase 5 tiene captura transaccional, reversión y eventos de papelera/fotografías. Fase 7: servidor publicado en `fdd9b0e`; selector/cámara/preview/ampliación/sustitución/retiro en ficha habitual integrados, con blobs cifrados y cola compartida del propietario. Continuar con fotografía durante creación/edición y miniaturas diferidas en listados; luego fases 8–11. No reconstruir auditoría, papelera ni panel. El cliente veterinario sigue deshabilitado offline hasta fase 9; las fotos online del veterinario sí usan el protocolo común. No presentar la rama como lista para desplegar.

Antes de declarar fase 5 completa, integrar eventos de fotografías/perfil al desarrollar fases 7–8 y origen/hora local declarados al adaptar el protocolo del cliente en fase 9. Hoy se distingue escritura online, sistema y protocolo de sincronización; este último puede ser un envío inmediato online o un pendiente. No inferir falsamente que todo envío de ese endpoint fue creado offline. La interfaz lo explica y muestra sin momento local declarado. Los recibos ya emitidos y los wires congelados deben conservar su hash; cualquier metadato nuevo debe ser opcional/versionado y fijarse únicamente al crear operaciones nuevas.

El contrato veterinario usa `contract: 2`, posiciones por propietario y manifiesto de fincas/revisión; el propietario conserva el cursor escalar anterior. Ante `reset_required`, el cliente deberá aplicar `valid` y bloquear pendientes revocados antes de descargar otra copia, sin descartarlos. Esa adaptación aún no está habilitada en `/offline/session`. El protocolo antiguo de Producción se conserva exclusivamente para propietarios; veterinarios utilizan Workspace, sin segunda cola. `FinancialService::submit` y `WorkspaceSync::apply` ya reutilizan recibos por actor y propietario canónico; no reconstruirlos. Las pruebas satisfactorias de componentes sin cambios no se repiten.

**Estado temporal explícito:** la preparación offline automática continúa íntegra para propietarios; no se habilita aún para veterinarios en `/offline/session`. El protocolo actual solo descarga propiedad individual y proyectaría una lista vacía sobre las vistas compartidas SSR. La fase 9 debe habilitarlo únicamente después de adaptar manifiestos, cursores, revalidación de snapshots, revocaciones y bloqueo conservando pendientes. No hay límite temporal ni botón nuevo. Esta restricción de una integración en curso no es el resultado final solicitado.

### Evidencia de fase 1

Migración `2026_12_10_000001_add_farm_collaboration`: roles existentes como propietario sin alterar credenciales ni diarios; `farm_memberships` única por finca/usuario, claves restrictivas, índices y checks. `AccountRole`, `FarmMembership`, `FarmAccess` y protección de rol en `User`. Grant/revoke transaccionales bloquean finca y cuenta; revisión de acceso independiente de credenciales. `FarmAccess::grant` es interno: la aceptación verificada de invitaciones será su único llamador HTTP en fase 4.

- PostgreSQL 17.11: `FarmCollaborationTest` (4 pruebas, 19 aserciones) y prueba adicional de actualización incremental (1 prueba, 16 aserciones), satisfactorias. RLS y ausencia de permisos PUBLIC comprobadas.
- MariaDB 10.4.28: 5 pruebas, 33 aserciones, satisfactorias; solo se omite la comprobación específica de RLS PostgreSQL.
- SQLite: comprobación auxiliar inicial (4 pruebas, 17 aserciones; RLS omitida). No sustituye la evidencia PostgreSQL.
- Bases creadas y eliminadas exclusivamente por `tests/run-pilot.php`, correo de pruebas. El clúster PostgreSQL temporal anterior ya no existía: el ejecutor existente preparó uno local aislado en 55432. No se migró `bovisoft_db`.
- Se comprobó membresía entre dos propietarios/tres fincas, veterinario sin asignaciones, duplicados, revocación de una sola finca, referencias operativas por propietario canónico, propietario ajeno denegado, veterinario no verificado denegado, rol no asignable desde perfil e inmutable, conservación de IDs/correo/contraseña/fotos/fechas/diario durante actualización.

### Evidencia de fase 2

Registro convencional con selección explícita obligatoria y validación enum. Google nuevo conserva rol nulo hasta selección autenticada, transaccional y única; cuentas anteriores no repiten onboarding. `RequireAccountRole` bloquea rutas de datos y endpoints offline antes de seleccionar. Perfil Fortify y Workspace rechazan manipulación del rol. `/cuenta/tipo` es exclusivamente online, `no-store` en servidor y excluida de Cache API/Service Worker.

- PostgreSQL: ejecución focalizada de 31 pruebas de roles, seguridad de cuentas y autorización de Fincas. Se detectó una regla previa inválida `prohibited_with` en Workspace/perfil: corregida a `prohibits`, conservando la exclusión entre nombre y preferencias. Se actualizó el fixture OAuth para reproducir la invalidación de bindings que hace el logout real, sin debilitar AuthenticateSession. Reejecución únicamente de 5 pruebas afectadas: 138 aserciones satisfactorias; las otras 26 ya habían pasado.
- MariaDB 10.4.28: 3 pruebas de rol, 46 aserciones satisfactorias.
- Chromium: registro con toque, bloqueo hasta verificar correo, selección inicial (identidad Google ficticia preparada localmente; OAuth validado con mock en PHPUnit), prohibición de crear finca como veterinario. Anchos 390/768/1440 sin desbordamiento horizontal ni errores JavaScript; capturas revisadas. No son dispositivos físicos ni autenticación Google real.
- `npm run build` satisfactorio, sin dependencias nuevas; recursos compilados permanecen excluidos según las reglas existentes. Detector visual solo señaló tipografía/degradado ya presentes en el registro original, conservados por identidad visual.
- Reproducción UI: `tests/manual/collaboration.php prepare`, contraseña ficticia mediante `BOVISOFT_BROWSER_TEST_PASSWORD`, servidor `php -S 127.0.0.1:8112 -t public tests/manual/collaboration.php`, script `tests/browser/account_roles.py`. Fixture SQLite separado por worktree; transporte de notificaciones fake. El script de navegador consume una selección inicial: para otra ejecución utilizar una cuenta pendiente nueva, sin alterar roles ya confirmados.

### Evidencia de fase 3, primer componente (parcial)

- `WorkspaceRecords::find/write` separa autorización del actor y propietario canónico. Para veterinarios, exige finca asignada, revalida membresía bajo bloqueo dentro de la transacción y valida referencias por ID/UUID (incluidas crías/potreros) antes de reutilizar los servicios existentes. No cambia `Auth`, `user_id`, UUID ni versiones. Traslados entre propietarios se rechazan, no reasignan propiedad implícitamente. El perfil conserva su ámbito individual.
- Fincas: lista, detalles, mapa, estadísticas por propietario canónico y controles de configuración solo para propietario en política, controlador, servicio y Blade. Estado vacío para veterinarios sin asignaciones.
- Animales: lista/filtros/detalle/alta/edición/borrado recuperable por finca asignada; historial sanitario y reproductivo se restringe a fincas autorizadas; genealogía no muestra padres de fincas no asignadas. Las relaciones de potreros se reautorizan al cargarlas, incluso ante datos antiguos inconsistentes.
- Potreros: consultas, disponibilidad, animales asociados, formularios y estado por membresía. La respuesta del cambio de estado usa el modelo confirmado, no la instancia anterior.
- PostgreSQL: grupo focalizado de 39 pruebas (Fincas, paginación de Animales, Workspace y venta legítima incluidos). 38 pasaron inicialmente; la restante falló por un selector de prueba que confundía una cadena JavaScript con un botón visible. Se corrigió la aserción, no los permisos. Reejecución de esa comprobación y nuevo recorrido Potreros: 2 pruebas, 46 aserciones satisfactorias. Pruebas adicionales: movimientos/historial (1/10) y referencia de potrero inconsistente sin filtración (1/6), satisfactorias.
- MariaDB 10.4.28: 5 escenarios colaborativos, 78 aserciones satisfactorias (antes de añadir la comprobación específica de relación inconsistente, validada en PostgreSQL).
- Chromium: veterinario con dos fincas de propietarios distintos, sin ver la tercera privada; alta y corrección desde formularios habituales con toque; anchos 390/768/1440 sin desbordamiento ni errores JS. `tests/browser/collaborative_operations.py`; evidencia temporal `bovisoft-collaborative-evidence` fuera de Git. No se ha validado todavía el recorrido offline colaborativo.
- No se han desarrollado todavía panel, invitaciones públicas, auditoría, papelera administrable, fotografías de animales ni rediseño de perfil. El `SoftDeletes` existente no equivale a una papelera con restauración y purga seguras.

### Evidencia de fase 3, Producción

Consultas, indicadores, gráficas, formularios y escrituras normales de Producción usan la finca autorizada y la frontera común de Workspace, reutilizando `ProduccionService`. El scope admite el actor explícito sin cambiar el contrato anterior por ID del propietario usado en servicios internos y sincronización existente.

`FarmReadProjection` reautoriza animales en lote antes de presentar el historial veterinario. Si un animal ya está fuera de las fincas asignadas, se conserva el evento original y se muestra una referencia histórica sin datos actuales ni enlaces a su ficha. Es una proyección de solo lectura: no modifica registros ni inventa atributos históricos. Las correcciones de litros conservan finca y animal originales; la fecha de un animal trasladado mantiene la validación existente.

- PostgreSQL: `ProduccionTest` y nuevo recorrido nativo/histórico, 43 pruebas / 278 aserciones satisfactorias.
- MariaDB 10.4.28: recorrido nativo/histórico, 1 prueba / 32 aserciones satisfactorias.
- Chromium a 390 px: alta y corrección nativas con toque, valor confirmado conservando dos decimales en edición y presentación habitual redondeada en la tarjeta, sin errores JS. El primer intento del ejecutor esperaba dos decimales también en una tarjeta que históricamente muestra uno; se corrigió la expectativa sin cambiar el diseño ni la precisión almacenada.
- Sin nuevas migraciones, dependencias ni ampliación del protocolo offline veterinario en este componente.

### Evidencia de fase 3, Salud

Panel, categorías, búsquedas, animal preseleccionado, fichas, historial y formularios usan fincas asignadas y propiedad canónica. Se reutiliza la proyección histórica para no revelar datos actuales de un animal fuera del alcance. La búsqueda por nombre del animal también filtra sus permisos para evitar inferir un nombre privado a través del resultado del buscador sanitario. Correcciones y borrados mantienen las validaciones de `SaludService`, incluidos egresos vinculados.

Se corrigieron atributos `selected` que estaban envueltos incorrectamente en etiquetas `span` dentro de `option`. El formulario conserva correctamente finca y animal originales, incluyendo un animal histórico no disponible en el selector operativo o inactivo. No se cambió la lógica de sincronización ni la precisión de costos.

- PostgreSQL: nuevo recorrido sanitario (1 prueba / 32 aserciones), satisfactorio tras corregir una llamada `orWhereKey` no admitida por el Builder a `orWhere('id', ...)`. Comprobación existente de sanidad/egresos/rollback/reenvíos también satisfactoria y no repetida después de esa corrección del selector.
- MariaDB 10.4.28: mismo recorrido sanitario, 1 prueba / 32 aserciones satisfactorias.
- Chromium 390 px: veterinario registra vacunación desde el formulario habitual y la edición conserva finca/animal seleccionados. Propietario descarga automáticamente, edita ese evento offline, recarga conservando el UUID pendiente y reconecta; el servidor confirma una sola versión nueva. Sin errores JS. `tests/browser/collaborative_health.py` reutiliza helpers existentes de preparación/cola/sincronización, con fixture SQLite y correo fake.
- La cobertura colaborativa completa offline, las pruebas de revocación en múltiples pestañas y las pruebas físicas siguen pendientes de fases 9 y 10; el escenario comprobado de propietario no basta para declararlas completas.

## Fuentes y límites de infraestructura

### Continuación de fase 3 · Finanzas y búsqueda (segunda sesión)

Finanzas: consultas, totales, balances, filtros, formularios, detalles y efectos asociados admiten veterinarios exclusivamente por finca. Se preserva la ausencia de edición financiera en el producto actual; no se inventa un flujo nuevo. Las altas y reversiones normales reutilizan `FinancialService::submit` → `WorkspaceSync::apply` → `WorkspaceRecords`, con recibos por actor y escrituras por propietario canónico. Repetir también una eliminación normal ya confirmada devuelve su recibo sin otra reversión. Las fichas históricas no revelan atributos actuales de animales no asignados; la etiqueta identifica la cuenta propietaria sin atribuirle falsamente la autoría de un veterinario. Los últimos movimientos se ordenan por fecha e ID para mostrar de forma estable el recién creado.

Se revalidan los objetivos de los efectos secundarios: una venta histórica no puede reactivar un animal trasladado a una finca no asignada. Los recibos se reautorizan antes de devolver resultados principales y relacionados; la revocación impide reutilizarlos para obtener datos. Se corrigió además una carrera entre la primera consulta de acceso y el bloqueo del registro: `WorkspaceRecords::find` vuelve a comprobar la finca real del registro bloqueado.

`FarmAccess::module` centraliza consultas de módulos con propiedad canónica y referencias coherentes. Búsqueda global lo utiliza tanto para coincidencias como para referencias; buscar el nombre actual de un animal trasladado no permite inferir datos de una finca no asignada. Mantiene los contratos y la forma de las consultas de propietarios.

Pruebas nuevas y dependencias afectadas, sin repetir fases 0–2:

- PostgreSQL 17.11: Workspace/Finanzas existentes, 16 pruebas / 162 aserciones, satisfactorias, incluida concurrencia real de ventas y rollback. Escenarios nuevos de venta/reversión compartida y reenvíos, revocación/traslado y carrera de autorización: satisfactorios (la prueba de replay se ajustó para repetir exactamente el payload original, incluido `salud_uuid: null`).
- MariaDB 10.4.28: esos tres escenarios nuevos, 3 pruebas / 39 aserciones satisfactorias.
- Búsqueda en PostgreSQL: regresión existente 1/42 y nuevo recorrido de nueve módulos 1/13, satisfactorios. MariaDB: nuevo recorrido 1/13 satisfactorio. Verifica fincas privadas, referencias, nombres tras traslado y revocación.
- Chromium: alta financiera mediante el formulario habitual con toque, detalle confirmado, filtros sin finca privada y anchos 390/768/1440 sin desbordamiento ni errores JS. `tests/browser/collaborative_finance.py`. La primera expectativa del ejecutor buscaba la descripción en un resumen que solo muestra tipo/importe; se verificó correctamente desde el enlace nativo al detalle.
- Preparación offline veterinaria sigue sin habilitar hasta cerrar descarga, revocaciones y consumidores restantes. No hubo migraciones nuevas ni cambios en producción.

Se consultó la documentación oficial de [RLS de PostgreSQL en Supabase](https://supabase.com/docs/guides/database/postgres/row-level-security) y su changelog antes de diseñar la protección de las tablas. No se consultó ninguna base, bucket o configuración de producción. RLS sin políticas públicas complementa las revocaciones de privilegios; el backend Laravel necesita el rol de base autorizado a las tablas. Los usuarios de Laravel no se equiparan a `auth.uid()` de Supabase.

### Continuación de fase 3 · Calendario y Reproducción

Consultas y formularios reutilizan `FarmAccess::module`. Las referencias históricas de animales y potreros trasladados conservan sus identificadores sin exponer atributos actuales ni habilitarlos como nuevas asociaciones. Reproducción mantiene esos eventos en el historial, pero no incorpora referencias desconocidas a su población de hembras elegibles. No se generan predicciones nuevas de parto sobre animales fuera de las fincas asignadas.

Se corrigió la invalidación del modelo reproductivo ante confirmaciones de seguridad de la misma cuenta; se mantiene la limpieza al salir, cambiar de cuenta o abandonar la página. El ejecutor Chromium ahora controla directamente el proceso PHP, rechaza un puerto ocupado y detiene únicamente su propio servidor; evita procesos huérfanos del helper anterior en Windows.

- PostgreSQL: Calendario, fuentes derivadas, Reproducción y dos escenarios colaborativos nuevos, 8 pruebas / 137 aserciones satisfactorias.
- MariaDB: dos escenarios nuevos, 2 pruebas / 40 aserciones satisfactorias.
- Chromium 390 px con toque: altas nativas de actividad y celo; traslado del animal desde la cuenta propietaria a una finca privada; correcciones posteriores del evento y actividad mantienen la asociación original sin revelar el nombre privado. Sin errores JavaScript ni desbordamiento. `tests/run-collaborative-browser.ps1 -Scenario planning`, contraseña ficticia mediante variable de entorno; no se exige ningún envío programático del formulario.
- Build satisfactorio. Sin migraciones ni dependencias nuevas. Dashboard, Alertas, Reportes y descargas colaborativas siguen pendientes; la fase 3 aún no está completa.

### Continuación de fase 3 · Dashboard, Alertas y Reportes

Dashboard mantiene sus consultas y proyecciones ligeras de propietario y utiliza la frontera central para veterinarios. Sus filtros de finca rechazan ubicaciones no asignadas. El conteo de animales históricos en tratamiento distingue sus identificadores aunque su UUID ya no esté en el inventario visible; no inventa atributos ni agrupa todos como un único animal desconocido. Alertas y campana limitan sus fuentes por finca y proyectan referencias históricas en lote, conservando paginación y reglas existentes.

Los seis reportes PDF (inventario, salud, vacunación, tratamientos, historial individual y financiero) usan autorización central, también en filtros, agregaciones y secciones auxiliares. Todas las instancias históricas del mismo evento se proyectan antes de renderizar, incluso si proceden de consultas distintas. El historial individual exige acceso actual al animal. Un veterinario no figura incorrectamente como propietario de las fincas. Se mantiene la precisión monetaria.

- PostgreSQL 17.11: Dashboard/Alertas (nuevo escenario más dos regresiones existentes), 4 pruebas / 59 aserciones satisfactorias. Incluye dos propietarios, finca privada, traslado de dos animales, conteo histórico y revocación.
- MariaDB 10.4.28: nuevo escenario Dashboard/Alertas, 1/16 satisfactorio.
- PostgreSQL: seis reportes colaborativos, plantillas reales y comprobación de todas las secciones históricas, 1/37 satisfactorio; MariaDB 1/35 satisfactorio antes de añadir dos aserciones de importe/cantidad financiera. El primer mock PDF se corrigió para respetar su tipo de retorno; la expectativa de inventario se ajustó a excluir correctamente el animal trasladado.
- La regresión existente de generación real de los seis PDF con 100 animales pasó: 1 prueba / 21 aserciones, todos con menos de 20 consultas. No se repitió después de corregir únicamente el mock y las expectativas del nuevo test.
- Chromium: Dashboard, filtro por finca, Alertas y Reportes accesibles desde las rutas originales, sin finca privada, sin errores JS ni desbordamiento a 390/768/1440. `tests/run-collaborative-browser.ps1 -Scenario insights`. Emulación, no dispositivos físicos.
- No hubo migraciones, dependencias nuevas, cambios de diseño ni activación de push. La fase 3 sigue parcial por descarga y sincronización colaborativas; fases 4–10 aún pendientes.

### Cierre de fase 3 · Contrato colaborativo de descarga

`WorkspaceSync` reutiliza catálogo, paginación, serialización, transacciones y diarios existentes. Para veterinarios bloquea primero el diario del actor y después los de propietarios en orden estable, captura posiciones independientes y revalida el manifiesto. La creación inicial del perfil sucede antes de fijar su posición. Cada página materializada, incluso bloques, reautoriza registros y referencias; cambios de asignación invalidan la copia. Los deltas consultan valores actuales autorizados, nunca publican payloads históricos privados ni UUID de operaciones de fincas no asignadas. La lista completa `valid` retira borrados y traslados; una revocación sin mutación devuelve el nuevo manifiesto y exige reemplazar la copia. Una nueva concesión también exige snapshot para incorporar historial anterior.

La serialización de animales elimina referencias actuales a genealogía y potreros privados; las asociaciones históricas originales permanecen como UUID sin atributos actuales. El contrato antiguo de Producción rechaza veterinarios con explicación de usar el protocolo compartido.

- PostgreSQL 17.11: tres escenarios nuevos, 3/36 satisfactorios: dos propietarios, filtros privados, cursores aislados, revocación/reconcesión sin mutación, borrado remoto, chunks revocados, traslado durante una copia y paginación de más de 200 eventos sin perder el segundo propietario.
- MariaDB 10.4.28: mismos tres escenarios, 3/36 satisfactorios.
- Los 12 escenarios existentes de `WorkspaceSyncTest` pasaron. En `ProductionSyncTest`, 14 pasaron y uno esperaba el texto antiguo del conflicto; se actualizó únicamente la aserción al mensaje común vigente y se reejecutó ese escenario: 1/21 satisfactorio. El registro intacto y la reversión/borrado correcto siguen comprobados. Sin suites completas.
- No se habilitó todavía el cliente veterinario: recuperación de pendientes, aplicación del manifiesto entre pestañas y recorrido sin conexión se validarán en fase 9. La fase 3 cerrada es la frontera de autorización del servidor, no una declaración de offline colaborativo completo.
- Endurecimiento adicional: se revalida el manifiesto al terminar cada página y antes de devolver un reset; el cursor también fija los módulos negociados para solicitar una copia nueva cuando cambia el esquema. PostgreSQL: carrera de revocación a mitad de página y cambio de contrato, 1/5 satisfactorio.

### Fase 4 · Panel, invitaciones y notificaciones internas

Panel administrativo integrado en el menú exclusivo del propietario. Muestra fincas, colaboradores, invitaciones pendientes, conteo real de borrados y movimientos del diario, con filtro por finca y búsqueda solo entre colaboradores conocidos. La auditoría detallada y las acciones de papelera se incorporan en fases 5 y 6; los contadores actuales no equivalen a esas implementaciones.

Invitaciones de una o varias fincas propias, destinatario por correo normalizado, hash SHA-256 de token aleatorio de 256 bits, vencimiento de siete días exclusivo del enlace de invitación (no del acceso offline), reenvío con rotación y espera mínima, cancelación y control de versión. La unicidad de invitación pendiente por propietario/destinatario y la de membresía evitan duplicados. Aceptación/rechazo autenticados, con correo verificado coincidente y rol veterinario; dentro de la transacción se relee y bloquea la identidad actual. No hay acceso previo a aceptación ni fusión/creación implícita de cuentas. El enlace recibido verifica token; la bandeja interna permite resolver mediante la identidad autenticada verificada, sin guardar el token sin hash.

El correo reutiliza el diseño de `AccountMail`, se envía después del commit sin persistir el secreto en una cola y registra si el transporte aceptó o falló; no se afirma entrega al destinatario. Si falla puede reenviarse. Las invitaciones pendientes aparecen en la campana/Alertas y en la bandeja interna independientemente de Web Push. Se puede agregar otra finca a un colaborador conocido, suspender/revocar/reactivar una asignación sin cambiar las otras ni borrar registros. Las fotografías de colaboradores tienen endpoint privado autorizado por finca, reutilizando `ProfilePhotos` sin copiar archivos.

Las rutas administrativas y los enlaces de invitación son online, `no-store`, `no-referrer` y excluidos expresamente del Service Worker. Sus retornos usan rutas explícitas; no dependen del Referer que se protege. No se guardan tokens ni administración en IndexedDB.

- Migración incremental `2026_12_10_120000_create_farm_invitations.php`: UUID, claves foráneas restrictivas, índices, restricciones de estado y RLS/revocación de acceso público en PostgreSQL. MariaDB requirió `dateTime` explícito en fechas obligatorias para evitar defaults implícitos de TIMESTAMP; corregido antes de publicar. Solo se migraron bases de pruebas desechables y fixture SQLite, nunca la base habitual ni producción.
- PostgreSQL: tres escenarios agrupados de panel/permisos/aceptación/revocación, enlaces rotados/vencidos/manipulados/reutilizados, destinatario incorrecto, correo sin verificar y cancelación con versión. Satisfactorios; el recorrido principal ampliado terminó con 27 aserciones, el de enlaces con 10 y el de rechazos con 10. Las primeras incidencias fueron del fixture (intentaba cambiar un rol ya confirmado y usaba una columna inexistente); se corrigió el fixture, sin relajar seguridad.
- MariaDB 10.4.28: tres escenarios, 3/44 satisfactorios; filtro JSON y foto privada añadidos: recorrido principal 1/27; restricciones nuevas de migración verificadas con el escenario de enlaces 1/10.
- Chromium: invitación y aceptación con formularios táctiles, suspensión solo de COL-UI-A manteniendo COL-UI-B y reactivación; acceso administrativo denegado al veterinario. Anchos 390/768/1440 sin desbordamiento ni errores JS; capturas 390/1440 revisadas. Se corrigieron esperas del ejecutor para confirmar la respuesta POST antes de consultar accesos, pues esperar la misma URL no garantiza el envío. No son dispositivos físicos.
- Build satisfactorio y detector de interfaz sin hallazgos. Transporte de correo simulado en todas las verificaciones, sin mensajes reales ni activación de push. Prueba de carga/concurrencia real de aceptación y proveedor de correo externo permanecen en fase 10/despliegue autorizado.

### Fase 5 · Núcleo de auditoría y reversión (cobertura explícita)

Tabla append-only desde las interfaces ordinarias, UUID, propietario/finca, actor y nombre/rol resueltos en servidor, versión, operación, fuente, fecha de confirmación, diferencias y valores permitidos. Whitelist explícita de campos ganaderos; no copia contraseñas, tokens, sesiones, fotografías ni documentos de compradores. El contexto es scoped y se restaura con `finally`; no suplanta la sesión por el propietario canónico.

`SyncsWorkspace` captura creaciones/ediciones/borrados y efectos de otros módulos dentro de su transacción. Producción conserva su diario especializado y añade la misma auditoría en `ProduccionService`, incluido el protocolo antiguo. Workspace y el protocolo antiguo conservan el UUID real de operación; devolver un recibo no crea otro evento. Asignaciones, suspensiones, revocaciones e invitaciones (alta/reenvío/aceptación/rechazo/cancelación) también se registran. Aceptar varias fincas conserva al veterinario como actor y agrupa la aceptación/asignaciones bajo su operación.

Historial exclusivo del propietario con paginación, filtros por finca/responsable/módulo/operación/fechas/código o UUID, detalle legible anterior/posterior y navegación al panel. Incluye invitaciones de varias fincas en el filtro de finca. No permite editar/eliminar trazas desde rutas o modelos ordinarios; no inventa autores ni reconstruye el pasado.

Reversión con previsualización y confirmación explícita, solo propietario, bajo bloqueo y versión exacta. Reutiliza `WorkspaceRecords` y servicios de dominio; modifica el registro original mediante una nueva versión y traza vinculada, sin tocar el evento anterior. Cambios posteriores se rechazan con 409. Operaciones financieras sin edición, creaciones, borrados e indicadores derivados exigen su flujo específico; no se revierten con SQL ni se fuerzan relaciones. Las restricciones sanitarias, productivas, ventas, genealogía y ocupación conservan la última decisión de los servicios.

- Migración incremental `2026_12_10_130000_create_farm_audit_events.php`, validada únicamente en bases desechables PostgreSQL/MariaDB y fixture SQLite; RLS y revocación pública en PostgreSQL. El despliegue futuro exige migraciones antes de servir escrituras nuevas; no se aplicó nada en producción.
- PostgreSQL y MariaDB: cuatro escenarios nuevos repartidos en ejecuciones focalizadas, 41 aserciones por motor. Comprueban actor veterinario frente al propietario canónico, reenvío único, rollback, conservación de evento original, versión posterior/reintento de reversión, aislamiento, campos privados excluidos, readonly, captura/versiones de Producción y recibo antiguo, filtros JSON y actor de aceptación.
- Regresiones afectadas: invitaciones tras añadir auditoría satisfactorias. Venta/reversión idempotente compartida y formulario histórico de Producción: 2 pruebas / 45 aserciones satisfactorias en PostgreSQL.
- Chromium 390/768/1440: corrección real de finca desde formulario táctil, comparación, previsualización, checkbox y reversión nativa; nueva traza de reversión visible, sin errores JS/desbordamiento. Captura móvil revisada; comparación con desplazamiento controlado y región accesible. `tests/run-collaborative-browser.ps1 -Scenario audit`. Un primer intento no confirmó la cola dentro del timeout del helper; la ejecución observando estados de error/conflicto pasó. No se declaró resuelta esa variabilidad de tiempo: revisar junto con rendimiento/ejecutor en fase 10, conservando pendientes, sin repetir decenas de pruebas ahora.
- Build y detector de interfaz satisfactorios. Aún faltan eventos de restauración/purga, fotos/perfil y contexto declarado offline al incorporar esas fases. No se declara auditoría integral de funciones todavía inexistentes ni se habilita el cliente veterinario anticipadamente.

## Publicación y límites

### Fase 6 · Papelera, restauración y purga

Papelera paginada por módulo/finca, con identidad, responsable conocido desde la auditoría, fecha, estado de revisión, relaciones y dependencias. Los registros anteriores sin autor acreditado se identifican expresamente; no se inventa motivo de eliminación. Revisar y conservar no tiene vencimiento. Aviso interno de registros pendientes al propietario en la API de Alertas; su proyección dentro del cliente offline se integrará en fase 9 junto con las invitaciones.

Restauración exclusiva del propietario bajo bloqueo del diario y registro, conservando ID/UUID/código y una nueva versión. La fila bloqueada se hace visible únicamente dentro de la transacción para reutilizar las validaciones de los servicios existentes; si fallan, se revierte también esa visibilidad. Se restauran primero los padres eliminados. Se preservan atribuciones históricas y se recalcula ocupación. Fincas antiguas sin coordenadas recuperan los nulos originales sin inventar ubicación ni relajar los formularios nuevos. La venta se restaura atómicamente sobre el mismo ingreso y animal, verificando su versión y rechazando ventas nuevas o estados incompatibles; no habilita edición financiera encubierta. Salud/egresos conservan sus vínculos y versiones derivadas.

Purga solo de registros ya eliminados, con comprobación renovada de propiedad, versión, dependencias activas **y recuperables**, código escrito, checkbox y confirmación de identidad existente (contraseña o reautenticación Google). No hay cascadas: también bloquean membresías, genealogía, crías e invitaciones pendientes cuando corresponda. No se fuerza la eliminación de una finca con historial de membresías ni de un padre necesario para otra restauración. Errores dejan el registro intacto.

La purga deja una marca mínima del UUID y hash de código, preserva hashes de recibos e impide resurrecciones/reutilización de identificadores, incluso desde clientes antiguos o un contador restaurado. Minimiza los payloads del diario y de su auditoría, invalida las copias temporales de descarga de las cuentas relacionadas y retira datos de recibos que contenían la entidad. No toca IndexedDB, borradores ni pendientes del dispositivo. El protocolo antiguo de Producción recibe tombstones compatibles. No se eliminaron archivos: las fotografías de animales todavía no existen y su conservación/limpieza se integrará expresamente en fase 7.

Se añadieron `farm_trash_reviews` y `farm_purged_records`, RLS/revocación pública en PostgreSQL e índice de versión por registro para revisar estados sin recorrer repetidamente todo el historial. Las restricciones anteriores no se alteraron. La revisión vuelve a quedar pendiente si cambia la versión eliminada por un efecto asociado. Los textos de eliminación ordinaria ya indican papelera, reservando la advertencia irreversible para la purga.

- PostgreSQL 17.11 y MariaDB 10.4.28: ocho escenarios nuevos, 74 aserciones por motor, ejecutados por grupos afectados. Relaciones y ocupación; restauración de venta y rechazo de sustitución/edición encubierta; bloqueo de referencias recuperables y purga privada; adaptadores Producción/Calendario/Reproducción/Salud/Egresos; rutas/aislamiento/reauth y versión; revisión posterior a efectos; compatibilidad del protocolo antiguo; finca antigua sin ubicación. Las primeras ejecuciones identificaron y corrigieron comparación UUID/varchar en PostgreSQL, fechas ISO frente a Y-m-d y un fixture sanitario que ignoraba los incrementos de versión al vincular egresos.
- Chromium: veterinario crea/elimina potrero con formularios normales; propietario restaura, revisa y purga con código/contraseña; veterinario confirma disponibilidad y posterior 404. 390/768/1440 sin desbordamiento ni errores JS. Captura móvil revisada y etiquetas/contraste ajustados. Una espera del ejecutor capturaba la URL antes de completar la navegación; se hizo explícita la espera del encabezado, sin ampliar tiempos. `tests/run-collaborative-browser.ps1 -Scenario trash`.
- Build, detector UI y diff-check satisfactorios. Solo bases desechables y fixture ficticio; ninguna migración sobre la base habitual o producción. Falta prueba de concurrencia real de restaurar/purgar en fase 10 y la integración con fotografías (fase 7) y cliente colaborativo (fase 9).

### Reanudación desde 9b4eeeb · Carrera del ejecutor

Se reprodujo determinísticamente un intervalo real con formulario nativo guardando y cola IndexedDB todavía vacía, introduciendo un segundo de latencia únicamente en el cifrado de la prueba. `automatic.wait_synced` trataba esa cola vacía como confirmación y además la consultaba dos veces alrededor de su condición: podía navegar antes del commit o fallar al aparecer la operación entre ambas lecturas. Se corrigió el helper para exigir también el fin del envío interactivo y usar una lectura de cola por iteración. No se aumentó su plazo, no se desactivaron pruebas y no se cambió el protocolo ni sus reintentos. Chromium: cola inicial 0, botón guardando verdadero, confirmación real y contenido confirmado en auditoría; 5.578 ms incluyendo navegación al historial. `confirmation-race` reproduce la carrera. Esta evidencia corrige la interpretación anterior de un timeout; no demuestra ausencia de cualquier otra latencia de red.

### Fase 7 · Fotografías: servidor validado, cliente pendiente

Se incorporó el fundamento del servidor, no la interfaz de cámara ni el envío offline. Una fotografía es un recurso privado inmutable con UUID y operación del actor; se reserva antes de subir sus dos variantes. La carga repetida verifica el hash del contenido original y de los objetos guardados, incluso cuando se pierde una respuesta. No usa sobrescrituras. El archivo listo se vincula mediante `WorkspaceRecords`, versión y auditoría compartidas; un conflicto conserva ambas fotografías para revisión. No se admite vincular una foto durante el alta del animal: el cliente deberá confirmar primero su creación y luego la operación dependiente.

GD genera JPEG principal de hasta 1600 px y miniatura de 256 px, elimina metadatos y corrige orientación EXIF. Entrada máxima 5 MB, 4096 px por lado y 12 millones de píxeles. No se guardan bytes en tablas de animales, diario o auditoría. La lectura privada reautoriza animal y finca antes de consultar la caché cifrada del servidor; respuestas `no-store`. Una revocación durante la carga impide publicarla.

Cambiar o quitar una foto conserva las versiones anteriores. Auditoría permite revertir su referencia. El borrado recuperable y la restauración conservan los archivos. Solo la purga explícita del animal genera una tarea durable de limpieza; un fallo de Storage mantiene la tarea y los objetos pendientes. La limpieza no recorre ni elimina archivos sin esa autorización previa. Se comparte el transporte privado con `ProfilePhotos`; su comportamiento existente permanece cubierto por sus pruebas.

Migración incremental `2026_12_11_000001_create_animal_photos.php`: metadatos, unicidad actor/operación, referencias restrictivas y RLS en PostgreSQL. Solo aplicada por los ejecutores sobre bases desechables. Configuración reutilizada: `USER_FILES_DRIVER`, `USER_FILES_LOCAL_PERSISTENT`, `SUPABASE_STORAGE_URL`, `SUPABASE_STORAGE_SERVICE_KEY`, `SUPABASE_STORAGE_BUCKET`; bucket privado y secreto únicamente en backend. No se configuró ningún servicio externo. `bovi:animal-photos-cleanup --limit=20` reintenta las purgas autorizadas; su entrada cada diez minutos requiere ejecutar externamente el scheduler de Laravel antes del despliegue. No se activó ese proceso aquí. Referencias de contrato: [Storage privado](https://supabase.com/docs/guides/storage/security/access-control) y [cargas](https://supabase.com/docs/guides/storage/uploads/standard-uploads), consultadas para el transporte, sin acceder a un proyecto.

Verificación focalizada, sin suites completas: `PersistentPhotosTest`, 2/32 en cada motor; escenarios iniciales de animales, 3/40 en cada motor; recuperación remota ampliada y revocación durante carga, 2/15 en ambos motores; orientación EXIF, 1/3 en PostgreSQL; dos elecciones concurrentes por versión, 1/5 en PostgreSQL y MariaDB. Los números describen ejecuciones parciales, no deben sumarse como escenarios distintos cuando se reejecutó un caso ampliado. Storage remoto simulado por HTTP; no se enviaron archivos a Supabase. PostgreSQL 17.11 y MariaDB 10.4.28. La última comprobación se repitió tras la pausa porque no se conservó su resultado, ambas satisfactorias.

El punto de continuación del componente servidor fue la ficha y sus blobs cifrados; esa parte ya quedó integrada en el siguiente componente descrito abajo. Falta la compatibilidad entre versiones del codificador. No habilitar todavía el cliente veterinario offline. Fases 5 (perfil y contexto offline), 7 (formularios/listados), 8, 9, 10 y cierre 11 siguen pendientes en sus respectivos alcances.

Actualización del cliente de fase 7: la ficha ahora permite elegir de galería o solicitar cámara nativa, previsualizar, ampliar, sustituir y quitar la referencia conservando versiones. Los originales pendientes y las variantes visitadas se guardan como ArrayBuffer AES-GCM en registros separados de la misma base IndexedDB, fuera del JSON de la bóveda: editar la cola no vuelve a cifrar megabytes. AAD fija cuenta/generación/animal/foto/variante; la transacción verifica cuenta, época y generación. No se persisten imágenes sin cifrar, Base64, URLs públicas ni secretos. Si falla guardar el archivo, no se agrega su operación. No se limpia ningún blob pendiente.

La operación de foto usa `animales/update`, depende de las operaciones anteriores del animal y conserva su versión; el mismo líder de sincronización sube el recurso con UUID estable antes de enviar el wire. Solo el recibo válido del cambio de dominio retira el pendiente. Los errores de archivo quedan visibles y conservan valores; la resolución revisada del conflicto mantiene el recurso preparado. Copiar un animal con una foto ajena exige crear primero el nuevo animal y seleccionar su imagen: no se reasigna el archivo. El veterinario utiliza online el mismo upload y endpoint de operaciones, sin habilitarle una bóveda prematuramente. Las fotos consultadas se cifran para lectura offline; todavía no se precargan miniaturas de todo el inventario ni originales no visitados.

Chromium con datos ficticios y SQLite solo para interfaz: crear animal offline, añadir foto desde la ficha, comprobar dependencia, cifrado y rechazo a otra cuenta, recargar sin conexión y sincronizar a versión 2; sustituir online como veterinario, denegar lectura a otra cuenta, quitar como propietario y comprobar que la versión anterior sigue disponible. 390/768/1440 sin desbordamiento ni errores JS; captura móvil revisada. Primera ejecución se detuvo al usar `tap` sin emulación táctil en la tercera cuenta; se corrigió el ejecutor y el recorrido agrupado terminó satisfactoriamente. Las pruebas de integridad del servidor siguen siendo PostgreSQL/MariaDB; SQLite no las sustituye. Node: 5 escenarios de protocolo/cifrado satisfactorios. Build y diff-check satisfactorios. El detector visual señala dos imágenes intencionadamente sin src hasta recibir el blob privado (ocultas/diálogo cerrado) y colores preexistentes de la ficha; no se introdujeron URLs públicas ni se alteró esa identidad visual. No es prueba en cámara/dispositivo físico. Quedan cuota real, cierre completo del navegador, varias pestañas con blobs y compatibilidad entre versiones para fase 10, además de las revocaciones offline veterinarias de fase 9.

Commits incrementales únicamente en esta rama. Sin merge, despliegue, acceso a producción, correos reales, activación push ni modificación de los worktrees anteriores. No declarar completadas fases que no tienen implementación y evidencia.
