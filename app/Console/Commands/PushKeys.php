<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;
class PushKeys extends Command {
    protected $signature='bovi:push-keys';protected $description='Crear claves VAPID en un archivo privado local sin mostrar la clave privada';
    public function handle():int{
        $path=storage_path('app/private/vapid.json');if(File::exists($path)){$this->error('Ya existe un archivo de claves. No se sobrescribió.');return self::FAILURE;}
        File::ensureDirectoryExists(dirname($path));File::put($path,json_encode(VAPID::createVapidKeys(),JSON_THROW_ON_ERROR),true);@chmod($path,0600);$this->info('Claves guardadas en storage/app/private/vapid.json. Configura VAPID_KEY_FILE con su ruta absoluta. No publiques este archivo.');return self::SUCCESS;
    }
}
