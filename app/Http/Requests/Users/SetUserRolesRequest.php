<?php

namespace App\Http\Requests\Users;

use App\Application\Users\Commands\SetUserRolesHandler;

class SetUserRolesRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.users.roles'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:'.SetUserRolesHandler::MAX_USERS],
            'user_ids.*' => ['integer', 'min:1'],
            'add_role_ids' => ['array', 'max:50'],
            'add_role_ids.*' => ['integer', 'min:1'],
            'remove_role_ids' => ['array', 'max:50'],
            'remove_role_ids.*' => ['integer', 'min:1'],
        ];
    }
}
