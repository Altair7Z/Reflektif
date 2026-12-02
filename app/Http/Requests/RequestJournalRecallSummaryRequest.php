<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RequestJournalRecallSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $journalEntry = $this->route('journalEntry');
        $user = $this->user();

        return $journalEntry instanceof JournalEntry
            && $user !== null
            && $journalEntry->user_id === $user->id
            && $user->can('view', $journalEntry);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'consent' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.required' => 'Persetujuan eksplisit wajib diberikan sebelum membuat ringkasan AI.',
            'consent.accepted' => 'Anda harus menyetujui pengiriman jurnal untuk ringkasan AI pada permintaan ini.',
        ];
    }
}
