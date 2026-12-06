# Búsqueda global

Buscador compartido del encabezado, disponible en escritorio y móvil. Reutiliza los registros autorizados del servidor y la proyección local de Workspace; no crea otra base ni otra cola.

## Cobertura

- Fincas: nombre, código y ubicación escrita.
- Animales: nombre, código, número, raza y tipo.
- Potreros: nombre, código, pasto y estado.
- Producción: código, turno, calidad y fecha ISO (`AAAA-MM-DD`).
- Salud: código, tipo, producto, diagnóstico, enfermedad y fecha.
- Ingresos/egresos: código, tipo/categoría, descripción y fecha; ingresos también comprador.
- Relaciones: nombre/código de finca y animal autorizado cuando corresponde.
- Accesos a listados, formularios de creación, Alertas, Reportes y Mi perfil. No indexa el contenido de PDF ni cada alerta calculada.

Al escribir aparecen hasta ocho opciones con información breve. Las flechas y Enter permiten seleccionar; Enter sin selección o «Ver todos los resultados» abre filtros por módulo/finca y paginación. Los registros abren su ruta habitual con un aviso y resaltado que se puede quitar.

## Datos y seguridad

Online sin pendientes consulta `/api/buscar` (20 registros por página, respuesta privada `no-store`, límite de frecuencia). Aplica autorización de cuenta/finca antes de buscar y antes de serializar. Solo devuelve campos de vista previa y referencias autorizadas; los comodines SQL se interpretan literalmente.

Offline, o si quedan operaciones pendientes, busca en los datos proyectados del dispositivo: incluye altas/ediciones y excluye eliminaciones pendientes. La etiqueta informa la fuente; los resultados locales pueden cubrir menos datos que el servidor. No se descargan datos adicionales mediante la búsqueda ni se guarda historial de consultas. Mantiene las bóvedas, UUID, borradores y sincronización existentes. Al bloquear o cambiar la cuenta se vacía el buscador; se comprueba de nuevo la identidad antes de mostrar una respuesta y navegar.

No hay búsqueda de texto libre dentro de adjuntos, mapas o servicios externos. Las consultas usan normalización de acentos españoles y coincidencias parciales; no incorporan búsqueda semántica. Grandes volúmenes podrían justificar índices específicos después de medirlos.

## Verificación focalizada

- `php tests/run-pilot.php mysql GlobalSearchTest` y el mismo filtro con `pgsql`: MariaDB 10.4.28 y PostgreSQL 17.11 desechables, **1 prueba/42 aserciones en cada motor**. Autorización, referencias manipuladas, paginación, acentos y fechas válidas/inválidas.
- `node tests/browser/search-records.mjs`: contrato local, relaciones, eliminaciones, filtros, UUID y pendientes.
- `tests/browser/global_search.py`: Chromium con datos ficticios y servidor de pruebas aislado; vistas previas, teclado, destino resaltado, paginación, edición/búsqueda offline, recarga móvil y cambio de cuenta.
- `tests/browser/search_interactions.py`: comprobación adicional correcta en Chromium del componente real, sin base de datos: flechas arriba/abajo, cierre con Escape y devolución del foco, selección, descarte de respuestas obsoletas y bloqueo de cuenta durante una búsqueda. Se deshabilita la paginación mientras se procesa una consulta.
- `npm run build`: compilación local. Los recursos compilados conservan las exclusiones Git existentes.

PostgreSQL quedó verificado localmente el 6 de diciembre de 2026, sin conexión a producción. Se corrigió la normalización explícita de mayúsculas acentuadas para funcionar también con colación `C`, y se exige una fecha de calendario válida antes de utilizar comparaciones SQL de fecha. Una fecha inválida se sigue buscando como texto, sin enviarla como parámetro de tipo fecha. La emulación a 390 px no equivale a una prueba en un teléfono físico.

Para comprobarlo manualmente, iniciar sesión en la web local habitual, buscar un nombre/código propio, abrir una opción y comprobar el aviso. Pulsar Enter sin selección para filtrar. Tras guardar los datos offline, desconectar con DevTools, editar un animal y buscar su nombre nuevo; recargar y repetir. Cerrar sesión y usar otra cuenta debe mostrar únicamente los resultados de esa cuenta.

Las comprobaciones del componente compartido (`search_interactions.py`) pasaron en Chromium y Firefox. Firefox requirió ejecutar la herramienta fuera del entorno restringido porque su proceso se cerraba antes de abrir una página; no se modificó la seguridad de BoviSoft. No equivalen a verificar toda la aplicación ni sus Service Workers en Firefox. Los dispositivos físicos y Safari siguen pendientes. El acceso real con Google fue confirmado por el usuario tras autorizar la URI local, sin cambios adicionales en autenticación.

El recorrido real con 2.000 animales y PostgreSQL pasó completo en Chromium. En Firefox funcionaron la búsqueda y la edición offline, pero la recarga simulada falló con `NS_ERROR_OFFLINE`; el mismo error apareció con un Service Worker mínimo ajeno a BoviSoft. Se conserva como pendiente la comprobación manual de esa recarga; no se declara validado el recorrido completo de Firefox.
