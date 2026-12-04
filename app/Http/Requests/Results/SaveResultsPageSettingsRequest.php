<?php

namespace App\Http\Requests\Results;

use App\Http\Requests\Exams\RequiresExamIdempotencyKey;
use App\Infrastructure\Persistence\Eloquent\TermResultRecord;
use Illuminate\Foundation\Http\FormRequest;

/** Save one «النتائج» page's settings: a viewer of the official results; the command checks results.finalize. */
final class SaveResultsPageSettingsRequest extends FormRequest
{
    use RequiresExamIdempotencyKey;

    public function authorize(): bool
    {
        return $this->user()?->can('viewOfficial', TermResultRecord::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'settings' => ['present', 'array'],
            'version' => ['nullable', 'integer', 'min:1'],
            'school_id' => ['prohibited'],
        ];
    }
}
