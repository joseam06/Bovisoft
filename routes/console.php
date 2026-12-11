<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bovi:animal-photos-cleanup {--limit=20}',function(){
    $result=app(\App\Services\AnimalPhotos::class)->cleanup(max(1,min(100,(int)$this->option('limit'))));
    $this->info('Fotografías purgadas: '.$result['deleted'].'. Pendientes de reintento: '.$result['deferred'].'.');
})->purpose('Reintentar limpieza privada exclusivamente después de purgas autorizadas');

\Illuminate\Support\Facades\Schedule::command('bovi:animal-photos-cleanup --limit=20')->everyTenMinutes()->withoutOverlapping(10);
