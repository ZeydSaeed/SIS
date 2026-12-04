<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\RequiresExamIdempotencyKey;
use Illuminate\Foundation\Http\FormRequest;

/** «التنسيق الشرطي» of the marks: up to 12 colour rules on the mark's share of its maximum. (grading configure, checked by the controller) */
final class GradingFormatRequest extends FormRequest
{
    use RequiresExamIdempotencyKey;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'version' => ['nullable', 'integer', 'min:1'],
            'settings' => ['present', 'array'],
            'settings.enabled' => ['required', 'boolean'],
            'settings.rules' => ['present', 'array', 'max:12'],
            'settings.rules.*.from' => ['required', 'numeric', 'between:0,100'],
            'settings.rules.*.to' => ['required', 'numeric', 'between:0,100', 'gte:settings.rules.*.from'],
            'settings.rules.*.color' => ['required', 'string', 'in:red,orange,yellow,lime,green,teal,blue,steel'],
            'settings.rules.*.bold' => ['nullable', 'boolean'],
            'school_id' => ['prohibited'],
        ];
    }
}
