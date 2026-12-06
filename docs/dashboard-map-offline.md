# Ubicaciones de fincas sin conexión

El Dashboard conserva su mapa habitual. Leaflet **1.9.4**, sus estilos e imágenes originales se incluyen en el manifiesto estático existente y en su preparación automática. El marcador rojo se dibuja con SVG estático integrado en la interfaz: no solicita una imagen al reconstruirse sin conexión. No se agregan paquetes, colas ni almacenes de datos.

## Comportamiento

- Online: arranca con las fincas autorizadas del controlador; no necesita una consulta AJAX adicional al mapa. Conserva nombre, código, área, dirección y enlace a la ficha.
- Offline: utiliza la proyección autorizada de Workspace, incluyendo coordenadas pendientes. Reconstruye marcadores después de recargar y navegar por las rutas habituales. Conserva zoom, desplazamiento y fichas; ajusta las fichas al cambiar el tamaño del contenedor.
- Mantiene el criterio previo de mostrar **fincas activas con coordenadas válidas**. Informa cuántas no tienen ubicación y cuántas están inactivas. Acepta coordenadas cero y rechaza valores vacíos, no numéricos o fuera de rango. No muestra «Agrega tu primera finca» si existen fincas sin coordenadas.
- Calles/terreno: únicamente online, con atribución de OpenStreetMap. No descarga regiones, imágenes del mapa ni teselas para uso offline. Si falla el proveedor, retira esa capa y conserva los puntos sobre un fondo neutro con aviso. Reintenta el fondo al reconectar o recuperar el foco tras un fallo, sin bucles automáticos.
- Seguridad: las coordenadas siguen en la bóveda de su cuenta, no en Cache API. Los nombres y demás datos se construyen con `textContent`. Los mapas se destruyen al reemplazar vistas, bloquear el acceso o cambiar la cuenta, también en otras pestañas.

## Verificación local

- `tests/browser/dashboard_map.py`, Chromium y MariaDB desechable: proveedor externo bloqueado; marcadores y fichas; archivos en caché; recarga offline; edición desde el formulario normal; actualización del punto; reconexión/sincronización; pantalla de 390 px y ficha contenida; logout en dos pestañas; aislamiento al entrar con otra cuenta. Correcto, sin errores JavaScript. No se contactó el servicio de teselas.
- `node tests/browser/map-locations.mjs`: coordenadas cero, límites, vacías, fincas inactivas y eliminadas. Correcto.
- `tests/browser/dashboard_map_transition.py`: regresión específica de F12, caché HTTP deshabilitada, pantalla estrecha, imágenes de marcadores bloqueadas y reconstrucción offline. Antes falló porque el pin dependía de una imagen inaccesible; con SVG integrado pasó, incluyendo apertura de la ficha y cambio de cuenta. Al desconectar o cambiar el tamaño offline se recupera el encuadre si todas las ubicaciones quedaron fuera de vista. Esta reproducción confirma esa causa posible; no inspeccionó el estado privado del navegador del usuario.
- Compilación Vite, sintaxis PHP y `git diff --check`: correctos.
- La regresión específica del mapa (`dashboard_map_transition.py`) también pasó en Firefox: reconstrucción offline, imágenes bloqueadas, pantalla estrecha, ficha y aislamiento. Es una prueba del componente, no una validación completa del Service Worker en Firefox. La emulación no sustituye dispositivos físicos; Safari sigue pendiente.
- La búsqueda y el manifiesto se validaron posteriormente en PostgreSQL 17.11. La evidencia del recorrido completo de coordenadas descrito arriba corresponde a MariaDB; no se ejecutaron migraciones ni operaciones en producción.

Leaflet se conserva con su licencia original en `public/vendor/leaflet/LICENSE`. SHA-256 en base64 de los archivos descargados:

| Archivo | SHA-256 |
|---|---|
| leaflet.js | `20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=` |
| leaflet.css | `p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=` |

Prueba manual: abrir el Dashboard con Internet y permitir su preparación automática. Desconectar con DevTools, recargar, seleccionar un marcador y abrir «Ver finca». Volver al Dashboard tras corregir coordenadas offline debe mostrar la posición nueva; reconectar mantiene la sincronización existente. El fondo geográfico se recuperará cuando el proveedor vuelva a responder.
