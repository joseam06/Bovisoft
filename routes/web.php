<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\FincaController;
use App\Http\Controllers\AnimalController;
use App\Http\Controllers\PotreroController;
use App\Http\Controllers\SaludController;
use App\Http\Controllers\FinanzasController;
use App\Http\Controllers\ReportesController;
use App\Http\Controllers\ProductionSyncController;
use App\Http\Controllers\OfflineReadController;

Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->group(function () {
    Route::get('/cuenta/tipo', [\App\Http\Controllers\AccountRoleController::class, 'show'])->name('account.role.show');
    Route::post('/cuenta/tipo', [\App\Http\Controllers\AccountRoleController::class, 'store'])->middleware('throttle:6,1')->name('account.role.store');
});

Route::get('/offline/produccion', [OfflineReadController::class, 'page'])->name('offline.produccion');
Route::get('/offline/session', [OfflineReadController::class, 'session']);
Route::get('/offline/asset-manifest', [OfflineReadController::class, 'assets']);
Route::redirect('/offline/workspace', '/dashboard');
Route::get('/offline-shell', [OfflineReadController::class, 'workspace']);
Route::prefix('api/offline/v1/workspace')->middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'throttle:240,1'])->group(function () {
    Route::get('views', \App\Http\Controllers\OfflineViewController::class);
    Route::post('snapshots', [\App\Http\Controllers\WorkspaceSyncController::class, 'snapshot']);
    Route::get('snapshots/{snapshot}', [\App\Http\Controllers\WorkspaceSyncController::class, 'page'])->whereUuid('snapshot');
    Route::get('changes', [\App\Http\Controllers\WorkspaceSyncController::class, 'changes']);
    Route::post('operations', [\App\Http\Controllers\WorkspaceSyncController::class, 'operation']);
});

Route::prefix('api/offline/v1/produccion')->middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'throttle:60,1'])->group(function () {
    Route::post('snapshots', [ProductionSyncController::class, 'snapshot']);
    Route::get('snapshots/{snapshot}', [ProductionSyncController::class, 'page'])->whereUuid('snapshot');
    Route::get('changes', [ProductionSyncController::class, 'changes']);
    Route::post('operations', [ProductionSyncController::class, 'push']);
});

Route::get('/', function () {
    return view('welcome');
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::post('/animales/{animal}/fotografias',[App\Http\Controllers\AnimalPhotoController::class,'upload'])->whereUuid('animal')->middleware('throttle:30,1')->name('animal-photos.upload');
    Route::get('/animales/{animal}/fotografias/{photo}/{kind}',[App\Http\Controllers\AnimalPhotoController::class,'read'])->whereUuid('animal')->whereUuid('photo')->whereIn('kind',['main','thumb'])->name('animal-photos.read');
    Route::middleware(App\Http\Middleware\CollaborationOnline::class)->group(function(){
    Route::get('/administracion/papelera',[App\Http\Controllers\FarmTrashController::class,'index'])->name('trash.index');
    Route::get('/administracion/papelera/{module}/{uuid}',[App\Http\Controllers\FarmTrashController::class,'show'])->name('trash.show');
    Route::post('/administracion/papelera/{module}/{uuid}/restaurar',[App\Http\Controllers\FarmTrashController::class,'restore'])->middleware('throttle:20,1')->name('trash.restore');
    Route::post('/administracion/papelera/{module}/{uuid}/revisar',[App\Http\Controllers\FarmTrashController::class,'review'])->name('trash.review');
    Route::delete('/administracion/papelera/{module}/{uuid}',[App\Http\Controllers\FarmTrashController::class,'purge'])->middleware('throttle:6,1')->name('trash.purge');
    Route::get('/administracion/auditoria',[App\Http\Controllers\FarmAuditController::class,'index'])->name('audit.index');
    Route::get('/administracion/auditoria/{event}',[App\Http\Controllers\FarmAuditController::class,'show'])->whereNumber('event')->name('audit.show');
    Route::get('/administracion/auditoria/{event}/revertir',[App\Http\Controllers\FarmAuditController::class,'preview'])->whereNumber('event')->name('audit.preview');
    Route::post('/administracion/auditoria/{event}/revertir',[App\Http\Controllers\FarmAuditController::class,'revert'])->whereNumber('event')->middleware('throttle:12,1')->name('audit.revert');
    Route::get('/administracion',[App\Http\Controllers\CollaborationController::class,'index'])->name('collaboration.index');
    Route::post('/administracion/invitaciones',[App\Http\Controllers\CollaborationController::class,'send'])->middleware('throttle:6,1')->name('collaboration.invite');
    Route::post('/administracion/invitaciones/{invitation}/reenviar',[App\Http\Controllers\CollaborationController::class,'resend'])->middleware('throttle:6,1')->name('collaboration.resend');
    Route::delete('/administracion/invitaciones/{invitation}',[App\Http\Controllers\CollaborationController::class,'cancel'])->name('collaboration.cancel');
    Route::post('/administracion/asignaciones',[App\Http\Controllers\CollaborationController::class,'membership'])->middleware('throttle:30,1')->name('collaboration.membership');
    Route::get('/administracion/colaboradores/{user}/foto',[App\Http\Controllers\CollaborationController::class,'photo'])->name('collaboration.photo');
    Route::get('/invitaciones',[App\Http\Controllers\CollaborationController::class,'inbox'])->name('invitations.index');
    Route::get('/invitaciones/{invitation}/{token}',[App\Http\Controllers\CollaborationController::class,'link'])->middleware('throttle:30,1')->name('invitations.link');
    Route::post('/invitaciones/{invitation}',[App\Http\Controllers\CollaborationController::class,'resolve'])->middleware('throttle:12,1')->name('invitations.resolve');
    });
    Route::post('/dashboard/preferencias',[App\Http\Controllers\DashboardController::class,'preferences'])->name('dashboard.preferences');
    Route::middleware(\App\Http\Middleware\PushAccountBoundary::class)->group(function(){
    Route::get('/perfil/notificaciones/estado',[App\Http\Controllers\PushSettingsController::class,'status'])->name('push.status');
    Route::post('/perfil/notificaciones/preferencias',[App\Http\Controllers\PushSettingsController::class,'preferences'])->middleware('throttle:30,1')->name('push.preferences');
    Route::post('/perfil/notificaciones/dispositivos',[App\Http\Controllers\PushSettingsController::class,'subscribe'])->middleware('throttle:12,1')->name('push.subscribe');
    Route::delete('/perfil/notificaciones/dispositivos/{subscription}',[App\Http\Controllers\PushSettingsController::class,'revoke'])->whereUuid('subscription')->name('push.revoke');
    Route::post('/perfil/notificaciones/prueba/{subscription}',[App\Http\Controllers\PushSettingsController::class,'test'])->whereUuid('subscription')->middleware('throttle:3,1')->name('push.test');
    Route::post('/perfil/notificaciones/reintentar',[App\Http\Controllers\PushSettingsController::class,'retry'])->middleware('throttle:6,1')->name('push.retry');
    });
    Route::resource('calendario', App\Http\Controllers\CalendarController::class)->parameters(['calendario'=>'actividad']);
    Route::resource('reproduccion', App\Http\Controllers\ReproductionController::class);
    Route::get('/reportes/reproduccion',[App\Http\Controllers\ReproductionController::class,'report'])->name('reproduccion.report');
    Route::get('/animales/{animal}/reproduccion',[App\Http\Controllers\ReproductionController::class,'animal'])->name('animales.reproduccion');
    Route::get('/api/buscar', App\Http\Controllers\GlobalSearchController::class)->middleware('throttle:120,1')->name('global.search');
    
    // Rutas de Fincas
    Route::resource('fincas', FincaController::class);
    
    // Ruta para cambiar estado de finca
    Route::post('fincas/{finca}/toggle-estado', [FincaController::class, 'toggleEstado'])
    ->name('fincas.toggle-estado');
    
   // API para mapa
Route::get('/api/fincas/mapa', [FincaController::class, 'getFincasParaMapa'])
->name('api.fincas.mapa');

// NUEVA API: Potreros por finca (con disponibilidad)
Route::get('/api/fincas/{finca}/potreros', [PotreroController::class, 'disponiblesPorFinca'])
    ->name('api.fincas.potreros');


// Rutas de Animales
Route::resource('animales', AnimalController::class);
   
    // Rutas de Potreros (agregar después de las rutas de animales)
Route::middleware(['auth'])->group(function () {
    Route::resource('potreros', PotreroController::class);
    Route::post('potreros/{potrero}/cambiar-estado', [PotreroController::class, 'cambiarEstado'])->name('potreros.cambiar-estado');
    Route::get('fincas/{finca}/potreros', [PotreroController::class, 'porFinca'])->name('potreros.por-finca');
});

    // Ruta adicional para obtener animales por finca (AJAX)
    Route::get('fincas/{finca}/animales', [AnimalController::class, 'porFinca'])
        ->name('animales.por-finca');
});

    // Rutas de módulos en desarrollo
    Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {
    
    // Salud
   
// Rutas adicionales por categoría (deben ir ANTES del resource)
Route::get('/salud/preventivo', [SaludController::class, 'preventivo'])
     ->name('salud.preventivo')
     ->middleware('auth');

Route::get('/salud/clinico', [SaludController::class, 'clinico'])
     ->name('salud.clinico')
     ->middleware('auth');

Route::get('/salud/reproductivo', [SaludController::class, 'reproductivo'])
     ->name('salud.reproductivo')
     ->middleware('auth');

Route::get('/salud/seguimiento', [SaludController::class, 'seguimiento'])
     ->name('salud.seguimiento')
     ->middleware('auth');

     Route::get('/animales/{animal}/salud', [SaludController::class, 'porAnimal'])
    ->name('salud.por-animal')
    ->middleware('auth');
 


// Rutas resource originales (ahora después)
Route::resource('salud', SaludController::class)->middleware('auth');

    
    // Producción
    Route::resource('produccion', App\Http\Controllers\ProduccionController::class);
    Route::get('/api/produccion/chart', [App\Http\Controllers\ProduccionController::class, 'apiChart'])->name('api.produccion.chart');
    Route::get('/animales/{animal}/produccion', [App\Http\Controllers\ProduccionController::class, 'porAnimal'])->name('produccion.por-animal');
    
    
    // Finanzas — panel principal
    Route::get('/finanzas', [FinanzasController::class, 'index'])->name('finanzas.index');

    // Ingresos
    Route::get('/finanzas/ingresos/nuevo',   [FinanzasController::class, 'createIngreso'])->name('finanzas.ingresos.create');
    Route::post('/finanzas/ingresos',        [FinanzasController::class, 'storeIngreso'])->name('finanzas.ingresos.store');
    Route::get('/finanzas/ingresos/{id}',    [FinanzasController::class, 'showIngreso'])->name('finanzas.ingresos.show');
    Route::delete('/finanzas/ingresos/{id}', [FinanzasController::class, 'destroyIngreso'])->name('finanzas.ingresos.destroy');

    // Egresos
    Route::get('/finanzas/egresos/nuevo',   [FinanzasController::class, 'createEgreso'])->name('finanzas.egresos.create');
    Route::post('/finanzas/egresos',        [FinanzasController::class, 'storeEgreso'])->name('finanzas.egresos.store');
    Route::get('/finanzas/egresos/{id}',    [FinanzasController::class, 'showEgreso'])->name('finanzas.egresos.show');
    Route::delete('/finanzas/egresos/{id}', [FinanzasController::class, 'destroyEgreso'])->name('finanzas.egresos.destroy');
    
    // Alertas
    Route::get('/alertas', [App\Http\Controllers\AlertaController::class, 'index'])->name('alertas.index');
    Route::get('/api/alertas/recientes', [App\Http\Controllers\AlertaController::class, 'apiRecientes'])->name('api.alertas.recientes');
    
   // ── Reportes ────────────────────────────────────────────────────────────────
Route::prefix('reportes')->name('reportes.')->group(function () {
    Route::get('/',                        [ReportesController::class, 'index'])->name('index');

    // Inventario
    Route::get('/preview/inventario',      [ReportesController::class, 'previewInventario'])->name('preview.inventario');
    Route::get('/descargar/inventario',    [ReportesController::class, 'descargarInventario'])->name('descargar.inventario');

    // Salud general
    Route::get('/preview/salud',           [ReportesController::class, 'previewSalud'])->name('preview.salud');
    Route::get('/descargar/salud',         [ReportesController::class, 'descargarSalud'])->name('descargar.salud');

    // Vacunacion
    Route::get('/preview/vacunacion',      [ReportesController::class, 'previewVacunacion'])->name('preview.vacunacion');
    Route::get('/descargar/vacunacion',    [ReportesController::class, 'descargarVacunacion'])->name('descargar.vacunacion');

    // Tratamientos
    Route::get('/preview/tratamientos',    [ReportesController::class, 'previewTratamientos'])->name('preview.tratamientos');
    Route::get('/descargar/tratamientos',  [ReportesController::class, 'descargarTratamientos'])->name('descargar.tratamientos');

    // Historial por animal
    Route::get('/preview/historial',       [ReportesController::class, 'previewHistorialAnimal'])->name('preview.historial');
    Route::get('/descargar/historial',     [ReportesController::class, 'descargarHistorialAnimal'])->name('descargar.historial');

    // Financiero
    Route::get('/preview/financiero',      [ReportesController::class, 'previewFinanciero'])->name('preview.financiero');
    Route::get('/descargar/financiero',    [ReportesController::class, 'descargarFinanciero'])->name('descargar.financiero');
});
    
    // Configuración
    Route::get('/configuracion', function () {
        return view('en-desarrollo', [
            'modulo' => 'Configuración',
            'progreso' => '40',
            'caracteristicas' => [
                'Gestión de usuarios y roles',
                'Configuración de la cuenta',
                'Personalización del sistema',
                'Gestión de permisos',
                'Configuración de notificaciones',
                'Backup y restauración',
            ]
        ]);
    })->name('configuracion.index');
    
   
});

// Autenticación con Google (Socialite)
use App\Http\Controllers\SocialiteController;

Route::get('/auth/google/register', [SocialiteController::class,'registerWithGoogle'])->middleware('throttle:account-security')->name('auth.google.register');
Route::get('/auth/google',          [SocialiteController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [SocialiteController::class, 'handleGoogleCallback'])->name('auth.google.callback');


Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    if (request()->expectsJson()) return response()->noContent()->header('Cache-Control','no-store, private');
    return redirect('/');
})->name('logout');

// Unverified new users can correct their address without accessing records.
Route::middleware(['auth:sanctum',config('jetstream.auth_session')])->group(function(){
// Perfil de usuario
Route::get('/perfil', [App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
Route::patch('/perfil', [App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
Route::patch('/perfil/password', [App\Http\Controllers\ProfileController::class, 'updatePassword'])->middleware('throttle:account-security')->name('profile.password');
Route::post('/perfil/foto', [App\Http\Controllers\ProfileController::class, 'updatePhoto'])->name('profile.photo');
Route::get('/perfil/foto', [App\Http\Controllers\ProfileController::class, 'showPhoto'])->name('profile.photo.show');
Route::delete('/perfil/foto', [App\Http\Controllers\ProfileController::class, 'deletePhoto'])->name('profile.photo.delete');



Route::post('/perfil/seguridad/correo', [App\Http\Controllers\AccountSecurityController::class,'email'])->middleware('throttle:account-security')->name('account.email.request');
Route::get('/perfil/seguridad/correo/{user}/{nonce}', [App\Http\Controllers\AccountSecurityController::class,'confirmEmail'])->middleware(['signed','throttle:account-security'])->name('account.email.confirm');
Route::post('/perfil/seguridad/google/vincular', [SocialiteController::class,'link'])->middleware('throttle:account-security')->name('account.google.link');
Route::post('/perfil/seguridad/google/confirmar', [App\Http\Controllers\AccountSecurityController::class,'confirmGoogle'])->middleware('throttle:account-security')->name('account.google.confirm');
Route::post('/perfil/seguridad/google/reauth', [SocialiteController::class,'reauthenticate'])->middleware('throttle:account-security')->name('account.google.reauth');
Route::delete('/perfil/seguridad/google', [App\Http\Controllers\AccountSecurityController::class,'unlinkGoogle'])->middleware('throttle:account-security')->name('account.google.unlink');

});
