<?php

namespace App\Services;

use App\Exceptions\WorkspaceVersionConflict;
use App\Models\Animal;
use App\Models\Finca;
use App\Models\Potrero;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkspaceRecords
{
    public function __construct(private readonly WorkspaceJournal $journal) {}

    public function find(User $user, string $module, int|string $key, bool $uuid = false, bool $trashed = false): Model
    {
        if ($user->isOwner() || $module === 'perfil') return $this->findOwned($user, $module, $key, $uuid, $trashed);
        $access = app(FarmAccess::class);
        if ($module === 'fincas') {
            return $access->farms($user)->where($uuid ? 'client_uuid' : 'id', $key)->lockForUpdate()->firstOrFail();
        }
        $class = WorkspaceModules::MODELS[$module] ?? throw new \InvalidArgumentException('Módulo no disponible.');
        $query = $class::query();
        if ($trashed) $query->withTrashed();
        $record = $access->records($query, $user)->where($uuid ? 'client_uuid' : 'id', $key)->firstOrFail();
        // Domain services retain canonical ownership; never log in as this user.
        $current = $this->findOwned(User::findOrFail($record->user_id), $module, $key, $uuid, $trashed);
        // A concurrent move may have completed between the access query and
        // acquiring the domain row lock. Recheck the locked row's actual farm.
        $farm = $access->authorize($user, (int) $current->finca_id);
        abort_if((int) $farm->user_id !== (int) $current->user_id, 404);
        return $current;
    }

    private function findOwned(User $user, string $module, int|string $key, bool $uuid = false, bool $trashed = false): Model
    {
        $class = WorkspaceModules::MODELS[$module] ?? throw new \InvalidArgumentException('Módulo no disponible.');
        $query = $class::query();
        if (in_array($module,['ingresos','egresos'],true)) $query=FinancialService::authorized($class,$user->id);
        if ($module==='actividades') $query->withAuthorizedParents($user->id);
        if ($module==='reproduccion') $query->withAuthorizedParents($user->id);
        if ($trashed) {
            $query->withTrashed();
        }
        $record = $query->where('user_id', $user->id)->where($uuid ? 'client_uuid' : 'id', $key)->lockForUpdate()->firstOrFail();
        if ($module === 'perfil') return $record;
        if (in_array($module, ['ingresos','egresos'], true)) {
            if ($record->animal_id) Animal::where('user_id', $user->id)->findOrFail($record->animal_id);
            if ($module === 'egresos' && $record->salud_id) \App\Models\Salud::where('user_id', $user->id)->findOrFail($record->salud_id);
        }
        if ($record instanceof Finca) {
            Gate::forUser($user)->authorize('view', $record);
        } else {
            $finca = Finca::delUsuario($user->id)->findOrFail($record->finca_id);
            Gate::forUser($user)->authorize('view', $finca);
            if (in_array($module, ['produccion', 'salud'], true)) Animal::where('user_id', $user->id)->findOrFail($record->animal_id);
        }

        return $record;
    }

    public function write(User $user, string $module, string $type, array $input, ?Model $record = null, ?string $uuid = null): Model
    {
        return app(AuditContext::class)->run($user,fn()=>$this->writeAuthorized($user,$module,$type,$input,$record,$uuid));
    }

    private function writeAuthorized(User $user, string $module, string $type, array $input, ?Model $record = null, ?string $uuid = null): Model
    {
        abort_if($module === 'fincas' && ! $user->isOwner(), 404);
        if($type==='create'&&($uuid||!empty($input['codigo']))){
            $purged=DB::table('farm_purged_records')->where('module',$module)->where(function($q)use($uuid,$input){
                if($uuid)$q->orWhere('record_uuid',$uuid);if(!empty($input['codigo']))$q->orWhere('code_hash',hash('sha256',$input['codigo']));
            })->exists();
            if($purged)throw ValidationException::withMessages(['registro'=>'Este identificador fue eliminado definitivamente y no se puede reutilizar.']);
        }
        if ($user->isOwner() || $module === 'perfil') return $this->writeOwned($user, $module, $type, $input, $record, $uuid);
        return DB::transaction(function () use ($user, $module, $type, $input, $record, $uuid) {
            $access = app(FarmAccess::class);
            if ($record) $record = $this->find($user, $module, $record->id);
            Validator::make($input, ['finca_id' => 'sometimes|required|integer|min:1'])->validate();
            $farmId = $input['finca_id'] ?? $record?->finca_id;
            $farm = $access->authorize($user, (int) $farmId, lock: true);
            if ($record && (int) $record->user_id !== (int) $farm->user_id) {
                throw ValidationException::withMessages(['finca_id' => 'El traslado entre propietarios requiere un proceso específico. La propiedad del registro se conserva.']);
            }
            $input = $access->authorizeReferences($user, $farm, $input, $record);
            // Authorize actual side-effect targets, not just the main row. A
            // historical sale must not reactivate an animal in an unassigned farm.
            if ($module === 'ingresos' && $record?->tipo === 'venta_animal' && $record->animal_id) {
                $access->records(Animal::query(), $user)->whereKey($record->animal_id)->lockForUpdate()->firstOrFail();
            }
            if ($module === 'egresos' && $record?->salud_id) {
                $access->records(\App\Models\Salud::query(), $user)->whereKey($record->salud_id)->lockForUpdate()->firstOrFail();
            }
            return $this->writeOwned(User::findOrFail($farm->user_id), $module, $type, $input, $record, $uuid);
        }, 5);
    }

    private function writeOwned(User $user, string $module, string $type, array $input, ?Model $record = null, ?string $uuid = null): Model
    {
        return $this->journal->transaction($user->id, function () use ($user, $module, $type, $input, $record, $uuid) {
            if ($record) {
                $record = $this->find($user, $module, $record->id);
                Validator::make($input, ['base_version' => 'required|integer|min:1'], [
                    'base_version.required' => 'Vuelve a abrir la edición para cargar la versión actual antes de guardar.',
                ])->validate();
                if ((int) $input['base_version'] !== (int) $record->version) {
                    throw new WorkspaceVersionConflict($record);
                }
            }
            if ($module === 'produccion') {
                $service = app(ProduccionService::class);
                try {
                    if ($type === 'create') return $service->create($user, $input, $uuid);
                    if ($type === 'update') return $service->update($user, $record->id, $input);
                    $service->delete($user, $record->id, $input);
                    return \App\Models\Produccion::withTrashed()->findOrFail($record->id);
                } catch (\App\Exceptions\ProduccionVersionConflict $error) {
                    throw new WorkspaceVersionConflict($error->current);
                }
            }
            if ($module === 'perfil') {
                if ($type !== 'update') throw ValidationException::withMessages(['perfil'=>'Solo se admite actualizar el nombre de la cuenta activa.']);
                $data = Validator::make($input, ['name'=>'required_without:dashboard_preferences|prohibits:dashboard_preferences|string|max:255','dashboard_preferences'=>'sometimes|array:widgets,focus','email'=>'prohibited','password'=>'prohibited','current_password'=>'prohibited','photo'=>'prohibited','account_role'=>'prohibited','role'=>'prohibited','role_selected_at'=>'prohibited'])->validate();
                if(array_key_exists('dashboard_preferences',$data)){$record->dashboard_preferences=DashboardPreferences::validate($data['dashboard_preferences']);$record->save();return $record;}
                $user->name = $data['name'];$user->save();
                $fresh=\App\Models\WorkspaceProfile::where('user_id',$user->id)->firstOrFail();
                if ((int)$fresh->version === (int)$record->version) $fresh->touch();
                return $fresh;
            }
            if ($module === 'potreros') return app(PotreroService::class)->write($user, $type, $input, $record, $uuid);
            if ($module === 'actividades') return app(ActividadService::class)->write($user,$type,$input,$record,$uuid);
            if ($module === 'reproduccion') return app(ReproductionService::class)->write($user,$type,$input,$record,$uuid);
            if ($module === 'salud') return app(SaludService::class)->write($user, $type, $input, $record, $uuid);
            if (in_array($module, ['ingresos','egresos'], true)) return app(FinancialService::class)->write($user, $module, $type, $input, $record, $uuid);
            if ($type === 'toggle') {
                $record->activa = ! $record->activa;
                $record->save();

                return $record;
            }
            if ($type === 'delete') {
                if ($record instanceof Finca && ($record->animales()->exists() || $record->potreros()->exists())) {
                    throw ValidationException::withMessages(['finca' => 'Mueve o elimina primero los animales y potreros de esta finca.']);
                }
                $field = $record instanceof Finca ? 'finca_id' : 'animal_id';
                if($module==='animales'&&\Illuminate\Support\Facades\Schema::hasColumn('animales','madre_id')&&Animal::withTrashed()->where(fn($q)=>$q->where('madre_id',$record->id)->orWhere('padre_id',$record->id))->exists())throw ValidationException::withMessages(['historial'=>'El animal tiene descendencia registrada y se conserva.']);
                if($module==='animales'&&\Illuminate\Support\Facades\Schema::hasTable('reproducciones')&&\App\Models\Reproduccion::where('padre_id',$record->id)->exists())throw ValidationException::withMessages(['historial'=>'El animal está vinculado como padre en el historial reproductivo y se conserva.']);
                foreach (['producciones', 'salud', 'ingresos', 'egresos','actividades','reproducciones'] as $table) {
                    if(in_array($table,['actividades','reproducciones'])&&!\Illuminate\Support\Facades\Schema::hasTable($table))continue;
                    if (DB::table($table)->where($field, $record->id)->exists()) {
                        throw ValidationException::withMessages(['historial' => 'El registro tiene historial relacionado y se conserva. Para retirarlo del inventario cambia su estado; no se eliminará su historial.']);
                    }
                }
                $record->delete();

                return $record;
            }
            $creating = $record === null;
            $restoring=$record&&(app(AuditContext::class)->current['restoring']['uuid']??null)===$record->client_uuid;
            $rules = $module === 'fincas' ? [
                'nombre' => 'required|string|max:255', 'area' => 'nullable|numeric|min:0|max:99999999.99',
                'descripcion' => 'nullable|string|max:20000', 'direccion' => 'nullable|string|max:255',
                'municipio' => 'nullable|string|max:100', 'departamento' => 'nullable|string|max:100',
                'latitud' => ($restoring?'nullable':'required').'|numeric|between:-90,90', 'longitud' => ($restoring?'nullable':'required').'|numeric|between:-180,180',
                'activa' => 'sometimes|boolean',
            ] : [
                'numero' => 'nullable|string|max:100', 'nombre' => 'nullable|string|max:255',
                'tipo' => 'required|in:vaca,ternero,toro,novilla', 'sexo' => 'required|in:macho,hembra',
                'raza' => 'nullable|string|max:100', 'fecha_nacimiento' => 'nullable|date_format:Y-m-d|before_or_equal:today',
                'peso_actual' => 'nullable|numeric|min:0|max:9999.99', 'color' => 'nullable|string|max:100',
                'observaciones' => 'nullable|string|max:20000', 'finca_id' => 'required|integer|min:1','photo_uuid'=>'sometimes|nullable|uuid',
                'potrero_id' => 'nullable|integer|min:1', 'estado' => 'sometimes|required|string|max:50',
            ];
            if ($creating) {
                $rules['codigo'] = ['sometimes', 'required', 'string', 'max:255', Rule::unique($module, 'codigo')];
                if($module==='animales')foreach(['madre_id','padre_id'] as $field)$rules[$field]='nullable|integer|min:1';
            }
            $data = Validator::make($input, $rules)->validate();
            if ($module === 'animales') {
                if(!empty($data['photo_uuid'])){
                    if($creating)throw ValidationException::withMessages(['photo_uuid'=>'Primero confirma el animal; su fotografía conservará la dependencia pendiente.']);
                    \App\Models\AnimalPhoto::whereKey(strtolower($data['photo_uuid']))->where('owner_id',$user->id)->where('animal_id',$record->id)->where('state','ready')->whereNull('purge_requested_at')->firstOrFail();
                    $data['photo_uuid']=strtolower($data['photo_uuid']);
                }
                $finca = Finca::delUsuario($user->id)->lockForUpdate()->find($data['finca_id']);
                if (! $finca || (($creating || (int) $record->finca_id !== (int) $finca->id) && ! $finca->activa)) {
                    throw ValidationException::withMessages(['finca_id' => 'Selecciona una finca activa y autorizada de tu cuenta.']);
                }
                Gate::forUser($user)->authorize('view', $finca);
                if (! empty($data['potrero_id']) && ! Potrero::where('user_id', $user->id)->where('finca_id', $finca->id)->whereKey($data['potrero_id'])->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['potrero_id' => 'El potrero no pertenece a la finca seleccionada o no está autorizado.']);
                }
                if (! empty($data['potrero_id'])) {
                    $potrero = Potrero::where('user_id', $user->id)->lockForUpdate()->findOrFail($data['potrero_id']);
                    $assigning = ! $record || (int) $record->potrero_id !== $potrero->id || ($record->estado !== 'activo' && ($data['estado'] ?? '') === 'activo');
                    $count = Animal::where('user_id', $user->id)->where('potrero_id', $potrero->id)->where('estado', 'activo')->count();
                    if ($assigning && ($potrero->estado !== 'activo' || ($potrero->capacidad_animales && $count >= $potrero->capacidad_animales))) {
                        throw ValidationException::withMessages(['potrero_id' => 'El potrero no está activo o no tiene capacidad disponible.']);
                    }
                }
                $data['potrero_id'] ??= null;
                if($creating)foreach(['madre'=>'hembra','padre'=>'macho'] as $parent=>$sex)if(!empty($data[$parent.'_id'])){
                    $ancestor=Animal::where('user_id',$user->id)->whereHas('finca',fn($q)=>$q->delUsuario($user->id))->lockForUpdate()->findOrFail($data[$parent.'_id']);
                    if($ancestor->sexo!==$sex||$ancestor->fecha_nacimiento&&!empty($data['fecha_nacimiento'])&&$ancestor->fecha_nacimiento->format('Y-m-d')>=$data['fecha_nacimiento'])throw ValidationException::withMessages([$parent.'_id'=>'El parentesco requiere un animal autorizado del sexo correspondiente y nacido antes de la cría.']);
                }
                if ($record?->ingreso_venta_id && isset($data['estado']) && $data['estado'] !== $record->estado) {
                    throw ValidationException::withMessages(['estado' => 'Revisa la venta en Finanzas antes de cambiar el estado de este animal.']);
                }
            }
            if ($creating) {
                $class = $module === 'fincas' ? Finca::class : Animal::class;
                $data['codigo'] ??= $this->journal->nextCode($module);
                $record = new $class($data + ['user_id' => $user->id] + ($module === 'fincas' ? ['activa' => true] : ['estado' => 'activo']));
                if($module==='animales')$record->forceFill(array_intersect_key($data,array_flip(['madre_id','padre_id'])));
                if ($uuid) {
                    $record->client_uuid = $uuid;
                }
                $record->save();
            } else {
                $record->fill($data)->save();
            }

            return $record;
        });
    }

    public function refreshOccupancy(int $owner, array $ids): void
    {
        foreach (array_unique(array_filter($ids)) as $id) {
            $potrero = Potrero::where('user_id', $owner)->lockForUpdate()->find($id);
            if (! $potrero) continue;
            $count = Animal::where('user_id', $owner)->where('potrero_id', $id)->where('estado', 'activo')->count();
            if ($potrero->animales_actuales !== $count) $potrero->fill(['animales_actuales' => $count])->save();
        }
    }
}
