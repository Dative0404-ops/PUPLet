<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRoleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }

    /**
     * The validated role, as the enum.
     *
     * `role` is a privilege field: it is never mass assigned. The controller
     * hands this straight to UserService, which writes it through the model's
     * `changeRole()` method.
     */
    public function role(): Role
    {
        return Role::from((string) $this->validated('role'));
    }
}
