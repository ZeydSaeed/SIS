<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\RequiresExamIdempotencyKey;
use Illuminate\Foundation\Http\FormRequest;

/** «ترويسة سجل الدرجات»: the heading's text boxes and margins (shape checked here, values by the handler; grading configure). */
final class RegisterHeadingRequest extends FormRequest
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
            'template' => ['required', 'array'],
            'template.height' => ['required', 'numeric', 'between:30,600'],
            'template.border' => ['required', 'boolean'],
            'template.margins' => ['required', 'array'],
            'template.margins.*' => ['numeric', 'between:0,120'],
            'template.boxes' => ['present', 'array', 'max:40'],
            'template.boxes.*.id' => ['required', 'string', 'regex:/^[a-z0-9-]{1,24}$/'],
            'template.boxes.*.text' => ['present', 'nullable', 'string', 'max:500'],
            'template.boxes.*.x' => ['required', 'numeric', 'between:0,100'],
            'template.boxes.*.y' => ['required', 'numeric', 'between:0,600'],
            'template.boxes.*.w' => ['required', 'numeric', 'between:3,100'],
            'template.boxes.*.font' => ['required', 'string', 'in:Segoe UI,Tahoma,Calibri,Aptos'],
            'template.boxes.*.size' => ['required', 'integer', 'between:8,48'],
            'template.boxes.*.bold' => ['boolean'],
            'template.boxes.*.italic' => ['boolean'],
            'template.boxes.*.underline' => ['boolean'],
            'template.boxes.*.align' => ['required', 'string', 'in:right,center,left,justify'],
            'template.boxes.*.color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'school_id' => ['prohibited'],
        ];
    }
}
