# Web Push — fase 4

## Implementación local

Mi perfil incorpora preferencias por categoría, anticipación, zona horaria IANA, horario preferido, silencio y avisos discretos. Permite suscribir/revocar dispositivos y enviar un aviso de prueba. El permiso se solicita únicamente al pulsar Activar. En iOS se explica el requisito de añadir BoviSoft a inicio y abrirla desde allí. Las acciones de administración requieren Internet.

`minishlink/web-push` 11.0.1, fijada por composer.lock, implementa VAPID y aes128gcm; no se implementó criptografía propia. Se añadieron nueve paquetes, sin actualizar los existentes. Docker añade las extensiones curl/mbstring necesarias. Las claves privadas permanecen en backend. Endpoints y claves de suscripción se cifran con APP_KEY en la base y nunca se devuelven en listados ni se guardan en IndexedDB/Cache API. Los proveedores se restringen a dominios de Google, Mozilla, Apple y Microsoft; se rechazan URLs privadas, credenciales URL, puertos alternativos y redirecciones HTTP.

Cada solicitud de preferencias está ligada a la cuenta renderizada mediante `X-Bovi-Push-Account`, además de sesión, CSRF y autorización. Cambiar de cuenta no reasigna una suscripción ajena: el navegador renueva la suscripción. El Service Worker comprueba la cuenta local activa y el cierre pendiente antes de mostrar un aviso; al pulsarlo abre únicamente rutas internas permitidas, que vuelven a validar permisos en Laravel. No se registró otro Service Worker.

La consolidación posterior añadió una segunda comprobación de cuenta al mostrar el aviso y el cierre de notificaciones visibles que pertenecen a otra cuenta al cambiar de sesión. La falta de Notifications API no bloquea la autenticación ni el modo offline. El sistema operativo puede conservar su propio historial de avisos ya mostrados; por eso el modo discreto es el valor inicial.

## Recordatorios y estados

PushPlanner reutiliza CalendarEvents y las fuentes de Salud, Reproducción, rotaciones y actividades del calendario. Los compromisos financieros/productivos que no tienen programación propia se planifican como actividades de esas categorías: no se inventan vencimientos sobre ingresos/egresos ya realizados. La campana conserva PlanningAlerts y AlertRules. Cambios de credenciales generan un aviso de seguridad con clave estable por versión, si el usuario lo permite.

La bandeja tiene unicidad `(subscription_id,event_key)`, reclamación transaccional con lease, estado y UUID estable. Un cursor por cuenta recupera intervalos tras interrupciones en bloques de fechas; también se revisa la ventana actual para cambios recién sincronizados. Antes de enviar se vuelve a comprobar propietario, suscripción, preferencias y vigencia del evento. Los eventos eliminados o completados se cancelan. La finalización de carencia mantiene su aviso aunque la fecha ya haya transcurrido.

Se distinguen `pending`, `sending`, `accepted`, `failed`, `expired` y `cancelled`. `accepted` significa aceptación del proveedor, nunca entrega confirmada al usuario. Reintentos de red/429/5xx conservan UUID, Topic y tag; máximo cinco intentos, con reintento explícito de fallidos desde Mi perfil. Una respuesta perdida puede ocasionar otro envío al proveedor: Web Push no garantiza exactamente una entrega. El Service Worker serializa recepciones, usa un tag estable sin renotify y conserva un recibo opaco después de mostrar el aviso para suprimir repeticiones. No guarda el contenido del aviso en caché. Recibos de notificación antiguos se depuran a los 30 días; esto no limita el acceso offline ni elimina datos o pendientes de trabajo.

Los leases de ejecución y envío duran 120 segundos; cada ejecución procesa hasta 20 cuentas/30 envíos y limita su tiempo de trabajo. El horario preferido no hace perder un aviso porque la ejecución llegue unos minutos tarde; el silencio pospone la entrega. No se requiere un worker permanente. Los tiempos son aproximados y dependen del programador externo, red y proveedor.

## Configuración manual, no realizada

1. Aplicar las migraciones incrementales en el entorno elegido, tras su revisión y respaldo. Las pruebas solo migraron bases desechables. PostgreSQL habilita RLS sin políticas públicas y revoca acceso Data API a las seis tablas nuevas de esta etapa; Laravel debe usar el rol backend propietario de las tablas. Los usuarios numéricos Laravel no se equiparan a Supabase Auth. MariaDB omite esas instrucciones RLS.
2. Generar una pareja VAPID estable: `php artisan bovi:push-keys`. Escribe `storage/app/private/vapid.json`, no imprime el secreto ni sobrescribe archivos existentes. En XAMPP Windows, si OpenSSL no encuentra su configuración: `$env:OPENSSL_CONF='C:\xampp\apache\conf\openssl.cnf'` en esa terminal, ajustando la ruta instalada.
3. Configurar **solo en backend**: `WEB_PUSH_ENABLED=true`, `VAPID_SUBJECT=mailto:<contacto válido>`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`. Alternativa local: `VAPID_KEY_FILE` con la ruta absoluta del archivo privado. No usar variables VITE para secretos, no versionar el archivo ni rotar las claves sin plan de renovación de suscripciones.
4. Crear un `PUSH_RUNNER_TOKEN` aleatorio independiente de al menos 32 caracteres. No reutilizar APP_KEY ni claves Supabase. Para una prueba local de lote: `php artisan bovi:push-dispatch`. La ejecución HTTP es `POST /api/internal/push/run`, con `Authorization: Bearer <secreto>`; no se excluyó ninguna ruta web de CSRF.
5. Revisar/configurar externamente Supabase Cron + pg_net + Vault, sin proceso permanente en Render. Guardar en Vault la URL base como `bovisoft_push_url` y el secreto limitado de ejecución como `bovisoft_push_runner`. Revisar primero permisos de los esquemas `vault`, `net` y `cron`: los roles públicos no deben poder consultar los encabezados en la cola de pg_net ni el secreto. No exponer estos esquemas mediante Data API. Si se revocan privilegios existentes, revisar antes sus consumidores; este repositorio no modifica extensiones ni permisos externos.

Ejemplo **para revisión y ejecución manual por el administrador**, después de proteger esos permisos:

```sql
select cron.schedule('bovisoft-push-every-5-minutes', '*/5 * * * *', $$
  select net.http_post(
    url := (select decrypted_secret from vault.decrypted_secrets
            where name = 'bovisoft_push_url') || '/api/internal/push/run',
    headers := jsonb_build_object('Content-Type','application/json',
      'Authorization','Bearer ' || (select decrypted_secret
        from vault.decrypted_secrets where name = 'bovisoft_push_runner')),
    body := '{}'::jsonb, timeout_milliseconds := 60000
  );
$$);
```

Verificar códigos HTTP en las respuestas de pg_net y `cron.job_run_details`, sin mostrar encabezados ni secretos. La siguiente ejecución recupera fallos e interrupciones. Para desactivar: deshabilitar el job con su ID y `WEB_PUSH_ENABLED=false`; conservar las tablas y pendientes. Reactivar requiere las mismas claves. Una cuenta puede desactivar sus avisos o revocar un dispositivo desde Mi perfil.

Referencias públicas consultadas: [Supabase Cron](https://supabase.com/docs/guides/cron), [programación con Vault](https://supabase.com/docs/guides/functions/schedule-functions), [firma y permisos pg_net](https://supabase.com/docs/guides/database/extensions/pg_net), [biblioteca Web Push](https://github.com/web-push-libs/web-push-php). No se conectó a ningún proyecto Supabase. La puntualidad y disponibilidad no se garantizan si Render/Supabase se suspenden, agotan sus cuotas o no hay Internet.

## Evidencia y límites

- PostgreSQL 17.11: PushTest, **3 pruebas/47 aserciones**. Cifrado real de mensajes y firma VAPID con transporte HTTP simulado; suscripciones cifradas, aislamiento y vínculo de cuenta, URLs manipuladas, idempotencia, pérdida de respuesta, horarios, cancelación y exclusión de ejecuciones. Se comprobó RLS con `SET LOCAL ROLE pg_read_all_data` y restauración inmediata del rol. La aplicación conserva el middleware CSRF habitual; no se deshabilitó.
- MariaDB 10.4.28: mismo grupo, **3 pruebas/43 aserciones**, antes de ampliar dos aserciones de cuenta/horario y dos específicas de RLS.
- Node `push-worker.mjs`: duplicados simultáneos, cuenta distinta, cierre offline, enlaces seguros y recibos sin contenido sensible.
- Chromium `push.py`: controles de Mi perfil a 390 px, permiso tras clic, revocación, estado de aceptación y recarga del perfil offline. Push API y proveedor simulados en esta prueba de interfaz; no se afirma entrega real.
- PostgreSQL, regresión PwaTest + OfflineViewVersionTest + CalendarTest: **4 pruebas/88 aserciones**. Una sola inscripción SW y preparación/versionado de recursos.

La entrega real con navegador cerrado, dispositivos Android/iOS físicos, Safari/Firefox y el programador externo requieren configuración y validación externa. No se enviaron avisos a usuarios existentes. La configuración local habitual y producción no se modificaron. Persisten los avisos de seguridad de dependencias preexistentes documentados en la fase 3; no se actualizaron silenciosamente.
