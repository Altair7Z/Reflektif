<?php

namespace App\Policies;

use App\Models\Agenda;
use App\Models\User;
use App\Services\AccountStatusService;

class AgendaPolicy
{
    public function viewAny(User $user): bool
    {
        return AccountStatusService::allowsMemberAccess($user);
    }

    public function view(User $user, Agenda $agenda): bool
    {
        return AccountStatusService::allowsMemberAccess($user)
            && $agenda->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return AccountStatusService::allowsMemberAccess($user);
    }

    public function update(User $user, Agenda $agenda): bool
    {
        return AccountStatusService::allowsMemberAccess($user)
            && $agenda->user_id === $user->id;
    }

    public function delete(User $user, Agenda $agenda): bool
    {
        return $this->update($user, $agenda);
    }
}
