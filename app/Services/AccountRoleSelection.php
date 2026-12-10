<?php

namespace App\Services;

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountRoleSelection
{
    public function complete(User $actor, AccountRole $role): User
    {
        return DB::transaction(function () use ($actor, $role) {
            $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if ($user->account_role !== null || ! $user->google_id || ! $user->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['account_role' => 'El tipo de cuenta ya fue seleccionado o esta sesión no admite la selección inicial.']);
            }
            $user->forceFill(['account_role' => $role, 'role_selected_at' => now()])->save();
            return $actor->refresh();
        });
    }
}
