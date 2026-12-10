<?php

namespace App\Services;

use App\Enums\AccountRole;
use App\Models\FarmMembership;
use App\Models\Finca;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
            $membership ??= new FarmMembership;
            $membership->forceFill(['finca_id' => $farmId, 'user_id' => $vet->id, 'granted_by' => $owner->id,
                'status' => 'active', 'accepted_at' => now(), 'revoked_at' => null,
                'version' => $membership->exists ? $membership->version + 1 : 1])->save();
            User::whereKey($vet->id)->increment('farm_access_revision');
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
            $membership->forceFill(['status' => $suspend ? 'suspended' : 'revoked', 'revoked_at' => now(), 'version' => $version + 1])->save();
            User::whereKey($vet->id)->increment('farm_access_revision');
            return $membership;
        });
    }
}
