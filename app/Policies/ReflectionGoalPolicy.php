<?php

namespace App\Policies;

use App\Models\ReflectionGoal;
use App\Models\User;
use App\Services\AccountStatusService;

class ReflectionGoalPolicy
{
    public function viewAny(User $user): bool
    {
        return AccountStatusService::allowsMemberAccess($user);
    }

    public function view(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return AccountStatusService::allowsMemberAccess($user)
            && $reflectionGoal->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return AccountStatusService::allowsMemberAccess($user);
    }

    public function update(User $user, ReflectionGoal $reflectionGoal): bool
    {
        return AccountStatusService::allowsMemberAccess($user)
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
}
