<?php

namespace App\Http\Requests\Users;

use App\Application\Users\Commands\EndUserSessionsHandler;

class EndUserSessionsRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        return ['security.users.sessions'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:'.EndUserSessionsHandler::MAX_USERS],
            'user_ids.*' => ['integer', 'min:1'],
        ];
    }
}
