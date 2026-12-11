<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Str;
/** Request-scoped identity; never substitutes Laravel's authenticated user. */
class AuditContext {
    public array $current=[];
    public function run(User $actor,callable $callback,?string $operation=null,?string $source=null,?int $reverts=null,?array $restoring=null,?string $declaredAt=null):mixed {
        $previous=$this->current;
        $this->current=['actor'=>$actor,'operation'=>$operation??($previous['operation']??(string)Str::uuid()),
            'source'=>$source??($previous['source']??'online'),'reverts'=>$reverts??($previous['reverts']??null),'restoring'=>$restoring??($previous['restoring']??null),'declared_at'=>$declaredAt??($previous['declared_at']??null)];
        try{return $callback();}finally{$this->current=$previous;}
    }
}
