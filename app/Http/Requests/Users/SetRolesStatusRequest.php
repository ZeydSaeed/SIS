<?php

namespace App\Http\Requests\Users;

class SetRolesStatusRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.roles.manage'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role_ids' => ['required', 'array', 'min:1', 'max:200'],
            'role_ids.*' => ['integer', 'min:1'],
            'active' => ['required', 'boolean'],
        ];
    }
}
