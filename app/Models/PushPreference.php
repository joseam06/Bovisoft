<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PushPreference extends Model {
    protected $guarded=['id'];protected $casts=['enabled'=>'boolean','discreet'=>'boolean','categories'=>'array','planned_through'=>'date','lead_minutes'=>'integer'];
}
