<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model,SoftDeletes};
use App\Models\Concerns\SyncsWorkspace;
class Actividad extends Model
{
    use SoftDeletes, SyncsWorkspace;
    protected $table='actividades';
    protected $fillable=['user_id','finca_id','animal_id','potrero_id','codigo','titulo','categoria','fecha','hora','zona_horaria','estado','repeticion','hasta','recordatorio_minutos','excepciones','observaciones'];
    protected $casts=['fecha'=>'date','hasta'=>'date','excepciones'=>'array','recordatorio_minutos'=>'integer'];
    public function finca(){return $this->belongsTo(Finca::class);}
    public function animal(){return $this->belongsTo(Animal::class);}
    public function potrero(){return $this->belongsTo(Potrero::class);}
    public function scopeWithAuthorizedParents($query,int $owner)
    {
        foreach(['animal','potrero'] as $relation)$query->where(fn($q)=>$q->whereNull($relation.'_id')->orWhereHas($relation,fn($p)=>$p->where('user_id',$owner)->whereHas('finca',fn($f)=>$f->delUsuario($owner))));
        return $query;
    }
}
