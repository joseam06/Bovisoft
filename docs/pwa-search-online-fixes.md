# Correcciones de PWA, búsqueda y escrituras online

Rama independiente `fix/pwa-search-online-sync`, basada en `origin/main` (`0a19701`). Worktree separado: no incluye Calendario, Reproducción, Web Push ni Dashboard avanzado. No se modifica el entorno habitual ni producción.

## 1. Identidad PWA

Los cinco PNG se regeneran directamente de `public/images/logored.png` (1024×1024), conservando alfa y colores, con Lanczos y recorte exclusivo del margen transparente. Los iconos normales tienen transparencia real; maskable y Apple usan blanco opaco. La silueta maskable queda dentro del círculo seguro de diámetro 80%. La fuente y los favicons SEO permanecen intactos.

`background_color` cambia a blanco; identidad `/`, inicio, alcance, colores corporativos y metadatos se conservan. El mismo SW consulta iconos y manifest por red cuando está disponible; conserva la copia completa anterior para offline. El manifiesto de preparación ya calcula las huellas de estos archivos y produce una nueva versión sin borrar versiones anteriores, IndexedDB, sesiones ni pendientes. No hay recarga automática de formularios ni pantalla artificial de espera.

Generación: `python tests/tools/build_pwa_icons.py`. Validación: `python tests/tools/check_pwa_icons.py`. Vista previa: `docs/images/pwa-icons-preview.png`.

El sistema operativo controla cuándo actualiza el icono y la apertura de una PWA instalada. Si exige reinstalación, primero sincronizar todos los pendientes; no desinstalar con cambios sin confirmar. La apertura final e instalación física deben validarse en los dispositivos del usuario.
