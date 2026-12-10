<?php

namespace App\Http\Requests\Users;

use App\Application\Users\Commands\SetUsersStatusHandler;

class SetUsersStatusRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.users.status'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:'.SetUsersStatusHandler::MAX_USERS],
            'user_ids.*' => ['integer', 'min:1'],
            'status' => ['required', 'integer', 'in:1,2'],
        ];
    }
}
