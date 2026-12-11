<?php

namespace App\Services;

use App\Enums\AccountRole;
use App\Models\FarmMembership;
use App\Models\Finca;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Explicit SQL authorization; never depends on global Auth or changes the actor. */
class FarmAccess
{
    public function farms(User $actor, bool $trashed = false): Builder
    {
        $query = Finca::query();
        if ($trashed) $query->withTrashed();
        return match ($actor->account_role) {
            AccountRole::Owner => $query->where('fincas.user_id', $actor->id),
            AccountRole::Veterinarian => $query->whereExists(function ($q) use ($actor) {
                $q->selectRaw('1')->from('farm_memberships as access')
                    ->whereColumn('access.finca_id', 'fincas.id')->where('access.user_id', $actor->id)
                    ->where('access.status', 'active')->whereNotNull('access.accepted_at')->whereNull('access.revoked_at');
            }),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function owns(User $actor, Finca $farm): bool
    {
        return $actor->account_role === AccountRole::Owner && (int) $actor->id === (int) $farm->user_id;
    }

    public function authorize(User $actor, int $farmId, bool $configure = false, bool $lock = false): Finca
    {
        $query = $this->farms($actor)->whereKey($farmId);
        if ($lock) $query->lockForUpdate();
        $farm = $query->firstOrFail();
        abort_if($configure && ! $this->owns($actor, $farm), 404);
        if ($lock && ! $this->owns($actor, $farm)) {
            // Recheck the actual membership under a row lock before a mutation.
            FarmMembership::where('finca_id', $farmId)->where('user_id', $actor->id)
                ->where('status', 'active')->whereNull('revoked_at')->lockForUpdate()->firstOrFail();
        }
        return $farm;
    }

    /** Scope an operational table by both farm access and canonical ownership. */
    public function records(Builder $query, User $actor, string $farmColumn = 'finca_id'): Builder
    {
        $table = $query->getModel()->getTable();
        return $query->whereExists(function ($q) use ($actor, $farmColumn, $table) {
            $q->selectRaw('1')->fromSub($this->farms($actor)->select(['fincas.id', 'fincas.user_id']), 'authorized_farm')
                ->whereColumn('authorized_farm.id', $table.'.'.$farmColumn)
                ->whereColumn('authorized_farm.user_id', $table.'.user_id');
        });
    }

    /** Shared read boundary for projections, search, reports and download consumers. */
    public function module(User $actor, string $module): Builder
    {
        $class=WorkspaceModules::MODELS[$module]??throw new \InvalidArgumentException('Módulo no disponible.');
        if($module==='fincas')return $this->farms($actor);
        if($module==='perfil')return $class::where('user_id',$actor->id);
        if(in_array($module,['ingresos','egresos'],true))return FinancialService::authorized($class,$actor);
        if($module==='produccion')return $class::autorizadasPara($actor);
        // Keep the established owner query shape and its performance.
        if($actor->isOwner()){
            $query=$class::where('user_id',$actor->id)->whereHas('finca',fn($q)=>$q->delUsuario($actor->id));
            if($module==='salud')$query->whereHas('animal',fn($q)=>$q->where('user_id',$actor->id));
            if(in_array($module,['actividades','reproduccion'],true))$query->withAuthorizedParents($actor->id);
            return $query;
        }
        $query=$this->records($class::query(),$actor);$table=$query->getModel()->getTable();
        foreach(match($module){'salud','reproduccion'=>['animal'=>true],'actividades'=>['animal'=>false,'potrero'=>false],default=>[]} as $relation=>$required){
            $parent=$relation==='potrero'?'potreros':'animales';
            $query->where(function($q)use($relation,$required,$parent,$table){
                if(!$required)$q->whereNull($relation.'_id');
                $method=$required?'whereHas':'orWhereHas';
                $q->$method($relation,fn($p)=>$p->whereColumn($parent.'.user_id',$table.'.user_id'));
            });
        }
        if($module==='reproduccion')$query->where(fn($q)=>$q->whereNull('padre_id')->orWhereHas('padre',fn($p)=>$p->whereColumn('animales.user_id',$table.'.user_id')));
        return $query;
    }

    /** Check references before invoking an owner-scoped domain service. */
    public function authorizeReferences(User $actor, Finca $farm, array $input, ?\Illuminate\Database\Eloquent\Model $record): array
    {
        foreach (['animal' => \App\Models\Animal::class, 'potrero' => \App\Models\Potrero::class,
            'salud' => \App\Models\Salud::class, 'madre' => \App\Models\Animal::class, 'padre' => \App\Models\Animal::class] as $name => $class) {
            $idField = $name.'_id'; $uuidField = $name.'_uuid';
            Validator::make($input, [$idField => 'sometimes|nullable|integer|min:1', $uuidField => 'sometimes|nullable|uuid'])->validate();
            if (empty($input[$idField]) && empty($input[$uuidField])) continue;
            $query = $class::query();
            if (! empty($input[$uuidField])) $query->where('client_uuid', strtolower($input[$uuidField]));
            else $query->whereKey($input[$idField]);
            // Historical records retain their original association even after an
            // animal moves. Only that exact reference is exempt; no fresh details
            // from the animal's new, unassigned farm are returned by this method.
            $originalId = $record?->getAttribute($idField);
            $original = $originalId && (int) $record->finca_id === (int) $farm->id;
            $related = $original
                ? (clone $query)->whereKey($originalId)->where('user_id', $farm->user_id)->first()
                : null;
            $related ??= $this->records($query, $actor)->where($query->getModel()->qualifyColumn('user_id'), $farm->user_id)->lockForUpdate()->firstOrFail();
            if (! empty($input[$idField]) && (int) $input[$idField] !== (int) $related->id) {
                throw ValidationException::withMessages([$idField => 'La referencia no coincide con el registro seleccionado.']);
            }
            $input[$idField] = $related->id;
        }
        // Births create calves inside the domain service. Their paddock UUIDs
        // must be checked here too, before any writes or owner-only lookups.
        if (isset($input['crias']) && is_array($input['crias'])) {
            foreach ($input['crias'] as $child) {
                if (! is_array($child) || empty($child['potrero_uuid'])) continue;
                Validator::make($child, ['potrero_uuid' => 'required|uuid'])->validate();
                $this->records(\App\Models\Potrero::query(), $actor)->where('finca_id', $farm->id)
                    ->where('client_uuid', strtolower($child['potrero_uuid']))->lockForUpdate()->firstOrFail();
            }
        }
        return $input;
    }

    /** Internal boundary: callers must first validate an accepted verified invitation. */
    public function grant(User $owner, User $veterinarian, int $farmId): FarmMembership
    {
        return DB::transaction(function () use ($owner, $veterinarian, $farmId) {
            $this->authorize($owner, $farmId, configure: true, lock: true);
            $vet = User::whereKey($veterinarian->id)->lockForUpdate()->firstOrFail();
            if ($vet->account_role !== AccountRole::Veterinarian || ! $vet->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['veterinario' => 'La invitación requiere una cuenta de veterinario con correo verificado.']);
            }
            $membership = FarmMembership::where('finca_id', $farmId)->where('user_id', $vet->id)->lockForUpdate()->first();
            if ($membership && $membership->status === 'active' && ! $membership->revoked_at) return $membership;
            $before=$membership?['status'=>$membership->status,'veterinario_id'=>$vet->id]:null;
            $membership ??= new FarmMembership;
            $membership->forceFill(['finca_id' => $farmId, 'user_id' => $vet->id, 'granted_by' => $owner->id,
                'status' => 'active', 'accepted_at' => now(), 'revoked_at' => null,
                'version' => $membership->exists ? $membership->version + 1 : 1])->save();
            User::whereKey($vet->id)->increment('farm_access_revision');
            app(AuditTrail::class)->administrative($owner,app(AuditContext::class)->current['actor']??$owner,$farmId,'accesos','assign','membership:'.$membership->id,$membership->version,$before,['status'=>'active','veterinario_id'=>$vet->id]);
            return $membership;
        });
    }

    public function revoke(User $owner, int $farmId, int $veterinarianId, int $version, bool $suspend = false): FarmMembership
    {
        return DB::transaction(function () use ($owner, $farmId, $veterinarianId, $version, $suspend) {
            $this->authorize($owner, $farmId, configure: true, lock: true);
            $vet = User::whereKey($veterinarianId)->lockForUpdate()->firstOrFail();
            $membership = FarmMembership::where('finca_id', $farmId)->where('user_id', $vet->id)->lockForUpdate()->firstOrFail();
            abort_if((int) $membership->version !== $version, 409, 'La asignación cambió. Revisa el acceso actual.');
            $before=['status'=>$membership->status,'veterinario_id'=>$vet->id];
            $membership->forceFill(['status' => $suspend ? 'suspended' : 'revoked', 'revoked_at' => now(), 'version' => $version + 1])->save();
            User::whereKey($vet->id)->increment('farm_access_revision');
            app(AuditTrail::class)->administrative($owner,$owner,$farmId,'accesos',$suspend?'suspend':'revoke','membership:'.$membership->id,$membership->version,$before,['status'=>$membership->status,'veterinario_id'=>$vet->id]);
            return $membership;
        });
    }
}
