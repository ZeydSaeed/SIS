<?php

namespace App\Http\Requests\Users;

use App\Application\Users\Commands\SetUserDepartmentsHandler;

/** «الأقسام» of the selected accounts (PD-018): granted with the roles, by whoever may give roles. */
class SetUserDepartmentsRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.users.roles'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:'.SetUserDepartmentsHandler::MAX_USERS],
            'user_ids.*' => ['integer', 'min:1'],
            'department_ids' => ['present', 'array', 'max:100'],
            'department_ids.*' => ['integer', 'min:1'],
        ];
    }
}
