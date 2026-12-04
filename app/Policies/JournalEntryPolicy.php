<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\AccountStatusService;

class JournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return AccountStatusService::allowsMemberAccess($user);
    }

    public function view(User $user, JournalEntry $journalEntry): bool
    {
        if (! AccountStatusService::allowsMemberAccess($user)) {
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
        return AccountStatusService::allowsMemberAccess($user);
    }

    public function publishToCommunity(User $user, ?JournalEntry $journalEntry = null): bool
    {
        if (! AccountStatusService::allowsMemberAccess($user) || $user->account_status === 'restricted') {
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
        return AccountStatusService::allowsMemberAccess($user)
            && $journalEntry->user_id === $user->id
            && $journalEntry->status !== 'archived';
    }

    public function archive(User $user, JournalEntry $journalEntry): bool
    {
        return $this->update($user, $journalEntry);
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
