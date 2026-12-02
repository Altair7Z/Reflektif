<?php

namespace App\Http\Requests;

use App\Models\ReflectionGoal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReflectionGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reflectionGoal = $this->route('reflectionGoal');

        return $reflectionGoal instanceof ReflectionGoal
            && ($this->user()?->can('update', $reflectionGoal) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isPatch = $this->isMethod('PATCH');

        return [
            'title' => [$isPatch ? 'sometimes' : 'required', 'string', 'max:150'],
            'description' => $isPatch ? ['sometimes', 'nullable', 'string'] : ['nullable', 'string'],
            'status' => [$isPatch ? 'sometimes' : 'required', 'string', Rule::in(['active', 'completed', 'archived'])],
            'target_date' => $isPatch ? ['sometimes', 'nullable', 'date'] : ['nullable', 'date'],
            'journal_entry_ids' => $isPatch ? ['sometimes', 'nullable', 'array'] : ['nullable', 'array'],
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
            'status.in' => 'Status tujuan harus active, completed, atau archived.',
            'target_date.date' => 'Format tanggal target tidak valid.',
            'journal_entry_ids.*.exists' => 'Jurnal yang ditautkan tidak ditemukan atau bukan milik Anda.',
        ];
    }
}
