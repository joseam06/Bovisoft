<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model,SoftDeletes};
use App\Models\Concerns\SyncsWorkspace;
class Reproduccion extends Model {
    use SoftDeletes,SyncsWorkspace;
    protected $table='reproducciones';
    protected $fillable=['user_id','finca_id','animal_id','padre_id','codigo','tipo','fecha','resultado','dias_gestacion','fecha_control','crias','observaciones','sin_servicio_registrado'];
    protected $casts=['fecha'=>'date','fecha_control'=>'date','dias_gestacion'=>'integer','crias'=>'array','sin_servicio_registrado'=>'boolean'];
    public function finca(){return $this->belongsTo(Finca::class);}
    public function animal(){return $this->belongsTo(Animal::class);}
    public function padre(){return $this->belongsTo(Animal::class,'padre_id');}
    public function scopeWithAuthorizedParents($q,int $owner){return $q->whereHas('animal',fn($a)=>$a->where('user_id',$owner)->whereHas('finca',fn($f)=>$f->delUsuario($owner)))->where(fn($p)=>$p->whereNull('padre_id')->orWhereHas('padre',fn($a)=>$a->where('user_id',$owner)->whereHas('finca',fn($f)=>$f->delUsuario($owner))));}
}
