<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAdminUserRolesRequest extends FormRequest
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

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $targetUser = $this->route('user');
                $actingAdmin = $this->user();

                if (! $targetUser instanceof User || $actingAdmin === null) {
                    return;
                }

                if ($targetUser->id === $actingAdmin->id) {
                    $adminRole = Role::query()->where('name', 'admin')->first();
                    $submittedRoleIds = array_map('intval', (array) $this->input('role_ids', []));

                    if ($adminRole !== null && ! in_array($adminRole->id, $submittedRoleIds, true)) {
                        $validator->errors()->add('role_ids', 'Admin tidak boleh menghapus role admin dari akunnya sendiri.');
                    }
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
            'role_ids.required' => 'Minimal satu role master harus dipilih.',
            'role_ids.min' => 'Minimal satu role master harus dipilih.',
            'role_ids.*.exists' => 'Role yang dipilih tidak valid atau bukan role master.',
        ];
    }
}
