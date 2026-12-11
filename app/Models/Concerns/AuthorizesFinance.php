<?php

namespace App\Models\Concerns;

trait AuthorizesFinance
{
    public function scopeAutorizadasPara($query, int|\App\Models\User $owner)
    {
        if ($owner instanceof \App\Models\User) {
            if ($owner->isVeterinarian()) {
                $table=$this->getTable();
                return app(\App\Services\FarmAccess::class)->records($query,$owner)
                    ->where(fn($q)=>$q->whereNull('animal_id')->orWhereHas('animal',fn($a)=>$a->whereColumn('animales.user_id',$table.'.user_id')))
                    ->when($this instanceof \App\Models\Egreso,fn($q)=>$q->where(fn($e)=>$e->whereNull('salud_id')->orWhereHas('salud',fn($s)=>$s->whereColumn('salud.user_id',$table.'.user_id')->whereColumn('salud.finca_id',$table.'.finca_id')->whereHas('animal',fn($a)=>$a->whereColumn('animales.user_id','salud.user_id')))));
            }
            if (! $owner->isOwner()) return $query->whereRaw('1 = 0');
            $owner=$owner->id;
        }
        return $query->where($this->getTable().'.user_id', $owner)->whereHas('finca', fn ($q) => $q->delUsuario($owner))
            ->where(fn ($q) => $q->whereNull('animal_id')->orWhereHas('animal', fn ($a) => $a->where('user_id', $owner)->whereHas('finca', fn ($f) => $f->delUsuario($owner))))
            ->when($this instanceof \App\Models\Egreso, fn ($q) => $q->where(fn ($e) => $e->whereNull('salud_id')->orWhereHas('salud', fn ($s) => $s->where('user_id', $owner)->whereHas('finca', fn ($f)=>$f->delUsuario($owner))->whereHas('animal', fn ($a)=>$a->where('user_id',$owner)))));
    }
}
