<?php

namespace App\Http\Requests;

use App\Models\JournalEntry;
use App\Support\JournalContent;
use App\Support\JournalTagInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateJournalEntryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $journalEntry = $this->route('journalEntry');
        $user = $this->user();

        if (! ($journalEntry instanceof JournalEntry) || $user === null || ! $user->can('update', $journalEntry)) {
            return false;
        }

        // Akun restricted dilarang mengubah jurnal menjadi community/public maupun memublikasikan ulang konten komunitas/publik
        $targetVisibility = $this->input('visibility', $journalEntry->visibility);
        if (is_string($targetVisibility) && in_array($targetVisibility, ['community', 'public'], true)) {
            return $user->can('publishToCommunity', $journalEntry);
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
        $journalEntry = $this->route('journalEntry');
        $existingTagIds = $journalEntry instanceof JournalEntry
            ? $journalEntry->tags()->pluck('tags.id')->all()
            : [];
        $currentPromptId = $journalEntry instanceof JournalEntry
            ? $journalEntry->reflection_prompt_id
            : null;

        // PATCH mengizinkan pembaruan parsial; PUT tetap mewajibkan field inti jurnal
        $requiredUnlessPatch = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'title' => [...$requiredUnlessPatch, 'string', 'max:255'],
            'content' => [...$requiredUnlessPatch, 'string'],
            'reflection_prompt_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('reflection_prompts', 'id')->where(function ($query) use ($currentPromptId): void {
                    $query->where('is_active', true);
                    if ($currentPromptId !== null) {
                        $query->orWhere('id', $currentPromptId);
                    }
                }),
            ],
            // Pengarsipan wajib melalui endpoint dan policy archive, bukan route update
            'status' => [...$requiredUnlessPatch, 'string', Rule::in(['draft', 'published'])],
            'visibility' => [...$requiredUnlessPatch, 'string', Rule::in(['private', 'community', 'public'])],
            'energy_score' => ['sometimes', 'nullable', 'integer', 'between:-5,5'],
            'sync_tags' => ['sometimes', 'boolean'],
            'tags' => ['sometimes', 'nullable', 'array'],
            'tags.*' => [
                'integer',
                Rule::exists('tags', 'id')->where(function ($query) use ($existingTagIds): void {
                    $query->where('is_active', true);
                    if ($existingTagIds !== []) {
                        $query->orWhereIn('id', $existingTagIds);
                    }
                }),
            ],
            'tag_names' => ['sometimes', 'nullable', 'array', 'max:20'],
            'tag_names.*' => [
                'string',
                'min:1',
                'max:50',
                'regex:/^[a-z0-9._-]+$/',
            ],
            'sync_goals' => ['sometimes', 'boolean'],
            'goals' => ['sometimes', 'nullable', 'array'],
            'goals.*' => [
                'integer',
                Rule::exists('reflection_goals', 'id')
                    ->where('user_id', $this->user()?->id ?? 0)
                    ->whereIn('status', ['active', 'completed']),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('tag_names.*')) {
                    return;
                }

                $journalEntry = $this->route('journalEntry');
                $existingTagNamesLower = $journalEntry instanceof JournalEntry
                    ? $journalEntry->tags()
                        ->pluck('tags.name')
                        ->map(fn (string $name): string => Str::lower($name))
                        ->all()
                    : [];

                JournalTagInput::validateActiveTagNames(
                    $validator,
                    $this->input('tag_names'),
                    $existingTagNamesLower
                );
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
            'status.in' => 'Status pembaruan jurnal hanya boleh draft atau published; gunakan aksi arsip untuk mengarsipkan jurnal.',
            'reflection_prompt_id.exists' => 'Pertanyaan panduan yang dipilih tidak tersedia atau sudah nonaktif.',
            'energy_score.between' => 'Energy Score harus berada pada rentang -5 sampai 5.',
            'tags.*.exists' => 'Tag baru yang dipilih tidak valid atau sudah dinonaktifkan.',
            'tag_names.max' => 'Maksimal 20 tag per jurnal.',
            'tag_names.*.regex' => 'Nama tag hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.',
            'tag_names.*.max' => 'Panjang setiap tag maksimal 50 karakter.',
        ];
    }
}
