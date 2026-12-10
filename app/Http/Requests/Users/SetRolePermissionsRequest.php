<?php

namespace App\Http\Requests\Users;

class SetRolePermissionsRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.roles.permissions'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'codes' => ['present', 'array', 'max:500'],
            'codes.*' => ['string', 'max:100'],
        ];
    }
}
