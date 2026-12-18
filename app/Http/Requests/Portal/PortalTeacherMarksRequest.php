<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The teacher portal's marks of one sheet (DEC-086), or — without `rows` — its «إرسال للاعتماد». Shapes only: who may
 * enter what (own assignments, entry window, teacher access, committee deadlines, sheet status) is the gradebook
 * handlers' rule, run with the teacher's internal account.
 */
final class PortalTeacherMarksRequest extends FormRequest
{
    /**
     * @security-exception DEC-086: the portal holds no staff session — the holder comes from the opened code portal
     * (PortalGate, `holder` routes only) and every rule is checked by the gradebook handlers on its internal account.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'item_id' => ['required', 'integer', 'min:1'],
            'lock_version' => ['nullable', 'integer', 'min:0'],
            'rows' => ['sometimes', 'array', 'max:2000'],
            'rows.*.enrollment_id' => ['required_with:rows', 'integer', 'min:1'],
            'rows.*.item_id' => ['required_with:rows', 'integer', 'min:1'],
            'rows.*.value' => ['nullable', 'string', 'max:20'],
        ];
    }
}
