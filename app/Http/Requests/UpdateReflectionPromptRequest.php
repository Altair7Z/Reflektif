<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReflectionPromptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || $user->account_status !== 'active') {
            return false;
        }

        $user->loadMissing('roles');

        return $user->hasRole('admin');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => trim($this->input('title'))]);
        }

        if (is_string($this->input('topic'))) {
            $this->merge(['topic' => trim($this->input('topic'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isPatch = $this->isMethod('PATCH');

        return [
            'title' => [$isPatch ? 'sometimes' : 'required', 'string', 'max:150'],
            'question' => [$isPatch ? 'sometimes' : 'required', 'string'],
            'topic' => [$isPatch ? 'sometimes' : 'required', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul prompt refleksi wajib diisi.',
            'title.max' => 'Judul prompt refleksi maksimal 150 karakter.',
            'question.required' => 'Pertanyaan prompt wajib diisi.',
            'topic.required' => 'Topik prompt wajib diisi.',
            'topic.max' => 'Topik prompt maksimal 50 karakter.',
        ];
    }
}
