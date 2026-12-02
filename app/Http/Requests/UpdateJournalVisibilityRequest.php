<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJournalVisibilityRequest extends FormRequest
{
    /**
     * Memastikan hanya pemilik jurnal non-arsip dan berizin yang dapat mengubah visibilitas.
     */
    public function authorize(): bool
    {
        $journalEntry = $this->route('journalEntry');
        $user = $this->user();

        if (! ($journalEntry instanceof JournalEntry) || $user === null || ! $user->can('update', $journalEntry)) {
            return false;
        }

        // Akun berstatus restricted dilarang mengubah jurnal menjadi community/public
        $visibility = $this->input('visibility');
        if (is_string($visibility) && in_array($visibility, ['community', 'public'], true)) {
            return $user->can('publishToCommunity', $journalEntry);
        }

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'visibility' => ['required', 'string', Rule::in(['private', 'community', 'public'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'visibility.required' => 'Visibilitas jurnal wajib dipilih.',
            'visibility.in' => 'Visibilitas jurnal harus private, community, atau public.',
        ];
    }
}
