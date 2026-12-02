<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use App\Support\JournalContent;
use App\Support\JournalTagInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreJournalEntryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('create', JournalEntry::class)) {
            return false;
        }

        // Akun berstatus restricted tetap boleh membuat jurnal private, namun dilarang menerbitkan community/public
        $visibility = $this->input('visibility');
        if (is_string($visibility) && in_array($visibility, ['community', 'public'], true)) {
            return $user->can('publishToCommunity', JournalEntry::class);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('content') && is_string($this->input('content'))) {
            $this->merge([
                'content' => JournalContent::sanitize($this->input('content')),
            ]);
        }

        $parsedTagNames = JournalTagInput::extractFromRequest($this);
        if ($parsedTagNames !== null) {
            $this->merge(['tag_names' => $parsedTagNames]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->user()?->id ?? 0;

        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'reflection_prompt_id' => [
                'nullable',
                'integer',
                Rule::exists('reflection_prompts', 'id')->where('is_active', true),
            ],
            'status' => ['required', 'string', Rule::in(['draft', 'published'])],
            'visibility' => ['required', 'string', Rule::in(['private', 'community', 'public'])],
            'energy_score' => ['nullable', 'integer', 'between:-5,5'],
            'tags' => ['nullable', 'array'],
            'tags.*' => [
                'integer',
                Rule::exists('tags', 'id')->where('is_active', true),
            ],
            'tag_names' => ['nullable', 'array', 'max:20'],
            'tag_names.*' => [
                'string',
                'min:1',
                'max:50',
                'regex:/^[a-z0-9._-]+$/',
            ],
            'goals' => ['nullable', 'array'],
            'goals.*' => [
                'integer',
                Rule::exists('reflection_goals', 'id')
                    ->where('user_id', $userId)
                    ->whereIn('status', ['active', 'completed']),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('tag_names.*')) {
                    JournalTagInput::validateActiveTagNames($validator, $this->input('tag_names'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul jurnal wajib diisi.',
            'content.required' => 'Isi jurnal wajib diisi.',
            'reflection_prompt_id.exists' => 'Pertanyaan panduan yang dipilih tidak tersedia atau sudah nonaktif.',
            'energy_score.between' => 'Energy Score harus berada pada rentang -5 sampai 5.',
            'tags.*.exists' => 'Tag yang dipilih tidak valid atau sudah dinonaktifkan.',
            'tag_names.max' => 'Maksimal 20 tag per jurnal.',
            'tag_names.*.regex' => 'Nama tag hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.',
            'tag_names.*.max' => 'Panjang setiap tag maksimal 50 karakter.',
            'goals.*.exists' => 'Tujuan refleksi yang dipilih tidak valid atau sudah diarsipkan.',
        ];
    }
}
