<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreJournalFollowupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $journalEntry = $this->route('journalEntry');

        return $journalEntry instanceof JournalEntry
            && ($this->user()?->can('update', $journalEntry) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'energy_score' => ['nullable', 'integer', 'between:-5,5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Catatan tindak lanjut wajib diisi.',
            'body.max' => 'Catatan tindak lanjut maksimal 5000 karakter.',
            'energy_score.integer' => 'Energy Score harus berupa bilangan bulat.',
            'energy_score.between' => 'Energy Score harus berada pada rentang -5 sampai 5.',
        ];
    }
}
