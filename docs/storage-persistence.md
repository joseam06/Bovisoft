# Fotografías: persistencia, recuperación y despliegue

## Evidencia y alcance

`ProfileController` guardaba datos base64 en `Storage::disk('public')`, independientemente de `FILESYSTEM_DISK`; borraba la foto anterior antes de comprobar la escritura y usaba extensión JPG sin verificar los bytes. `public` apunta a `storage/app/public`; Jetstream también apuntaba a ese disco. `User::foto_url` concatenaba `/storage/` y el entrypoint solo creaba el enlace simbólico. Docker no define un volumen persistente ni una copia externa de los archivos. Un enlace no hace persistente el contenido.

Esta implementación explica y permite reproducir la pérdida de disponibilidad al sustituir el almacenamiento local de una instancia. No se inspeccionó el contenedor, PostgreSQL ni la respuesta de la foto concreta de producción: no se afirma si ese archivo desapareció, si quedó una referencia errónea o si hubo un 404 distinto. En las carpetas locales `storage/app/public/profile_photos` y `profile-photos` del repositorio habitual y del worktree no se encontraron originales. No se accedió a respaldos privados ni se borraron referencias. Una foto ausente puede recuperarse solo si existe una copia o una fuente externa autorizada.

La búsqueda focalizada de escrituras en `app/` encontró únicamente las cargas de perfil (ruta personalizada y acción Fortify/Jetstream). No existen cargas de fotos de animales o documentos que deban inventarse. Los PNG oficiales son estáticos; los PDF se generan bajo demanda y no son originales personales persistidos. Las fotos Google siguen siendo URLs externas; no se descargan desde el servidor ni se eliminan en Google. `foto_url` y `profile_photo_url` utilizan una referencia coherente.

## Solución

`ProfilePhotos` centraliza ambas entradas existentes: valida bytes reales, tamaño máximo de 5 MB, dimensiones hasta 4096 por lado y 4 millones de píxeles; recodifica a JPEG, eliminando metadatos/contenido añadido. Los archivos reciben claves UUID por propietario. En producción se rechazan nuevas cargas al disco local si no se declara explícitamente que es persistente.

Supabase: bucket **privado**, acceso exclusivamente desde Laravel mediante REST con secreto de backend. El navegador solo recibe `/perfil/foto?v=<huella>`, autenticado para la cuenta activa, con `no-store, private`, MIME comprobado y `nosniff`. No recibe claves Supabase, tokens, URLs firmadas ni identificadores manipulables de otros propietarios. La bóveda offline existente puede conservar la imagen autorizada; no se cambia su propietario ni IndexedDB.

Antes de cambiar `profile_photo_path` se descarga la nueva copia y se compara SHA-256. Una transacción con bloqueo de usuario y comparación de referencia rechaza reemplazos concurrentes obsoletos. La imagen anterior se limpia únicamente después del commit; si falla el almacenamiento o la comprobación, se conserva la referencia anterior. Una limpieza fallida se registra con ID y huella, sin secretos, para revisión; no hace desaparecer la foto nueva. Las referencias locales antiguas continúan siendo legibles mediante el endpoint autenticado.

## Configuración externa necesaria (no ejecutada)

1. Antes de sustituir el contenedor actual, exportar de forma privada los archivos que todavía existan en `storage/app/public/profile_photos` y `profile-photos`, junto con un respaldo de referencias/usuarios. Si el plan no permite shell, el propietario puede guardar su imagen desde su perfil actual; no asumir que un nuevo despliegue conserva esos archivos. No guardar el respaldo en Git ni `public/`.
2. Crear desde la consola de Supabase un bucket `bovisoft-private`, **Private**, con límite por archivo de 5 MB y MIME permitido `image/jpeg`. No se necesita Supabase Auth para los usuarios Laravel.
3. Revisar las políticas existentes. No conceder acceso a `anon`/`authenticated` para este bucket. Si existen políticas permisivas amplias, una política restrictiva adicional puede cerrar específicamente este bucket sin abrir los demás:

```sql
-- Ejecutar solo tras revisión/autorización en el proyecto elegido.
create policy bovisoft_private_server_only on storage.objects
as restrictive for all to anon, authenticated
using (bucket_id <> 'bovisoft-private')
with check (bucket_id <> 'bovisoft-private');
```

Una política permisiva con `false` por sí sola no anula otras permisivas. El secreto de servidor omite RLS: Laravel debe y sigue autorizando al propietario. No usar `auth.uid() = user_id` con identificadores numéricos Laravel. No conceder creación/listado/borrado de buckets a clientes públicos.

4. Variables de backend, sin prefijo `VITE`:

```dotenv
USER_FILES_DRIVER=supabase
USER_FILES_LOCAL_PERSISTENT=false
SUPABASE_STORAGE_URL=https://<proyecto>.supabase.co
SUPABASE_STORAGE_SERVICE_KEY=<secreto de servidor>
SUPABASE_STORAGE_BUCKET=bovisoft-private
```

Se admite la clave secreta moderna (`apikey`, sin tratarla como JWT) y la clave heredada `service_role` (`apikey` y Bearer). No cambiar APP_KEY, correo, autenticación ni variables existentes. En desarrollo, `USER_FILES_DRIVER=local` guarda en disco **privado**. Solo usar `USER_FILES_LOCAL_PERSISTENT=true` en producción cuando exista realmente un volumen persistente y un respaldo de ese volumen.

5. Con los originales recuperables presentes y los secretos configurados en el entorno autorizado, inventariar primero:

```text
php artisan bovi:photos-migrate
php artisan bovi:photos-migrate --user=123
php artisan bovi:photos-migrate --apply --user=123
php artisan bovi:photos-migrate --apply
```

El modo predeterminado no modifica referencias. `--apply` verifica la copia antes de sustituir cada referencia y **conserva los originales locales**. Faltantes, URLs externas y fallos no se sobrescriben. No ejecutar `--apply` indiscriminadamente sin el inventario y copia previos. Probar con una cuenta ficticia autorizada: cargar, leer desde otro dispositivo y recrear/reiniciar realmente el servicio. El envío real a Supabase queda pendiente de esa validación externa.

6. Conservar una copia independiente de los objetos además del respaldo PostgreSQL: los metadatos de Storage no sustituyen sus bytes. Registrar referencia/huella y resultado de migración sin publicar secretos. Solo retirar originales tras verificar las cuentas y el respaldo; este código no borra originales mediante el comando de migración. Las URLs heredadas bajo `/storage/` pueden seguir siendo públicas mientras subsistan esos originales: retirar/restringir esas copias al finalizar la migración, conservando el respaldo privado.

## Verificación local

### Caché privada de lectura (continuación de rendimiento)

Las consultas de páginas y metadatos solo generan la URL de la foto; no contactan Storage. El GET autenticado de la imagen puede reutilizar durante 60 segundos una copia **cifrada con Laravel Crypt** en la caché de archivos del servidor. La clave combina destino (URL y bucket), propietario y referencia inmutable; se valida primero la referencia del propietario. Solo se cachean imágenes válidas de hasta 1 MiB; las mayores siguen funcionando desde Storage sin reducción de calidad. Configuración interna: `user-files.read_cache_seconds` y `read_cache_max_bytes` (cero segundos deshabilita esta caché).

La copia es efímera, no reemplaza el bucket ni requiere respaldo. Caduca, se invalida al limpiar/reemplazar la referencia y un fallo de caché no impide leer la copia remota. La comprobación SHA-256 de una carga utiliza `fresh:true`: nunca acepta una copia cacheada como prueba de que Storage guardó el archivo. El endpoint conserva `no-store, private`; no se habilita caché HTTP de fotos ni Cache API. El acceso de otra cuenta no obtiene la imagen anterior.

`ProfilePhotoCacheTest` comprueba descargas evitadas, contenido cifrado, propiedad, vencimiento, cambio de bucket y lectura remota forzada: PostgreSQL, 1 prueba/14 aserciones. Las pruebas de persistencia existentes (2/32) también se repitieron al introducir la caché. Se usan respuestas HTTP ficticias; no se afirma una latencia real de Supabase ni se accede al bucket de producción.

PostgreSQL 17.11: `PersistentPhotosTest`, **2 pruebas/32 aserciones**, respuestas Storage simuladas con `Http::fake` y bloqueo de solicitudes reales. Incluye lectura tras reemplazar todos los discos locales de la prueba por vacíos, cuenta diferente, falta de servicio conservando referencia, sustitución y eliminación, integración Jetstream, bytes maliciosos rechazados, producción sin persistencia rechazada y migración verificada que conserva el original. El caso de producción se comprueba en el servicio, sin confundir una redirección HTTP previa con su validación.

Esto demuestra independencia de los archivos del contenedor en el contrato probado; **no** demuestra una recreación Docker real ni disponibilidad del bucket de producción. No se conectó a Supabase ni se configuraron recursos externos. No hay migración de esquema PostgreSQL necesaria.

Referencias oficiales consultadas: [buckets privados](https://supabase.com/docs/guides/storage/buckets/fundamentals), [control de acceso](https://supabase.com/docs/guides/storage/security/access-control), [claves de API](https://supabase.com/docs/guides/getting-started/api-keys), [descarga autenticada](https://supabase.com/docs/guides/storage/serving/downloads), [REST Storage](https://supabase.com/docs/reference/self-hosting-storage/get-object). Se revisó el changelog vigente; no se depende de la nueva funcionalidad alpha de versionado.
