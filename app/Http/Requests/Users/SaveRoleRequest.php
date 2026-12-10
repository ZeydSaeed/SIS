<?php

namespace App\Http\Requests\Users;

class SaveRoleRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.roles.manage'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'copy_from_role_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
