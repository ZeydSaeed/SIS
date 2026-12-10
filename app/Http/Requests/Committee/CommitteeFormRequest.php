<?php

namespace App\Http\Requests\Committee;

use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use Illuminate\Foundation\Http\FormRequest;

/** An «اللجنة الامتحانية» write: the user must hold `permission()` (the route checks it too). */
abstract class CommitteeFormRequest extends FormRequest
{
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && app(AuthorizationServiceInterface::class)->userHasPermission($user, $this->permission());
    }

    /** @return list<int> */
    public function ids(string $key): array
    {
        return array_values(array_map('intval', (array) $this->validated($key, [])));
    }

    public function optionalId(string $key): ?int
    {
        $value = $this->validated($key);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
