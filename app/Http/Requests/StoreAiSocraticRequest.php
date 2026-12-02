<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAiSocraticRequest extends FormRequest
{
    public function authorize(): bool
    {
        $journalEntry = $this->route('journalEntry');
        $user = $this->user();

        return $journalEntry instanceof JournalEntry
            && $user !== null
            && $journalEntry->user_id === $user->id
            && $user->can('update', $journalEntry);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:2000'],
            'consent' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'question.required' => 'Pertanyaan refleksi wajib diisi.',
            'consent.required' => 'Persetujuan eksplisit wajib diberikan sebelum mengirim jurnal ke AI.',
            'consent.accepted' => 'Anda harus menyetujui pengiriman jurnal untuk interaksi AI pada permintaan ini.',
        ];
    }
}
