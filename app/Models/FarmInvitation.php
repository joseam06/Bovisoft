<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FarmInvitation extends Model {
    public $incrementing=false;protected $keyType='string';protected $guarded=['*'];
    protected $hidden=['token_hash','active_identity'];
    protected function casts(): array {return ['farm_ids'=>'array','expires_at'=>'datetime','sent_at'=>'datetime','resolved_at'=>'datetime','version'=>'integer'];}
}
