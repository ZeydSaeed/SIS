<?php

namespace App\Http\Requests\Users;

use App\Application\Users\Commands\ResetUserPasswordHandler;

class ResetUserPasswordRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.users.password'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:'.ResetUserPasswordHandler::MAX_USERS],
            'user_ids.*' => ['integer', 'min:1'],
            'password' => ['nullable', 'string', 'max:128'],
            'must_change_password' => ['boolean'],
        ];
    }
}
