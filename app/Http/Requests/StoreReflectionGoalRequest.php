<?php

namespace App\Http\Requests;

use App\Models\ReflectionGoal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReflectionGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReflectionGoal::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'target_date' => ['nullable', 'date'],
            'journal_entry_ids' => ['nullable', 'array'],
            'journal_entry_ids.*' => [
                'integer',
                Rule::exists('journal_entries', 'id')->where(fn ($query) => $query->where('user_id', $this->user()?->id)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul tujuan refleksi wajib diisi.',
            'title.max' => 'Judul tujuan refleksi maksimal 150 karakter.',
            'target_date.date' => 'Format tanggal target tidak valid.',
            'journal_entry_ids.*.exists' => 'Jurnal yang ditautkan tidak ditemukan atau bukan milik Anda.',
        ];
    }
}
