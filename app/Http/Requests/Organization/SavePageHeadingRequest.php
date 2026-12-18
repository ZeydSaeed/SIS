<?php

namespace App\Http\Requests\Organization;

use App\Application\Organization\Support\PageHeadingTemplate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «ترويسة الصفحات»: the school's one heading — its text boxes, margins, fill and frame (shape checked here; the values by
 * PageHeadingTemplate in the handler, which also checks `organization.heading.manage`).
 */
final class SavePageHeadingRequest extends FormRequest
{
    use RequiresOrganizationIdempotencyKey;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hex = 'regex:/^#[0-9a-fA-F]{6}$/';

        return [
            'template' => ['required', 'array'],
            'template.height' => ['required', 'numeric', 'between:30,600'],
            'template.border' => ['required', 'boolean'],
            'template.borderColor' => ['sometimes', 'string', $hex],
            'template.borderWidth' => ['sometimes', 'numeric', 'between:0.5,8'],
            'template.borderStyle' => ['sometimes', 'string', 'in:'.implode(',', PageHeadingTemplate::BORDER_STYLES)],
            'template.fill' => ['sometimes', 'nullable', 'string', $hex],
            'template.margins' => ['required', 'array'],
            'template.margins.*' => ['numeric', 'between:0,120'],
            'template.boxes' => ['present', 'array', 'max:40'],
            'template.boxes.*.id' => ['required', 'string', 'regex:/^[a-z0-9-]{1,24}$/'],
            'template.boxes.*.text' => ['present', 'nullable', 'string', 'max:500'],
            'template.boxes.*.x' => ['required', 'numeric', 'between:0,100'],
            'template.boxes.*.y' => ['required', 'numeric', 'between:0,600'],
            'template.boxes.*.w' => ['required', 'numeric', 'between:3,100'],
            'template.boxes.*.font' => ['required', 'string', 'in:'.implode(',', PageHeadingTemplate::FONTS)],
            'template.boxes.*.size' => ['required', 'integer', 'between:8,48'],
            'template.boxes.*.bold' => ['boolean'],
            'template.boxes.*.italic' => ['boolean'],
            'template.boxes.*.underline' => ['boolean'],
            'template.boxes.*.align' => ['required', 'string', 'in:'.implode(',', PageHeadingTemplate::ALIGNS)],
            'template.boxes.*.color' => ['required', 'string', $hex],
            'school_id' => ['prohibited'],
        ];
    }
}
