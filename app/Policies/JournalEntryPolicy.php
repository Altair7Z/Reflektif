<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;

class JournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    public function view(User $user, JournalEntry $journalEntry): bool
    {
        if (! $this->canAccessMemberAccount($user)) {
            return false;
        }

        if ($journalEntry->user_id === $user->id) {
            return true;
        }

        return $journalEntry->status === 'published'
            && $journalEntry->moderation_status === 'visible'
            && in_array($journalEntry->visibility, ['community', 'public'], true);
    }

    public function create(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    public function publishToCommunity(User $user, ?JournalEntry $journalEntry = null): bool
    {
        if (! $this->canAccessMemberAccount($user) || $user->account_status === 'restricted') {
            return false;
        }

        if ($journalEntry !== null) {
            return $journalEntry->user_id === $user->id && $journalEntry->status !== 'archived';
        }

        return true;
    }

    public function update(User $user, JournalEntry $journalEntry): bool
    {
        // Jurnal yang sudah diarsipkan bersifat read-only pada alur update dan tidak dapat dipulihkan lewat edit/update
        return $this->canAccessMemberAccount($user)
            && $journalEntry->user_id === $user->id
            && $journalEntry->status !== 'archived';
    }

    public function archive(User $user, JournalEntry $journalEntry): bool
    {
        return $this->update($user, $journalEntry);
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

    public function delete(User $user, JournalEntry $journalEntry): bool
    {
        // Jurnal mengikuti alur arsip, bukan penghapusan fisik
        return false;
    }

    public function restore(User $user, JournalEntry $journalEntry): bool
    {
        return false;
    }

    public function forceDelete(User $user, JournalEntry $journalEntry): bool
    {
        return false;
    }
}
