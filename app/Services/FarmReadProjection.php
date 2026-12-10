<?php

namespace App\Services;

use App\Models\Animal;
use App\Models\User;
use Illuminate\Support\Collection;

/** Read-only relation projection; never persists or substitutes domain records. */
class FarmReadProjection
{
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
