<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PushDelivery extends Model {
    public $incrementing=false;protected $keyType='string';protected $guarded=[];
    protected $casts=['due_at'=>\App\Casts\UtcDateTime::class,'lease_until'=>\App\Casts\UtcDateTime::class,'accepted_at'=>\App\Casts\UtcDateTime::class,'event_date'=>'date','attempts'=>'integer'];
}
