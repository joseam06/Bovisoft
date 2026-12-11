<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AnimalPhoto extends Model {
    public $incrementing=false;protected $keyType='string';protected $guarded=['*'];
    protected $hidden=['main_key','thumb_key','source_sha256','owner_id','actor_id','operation_uuid'];
    protected function casts():array {return ['purge_requested_at'=>'datetime','width'=>'integer','height'=>'integer','owner_id'=>'integer','actor_id'=>'integer','animal_id'=>'integer','finca_id'=>'integer'];}
}
