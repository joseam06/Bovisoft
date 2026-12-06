# Plataforma inteligente — Fases 0 y 1

## Punto de partida

- Landing: `4131428`, `feat: mejorar diseño y experiencia de la landing page`.
- Búsqueda: `92a23a4`, `feat: implementar búsqueda global en BoviSoft`.
- Rama nueva: `feature/bovisoft-smart-platform`. Se conservaron fuera de esos commits los cambios de mapas, tarjetas, optimización previa y pruebas de seguridad pendientes. No hubo push, fusión ni despliegue.

## PWA

- `/manifest.webmanifest`, identidad estable `/`, alcance `/`, inicio `/dashboard?source=pwa`, idioma español y apertura standalone.
- Iconos 192/512 normales y maskable, más Apple 180, derivados del logo existente mediante `tests/tools/build_pwa_icons.py`; los originales se conservan. La variante maskable mantiene el logo en la zona segura central.
- Instalación opcional desde la landing y el menú de cuenta, solo cuando el navegador ofrece el diálogo nativo o existen instrucciones de plataforma. El permiso/diálogo se abre tras una pulsación; no se solicita permiso de notificaciones.
- Instrucciones para Agregar a inicio en Safari de iOS y Añadir al Dock en Safari compatible de macOS. Instalación detectada en standalone o mediante eventos nativos; no se inventa una detección universal entre Safari normal, otras aplicaciones instaladas y desinstalaciones del sistema.
- Un solo Service Worker, `/sw.js`, alcance raíz. Se amplía exclusivamente la lista pública de recursos con el manifiesto e iconos. No se almacenan páginas autenticadas indiscriminadamente ni se elimina IndexedDB, bóvedas o colas.
- Aviso discreto tras una actualización del worker: recarga explícita, bloqueada si hay formularios modificados o escritura/preparación offline activa. No hay recargas automáticas nuevas. La huella de vistas incluye componentes para detectar cambios solo en Blade.

## Comprobaciones

- `PwaTest`: manifiesto, iconos reales, metadatos de acceso, shell sin CSRF y lista pública de caché.
- `tests/browser/pwa.py`: Chromium, manifiesto real sin errores de instalabilidad y una única inscripción del worker raíz. Interacciones probadas con eventos de navegador controlados: no equivalen a una instalación nativa en un teléfono. Ayuda iOS a 390 px, modo standalone y bloqueo de actualización con borrador correctos.
- Se comprueba la regresión del recorrido existente de búsqueda/edición pendiente, recarga offline y cierre/cambio de cuenta mediante `global_search.py` con base MariaDB desechable.
- Los resultados definitivos y el commit de esta fase se comunican al cerrar su verificación. No se ejecutan suites completas.

## Entorno real

No requiere migraciones ni variables de entorno nuevas. Requiere HTTPS (localhost es válido para desarrollo), servir archivos `.webmanifest` como JSON de manifiesto y permitir `/sw.js` con alcance raíz. Render, DNS y producción no se modificaron.

Android/escritorio compatibles usan la oferta nativa del navegador; iOS depende de Agregar a inicio. El sistema decide apertura de enlaces, instalación y asociación de URLs: no se promete capturar todos los enlaces externos. La autenticación inicial, Google, correos y mapas de fondo siguen necesitando Internet. No incluye aún Push; corresponde a la fase 4.

La instalación física en Android/iOS/escritorio, el icono en el sistema, la apertura real standalone y las actualizaciones entre instalaciones deben validarse en esos dispositivos. No se declaran pruebas físicas realizadas.

Referencias: [instalabilidad MDN](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Guides/Making_PWAs_installable), [WebKit: Home Screen apps](https://webkit.org/blog/13878/web-push-for-web-apps-on-ios-and-ipados/).
