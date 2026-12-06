<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PushSubscription extends Model {
    public $incrementing=false;protected $keyType='string';protected $guarded=[];
    protected $hidden=['endpoint','public_key','auth_key','endpoint_hash'];
    protected $casts=['endpoint'=>'encrypted','public_key'=>'encrypted','auth_key'=>'encrypted','revoked_at'=>'datetime','last_accepted_at'=>'datetime'];
}
