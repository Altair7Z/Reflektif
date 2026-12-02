<?php

namespace App\Http\Requests;

use App\Models\ContentReport;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AssignModerationReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('contentReport');
        $user = $this->user();

        if (! $report instanceof ContentReport || $user === null) {
            return false;
        }

        if (! $user->can('assign', $report)) {
            return false;
        }

        if (! $user->hasRole('admin') && $this->filled('assigned_moderator_id')) {
            return (int) $this->input('assigned_moderator_id') === $user->id;
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();

        if ($user !== null && ! $user->hasRole('admin') && ! $this->has('assigned_moderator_id')) {
            $this->merge([
                'assigned_moderator_id' => $user->id,
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'assigned_moderator_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assigned_moderator_id.required' => 'Moderator tujuan penugasan wajib dipilih.',
            'assigned_moderator_id.exists' => 'Moderator yang dipilih tidak ditemukan.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $moderatorId = (int) $this->input('assigned_moderator_id');
                $assignee = User::query()->with('roles')->find($moderatorId);

                if ($assignee === null || $assignee->account_status !== 'active' || ! $assignee->hasRole('moderator')) {
                    $validator->errors()->add('assigned_moderator_id', 'Pengguna yang dipilih bukan moderator aktif yang berwenang.');
                }
            },
        ];
    }
}
