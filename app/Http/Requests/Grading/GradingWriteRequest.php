<?php

namespace App\Http\Requests\Grading;

use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Http\Requests\Exams\RequiresExamIdempotencyKey;
use App\Security\Context\SchoolContext;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of every «نظام الدرجات» write: a signed-in user who may view grading in the request's school, an idempotency
 * key, and no school, status or other sensitive field smuggled in the body. The command checks the exact ability.
 */
abstract class GradingWriteRequest extends FormRequest
{
    use RequiresExamIdempotencyKey;

    public function authorize(): bool
    {
        $user = $this->user();
        $schoolId = app(SchoolContext::class)->id();

        return $user !== null && $schoolId !== null
            && app(GradingAuthorityPort::class)->allows((int) $user->id, $schoolId, GradingAbility::View);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->writeRules(), ['id' => ['prohibited']], SecuritySensitiveFieldGuard::prohibitedRules());
    }

    /** @return array<string, mixed> */
    abstract protected function writeRules(): array;
}
