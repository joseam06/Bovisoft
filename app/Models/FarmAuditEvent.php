<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** No ordinary Eloquent mutation API; only AuditTrail inserts allowed fields. */
class FarmAuditEvent extends Model {
    public $timestamps=false;protected $guarded=['*'];
    public function save(array $options=[]){throw new \LogicException('La auditoría es de solo lectura.');}
    public function delete(){throw new \LogicException('La auditoría es de solo lectura.');}
    protected function casts():array {return ['before_values'=>'array','after_values'=>'array','changed_fields'=>'array','confirmed_at'=>'datetime','declared_at'=>'datetime'];}
}
