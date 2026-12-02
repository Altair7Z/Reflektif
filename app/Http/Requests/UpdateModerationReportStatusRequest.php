<?php

namespace App\Http\Requests;

use App\Models\ContentReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateModerationReportStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('contentReport');
        $user = $this->user();

        return $report instanceof ContentReport
            && $user !== null
            && $user->can('updateStatus', $report);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $report = $this->route('contentReport');
        $allowedNextStatuses = match ($report?->status) {
            'pending' => ['in_review'],
            'in_review' => ['resolved', 'rejected'],
            default => [],
        };

        return [
            'status' => ['required', 'string', Rule::in($allowedNextStatuses)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Perubahan status laporan tidak valid untuk status laporan saat ini.',
        ];
    }
}
