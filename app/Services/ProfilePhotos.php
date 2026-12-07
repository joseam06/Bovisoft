<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache,Crypt,DB,Http,Log,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** One owner-authorized path for custom profile uploads and Jetstream. */
final class ProfilePhotos
{
    public function fromDataUri(User $user,string $value):void
    {
        if(strlen($value)>7*1024*1024||!preg_match('~^data:image/(jpeg|jpg|png|gif|webp);base64,([A-Za-z0-9+/=\r\n]+)$~D',$value,$match))$this->invalid();
        $bytes=base64_decode($match[2],true);if($bytes===false)$this->invalid();
        $this->replace($user,$bytes);
    }
    public function fromUpload(User $user,UploadedFile $photo):void
    {
        if(!$photo->isValid()||$photo->getSize()>5*1024*1024)$this->invalid();
        $this->replace($user,file_get_contents($photo->getRealPath()));
    }
    private function invalid():never {throw ValidationException::withMessages(['photo'=>'Selecciona una imagen JPG, PNG, GIF o WebP válida, de hasta 5 MB, 4096 px por lado y 4 millones de píxeles.']);}
    private function normalize(string $bytes):string
    {
        if(strlen($bytes)>5*1024*1024)$this->invalid();
        $info=@getimagesizefromstring($bytes);
        if(!$info||!in_array($info['mime']??'', ['image/jpeg','image/png','image/gif','image/webp'])||$info[0]>4096||$info[1]>4096||$info[0]*$info[1]>4000000)$this->invalid();
        $source=@imagecreatefromstring($bytes);if(!$source)$this->invalid();
        try{
            $target=imagecreatetruecolor(imagesx($source),imagesy($source));
            imagefill($target,0,0,imagecolorallocate($target,255,255,255));imagecopy($target,$source,0,0,0,0,imagesx($source),imagesy($source));
            ob_start();try{if(!imagejpeg($target,null,90))$this->invalid();$result=ob_get_contents();}finally{ob_end_clean();imagedestroy($target);}
            return $result;
        }finally{imagedestroy($source);}
    }
    private function remote():\Illuminate\Http\Client\PendingRequest
    {
        $url=rtrim((string)config('user-files.supabase_url'),'/');$key=(string)config('user-files.supabase_key');$bucket=(string)config('user-files.bucket');
        if(!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_USER)||parse_url($url,PHP_URL_QUERY)||!$key||!preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/',$bucket))throw new \RuntimeException('Almacenamiento persistente sin configurar.');
        $headers=['apikey'=>$key];if(!str_starts_with($key,'sb_secret_'))$headers['Authorization']='Bearer '.$key;
        return Http::baseUrl($url.'/storage/v1')->withHeaders($headers)->connectTimeout(3)->timeout(10)->withOptions(['allow_redirects'=>false]);
    }
    private function key(string $reference,int $owner):array
    {
        if(preg_match('~^(supabase|private-profile):(profile_photos/'.$owner.'/[a-f0-9-]{36}\.jpg)$~D',$reference,$m))return [$m[1],$m[2]];
        if(preg_match('~^(profile_photos/'.$owner.'_[A-Za-z0-9_.-]+\.(?:jpg|jpeg|png|gif|webp)|profile-photos/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|gif|webp))$~D',$reference))return ['legacy',$reference];
        throw new \RuntimeException('Referencia de fotografía no válida.');
    }
    private function objectUrl(string $key,bool $download=false):string
    {return '/object/'.($download?'authenticated/':'').rawurlencode((string)config('user-files.bucket')).'/'.implode('/',array_map('rawurlencode',explode('/',$key)));}
    private function cacheKey(string $reference,int $owner):string{return 'bovi-private-photo:'.hash('sha256',config('user-files.supabase_url').':'.config('user-files.bucket').':'.$owner.':'.$reference);}
    private function forgetCache(string $reference,int $owner):void
    {try{Cache::store('file')->forget($this->cacheKey($reference,$owner));}catch(\Throwable){/* Remote storage remains authoritative. */}}
    public function read(User $user,?string $reference=null,bool $fresh=false):?string
    {
        $reference??=$user->profile_photo_path;if(!$reference||str_starts_with($reference,'http'))return null;
        [$driver,$key]=$this->key($reference,(int)$user->id);
        if($driver!=='supabase'){
            $disk=Storage::disk($driver==='legacy'?'public':'local');return $disk->exists($key)?$disk->get($key):null;
        }
        $cacheKey=$this->cacheKey($reference,(int)$user->id);$ttl=(int)config('user-files.read_cache_seconds',60);
        // Owner/reference validation above is mandatory before any cache hit.
        if(!$fresh&&$ttl>0){try{$cached=Cache::store('file')->get($cacheKey);if(is_string($cached))return Crypt::decryptString($cached);}catch(\Throwable){$this->forgetCache($reference,$user->id);}}
        $response=$this->remote()->get($this->objectUrl($key,true));if($response->status()===404){$this->forgetCache($reference,$user->id);return null;}
        if(!$response->successful())throw new \RuntimeException('No se pudo consultar la fotografía.');
        $bytes=$response->body();
        if($ttl>0&&strlen($bytes)<=(int)config('user-files.read_cache_max_bytes',1024*1024)&&@getimagesizefromstring($bytes)){
            try{Cache::store('file')->put($cacheKey,Crypt::encryptString($bytes),$ttl);}catch(\Throwable){/* Cache errors cannot hide a valid remote photo. */}
        }
        return $bytes;
    }
    public function replace(User $user,string $bytes,bool $removePrevious=true):void
    {
        $bytes=$this->normalize($bytes);$driver=config('user-files.driver');
        if(!in_array($driver,['local','supabase'])||$driver==='local'&&app()->environment('production')&&!config('user-files.local_persistent'))throw ValidationException::withMessages(['photo'=>'Primero debe configurarse el almacenamiento persistente de fotografías. Tu foto anterior se conserva.']);
        $key='profile_photos/'.$user->id.'/'.Str::uuid().'.jpg';$reference=($driver==='supabase'?'supabase:':'private-profile:').$key;$previous=$user->profile_photo_path;
        try{
            if($driver==='supabase'){
                $reply=$this->remote()->withHeaders(['x-upsert'=>'false'])->withBody($bytes,'image/jpeg')->post($this->objectUrl($key));
                if(!$reply->successful())throw new \RuntimeException('Carga no confirmada.');
            }elseif(!Storage::disk('local')->put($key,$bytes))throw new \RuntimeException('Carga no confirmada.');
            if(!hash_equals(hash('sha256',$bytes),hash('sha256',$this->read($user,$reference,fresh:true)??'')))throw new \RuntimeException('La copia no coincide.');
            DB::transaction(function()use($user,$previous,$reference){
                $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                if($current->profile_photo_path!==$previous)throw ValidationException::withMessages(['photo'=>'La foto cambió en otra sesión. Revisa la actual antes de reemplazarla.']);
                $current->forceFill(['profile_photo_path'=>$reference])->save();
            });
        }catch(\Throwable $error){
            $this->cleanup($reference,$user->id);
            if($error instanceof ValidationException)throw $error;
            throw ValidationException::withMessages(['photo'=>'No se pudo confirmar la nueva fotografía. Tu referencia anterior se conserva. Inténtalo cuando el almacenamiento esté disponible.']);
        }
        $user->profile_photo_path=$reference;$user->syncOriginalAttribute('profile_photo_path');
        if($removePrevious&&$previous)DB::afterCommit(fn()=>$this->cleanup($previous,$user->id));
    }
    public function delete(User $user):void
    {
        $previous=$user->profile_photo_path;
        DB::transaction(function()use($user,$previous){$current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();if($current->profile_photo_path!==$previous)throw ValidationException::withMessages(['photo'=>'La foto cambió en otra sesión.']);$current->forceFill(['profile_photo_path'=>null])->save();});
        $user->profile_photo_path=null;$user->syncOriginalAttribute('profile_photo_path');if($previous)DB::afterCommit(fn()=>$this->cleanup($previous,$user->id));
    }
    private function cleanup(string $reference,int $owner):void
    {
        $this->forgetCache($reference,$owner);
        try{
            if(str_starts_with($reference,'http')||User::where('profile_photo_path',$reference)->exists())return;
            [$driver,$key]=$this->key($reference,$owner);
            if($driver==='supabase'){
                $reply=$this->remote()->delete('/object/'.rawurlencode((string)config('user-files.bucket')),['prefixes'=>[$key]]);if(!$reply->successful())throw new \RuntimeException('Limpieza no confirmada.');
            }else Storage::disk($driver==='legacy'?'public':'local')->delete($key);
        }catch(\Throwable){Log::warning('Una fotografía sin referencia requiere revisar su limpieza.', ['owner'=>$owner,'reference_hash'=>hash('sha256',$reference)]);}
    }
}
