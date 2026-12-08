<section class="calendar-form-panel" data-push-settings data-push-account="{{ auth()->id() }}" data-push-enabled="{{ config('push.enabled') ? 'true' : 'false' }}">
    <h2 class="text-lg font-bold text-gray-800">Notificaciones en tus dispositivos</h2>
    <p class="text-sm text-gray-600 mt-2">Los avisos necesitan Internet y un navegador compatible. La aceptación del servicio push no garantiza que el dispositivo los muestre.</p>
    <p data-push-message role="status" class="text-sm text-gray-700 my-4">{{ ($offlineTemplate??false)?'Conéctate para administrar las notificaciones.':'Consultando configuración…' }}</p>
    @unless($offlineTemplate??false)
    <div data-online-sensitive>
        <form data-push-preferences class="calendar-filters">
            <label class="flex items-center gap-3 calendar-wide"><input type="checkbox" name="enabled" class="!w-5 !min-h-5"> Permitir avisos en mi cuenta</label>
            <fieldset class="calendar-wide"><legend class="font-semibold mb-3">Categorías</legend><div class="grid grid-cols-1 sm:grid-cols-2 gap-3">@foreach(\App\Http\Controllers\PushSettingsController::CATEGORIES as $key=>$label)<label class="!flex items-center gap-3"><input type="checkbox" name="categories[]" value="{{ $key }}" class="!w-5 !min-h-5"> {{ $label }}</label>@endforeach</div></fieldset>
            <label>Anticipación general (minutos)<input type="number" min="0" max="10080" name="lead_minutes" value="1440" required></label>
            <label>Zona horaria<input type="text" name="timezone" value="America/Bogota" required list="push-timezones"><datalist id="push-timezones"><option value="America/Bogota"><option value="America/Caracas"><option value="America/Lima"><option value="America/Mexico_City"><option value="Europe/Madrid"></datalist></label>
            <label>Horario preferido (opcional)<input type="time" name="preferred_time"></label><label>Silencio desde<input type="time" name="quiet_start" value="21:00"></label><label>Silencio hasta<input type="time" name="quiet_end" value="07:00"></label>
            <label class="!flex items-center gap-3 calendar-wide"><input type="checkbox" name="discreet" checked class="!w-5 !min-h-5"> Avisos discretos: ocultar detalles en la pantalla de bloqueo</label>
            <p class="calendar-wide text-sm">Cada actividad del Calendario conserva su propia anticipación. El horario preferido y el silencio pueden posponer un aviso. Deja el horario preferido vacío para enviarlo cuando corresponda.</p>
            <button type="submit" class="calendar-primary">Guardar preferencias</button>
        </form>
        <div class="calendar-form-actions mt-6"><button type="button" data-push-enable class="calendar-primary">Activar en este dispositivo</button><button type="button" data-push-retry class="text-red-800 underline py-3" hidden>Reintentar avisos fallidos</button></div>
        <p class="text-sm mt-4" data-push-delivery-summary></p><div data-push-devices class="mt-4"></div>
    </div>
    @endunless
</section>
