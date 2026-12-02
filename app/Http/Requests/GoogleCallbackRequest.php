<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\Attributes\RedirectToRoute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi parameter callback OAuth Google dan arahkan error ke halaman pengaturan recall.
 */
#[RedirectToRoute('settings.recall.edit')]
class GoogleCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', JournalEntry::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'state' => ['required', 'string'],
            'code' => ['required_without:error', 'nullable', 'string'],
            'error' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'state.required' => 'Parameter state OAuth Google wajib ada.',
            'code.required_without' => 'Kode otorisasi Google tidak ditemukan pada respons callback.',
        ];
    }
}
