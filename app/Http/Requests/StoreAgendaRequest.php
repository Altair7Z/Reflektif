<?php

namespace App\Http\Requests;

use App\Models\Agenda;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAgendaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Agenda::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge([
                'title' => trim($this->input('title')),
            ]);
        }

        if ($this->input('scheduled_date') === '') {
            $this->merge(['scheduled_date' => null]);
        }

        if ($this->input('scheduled_time') === '') {
            $this->merge(['scheduled_time' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'period' => ['required', 'string', Rule::in(['daily', 'weekly'])],
            'scheduled_date' => ['nullable', 'date'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'sync_to_google' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul agenda wajib diisi.',
            'title.min' => 'Judul agenda minimal 2 karakter.',
            'title.max' => 'Judul agenda maksimal 150 karakter.',
            'period.required' => 'Kategori waktu agenda wajib dipilih.',
            'period.in' => 'Kategori agenda harus berupa Hari Ini atau Mingguan.',
            'scheduled_date.date' => 'Format tanggal agenda tidak valid.',
            'scheduled_time.date_format' => 'Format jam agenda harus HH:MM (misalnya 09:00).',
        ];
    }
}
