<?php

namespace App\Policies;

use App\Models\ReflectionGoal;
use App\Models\User;

class ReflectionGoalPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    public function view(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return $this->canAccessMemberAccount($user)
            && $reflectionGoal->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    public function update(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return $this->canAccessMemberAccount($user)
            && $reflectionGoal->user_id === $user->id;
    }

    public function archive(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return $this->update($user, $reflectionGoal);
    }

    public function delete(User $user, ReflectionGoal $reflectionGoal): bool
    {
        // Goal mengikuti status archived, bukan penghapusan fisik
        return false;
    }

    public function restore(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return false;
    }

    public function forceDelete(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return false;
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
