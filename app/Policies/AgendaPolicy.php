<?php

namespace App\Policies;

use App\Models\Agenda;
use App\Models\User;

class AgendaPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    public function view(User $user, Agenda $agenda): bool
    {
        return $this->canAccessMemberAccount($user)
            && $agenda->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    public function update(User $user, Agenda $agenda): bool
    {
        return $this->canAccessMemberAccount($user)
            && $agenda->user_id === $user->id;
    }

    public function delete(User $user, Agenda $agenda): bool
    {
        return $this->update($user, $agenda);
    }

    private function canAccessMemberAccount(User $user): bool
    {
        if (in_array($user->account_status, ['banned', 'suspended'], true)
            || ($user->account_status !== null && ! in_array($user->account_status, ['active', 'restricted'], true))) {
            return false;
        }

        $user->loadMissing('roles');

        return $user->hasRole('member');
    }
}
