<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\JournalEntry;
use App\Models\User;

class CommentPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->canAccessMemberAccount($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Comment $comment): bool
    {
        if (! $this->canAccessMemberAccount($user) || $comment->moderation_status !== 'visible') {
            return false;
        }

        $comment->loadMissing('journalEntry');

        return $comment->journalEntry !== null && $user->can('view', $comment->journalEntry);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, ?JournalEntry $journalEntry = null): bool
    {
        // Pengguna berstatus restricted tidak boleh membuat komentar baru
        if (! $this->canAccessMemberAccount($user) || $user->account_status === 'restricted') {
            return false;
        }

        if ($journalEntry === null) {
            return true;
        }

        // Pastikan jurnal memang boleh diakses dan berada dalam status terbit yang dapat dikomentari
        if (! $user->can('view', $journalEntry)) {
            return false;
        }

        return $journalEntry->status === 'published'
            && $journalEntry->moderation_status === 'visible'
            && in_array($journalEntry->visibility, ['community', 'public'], true);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Comment $comment): bool
    {
        // Pengguna restricted, non-pemilik, maupun komentar yang disembunyikan moderator tidak boleh diubah
        if (! $this->canAccessMemberAccount($user) || $user->account_status === 'restricted') {
            return false;
        }

        if ($comment->user_id !== $user->id || $comment->moderation_status !== 'visible') {
            return false;
        }

        $comment->loadMissing('journalEntry');

        return $comment->journalEntry !== null && $this->create($user, $comment->journalEntry);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Comment $comment): bool
    {
        // Skema comments belum memiliki soft delete; penghapusan permanen (hard delete) dilarang
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Comment $comment): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Comment $comment): bool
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
