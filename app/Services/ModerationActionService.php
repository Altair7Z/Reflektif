<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\ModerationAction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModerationActionService
{
    /**
     * Menjalankan tindakan moderasi secara atomik dan mencatat audit log immutable.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data): ModerationAction
    {
        return DB::transaction(function () use ($actor, $data): ModerationAction {
            $actionType = (string) $data['action_type'];
            $report = null;

            if (! empty($data['report_id'])) {
                $report = ContentReport::query()
                    ->whereKey((int) $data['report_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (in_array($report->status, ['resolved', 'rejected'], true)) {
                    throw ValidationException::withMessages([
                        'report_id' => 'Laporan sudah berstatus terminal.',
                    ]);
                }
            }

            $journalId = ! empty($data['journal_entry_id']) ? (int) $data['journal_entry_id'] : null;
            $commentId = ! empty($data['comment_id']) ? (int) $data['comment_id'] : null;
            $targetUserId = ! empty($data['target_user_id']) ? (int) $data['target_user_id'] : null;
            $expiresAt = $actionType === 'suspend_user' && ! empty($data['expires_at'])
                ? Carbon::parse((string) $data['expires_at'])
                : null;

            if (in_array($actionType, ['hide_content', 'restore_content'], true)) {
                $targetStatus = $actionType === 'hide_content' ? 'hidden' : 'visible';
                $requiredCurrent = $actionType === 'hide_content' ? 'visible' : 'hidden';

                if ($journalId !== null) {
                    $journal = JournalEntry::query()->whereKey($journalId)->lockForUpdate()->firstOrFail();
                    if ($journal->moderation_status !== $requiredCurrent) {
                        throw ValidationException::withMessages([
                            'action_type' => 'Status moderasi jurnal tidak sesuai untuk aksi ini.',
                        ]);
                    }
                    // Hanya mengubah moderation_status tanpa menyentuh visibility (private/community/public)
                    $journal->forceFill(['moderation_status' => $targetStatus])->save();
                } elseif ($commentId !== null) {
                    $comment = Comment::query()->whereKey($commentId)->lockForUpdate()->firstOrFail();
                    if ($comment->moderation_status !== $requiredCurrent) {
                        throw ValidationException::withMessages([
                            'action_type' => 'Status moderasi komentar tidak sesuai untuk aksi ini.',
                        ]);
                    }
                    $comment->forceFill(['moderation_status' => $targetStatus])->save();
                }
            } else {
                $targetUser = User::query()->whereKey($targetUserId)->lockForUpdate()->firstOrFail();

                match ($actionType) {
                    'restrict_user' => $targetUser->forceFill([
                        'account_status' => 'restricted',
                    ])->save(),
                    'suspend_user' => $targetUser->forceFill([
                        'account_status' => 'suspended',
                        'suspended_until' => $expiresAt,
                    ])->save(),
                    'ban_user' => $targetUser->forceFill([
                        'account_status' => 'banned',
                        'suspended_until' => null,
                    ])->save(),
                    'warn_user' => null,
                };
            }

            if ($report !== null) {
                $report->update([
                    'status' => 'resolved',
                ]);
            }

            return ModerationAction::create([
                'report_id' => $report?->id,
                'actor_user_id' => $actor->id,
                'target_user_id' => $targetUserId,
                'journal_entry_id' => $journalId,
                'comment_id' => $commentId,
                'action_type' => $actionType,
                'notes' => $data['notes'] ?? null,
                'expires_at' => $expiresAt,
            ]);
        });
    }
}
