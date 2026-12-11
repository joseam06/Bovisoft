<?php
namespace App\Services;
use Illuminate\Support\Facades\{Http,Storage};
/** Shared transport. Authorization belongs to the profile/animal domain service. */
class PrivateImageStorage {
    public function remote():\Illuminate\Http\Client\PendingRequest {
        $url=rtrim((string)config('user-files.supabase_url'),'/');$key=(string)config('user-files.supabase_key');$bucket=(string)config('user-files.bucket');
        if(!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_USER)||parse_url($url,PHP_URL_QUERY)||!$key||!preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/',$bucket))throw new \RuntimeException('Almacenamiento persistente sin configurar.');
        $headers=['apikey'=>$key];if(!str_starts_with($key,'sb_secret_'))$headers['Authorization']='Bearer '.$key;
        return Http::baseUrl($url.'/storage/v1')->withHeaders($headers)->connectTimeout(3)->timeout(10)->withOptions(['allow_redirects'=>false]);
    }
    public function objectUrl(string $key,bool $download=false):string {
        $this->validKey($key);
        return '/object/'.($download?'authenticated/':'').rawurlencode((string)config('user-files.bucket')).'/'.implode('/',array_map('rawurlencode',explode('/',$key)));
    }
    private function validKey(string $key):void {
        if(!preg_match('~^(profile_photos/[1-9][0-9]*/[a-f0-9-]{36}\.jpg|animal_photos/[1-9][0-9]*/[a-f0-9-]{36}/[a-f0-9-]{36}/(main|thumb)\.jpg)$~D',$key))throw new \RuntimeException('Referencia privada no válida.');
    }
    public function driver():string {
        $driver=(string)config('user-files.driver');
        if(!in_array($driver,['local','supabase'],true)||($driver==='local'&&app()->environment('production')&&!config('user-files.local_persistent')))throw new \RuntimeException('Se necesita almacenamiento privado persistente.');
        return $driver;
    }
    public function read(string $driver,string $key):?string {
        $this->validKey($key);
        if($driver==='local')return Storage::disk('local')->exists($key)?Storage::disk('local')->get($key):null;
        if($driver!=='supabase')throw new \RuntimeException('Destino privado no válido.');
        $reply=$this->remote()->get($this->objectUrl($key,true));if($reply->status()===404)return null;
        if(!$reply->successful())throw new \RuntimeException('No se pudo consultar el archivo privado.');return $reply->body();
    }
    public function putVerified(string $driver,string $key,string $bytes):void {
        $this->validKey($key);
        if($driver==='local'){
            if(app()->environment('production')&&!config('user-files.local_persistent'))throw new \RuntimeException('El disco local no es persistente.');
            $existing=$this->read($driver,$key);
            if($existing!==null){if(!hash_equals(hash('sha256',$bytes),hash('sha256',$existing)))throw new \RuntimeException('El archivo reservado no coincide.');return;}
            if(!Storage::disk('local')->put($key,$bytes))throw new \RuntimeException('Carga no confirmada.');
        }elseif($driver==='supabase'){
            $reply=$this->remote()->withHeaders(['x-upsert'=>'false'])->withBody($bytes,'image/jpeg')->post($this->objectUrl($key));
            // Existing immutable objects are accepted only after an exact hash
            // match. Never overwrite an earlier upload, including concurrent retries.
            if(!$reply->successful()&&!in_array($reply->status(),[400,409],true))throw new \RuntimeException('Carga no confirmada.');
        }else throw new \RuntimeException('Destino privado no válido.');
        if(!hash_equals(hash('sha256',$bytes),hash('sha256',$this->read($driver,$key)??'')))throw new \RuntimeException('La copia privada no coincide.');
    }
    public function deleteVerified(string $driver,string $key):void {
        $this->validKey($key);
        if($driver==='local')Storage::disk('local')->delete($key);
        elseif($driver==='supabase'){
            $r=$this->remote()->delete('/object/'.rawurlencode((string)config('user-files.bucket')),['prefixes'=>[$key]]);
            if(!$r->successful()&&$r->status()!==404)throw new \RuntimeException('Limpieza no confirmada.');
        }else throw new \RuntimeException('Destino privado no válido.');
        if($this->read($driver,$key)!==null)throw new \RuntimeException('El archivo todavía existe.');
    }
}
