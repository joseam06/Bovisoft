# Calendario ganadero — fase 2

Las rutas `/calendario` conservan el layout habitual. Mes, semana, día y agenda muestran actividades propias y proyecciones de Salud (aplicación, próxima aplicación y carencia), Producción, movimientos financieros registrados y rotaciones calculadas desde los campos existentes. Los eventos derivados abren su registro de origen: no se copian ni duplican. No se inventan compromisos financieros o movimientos programados que el sistema anterior no registraba.

## Escritura y sincronización

`ActividadService` valida propietario y relaciones con finca, animal y potrero. Todas las escrituras pasan por WorkspaceRecords, WorkspaceJournal y el mismo protocolo de UUID, versiones, recibos y transacciones que los otros módulos. Una finca es obligatoria; animal y potrero son opcionales. La eliminación de entidades con actividades relacionadas se rechaza hasta desvincularlas. Las asociaciones históricas se conservan; reprogramarlas requiere relaciones vigentes y autorizadas.

Las recurrencias diaria, semanal y mensual tienen fecha final. El día mensual se ajusta al último día disponible (31 de enero → 28/29 de febrero → 31 de marzo). Completar/cancelar una ocurrencia conserva la serie; editar/eliminar la serie requiere su versión vigente. Se guarda zona IANA y se rechazan horas inexistentes por cambio horario. Las consultas tienen un máximo de 366 días por recorrido, sin eliminar ni limitar la conservación del historial.

El esquema descargable 5 incorpora `actividades`. Pestañas anteriores sin cabecera de capacidad continúan con el contrato 4 y sus pendientes. Una instalación sin la nueva migración conserva el catálogo anterior. El navegador reutiliza las vistas Blade, la bóveda, cola, coordinación entre pestañas y sincronización existentes; nunca crea una segunda cola. La búsqueda global incorpora actividades y accesos al calendario.

Los minutos de anticipación quedan almacenados para la fase de Web Push; esta fase no afirma entregar notificaciones fuera del navegador.

## Instalación y evidencia local

Migración incremental: `2026_12_06_000001_create_actividades_table.php`; ejecutar `php artisan migrate` en el entorno local elegido antes de usar las nuevas rutas. No se han ejecutado migraciones de producción ni se ha modificado la base habitual durante las pruebas.

- MariaDB 10.4.28 y PostgreSQL 17.11, bases desechables: CalendarTest + GlobalSearchTest, **3 pruebas, 79 aserciones por motor**. Autorización, manipulación de referencias, recurrencias, versión obsoleta, horario DST inválido, fuentes derivadas, idempotencia y compatibilidad del contrato anterior.
- Node: `tests/browser/calendar-records.mjs`, recurrencias, año bisiesto, excepciones, filtros y borrados proyectados.
- Chromium: `tests/browser/calendar.py`, creación online, edición de una ocurrencia offline, recarga a 390 px y sincronización automática. Emulación, no dispositivo físico.

La instalación PWA y la entrega real de futuros avisos dependen de las capacidades del navegador y de conexión. Los cálculos de calendario no ejecutan tratamientos, movimientos ni pagos por sí mismos.
