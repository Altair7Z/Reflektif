<?php

namespace App\Http\Requests;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreModerationActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('viewAny', ContentReport::class)) {
            return false;
        }

        $reportId = $this->input('report_id');

        if ($reportId !== null && $reportId !== '' && (is_int($reportId) || (is_string($reportId) && ctype_digit($reportId)))) {
            $report = ContentReport::query()->find((int) $reportId);

            if ($report !== null && ! $user->hasRole('admin') && $report->assigned_moderator_id !== $user->id) {
                return false;
            }
        } elseif (! $user->hasRole('admin')) {
            $journalId = $this->input('journal_entry_id');
            if ($journalId !== null && $journalId !== '' && (is_int($journalId) || (is_string($journalId) && ctype_digit($journalId)))) {
                $assignedToOther = ContentReport::query()
                    ->where('journal_entry_id', (int) $journalId)
                    ->whereIn('status', ['pending', 'in_review'])
                    ->whereNotNull('assigned_moderator_id')
                    ->where('assigned_moderator_id', '!=', $user->id)
                    ->exists();

                if ($assignedToOther) {
                    return false;
                }
            }

            $commentId = $this->input('comment_id');
            if ($commentId !== null && $commentId !== '' && (is_int($commentId) || (is_string($commentId) && ctype_digit($commentId)))) {
                $assignedToOther = ContentReport::query()
                    ->where('comment_id', (int) $commentId)
                    ->whereIn('status', ['pending', 'in_review'])
                    ->whereNotNull('assigned_moderator_id')
                    ->where('assigned_moderator_id', '!=', $user->id)
                    ->exists();

                if ($assignedToOther) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $actionType = $this->input('action_type');
        $isContentAction = in_array($actionType, ['hide_content', 'restore_content'], true);
        $isUserAction = in_array($actionType, ['warn_user', 'restrict_user', 'suspend_user', 'ban_user'], true);
        $isSuspendAction = $actionType === 'suspend_user';

        return [
            'report_id' => ['nullable', 'integer', 'exists:content_reports,id'],
            'action_type' => [
                'required',
                'string',
                Rule::in(['hide_content', 'restore_content', 'warn_user', 'restrict_user', 'suspend_user', 'ban_user']),
            ],
            'target_user_id' => $isUserAction
                ? ['required', 'integer', 'exists:users,id']
                : ['prohibited'],
            'journal_entry_id' => $isContentAction
                ? ['nullable', 'integer', 'exists:journal_entries,id', 'required_without:comment_id', 'prohibits:comment_id']
                : ['prohibited'],
            'comment_id' => $isContentAction
                ? ['nullable', 'integer', 'exists:comments,id', 'required_without:journal_entry_id', 'prohibits:journal_entry_id']
                : ['prohibited'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'expires_at' => $isSuspendAction
                ? ['nullable', 'date', 'after:now']
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action_type.required' => 'Jenis tindakan moderasi wajib dipilih.',
            'action_type.in' => 'Jenis tindakan moderasi tidak valid.',
            'target_user_id.required' => 'Pengguna sasaran wajib dipilih untuk tindakan pengguna.',
            'target_user_id.prohibited' => 'Aksi moderasi konten tidak boleh menyertakan pengguna sasaran.',
            'journal_entry_id.required_without' => 'Pilih tepat satu target konten (jurnal atau komentar).',
            'journal_entry_id.prohibited' => 'Aksi moderasi pengguna tidak boleh menyertakan target jurnal.',
            'comment_id.required_without' => 'Pilih tepat satu target konten (jurnal atau komentar).',
            'comment_id.prohibited' => 'Aksi moderasi pengguna tidak boleh menyertakan target komentar.',
            'expires_at.after' => 'Tanggal kedaluwarsa suspend harus berada di masa mendatang.',
            'expires_at.prohibited' => 'Batas waktu kedaluwarsa hanya berlaku untuk tindakan suspend pengguna.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $actionType = (string) $this->input('action_type');
                $isContentAction = in_array($actionType, ['hide_content', 'restore_content'], true);
                $isUserAction = in_array($actionType, ['warn_user', 'restrict_user', 'suspend_user', 'ban_user'], true);

                $report = null;
                if ($this->filled('report_id')) {
                    $report = ContentReport::query()
                        ->with(['journalEntry:id,user_id', 'comment:id,user_id'])
                        ->find((int) $this->input('report_id'));

                    if ($report !== null && in_array($report->status, ['resolved', 'rejected'], true)) {
                        $validator->errors()->add('report_id', 'Laporan sudah selesai atau ditolak.');

                        return;
                    }
                }

                if ($isContentAction) {
                    $journalId = $this->filled('journal_entry_id') ? (int) $this->input('journal_entry_id') : null;
                    $commentId = $this->filled('comment_id') ? (int) $this->input('comment_id') : null;

                    if ($report !== null && ($report->journal_entry_id !== $journalId || $report->comment_id !== $commentId)) {
                        $validator->errors()->add('report_id', 'Sasaran konten harus sesuai dengan laporan yang dipilih.');

                        return;
                    }

                    $target = $journalId !== null
                        ? JournalEntry::query()->find($journalId)
                        : Comment::query()->find($commentId);

                    if ($actionType === 'hide_content' && $target?->moderation_status !== 'visible') {
                        $validator->errors()->add('action_type', 'Hanya konten berstatus visible yang dapat disembunyikan.');
                    }

                    if ($actionType === 'restore_content' && $target?->moderation_status !== 'hidden') {
                        $validator->errors()->add('action_type', 'Hanya konten berstatus hidden yang dapat dipulihkan.');
                    }
                }

                if ($isUserAction) {
                    $targetUserId = (int) $this->input('target_user_id');

                    if ($targetUserId === $this->user()?->id) {
                        $validator->errors()->add('target_user_id', 'Tidak dapat menjatuhkan sanksi moderasi pada akun sendiri.');

                        return;
                    }

                    $targetUser = User::query()->with('roles')->find($targetUserId);
                    if ($targetUser !== null && ! $this->user()?->hasRole('admin') && $targetUser->hasRole('admin')) {
                        $validator->errors()->add('target_user_id', 'Moderator tidak dapat menjatuhkan sanksi pada akun admin.');

                        return;
                    }

                    if ($report !== null) {
                        $reportOwnerId = $report->journalEntry?->user_id ?? $report->comment?->user_id;
                        if ($reportOwnerId !== $targetUserId) {
                            $validator->errors()->add('target_user_id', 'Target pengguna harus pemilik konten yang dilaporkan.');
                        }
                    }
                }
            },
        ];
    }
}
