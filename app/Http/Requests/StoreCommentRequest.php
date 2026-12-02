<?php

namespace App\Http\Requests;

use App\Models\Comment;
use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCommentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('create', Comment::class)) {
            return false;
        }

        $journalEntryId = $this->input('journal_entry_id');
        if (is_int($journalEntryId) || (is_string($journalEntryId) && ctype_digit($journalEntryId))) {
            $journalEntry = JournalEntry::query()->find((int) $journalEntryId);

            if ($journalEntry !== null) {
                return $user->can('create', [Comment::class, $journalEntry]);
            }
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'journal_entry_id' => ['required', 'integer', 'exists:journal_entries,id'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'journal_entry_id.required' => 'Jurnal sasaran komentar wajib dipilih.',
            'journal_entry_id.integer' => 'Jurnal sasaran komentar tidak valid.',
            'journal_entry_id.exists' => 'Jurnal sasaran komentar tidak ditemukan.',
            'body.required' => 'Isi komentar wajib diisi.',
            'body.string' => 'Isi komentar harus berupa teks.',
            'body.max' => 'Isi komentar maksimal 5000 karakter.',
        ];
    }
}
