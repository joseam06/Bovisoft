<?php
namespace App\Services;
use App\Models\{Animal,AnimalPhoto,Finca,User};
use Illuminate\Support\Facades\{Cache,Crypt,DB,Log,Validator};
use Illuminate\Validation\ValidationException;
class AnimalPhotos {
    private function animal(User $actor,string $uuid,bool $history=false):Animal {
        if($history&&$actor->isOwner())return Animal::withTrashed()->where('user_id',$actor->id)->whereHas('finca',fn($f)=>$f->withTrashed()->where('user_id',$actor->id))->where('client_uuid',$uuid)->firstOrFail();
        return app(FarmAccess::class)->module($actor,'animales')->where('client_uuid',$uuid)->firstOrFail();
    }
    public function upload(User $actor,string $animalUuid,array $input,string $bytes):array {
        $animal=$this->animal($actor,$animalUuid);
        $keys=Validator::make($input,['photo_uuid'=>'required|uuid','operation_uuid'=>'required|uuid'])->validate();
        $photoId=strtolower($keys['photo_uuid']);$operation=strtolower($keys['operation_uuid']);$rawHash=hash('sha256',$bytes);
        $variants=app(AnimalImageVariants::class)->make($bytes);$store=app(PrivateImageStorage::class);$driver=$store->driver();
        $photo=app(WorkspaceJournal::class)->transaction($animal->user_id,function()use($actor,$animalUuid,$photoId,$operation,$rawHash,$variants,$driver){
            $animal=$this->animal($actor,$animalUuid);app(FarmAccess::class)->authorize($actor,$animal->finca_id,lock:true);
            $photo=AnimalPhoto::whereKey($photoId)->orWhere(fn($q)=>$q->where('actor_id',$actor->id)->where('operation_uuid',$operation))->lockForUpdate()->first();
            if($photo){
                abort_unless($photo->actor_id===$actor->id&&$photo->animal_id===$animal->id&&$photo->id===$photoId,404);
                abort_unless($photo->operation_uuid===$operation&&hash_equals($photo->source_sha256,$rawHash)&&!$photo->purge_requested_at,409,'El identificador de carga ya está asociado a otra imagen.');
                return $photo;
            }
            $prefix='animal_photos/'.$animal->finca_id.'/'.$animal->client_uuid.'/'.$photoId;
            $photo=new AnimalPhoto;$photo->forceFill(['id'=>$photoId,'owner_id'=>$animal->user_id,'actor_id'=>$actor->id,'animal_id'=>$animal->id,'animal_uuid'=>$animal->client_uuid,'finca_id'=>$animal->finca_id,
                'operation_uuid'=>$operation,'driver'=>$driver,'state'=>'uploading','main_key'=>$prefix.'/main.jpg','thumb_key'=>$prefix.'/thumb.jpg','source_sha256'=>$rawHash,
                'main_sha256'=>$variants['main']['sha256'],'thumb_sha256'=>$variants['thumb']['sha256'],'width'=>$variants['main']['width'],'height'=>$variants['main']['height'],
                'main_size'=>$variants['main']['size'],'thumb_size'=>$variants['thumb']['size']])->save();return $photo;
        });
        if($photo->state!=='ready'){
            // A retry may reach a different release/GD build. Never publish
            // bytes that differ from the immutable reservation's fingerprints.
            foreach(['main','thumb'] as $kind)abort_unless(hash_equals($photo->{$kind.'_sha256'},$variants[$kind]['sha256']),409,'La fotografía pendiente fue preparada con otra versión del procesador. Conserva el original y revisa la carga antes de sustituirla.');
            foreach(['main','thumb'] as $kind)$store->putVerified($photo->driver,$photo->{$kind.'_key'},$variants[$kind]['bytes']);
        }
        return app(WorkspaceJournal::class)->transaction($animal->user_id,function()use($actor,$animalUuid,$photo){
            $animal=$this->animal($actor,$animalUuid);app(FarmAccess::class)->authorize($actor,$animal->finca_id,lock:true);
            $photo=AnimalPhoto::whereKey($photo->id)->where('animal_id',$animal->id)->where('owner_id',$animal->user_id)->whereNull('purge_requested_at')->lockForUpdate()->firstOrFail();
            if($photo->state!=='ready'){$photo->state='ready';$photo->save();}
            return $this->descriptor($photo);
        });
    }
    private function descriptor(AnimalPhoto $photo):array {
        return ['photo_uuid'=>$photo->id,'animal_uuid'=>$photo->animal_uuid,'main_sha256'=>$photo->main_sha256,'thumb_sha256'=>$photo->thumb_sha256,
            'width'=>$photo->width,'height'=>$photo->height,'main_size'=>(int)$photo->main_size,'thumb_size'=>(int)$photo->thumb_size];
    }
    private function cacheKey(AnimalPhoto $photo,string $kind):string {return 'bovi-animal-photo:'.hash('sha256',config('user-files.supabase_url').':'.config('user-files.bucket').':'.$photo->driver.':'.$photo->id.':'.$kind.':'.$photo->{$kind.'_sha256'});}
    public function read(User $actor,string $animalUuid,string $photoId,string $kind):string {
        abort_unless(in_array($kind,['main','thumb'],true),404);$animal=$this->animal($actor,$animalUuid,true);
        $photo=AnimalPhoto::whereKey($photoId)->where('animal_id',$animal->id)->where('owner_id',$animal->user_id)->where('state','ready')->whereNull('purge_requested_at')->firstOrFail();
        $cacheKey=$this->cacheKey($photo,$kind);$ttl=(int)config('user-files.read_cache_seconds',60);$bytes=null;
        if($ttl>0){try{$cached=Cache::store('file')->get($cacheKey);if(is_string($cached))$bytes=Crypt::decryptString($cached);}catch(\Throwable){}}
        if($bytes===null){
            $bytes=app(PrivateImageStorage::class)->read($photo->driver,$photo->{$kind.'_key'});
            if($bytes===null||!hash_equals($photo->{$kind.'_sha256'},hash('sha256',$bytes)))throw new \RuntimeException('La fotografía no está disponible o no coincide.');
            if($ttl>0&&strlen($bytes)<=(int)config('user-files.read_cache_max_bytes',1024*1024)){try{Cache::store('file')->put($cacheKey,Crypt::encryptString($bytes),$ttl);}catch(\Throwable){}}
        }
        if(!hash_equals($photo->{$kind.'_sha256'},hash('sha256',$bytes)))throw new \RuntimeException('La fotografía no coincide.');
        return $bytes;
    }
    public function schedulePurge(User $owner,Animal $animal):void {
        abort_unless($owner->isOwner()&&$animal->user_id===$owner->id&&$animal->trashed()&&DB::transactionLevel()>0,404);
        AnimalPhoto::where('animal_id',$animal->id)->where('owner_id',$owner->id)->update(['animal_id'=>null,'purge_requested_at'=>now()]);
        // Durable outbox. Network cleanup is intentionally outside this domain
        // transaction and the user's response, retried by the cleanup command.
    }
    public function cleanup(int $limit=20):array {
        $deleted=0;$deferred=0;
        foreach(AnimalPhoto::whereNotNull('purge_requested_at')->whereNull('animal_id')->orderBy('created_at')->limit(max(1,min(100,$limit)))->get() as $photo){
            if(Animal::withTrashed()->where('photo_uuid',$photo->id)->exists()){$deferred++;continue;}
            try{
                foreach(['main','thumb'] as $kind){
                    try{Cache::store('file')->forget($this->cacheKey($photo,$kind));}catch(\Throwable){}
                    app(PrivateImageStorage::class)->deleteVerified($photo->driver,$photo->{$kind.'_key'});
                }
                $photo->delete();$deleted++;
            }catch(\Throwable){$deferred++;Log::warning('Limpieza privada pendiente tras una purga autorizada.', ['asset_hash'=>hash('sha256',$photo->id)]);}
        }
        return ['deleted'=>$deleted,'deferred'=>$deferred];
    }
}
