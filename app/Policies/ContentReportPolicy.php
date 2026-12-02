<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\User;

class ContentReportPolicy
{
    public function create(User $user): bool
    {
        if (! in_array($user->account_status, ['active', 'restricted'], true)) {
            return false;
        }

        $user->loadMissing('roles');

        return $user->hasRole('member');
    }

    public function reportJournal(User $user, JournalEntry $journalEntry): bool
    {
        return $this->create($user)
            && $journalEntry->status === 'published'
            && $journalEntry->moderation_status === 'visible'
            && in_array($journalEntry->visibility, ['community', 'public'], true);
    }

    public function reportComment(User $user, Comment $comment): bool
    {
        if (! $this->create($user) || $comment->moderation_status !== 'visible') {
            return false;
        }

        $comment->loadMissing('journalEntry');
        $journal = $comment->journalEntry;

        return $journal !== null
            && $journal->status === 'published'
            && $journal->moderation_status === 'visible'
            && in_array($journal->visibility, ['community', 'public'], true);
    }

    public function viewAny(User $user): bool
    {
        return $this->isActiveModeratorOrAdmin($user);
    }

    public function view(User $user, ContentReport $contentReport): bool
    {
        if (! $this->isActiveModeratorOrAdmin($user)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $contentReport->assigned_moderator_id === null
            || $contentReport->assigned_moderator_id === $user->id;
    }

    public function assign(User $user, ContentReport $contentReport): bool
    {
        if (! $this->isActiveModeratorOrAdmin($user)) {
            return false;
        }

        if (! in_array($contentReport->status, ['pending', 'in_review'], true)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $contentReport->assigned_moderator_id === null;
    }

    public function updateStatus(User $user, ContentReport $contentReport): bool
    {
        if (! $this->isActiveModeratorOrAdmin($user)) {
            return false;
        }

        if (! in_array($contentReport->status, ['pending', 'in_review'], true)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $contentReport->assigned_moderator_id === $user->id;
    }

    public function unassign(User $user, ContentReport $contentReport): bool
    {
        if (! $this->isActiveModeratorOrAdmin($user)) {
            return false;
        }

        if (! in_array($contentReport->status, ['pending', 'in_review'], true)
            || $contentReport->assigned_moderator_id === null) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        return $contentReport->assigned_moderator_id === $user->id;
    }

    private function isActiveModeratorOrAdmin(User $user): bool
    {
        if ($user->account_status !== 'active') {
            return false;
        }

        $user->loadMissing('roles');

        return $user->hasRole('admin') || $user->hasRole('moderator');
    }
}
