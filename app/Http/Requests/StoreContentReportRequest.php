<?php

namespace App\Http\Requests;

use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreContentReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('create', ContentReport::class)) {
            return false;
        }

        $journalId = $this->input('journal_entry_id');
        $commentId = $this->input('comment_id');

        $hasJournal = $journalId !== null && $journalId !== '';
        $hasComment = $commentId !== null && $commentId !== '';

        // Biarkan rule XOR menangani bila kedua target kosong atau keduanya terisi
        if ($hasJournal === $hasComment) {
            return true;
        }

        if ($hasJournal && (is_int($journalId) || (is_string($journalId) && ctype_digit($journalId)))) {
            $journal = JournalEntry::query()->find((int) $journalId);

            if ($journal !== null) {
                return $user->can('reportJournal', [ContentReport::class, $journal]);
            }
        }

        if ($hasComment && (is_int($commentId) || (is_string($commentId) && ctype_digit($commentId)))) {
            $comment = Comment::query()->find((int) $commentId);

            if ($comment !== null) {
                return $user->can('reportComment', [ContentReport::class, $comment]);
            }
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }

        if (is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $this->merge(['description' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'journal_entry_id' => [
                'nullable',
                'integer',
                'exists:journal_entries,id',
                'required_without:comment_id',
                'prohibits:comment_id',
            ],
            'comment_id' => [
                'nullable',
                'integer',
                'exists:comments,id',
                'required_without:journal_entry_id',
                'prohibits:journal_entry_id',
            ],
            'reason' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:65535'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $userId = $this->user()?->id;
                if ($userId === null) {
                    return;
                }

                $journalId = $this->filled('journal_entry_id') ? (int) $this->input('journal_entry_id') : null;
                $commentId = $this->filled('comment_id') ? (int) $this->input('comment_id') : null;

                $duplicateExists = ContentReport::query()
                    ->where('reporter_id', $userId)
                    ->whereIn('status', ['pending', 'in_review'])
                    ->when($journalId !== null, fn ($query) => $query->where('journal_entry_id', $journalId))
                    ->when($commentId !== null, fn ($query) => $query->where('comment_id', $commentId))
                    ->exists();

                if ($duplicateExists) {
                    $field = $journalId !== null ? 'journal_entry_id' : 'comment_id';
                    $validator->errors()->add($field, 'Anda sudah memiliki laporan aktif untuk konten ini yang sedang ditinjau.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'journal_entry_id.required_without' => 'Pilih tepat satu konten (jurnal atau komentar) untuk dilaporkan.',
            'journal_entry_id.prohibits' => 'Laporan hanya boleh menargetkan satu objek (jurnal atau komentar, bukan keduanya).',
            'comment_id.required_without' => 'Pilih tepat satu konten (jurnal atau komentar) untuk dilaporkan.',
            'comment_id.prohibits' => 'Laporan hanya boleh menargetkan satu objek (jurnal atau komentar, bukan keduanya).',
            'reason.required' => 'Alasan laporan wajib diisi.',
            'reason.max' => 'Alasan laporan maksimal 50 karakter.',
            'description.max' => 'Detail laporan terlalu panjang.',
        ];
    }
}
