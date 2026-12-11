<?php

namespace App\Services;

use App\Models\Animal;
use App\Models\User;
use Illuminate\Support\Collection;

/** Read-only relation projection; never persists or substitutes domain records. */
class FarmReadProjection
{
    public function paddocks(Collection $rows, User $actor): void
    {
        if (! $actor->isVeterinarian() || $rows->isEmpty()) return;
        $paddocks=app(FarmAccess::class)->records(\App\Models\Potrero::query(),$actor)->whereIn('id',$rows->pluck('potrero_id')->filter()->unique())->get()->keyBy('id');
        foreach($rows as $row){
            if(!$row->potrero_id){$row->setRelation('potrero',null);continue;}
            $row->setRelation('potrero',$paddocks->get($row->potrero_id)??(new \App\Models\Potrero)->forceFill([
                'id'=>$row->potrero_id,'nombre'=>'Potrero fuera de tus fincas asignadas','historical_reference'=>true]));
        }
    }

    public function animals(Collection $rows, User $actor): void
    {
        if (! $actor->isVeterinarian() || $rows->isEmpty()) return;
        $ids = $rows->pluck('animal_id')->filter()->unique()->values();
        $animals = app(FarmAccess::class)->records(Animal::query(), $actor)->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($rows as $row) {
            if (! $row->animal_id) { $row->setRelation('animal', null); continue; }
            $animal = $animals->get($row->animal_id);
            if (! $animal) {
                // The authorized historical record survives a move. Do not reveal
                // current names, state or location from an unassigned farm, or
                // invent a snapshot of attributes that was never stored.
                $animal = (new Animal)->forceFill(['id' => $row->animal_id,
                    'nombre' => 'Animal fuera de tus fincas asignadas', 'codigo' => 'Referencia histórica',
                    'estado' => 'inactivo', 'finca_id' => null, 'historical_reference' => true]);
            }
            $row->setRelation('animal', $animal);
        }
    }
}
