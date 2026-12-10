<?php

namespace App\Policies;

use App\Models\Finca;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FincaPolicy
{
    public function create(User $user): Response
    {
        return $user->isOwner() ? Response::allow() : Response::denyAsNotFound();
    }
    public function view(User $user, Finca $finca): Response
    {
        return app(\App\Services\FarmAccess::class)->owns($user, $finca)
            || app(\App\Services\FarmAccess::class)->farms($user)->whereKey($finca->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Finca $finca): Response
    {
        return app(\App\Services\FarmAccess::class)->owns($user, $finca) ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Finca $finca): Response
    {
        return $this->update($user, $finca);
    }

    public function toggleEstado(User $user, Finca $finca): Response
    {
        return $this->update($user, $finca);
    }
}
