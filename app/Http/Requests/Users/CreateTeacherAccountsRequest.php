<?php

namespace App\Http\Requests\Users;

use App\Application\Users\Commands\CreateTeacherAccountsHandler;

class CreateTeacherAccountsRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.users.create', 'security.users.link_teacher', 'security.users.roles'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Empty / missing = every teacher of the school without an account.
            'teacher_ids' => ['nullable', 'array', 'max:'.CreateTeacherAccountsHandler::MAX_TEACHERS],
            'teacher_ids.*' => ['integer', 'min:1'],
        ];
    }
}
