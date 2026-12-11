# Gestión colaborativa de fincas

## Punto de partida y estado

Inicio: 10 de diciembre de 2026. Rama `feature/collaborative-farm-management`, worktree `../Bovisoft-collaborative`, desde `origin/main` `f3fda416c554b9fd74274b4ca10ac1eca8e0a9d5`. Incluye `4f39d18` y las optimizaciones anteriores. Los otros worktrees y sus modificaciones se conservan.

| Fase | Estado |
|---|---|
| 0 · Arquitectura y aislamiento del trabajo | Completa |
| 1 · Roles y membresías | Completa |
| 2 · Registro y selección inicial | Completa |
| 3 · Autorización transversal | Completa en servidor; integración offline de cliente corresponde a fase 9 |
| 4 · Administración e invitaciones | Implementada y validada localmente, incluida aceptación concurrente; correo real externo pendiente |
| 5 · Auditoría y reversión | Implementada y validada localmente, incluidos perfil, papelera, fotos, actor sincronizado y declaraciones locales |
| 6 · Papelera y restauración | Implementada y validada localmente; conservación y limpieza de fotos integradas |
| 7 · Fotografías de animales | Implementadas y verificadas localmente, incluidos formularios, borradores y offline veterinarios; cámara/dispositivos físicos pendientes |
| 8 · Mi perfil | Implementada y validada localmente; integración offline veterinaria se cierra en fase 9 |
| 9 · Colaboración offline | Implementada y verificada en fixture aislado; gate de despliegue apagado por defecto, sin activar en producción |
| 10 · Validación integrada y actualización | Ejecutada en el alcance local documentado: dos motores, Chromium, actualización, concurrencia y benchmarks. Docker/dispositivos/latencias externas pendientes |
| 11 · Cierre y publicación | Documentación y publicación incremental de la rama; sin aprobación ni ejecución de despliegue |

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

## Matriz de permisos verificada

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

**Checkpoint previo, ya sustituido, posterior a `a27fffa`:** la integración veterinaria de fases 7/9 pasó los grupos adversariales, cierre/reapertura, conflictos, reintentos, restauraciones, cuentas/sesiones y fotografía en vuelo. La actualización real estable→colaborativa conservó IndexedDB, generación, cuenta, wire y operación pendiente y confirmó el cambio. Su siguiente tarea fue la comparación móvil y documentación de actualización/reversión, ya realizadas abajo.

**Estado vigente tras `4d6193e`:** terminaron la comparación móvil, el diagnóstico CDP de memoria y los tres casos de concurrencia PostgreSQL. La tabla inicial y el apartado final de actualización/reversión fijan el cierre local. No quedan componentes nuevos por implementar en las fases 7/9 dentro del alcance probado. El gate continúa apagado fuera del fixture por despliegue gradual, no por ausencia de implementación. No reiniciar fases ni activar producción: el siguiente trabajo es la validación externa indicada, con autorización de despliegue independiente. La rama está publicada; no se fusionó ni desplegó.

### Historial de continuidad anterior, sustituido por el cierre anterior

Las fases 3 de servidor, 4 y 6 están implementadas y verificadas localmente. La fase 5 tiene captura transaccional, reversión y eventos de papelera/fotografías. Fase 7: servidor `fdd9b0e`, ficha/blobs `705e306`, miniaturas `e5365c3` y formularios del propietario integrados después. Continuar con fases 8–11 y terminar el selector en formularios veterinarios al integrar el cliente compartido en fase 9. No reconstruir auditoría, papelera ni panel. El cliente veterinario sigue deshabilitado offline; las fotos online desde su ficha sí usan el protocolo común. No presentar la rama como lista para desplegar.

Los eventos de perfil, fotografías y origen/hora local declarados ya están integrados. Los clientes antiguos siguen distinguiendo escritura online, sistema y protocolo de sincronización; este último puede ser un envío inmediato online o un pendiente, sin atribuirle retroactivamente una procedencia. Los recibos emitidos y wires congelados conservan su hash. Los metadatos nuevos son opcionales/versionados y se fijan únicamente al crear operaciones nuevas, fuera del wire de dominio.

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

Miniaturas de listado: la celda existente conserva su icono predeterminado y carga solo fotos visibles mediante IntersectionObserver, con dos lecturas simultáneas como máximo. Nunca solicita originales desde el listado. Reutiliza los blobs cifrados; libera las URLs al retirar filas/cambiar de cuenta. Los originales pendientes solo se leen si hacen falta offline o antes de confirmar su recurso; una lectura online confirmada prefiere la variante reducida. Al fallar la cuota se conserva el selector sin agregar una operación que apunte a un archivo inexistente; un fallo de caché no impide ver una foto online ni se presenta como disponibilidad offline.

Chromium focalizado `-Scenario thumbnails`: listado con solo solicitudes `/thumb`, recarga offline conservando la miniatura, fichas propietario/veterinario después de la renovación de identidad y cuota simulada al guardar un nuevo original (cola intacta, selección conservada, reintento confirmado). Sin errores JS; captura 390 px con foto revisada. El escenario tiene fixture explícito y aislado `prepare-thumbnails`; no depende de fotos residuales de otra prueba. No es una prueba de llenar físicamente el disco. Build y diff-check satisfactorios; no se repitieron pruebas SQL ni suites de módulos ajenos.

Formularios del propietario: el mismo componente permite seleccionar/capturar/previsualizar una imagen durante el alta y cambiar/quitarla junto a los demás campos al editar. El alta con fotografía agrega **atómicamente a la misma cola** el create sin referencia de foto y el update dependiente con versión 1; el original cifrado se confirma en IndexedDB antes de guardar esa cola. Reenvíos conservan los UUID; nunca se intenta subir la foto antes de existir el animal. El formulario de edición guarda sus datos y foto en una única versión de dominio. Una eliminación de foto se conserva recuperable. No se habilitó un segundo mecanismo de formularios veterinarios: por ahora pueden gestionar fotografías desde la ficha online; su selector integrado se completará con la cola colaborativa en fase 9.

Chromium `-Scenario photo-forms`, solo escenario nuevo: alta offline con entrada de cámara simulada, dos operaciones/dependencia, recarga y confirmación versión 2; datos y foto desde edición online en versión 3; retiro offline confirmado en versión 4; sin errores JS ni desbordamiento en los anchos comprobados. Se corrigió un selector del test que confundía Guardar con el formulario existente de Eliminar, sin cambiar esos botones. No hubo captura con una cámara física. Los chequeos de anchura finales corresponden a la ficha; la validación visual ampliada de formularios y PWA queda para fase 10. Build y diff-check satisfactorios.

Compatibilidad de imágenes para el despliegue futuro: el Dockerfile ahora declara `libwebp-dev`, GD `--with-webp` y la extensión EXIF; sin ellas algunos formatos/orientaciones anunciados por el selector no estaban garantizados. Referencia: [configuración de GD de PHP](https://www.php.net/manual/en/image.installation.php). Docker no está instalado aquí: compilación real y prueba de esa imagen pendientes, sin instalar herramientas ni cambiar Render. Revisar en el entorno autorizado `upload_max_filesize >= 5M`, `post_max_size` mayor que el multipart y memoria suficiente para decodificar/rotar 12 millones de píxeles antes del despliegue. PHP local tiene 200M/200M y 512M de memoria; no se modificó su configuración. No se declara validada la memoria máxima de fotografías grandes ni la persistencia en un contenedor real.

Reintentos durante una actualización del codificador: antes de completar una reserva `uploading`, se comparan las huellas de ambas variantes nuevas con las fijadas originalmente. Si una versión diferente de GD/algoritmo produce otros bytes, se rechaza con 409 y explicación; no se publica una imagen cuyo hash no coincida con sus metadatos. Reserva, original local y referencia anterior se conservan para revisión. Una foto ya lista conserva sus variantes canónicas. PostgreSQL y MariaDB: escenario focalizado 1/9 por motor, reserva interrumpida, codificador diferente simulado sin publicar archivos y recuperación con el codificador original. No equivale a construir dos versiones reales de Docker.

### Fase 5 · Declaración local y compatibilidad de recibos

Las operaciones nuevas agregan un `client_context` versión 1 con origen online/offline y fecha ISO UTC al guardarse en la cola. El sobre es independiente del wire de dominio; `prepareOperation` y su hash no cambian. No se agregan campos a operaciones antiguas ni se reconstruyen sus wires. Se conserva el contexto en IndexedDB y en reintentos; los pares animal/foto comparten la declaración inicial. El endpoint admite el sobre opcional y lo valida mediante enum, esquema cerrado y fecha real representable por ambos motores. Ninguna identidad, finca o autorización se toma del contexto. Se presenta expresamente como declaración del navegador, cuyo reloj puede ser incorrecto; la confirmación del servidor sigue separada y autoritativa.

Se reutiliza `declared_at`, sin migración nueva. Reenviar un recibo con otra declaración no cambia su hash ni reescribe el primer evento; cambiar datos de dominio con el mismo UUID continúa rechazándose. Clientes/servidores anteriores pueden ignorar el sobre sin cambiar la identidad de la operación. PostgreSQL y MariaDB: `test_client_context_preserves_domain_hash_and_first_confirmed_declaration`, 1/25 en cada motor; incluye HTTP veterinario/canonical owner, reenvío, recibo antiguo, manipulación de datos y seis contextos inválidos. Node: seis escenarios de protocolo/activo cifrado, satisfactorios. Chromium `audit-context`: edición offline, contexto idéntico tras recarga, reconexión y declaración visible en auditoría; edición online posterior correctamente diferenciada, sin errores JS. Build y diff-check satisfactorios, sin suites completas.

Continuación: fase 8 (organización de Mi perfil, identidad/rol, vinculaciones y sus eventos pertinentes); después fase 9, que debe cerrar el cliente veterinario, selector de foto integrado en sus formularios, aplicación de manifiestos, aislamiento, bloqueos por revocación y colaboración real. No se habilitó ese cliente. Fases 10–11 siguen pendientes; no afirmar preparación para despliegue. Mantener las pruebas pendientes de dispositivos/cámara físicos, Safari/Firefox, límites reales de almacenamiento, muchas fotos y concurrencia entre pestañas. Docker sigue ausente.

### Fase 8 · Mi perfil y cierre de integración de auditoría

Reorganización en Información personal (foto y nombre), Seguridad y acceso (formularios existentes de correo, Google y contraseña), Notificaciones, Cuenta y privacidad y Mi actividad/vinculaciones. Encabezado con nombre, correo, avatar, rol real y verificación; navegación por enlaces y secciones nativas details accesibles por teclado, sin dependencias nuevas. Se conservan las funciones existentes; el enlace de preferencias abre el control real del Dashboard. No se activó push. El encabezado habitual también muestra Propietario/Veterinario, conservando el último rol conocido offline.

El resumen online de vinculaciones usa FarmAccess y paginación de 12 elementos; propietarios ven únicamente sus fincas y conteo de veterinarios activos, veterinarios solo asignaciones aceptadas/activas y nombres de sus propietarios. No se muestran atributos actuales de fincas revocadas/suspendidas. Invitaciones y administración enlazan a las rutas existentes; permisos siguen en servidor. Offline se reconstruye el resumen a partir del catálogo autorizado local, con nota de alcance y sin administración de accesos. La foto de perfil y operaciones sensibles conservan su funcionamiento exclusivamente online.

WorkspaceProfile registra nombre y preferencias en la auditoría transaccional. Reversión del propietario sobre su propio nombre/preferencias con versión exacta, sin mezclar los dos campos mutuamente excluyentes ni tocar credenciales. El veterinario no obtiene acceso al historial administrativo. Los cambios de avatar de la cuenta registran solo huellas/presencia, sin rutas privadas ni imagen; no se ofrece una reversión automática de esos archivos ni de credenciales. La política recuperable de fotografías de animales permanece intacta. Sin migración nueva.

Pruebas focalizadas: PostgreSQL, CollaborativeProfileTest 1/20; MariaDB, ese caso más PersistentPhotosTest 3/52. Comprueban rol, fincas/propietario autorizado, exclusión de finca ajena, nombre/reversión, trazas de avatar sin rutas y aislamiento. Chromium: secciones, guardado del nombre offline, recarga y sincronización; resumen veterinario sin finca privada; 390/768/1440, sin errores JS. La primera captura detectó compresión vertical del título pese a no existir overflow; se corrigió a grid móvil y se verificó de nuevo **solo distribución**, sin repetir escrituras. Captura final revisada. Build/diff-check satisfactorios; el detector señala únicamente la vista previa de avatar preexistente y oculta hasta seleccionar un archivo. No se validó cámara física ni PWA instalada.

**Punto actual de continuación:** fase 9, empezando por aplicar manifiestos/reset_required antes de enviar pendientes, cuarentena cifrada de operaciones revocadas, retiro de datos/cachés/fotos y coordinación entre pestañas. Mantener deshabilitado el cliente veterinario hasta las pruebas específicas. El timeout del helper ya tiene causa y corrección documentadas en 991098b; las nuevas pruebas deben distinguir problemas reales de protocolo/red de esa carrera. Después validación integrada de fase 10 y cierre 11. Los apartados anteriores describen la evolución histórica; esta tabla y este párrafo fijan el estado actual.

### Fase 9 · Mecanismos de retiro y cuarentena, integración en curso

`sync/collaboration.js` valida cuenta, revisión, huella y listas completas antes de modificar la copia; retira registros fuera de `valid` y conserva las otras fincas. Las operaciones no autorizadas y sus dependientes pasan a sobres mínimos bloqueados; sus datos/wires originales se cifran adicionalmente con AES-GCM ligado a cuenta, generación y operación, sin proyectarlos en listas, buscador o comparaciones. Las comparaciones archivadas y el HTML mezclado se retiran de las vistas; el archivo se conserva cifrado. Recuperar un acceso no reactiva envíos por sí solo: una acción explícita puede recuperar operaciones cuyo acceso/registro vuelva a estar disponible, conservando UUID, wire, versión y estado originales. Los archivos históricos cifrados todavía necesitan su interfaz de recuperación; no se declara completo ese flujo.

El transporte de bloques conserva ahora `collaboration.access`; antes se perdía al montar el catálogo. Una revisión de permisos sin mutaciones deja de tratarse como delta ocioso. Se incorporó el preflight de permisos antes de enviar para el futuro cliente veterinario y el tratamiento de `reset_required`, sin modificar los cursores escalares del propietario. Se agregó bloqueo local adicional a escrituras de fincas para ese cliente. Los cambios están detrás de la frontera actual de `/offline/session`, que **continúa admitiendo únicamente propietarios**; no se añadió una variable que permita activar prematuramente el cliente veterinario.

Al confirmar una bóveda con política de activos, la misma transacción IndexedDB retira variantes descargadas no autorizadas y mueve originales locales a un espacio cifrado bloqueado; una concesión válida puede recuperar esos originales sin cambiar sus bytes. El lector de activos verifica también la política, además de cuenta/época/generación. Se invalidan URLs privadas y observadores al cambiar acceso. Los propietarios existentes sin esa política conservan el contrato anterior. El selector de fotos ya evita un envío nativo que ignore el archivo mientras la preparación automática todavía no termina.

Evidencia nueva: Node, 12 escenarios focalizados de colaboración/protocolo/fotos, satisfactorios. Incluyen manifiesto inválido sin mutación, dependencia revocada, reanudación explícita con mismo wire, alta local en finca asignada, rechazo de configurar finca, cuarentena entre cuentas/generaciones, catálogo antiguo/bloques y revisión sin cambios. Chromium `asset-policy`, prueba **de almacenamiento aislado con cuenta ficticia propietaria**, no del flujo veterinario: original cifrado bloqueado, miniatura retirada, otra cuenta denegada y original recuperado idéntico al restaurar autorización. El primer intento del ejecutor no tomaba el mutex compartido y chocó con la preparación automática; se corrigió el test para utilizar ese mutex, sin relajar los fences de revisión. Build y diff-check satisfactorios.

Regresión focalizada del propietario: `confirmation-race` sigue reproduciendo cola vacía mientras el formulario cifra, espera la confirmación real y pasa. Esta ejecución midió 9.047 ms incluyendo latencia artificial y navegación a auditoría; no es un benchmark comparable al anterior ni prueba una regresión del servidor. El timeout documentado del helper conserva la causa y solución de 991098b, sin ampliar plazos ni desactivar comprobaciones.

**Continuación exacta y condiciones antes de habilitar fase 9:**

1. Completar y comprobar los recorridos de aplicación entre varios propietarios/veterinarios, usando los mecanismos anteriores. El cliente no está habilitado todavía y esas pruebas no se ejecutaron en esta entrega.
2. Resolver el cierre seguro si falla una transacción de retiro por cuota, si cambian asignaciones a mitad del snapshot y al volver a conectar con una copia antigua. No permitir que un fallo de persistencia conserve visibles permisos que ya fueron retirados.
3. Conservar borradores sin enviar y archivos recién seleccionados al revocar/cambiar de pestaña; completar recuperación de archivos de comparación cifrados y reanudación solo después del catálogo autorizado completo.
4. Comprobar aislamiento/races entre pestañas, lecturas de imágenes en vuelo y cambios de cuenta; después habilitar el contrato veterinario en `/offline/session` y terminar sus selectores integrados de foto. No retirar el gate antes de esas verificaciones.
5. Ejecutar fase 10 integrada (incluida actualización con pendientes reales de la versión anterior y mediciones comparables de cuentas pequeñas/grandes). Fase 11 no está cerrada. No se ha verificado rendimiento global, Docker sigue ausente y cámara/PWA físicas, Safari/Firefox y límites reales de almacenamiento requieren sus entornos.

Estos pendientes corresponden al cliente todavía deshabilitado, no a incidencias verificadas de las funciones existentes del propietario. No declarar la rama lista para despliegue.

### Continuación desde f4d5952 · Barrera independiente y borradores binarios

Se añadieron `sync/access-fence.js` y `sync/form-drafts.js`: un marcador de denegación de tamaño fijo, sin datos de registros ni claves, independiente del commit grande de IndexedDB; ausencia/error de lectura bloquea el acceso colaborativo. Una actualización anterior no puede liberar una barrera posterior. Ante cuota al escribir el marcador se retira el marcador previo, de modo que no se reutiliza una autorización antigua. Los borradores usan AES-GCM con cuenta/generación/identificador/alcance autenticados y un contenedor binario para campos y fotografía, sin Base64 de imágenes ni tokens/credenciales. La extensión del mismo almacén ofrece entradas protegidas independientes de la cola, con lectura condicionada al alcance actual. El retiro conserva originales cifrados; no borra pendientes.

Node: nueve escenarios focalizados de barrera/borradores/colaboración satisfactorios. El cliente real, habilitado **solo en el fixture local mediante configuración de pruebas**, pasó preparación con dos propietarios sin finca privada, alta animal/foto offline, recarga, sincronización y recepción/auditoría por el propietario. El grupo adversarial ya comprobó revocación mientras estaba desconectado, fallo inyectado de persistencia, dos pestañas bloqueadas, recarga offline denegada y otra finca conservada. Se detuvo luego por una consulta prematura del ejecutor a `automaticWorkspace` tras recargar; se añadió espera de carga del helper. La concesión renovada y recuperación completa están en verificación y no se declaran satisfactorias todavía.

**Trabajo en curso:** integración de estos mecanismos en `workspace.js`, protección de lecturas en vuelo, captura/recuperación de formularios y archivos, y flush antes de logout, con cola original intacta. Existe un gate de despliegue apagado por defecto y un gate independiente del fixture; no se modificó el .env habitual ni se habilitó para usuarios reales. No cerrar fases 7/9 hasta completar los grupos adversariales, conflictos, sesiones y reapertura; después fase 10 y benchmarks contra el checkout estable existente `../Bovisoft-stability` (`4f39d18`, sin diferencias de código respecto al punto estable `f3fda41`), evitando crear otros worktrees.

Commits incrementales únicamente en esta rama. Sin merge, despliegue, acceso a producción, correos reales, activación push ni modificación de los worktrees anteriores. No declarar completadas fases que no tienen implementación y evidencia.

### Integración del cliente y revocación adversarial · 11 diciembre 2026

Se integraron el preflight de permisos, la barrera entre pestañas, la cuarentena y el retiro de imágenes en vuelo en el cliente habitual. Los formularios veterinarios conservan campos y fotografías seleccionadas en borradores binarios cifrados; la recuperación exige acceso vigente y confirmación del usuario. El logout espera su persistencia, sin borrar la cola ni IndexedDB. Las comparaciones archivadas solo pueden recuperarse cuando todas sus operaciones vuelven a estar autorizadas. Las fichas y formularios siguen siendo las vistas compartidas.

Chromium `revocation`: satisfactorio el recorrido completo de dos propietarios, revocación individual durante desconexión, cuota inyectada al retirar la copia, bloqueo de ambas pestañas y recarga offline, conservación de la otra finca, concesión renovada, reanudación explícita del mismo UUID y recuperación del borrador con otra fotografía. Sin errores JavaScript. `collaborative` ya verificó alta/foto y auditoría recibida por el propietario. Node: 16 escenarios de barrera, borradores, archivos, manifiestos, cuarentena, recuperación de comparaciones y protocolo, satisfactorios. Build de producción satisfactorio.

La validación integrada del servidor ejecutó 74 escenarios en PostgreSQL y MariaDB. Detectó una aserción anterior que exigía un delta vacío aunque ahora se publica el perfil propio inicial. Se adapta para comprobar su UUID/propietario y nombre; no se modifica el servicio ni se toleran datos de otras cuentas. Su repetición focalizada está pendiente al escribir este checkpoint. MariaDB omite expresamente el escenario de concurrencia que requiere PostgreSQL.

`OFFLINE_COLLABORATIVE_CLIENT` permanece apagado por defecto; solo el fixture aislado habilita la integración. Pendientes antes del cierre: grupo Chromium de conflictos/recibos/restauración/sesiones/reapertura real, pruebas finales de actualización y rendimiento equivalentes al checkout estable existente, y documentación de despliegue/reversión. Docker no está instalado en el entorno; no se ha compilado la imagen. No se verificaron cámaras ni dispositivos físicos.

### Validación integrada de permisos, archivos y sesiones

El grupo nuevo Chromium comprobó cierre y reapertura **del navegador completo**, usando un perfil persistente temporal: operación y foto pendientes conservadas. Conflicto propietario/veterinario, decisión explícita y envío revisado satisfactorios. Pérdida de respuesta después del commit y dos pestañas: mismo wire/UUID y misma versión confirmada al reintentar. Eliminación offline, deshacer, posterior borrado, papelera del propietario y restauración remota: mismo UUID y fotografía. El grupo de cuentas comprobó logout offline, bloqueo de la otra pestaña, acceso de otra cuenta sin acceso al lector privado anterior y retorno del veterinario con su pendiente, incluyendo un formulario de login cuya sesión fue invalidada en servidor: sin 419.

Se corrigieron exclusivamente esperas/selectores de los ejecutores: atributo de imagen, esperar el commit de deshacer antes de navegar, cuerpo bloqueado sin `main`, carga del store tras navegación y URL de logout offline (no promete redirección automática a la landing). No se ampliaron timeouts ni se cambiaron reglas del producto para hacer pasar pruebas. El escenario se puede segmentar con `BOVISOFT_INTEGRATION_STAGE=recovery|accounts` para repetir solo el bloque fallido, sin repetir los demás.

`inflight` retuvo una respuesta privada **200** antes de revocar la finca; después del retiro se entregaron los bytes atrasados. No se volvieron a mostrar ni persistir; lector privado denegado. Las peticiones nuevas recibieron denegación del servidor. Sin errores JavaScript. El primer ejecutor exigía incorrectamente 200 también a las peticiones posteriores a la revocación; se corrigió el interceptor para entregar esa denegación real.

Servidor: las otras pruebas de la selección de 74 escenarios pasaron en ambos motores; la aserción antigua de delta/perfil se corrigió y sus dos casos pasaron en PostgreSQL y MariaDB (38 aserciones por motor). Nuevo caso de gate/sesión: 1/16 por motor; comprueba allowlist, revocación individual, `no-store` y que el protocolo antiguo de leche siga siendo solo del propietario. Una prueba específicamente PostgreSQL se omite en MariaDB, sin presentarla como ejecutada allí. No se repitieron suites ajenas.

Gate de despliegue documentado en `.env.example`: `OFFLINE_COLLABORATIVE_CLIENT=false`. Con `OFFLINE_WORKSPACE_ENABLED=true` y ese gate `true`, el veterinario utiliza automáticamente las mismas vistas, cola y almacenamiento; las pruebas lo habilitan únicamente en el fixture. No se cambió el .env habitual ni producción. Antes de activarlo fuera del fixture deben publicarse y comprobarse juntos los recursos nuevos y el servidor. Las operaciones administrativas permanecen exclusivamente online y denegadas al veterinario.

Se cerró además el retiro de comparaciones/HTML cuando se retira un registro (traslado o borrado) **sin cambiar la membresía de la finca**. Conserva el archivo cifrado y solo lo recupera explícitamente al volver el registro a `valid`; no confunde una restauración con una operación nueva. Once escenarios Node de barrera/colaboración, incluido este caso nuevo, satisfactorios. La compilación posterior terminó correctamente. Las pruebas SQL previas no se invalidan: no se modificaron servicios, migraciones ni consultas.

La última comprobación de cuentas verifica también el nombre definitivo, la cuenta de todos los envíos del pendiente y exactamente **una versión aplicada**. Observó dos intentos HTTP con el mismo UUID/wire/cuenta; no dos escrituras. No se exige un único intento de red ni se debilitan los guardas de confirmación para ocultar reintentos. El recorrido terminó satisfactorio, sin 419. El contraste de respuesta perdida del otro bloque también comprobó el recibo estable y la versión única.

<!-- collaborative-measurements:start -->
### Mediciones comparables de fase 10

Datos completos y muestras: `docs/collaborative-performance.json`. PHP 8.2.4, Laravel 12.38.1, PostgreSQL 17.11 local; reloj fijo 11 diciembre 2026, misma base ficticia incremental y orden alternado, sin competir con otras pruebas. Checkout estable existente `4f39d18`, código idéntico a `f3fda41`; dependencias iguales. No se reconstruyeron los worktrees anteriores. Las medianas CLI usan calentamiento y tres muestras; SQL/bytes corresponden a la última muestra, memoria al pico del asignador PHP del proceso, no RSS aislada por petición.

| Animales | Dashboard ms estable → actual | SQL estable → actual | HTML bytes estable → actual | Catálogo total ms estable → actual | Delta ocioso ms estable → actual | Pico catálogo MiB estable → actual |
|---:|---:|---:|---:|---:|---:|---:|
| 1 | 72.56 → 48.39 | 22 → 23 | 50460 → 50895 | 33.66 → 40.6 | 17.7 → 19.57 | 30 → 30 |
| 100 | 88.2 → 66.19 | 22 → 22 | 55221 → 55656 | 213.75 → 214.47 | 32.26 → 32.58 | 34 → 34 |
| 500 | 211.22 → 166.72 | 22 → 22 | 59504 → 59939 | 1679.66 → 1743.45 | 132.01 → 133.89 | 46 → 46 |
| 2000 | 818.87 → 899.47 | 22 → 22 | 75446 → 75881 | 9766.44 → 8865.06 | 221.44 → 202.92 | 90 → 90 |

| Ruta · 2.000 animales | ms estable → actual | SQL estable → actual | bytes estable → actual |
|---|---:|---:|---:|
| `/dashboard` | 818.87 → 899.47 | 22 → 22 | 75446 → 75881 |
| `/fincas` | 25.76 → 29.94 | 3 → 3 | 116521 → 118100 |
| `/animales` | 68.43 → 47.68 | 8 → 8 | 342176 → 353161 |
| `/animales/1` | 36.39 → 27.03 | 11 → 12 | 43078 → 47196 |
| `/potreros` | 25.7 → 24.22 | 10 → 10 | 95851 → 96286 |
| `/salud` | 42.91 → 43.29 | 11 → 11 | 46179 → 46614 |
| `/produccion` | 264.63 → 276.94 | 21 → 21 | 483396 → 483831 |
| `/finanzas` | 67.71 → 69.11 | 17 → 17 | 65935 → 66400 |
| `/alertas` | 655.32 → 887.04 | 12 → 13 | 302624 → 303059 |
| `/reportes` | 118.55 → 179.33 | 8 → 8 | 267150 → 267585 |
| `/perfil` | 12.4 → 25.81 | 3 → 7 | 50215 → 59851 |
| `/api/buscar?q=PERF-A-1&module=animales` | 53.1 → 46.3 | 7 → 7 | 7240 → 7240 |
| `/calendario` | 593.67 → 698.04 | 13 → 14 | 774488 → 774923 |
| `/reproduccion` | 292.93 → 280.44 | 7 → 7 | 533628 → 534063 |

Ante dispersión del Dashboard e incrementos iniciales en Alertas/Reportes/Calendario se repitieron **solo esas rutas y Perfil**, con cinco muestras y orden invertido. No se modificó código para perseguir cifras.

| Ronda | Ruta | mediana ms estable → actual |
|---:|---|---:|
| 1 | `/dashboard` | 566.65 → 564.71 |
| 1 | `/alertas` | 663.86 → 673.76 |
| 1 | `/reportes` | 128.1 → 133.17 |
| 1 | `/perfil` | 13.21 → 18.77 |
| 1 | `/calendario` | 447.77 → 439.26 |
| 2 | `/dashboard` | 878.81 → 1105.15 |
| 2 | `/alertas` | 885.14 → 1148.03 |
| 2 | `/reportes` | 221.9 → 160.6 |
| 2 | `/perfil` | 20.6 → 24.03 |
| 2 | `/calendario` | 769.08 → 511.12 |

La primera repetición dio Dashboard 566,65 → 564,71 ms y Alertas 663,86 → 673,76 ms; la segunda volvió a variar ampliamente incluso en la estable. No hay evidencia suficiente para atribuir todos los cambios al código ni garantizar ausencia de regresiones de latencia. Perfil incorpora cuatro consultas autorizadas nuevas para vinculaciones/actividad; su incremento tiene contenido funcional nuevo. Se conservan los filtros de seguridad. Queda pendiente contrastar latencias en infraestructura controlada; no se extrapolan estas cifras a Render.

El catálogo de 2.000 animales usa 31 partes en ambas versiones: 5.263.053 → 5.311.053 bytes JSON/base64 (+48.000; +0,91%, metadatos de foto). La primera página mantiene 67 consultas y el delta ocioso 14. Tiempo total observado 9.766,44 → 8.865,06 ms, sin afirmar que ese -9,23% sea una optimización causal. No se redujeron historiales ni se precargaron originales de fotos.

### Navegación móvil emulada y memoria

Se reutilizó `stability_flow.py` con dos contextos nuevos, 390 px, CPU ×4, latencia 150 ms y 1 MiB/s de descarga, 256 KiB/s de subida después de preparar. Seis navegaciones online y tres offline por versión; misma base de 2.000 animales. Preparación antes del throttle: una observación por versión, no medianas. Servicios externos bloqueados; no equivale a móvil físico ni a prueba de mapas online.

| Medida | Estable | Actual |
|---|---:|---:|
| Preparación inicial ms | 61254.37 | 58289.37 |
| Almacenamiento estimado bytes | 10743268 | 10852544 |
| Bóveda cifrada bytes | 6239713 | 6302725 |
| Online `/dashboard`, main visible ms | 2149.11 | 2647.32 |
| Online `/animales`, main visible ms | 1364.14 | 1762.05 |
| Online `/animales/1`, main visible ms | 1226.27 | 1726.02 |
| Online `/produccion`, main visible ms | 2430.86 | 2614.2 |
| Online `/perfil`, main visible ms | 1290.19 | 1654.82 |
| Online `/dashboard`, main visible ms | 5913.62 | 2161.37 |
| Offline `/animales`, listo/renderizado ms | 1948.11 | 1529.39 |
| Offline `/animales/1`, listo/renderizado ms | 1294.94 | 1357.54 |
| Offline `/dashboard`, listo/renderizado ms | 1882.67 | 2015.55 |

Los tiempos incluyen navegación real y tareas auxiliares, no solo backend. Las muestras online varían y no son percentiles. `transferSize` devolvió cero al intervenir el SW: **no significa transferencia nula**; se mantienen solicitudes y tamaños del catálogo como evidencia independiente. `performance.memory` fue cuantizado (42,1 frente a 139 MB), por lo que se investigó con CDP en el mismo perfil ficticio de actualización ya existente, sin repetir el recorrido completo. GC explícito se usa solo para diagnóstico de retención; no se agregó a BoviSoft ni a tiempos UX.

| Ruta | Heap retenido CDP bytes estable → actual (mediana 3 GC) |
|---|---:|
| `/dashboard` | 14936768 → 15053280 |
| `/animales` | 14294520 → 14169604 |
| `/dashboard` | 15116048 → 15018132 |

Los resultados precisos reemplazan la interpretación del contador cuantizado, no demuestran ausencia de cualquier fuga bajo uso prolongado.

| Recurso compilado | Bytes estable → actual | gzip bytes estable → actual |
|---|---:|---:|
| js | 229963 → 266682 | 76718 → 87894 |
| css | 127601 → 130731 | 20453 → 20895 |

Los compilados siguen excluidos de Git. No se instalaron dependencias nuevas. No se midieron PDF masivos, 10.000 registros por módulo, muchas fotografías, consumo energético ni dispositivos reales.
<!-- collaborative-measurements:end -->

## Cierre técnico local · fases 10 y 11

**Concurrencia nueva, PostgreSQL real:** `CollaborativeConcurrencyTest`, grupos 2/19 y 1/16. Dos procesos arrancan con la barrera existente: aceptación única de invitación y concesión/auditoría únicas; carrera restaurar/purgar con un solo resultado y relaciones/ocupación coherentes; reenvío simultáneo de una escritura veterinaria con un solo recibo, incremento de versión y actor autenticado en auditoría. Tras revocar se deniega incluso el recibo anterior sin devolver el registro. No es concurrencia simulada con dos llamadas secuenciales. Se reutiliza `production-sync-worker.php`; no hay nuevo consumidor en producción.

El primer fixture de concurrencia omitía área y el `DatabaseMigrations` del ejecutor intentó revertir una migración histórica que vuelve ese campo obligatorio. Se fijó área ficticia 10 en el fixture y se repitieron solo esos dos casos; no se alteró ninguna migración histórica ni dato habitual. Este resultado refuerza que un rollback global del esquema **no es** el procedimiento de reversión de despliegue.

**Actualización de base:** la base desechable se creó con el checkout estable, 100 animales y proporciones de Salud, Producción, Finanzas, Calendario y Reproducción; se agregaron avatar y preferencias ficticios. Las cinco migraciones colaborativas se aplicaron incrementalmente. Huellas de todas las columnas originales/filas de 13 tablas y bytes de foto idénticos; IDs preservados, rol anterior propietario y correo sin verificar conservado, sin falsearlo. El primer ejecutor reinicializaba el disco de prueba al incluir otro bootstrap; se sustituyó solo ese seed por escritura directa al disco temporal, sin tocar la solución de almacenamiento de la aplicación.

**Actualización del cliente:** perfil Chromium persistente real preparado con el bundle estable sobre PostgreSQL, edición nativa offline y cierre completo; reapertura offline con el servidor nuevo, mismo wire, operación, cuenta y generación; reconexión, confirmación y nueva carga del bundle actual sin borrar IndexedDB. No se fabricó una cola JSON de prueba. Las fotos binarias de la versión colaborativa se verificaron separadamente en reapertura/revocación y las fotos originales en la actualización de esquema.

El último cambio de retiro por registro se comprobó también repitiendo **solo** `BOVISOFT_INTEGRATION_STAGE=trash`: deshacer, eliminación, retiro del catálogo veterinario y restauración con foto, sin errores JS. Los escenarios de UI veterinaria usan SQLite ficticia; integridad, migraciones y concurrencia se comprobaron en PostgreSQL/MariaDB. La actualización y el benchmark de navegación sí usan PostgreSQL. No confundir ambas evidencias.

### Archivos de esta continuación

- Cliente compartido: `resources/js/workspace.js`, `offline-guard.js`, `animal-photos.js`, `sync/collaboration.js`, `sync/access-fence.js`, `sync/form-drafts.js`; `public/workspace-store.js`.
- Sesión/configuración y formularios: `OfflineReadController.php`, `config/offline.php`, `.env.example`, `resources/views/fincas/animales/{create,edit}.blade.php`.
- Pruebas: `WorkspaceSyncPhaseFourTest`, `CollaborativeOperationsTest`, `CollaborativeConcurrencyTest`, dos archivos Node, fixture/ejecutor colaborativo, helpers y escenarios Chromium de colaboración, revocación, imágenes en vuelo, integración, actualización y memoria. El ejecutor `stability_flow.py` se reutilizó para comparación móvil.
- Mediciones: loader/fixture/medidor/servidor `stability-*` existentes ampliados con el checkout estable; `collaborative-{run,recheck,report}.py`, `collaborative-{sync,upgrade,browser-identity}.php`, `run-collaborative-upgrade.ps1`; informe JSON enlazado arriba.
- Sin nuevas migraciones en esta continuación; se validaron las cinco ya versionadas. Compilados, bases, claves, perfiles de navegador, registros, fotos ficticias y .env habitual no se publican.

### Política operativa offline

El dispositivo completamente desconectado no puede conocer una revocación nueva. Al recuperar comunicación se comprueban sesión y manifiesto **antes de enviar**. Se bloquean vistas/lectores y se retiran variantes descargadas fuera de alcance; borradores, fuentes de fotos y wires pendientes revocados quedan cifrados, sin enviarse ni mostrarse como datos vigentes. Recuperar asignación no los envía automáticamente: exige recuperar/revisar explícitamente y mantiene versiones, de modo que un cambio remoto produce conflicto. Perfil propio y otras fincas autorizadas se conservan.

La barrera local no contiene datos ni claves, requiere confirmación exacta de revisión/generación/nonce y coordina pestañas. Una cuota que impida el commit grande no libera la copia antigua. Si no se puede guardar un borrador, no se anuncia guardado; cerrar sesión pide decidir sobre ese borrador sin guardar, conservando los registros ya persistidos. No se puede prometer persistencia ante daño del disco, borrado manual/expulsión del almacenamiento por el navegador ni revocación forense de bytes que un destinatario ya conoció. No se añadió caducidad offline ni contraseña local.

Administración, invitaciones, auditoría/reversión administrativa, restauración/purga y seguridad de cuenta requieren servidor y permisos. Las eliminaciones ordinarias solo pasan a papelera. Los archivos antiguos del animal siguen disponibles hasta la purga explícita y revisada; la limpieza posterior tiene una tarea durable reintentable. La app no promete descargas de mapas/teselas ni servicios externos sin conexión. Push no se activó.

### Migraciones y requisitos antes de desplegar

1. En un entorno aislado con copia privada y verificable del esquema/datos y del bucket, comprobar `migrate:status`. Migraciones incrementales requeridas: `2026_12_10_000001_add_farm_collaboration`, `2026_12_10_120000_create_farm_invitations`, `2026_12_10_130000_create_farm_audit_events`, `2026_12_10_140000_create_farm_trash_reviews`, `2026_12_11_000001_create_animal_photos`. No usar fresh/refresh/wipe sobre información existente.
2. Mantener `APP_KEY`, IDs, recibos, roles, credenciales y objetos privados existentes. La conexión Laravel debe tener los privilegios backend previstos; las tablas nuevas mantienen RLS y revocación de acceso público en PostgreSQL. No dar esa conexión ni claves Storage al cliente.
3. Construir dependencias/recursos con los locks actuales, instalar las extensiones PHP GD (JPEG/WebP) y EXIF y disponer de almacenamiento privado persistente. Reutilizar la configuración de `docs/storage-persistence.md`: `USER_FILES_DRIVER`, `USER_FILES_LOCAL_PERSISTENT` o `SUPABASE_STORAGE_URL`, `SUPABASE_STORAGE_SERVICE_KEY`, `SUPABASE_STORAGE_BUCKET`, exclusivamente backend. Bucket privado. Validar escritura/lectura/reintento y pérdida del disco efímero en staging; HTTP remoto se simuló aquí, no se accedió a Supabase.
4. Aplicar migraciones antes de habilitar consumidores nuevos. Publicar servidor y bundles compatibles juntos; conservar recursos de la copia offline anterior mientras haya clientes activos. Rehacer cachés de configuración/rutas/vistas con el mecanismo existente. Mantener inicialmente `OFFLINE_COLLABORATIVE_CLIENT=false`; propietario conserva su funcionamiento. Tras validar staging, con `OFFLINE_WORKSPACE_ENABLED=true` se puede habilitar `OFFLINE_COLLABORATIVE_CLIENT=true`, sin botón para el productor. No se realizó esa activación externa en esta sesión.
5. Verificar SMTP/remitente/URLs firmadas con un destinatario de pruebas autorizado. Correo real y OAuth externo no se probaron ni modificaron. Programar de forma protegida el scheduler existente para `bovi:animal-photos-cleanup --limit=20` (entrada cada diez minutos), evitando ejecuciones solapadas. La cola de limpieza permanece aunque Storage falle; no activar notificaciones push como efecto de este despliegue.
6. En staging repetir revocación con dos cuentas, actualización con pendientes, 419, permisos privados, restauración y confirmación única. Comprobar cámara/PWA instalada en Android/iOS, Safari/Firefox, almacenamiento real, redes inestables y muchas fotografías. Validado aquí: Chromium emulado, hasta 2.000 animales, cuota inyectada y transporte privado simulado; no validaciones físicas. Se conserva el límite técnico preexistente de descarga de 10.000 registros por módulo: excederlo no declara una copia completa y preserva la anterior; no se comprobó ese volumen ni se ofrece capacidad ilimitada.

### Docker: instrucciones pendientes en un entorno aislado

Docker no está instalado (`docker` no encontrado); **no se compiló ni ejecutó la imagen** ni se instalaron herramientas. Desde un checkout aislado, sin .env/secretos de producción:

```sh
docker build --progress=plain --target runtime -t bovisoft-collaborative:local .
docker run --rm --network none --entrypoint php bovisoft-collaborative:local -r 'foreach (["pdo_pgsql","pdo_mysql","gd","exif"] as $e) { if (!extension_loaded($e)) { exit(1); } } if (!gd_info()["WebP Support"] || !is_file("public/build/manifest.json")) { exit(2); } echo "Extensiones y build correctos\n";'
```

El segundo comando reemplaza el entrypoint y no conecta a una base. Para una prueba HTTP posterior, usar únicamente una red y PostgreSQL desechables y almacenamiento de prueba: el entrypoint normal ejecuta migraciones. No arrancar la imagen con variables/URLs de producción. Revisar arranque, rutas cacheadas, carga de fotos y actualización SW en ese entorno antes del despliegue.

### Reversión segura de un despliegue futuro

- Si solo falla el cliente nuevo, desactivar el gate veterinario en servidor, conservar la autorización colaborativa y volver a una **compilación colaborativa compatible**. El gate bloquea el cliente online al revalidar, no puede alcanzar dispositivos desconectados. No revertir a una versión anterior a roles/permisos mientras existan veterinarios.
- Si hay riesgo de integridad, suspender escrituras del servidor durante la intervención mediante mantenimiento controlado; preservar operaciones locales pendientes. No borrar IndexedDB, caches completas necesarias, fotografías, conflictos, cuarentena, recibos ni auditorías; no rotar APP_KEY para hacer funcionar una copia.
- Mantener el esquema aditivo y sus datos al revertir código. No ejecutar `migrate:rollback` global ni eliminar tablas/columnas; el down histórico de área puede fallar con nulos y las migraciones nuevas contienen información colaborativa irremplazable. Preferir corrección hacia adelante sobre una versión segura del mismo contrato.
- No restaurar una copia antigua de base o bucket sobre escrituras posteriores: reconciliar primero diarios, recibos y objetos, en una copia aislada y con un plan de recuperación específico. Las purgas explícitas ya efectuadas solo podrán recuperarse desde respaldos autorizados; no presentarlas como borrados ordinarios reversibles.

### Reproducción y siguientes verificaciones

`tests/run-pilot.php pgsql <filtro>` y `mysql <filtro>` crean/eliminan solo bases desechables. Selección integral ejecutada: AccountRole, FarmCollaboration, FarmInvitations, FarmAudit, FarmTrash, AnimalPhotos, CollaborativeOperations, CollaborativeProfile, WorkspaceSync, PersistentPhotos, WorkspaceSyncPhaseFour y AccountSecurity; las correcciones se repitieron focalizadamente como se indica arriba. Concurrencia nueva: `CollaborativeConcurrencyTest` en PostgreSQL. No volver a ejecutar todo por cambios únicamente documentales.

Chromium: contraseña ficticia temporal mediante `BOVISOFT_BROWSER_TEST_PASSWORD`, `BOVISOFT_COLLABORATIVE_FIXTURE=1` y `tests/run-collaborative-browser.ps1 -Scenario collaborative|revocation|inflight|integrated` (elegir un valor, no ejecutar el texto con barras como un pipeline). `BOVISOFT_INTEGRATION_STAGE=recovery|accounts|trash` segmenta el último. El ejecutor posee y detiene su servidor loopback 8112; no se conecta a la app habitual.

Benchmarks: `collaborative-run.py` es la ejecución inicial progresiva sobre un registro PostgreSQL desechable; no reduce ni reconstruye un conjunto existente. `collaborative-recheck.py` reutiliza el conjunto de 2.000 y repite únicamente las rutas justificadas. `run-collaborative-upgrade.ps1` reutiliza el loader/servidor y checkout estable; modos `upgrade`, `flow` y `memory`, con `-Only stable|current` para reanudar un bloque. `collaborative-report.py` solo consolida evidencia, no ejecuta pruebas. La comparación de heap reutiliza exclusivamente el perfil ficticio de actualización con su comprobante, nunca perfiles personales.

**Estado final local:** implementación de fases 0–9 consolidada; validaciones disponibles de fase 10 ejecutadas y documentación de fase 11 publicada incrementalmente. Sin incidencia reproducida de pérdida/mezcla de datos o 419 en los recorridos ejecutados; no equivale a garantía para plataformas no probadas. La dispersión de latencias exige contraste controlado en staging antes de prometer rendimiento en producción. Pendientes externos: Docker, servicios reales de correo/Storage/OAuth, cámaras/PWA/dispositivos, otros navegadores y capacidad/retención a gran escala. No se inició una fase nueva ni se activó push, realizó merge o despliegue o accedió a producción.
