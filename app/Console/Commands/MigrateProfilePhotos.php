<?php
namespace App\Console\Commands;
use App\Models\User;
use App\Services\ProfilePhotos;
use Illuminate\Console\Command;

class MigrateProfilePhotos extends Command
{
    protected $signature='bovi:photos-migrate {--apply : Copiar y verificar antes de cambiar cada referencia} {--user= : Limitar a un identificador de usuario}';
    protected $description='Inventario y migración verificable de fotos locales a almacenamiento privado persistente';
    public function handle(ProfilePhotos $photos):int
    {
        if($this->option('apply')&&config('user-files.driver')!=='supabase'){$this->error('Configura primero USER_FILES_DRIVER=supabase.');return self::FAILURE;}
        $query=User::whereNotNull('profile_photo_path');
        if($this->option('user')){if(!ctype_digit($this->option('user'))){$this->error('Identificador inválido.');return self::FAILURE;}$query->whereKey((int)$this->option('user'));}
        $counts=['available'=>0,'missing'=>0,'external'=>0,'already_persistent'=>0,'migrated'=>0,'failed'=>0];
        $query->chunkById(50,function($users)use($photos,&$counts){foreach($users as $user){
            $path=$user->profile_photo_path;
            if(str_starts_with($path,'http')){$counts['external']++;continue;}
            if(str_starts_with($path,'supabase:')){$counts['already_persistent']++;continue;}
            try{
                $bytes=$photos->read($user);if($bytes===null){$counts['missing']++;continue;}$counts['available']++;
                if($this->option('apply')){$photos->replace($user,$bytes,removePrevious:false);$counts['migrated']++;}
            }catch(\Throwable){$counts['failed']++;$this->warn('No se modificó la referencia del usuario '.$user->id.'. Revisa origen/configuración.');}
        }});
        $this->line(json_encode($counts));$this->line('Los originales locales no se eliminan. Las referencias ausentes o fallidas se conservan.');
        return $counts['failed']?self::FAILURE:self::SUCCESS;
    }
}
