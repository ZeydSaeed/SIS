<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use Illuminate\Foundation\Http\FormRequest;

/** A «المستخدمون والصلاحيات» write: the user must hold each of `permissions()` (the route also checks the first). */
abstract class UsersFormRequest extends FormRequest
{
    /** @return list<string> */
    abstract protected function permissions(): array;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $authorization = app(AuthorizationServiceInterface::class);
        foreach ($this->permissions() as $code) {
            if (! $authorization->userHasPermission($user, $code)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<int> */
    public function ids(string $key): array
    {
        return array_values(array_map('intval', (array) $this->validated($key, [])));
    }
}
