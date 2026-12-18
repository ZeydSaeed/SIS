<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The committee desk's writes (DEC-088): shapes only. Who may do what (the member's role today, the committee, the
 * sheet's state, four eyes) is decided on the server by the desk controller and the committee / gradebook handlers.
 */
final class PortalCommitteeRequest extends FormRequest
{
    /**
     * @security-exception DEC-088: the portal holds no staff session — the holder comes from the opened committee desk
     * (PortalGate, `holder` routes; an active committee membership checked on every request) and each action checks the
     * member's role before the committee / gradebook handlers run on the member's internal account.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'sheet_ids' => ['sometimes', 'array', 'min:1', 'max:300'],
            'sheet_ids.*' => ['integer', 'min:1'],
            'sheet_id' => ['sometimes', 'integer', 'min:1'],
            'verdict' => ['sometimes', 'integer', 'in:1,2'],
            'decision' => ['sometimes', 'string', 'in:approve,return'],
            'note' => ['nullable', 'string', 'max:1000'],
            'title' => ['sometimes', 'string', 'max:200'],
            'body' => ['sometimes', 'string', 'max:2000'],
            'deadline_id' => ['sometimes', 'integer', 'min:1'],
            'teacher_ids' => ['sometimes', 'array', 'min:1', 'max:100'],
            'teacher_ids.*' => ['integer', 'min:1'],
            'until' => ['sometimes', 'date'],
            'reason' => ['sometimes', 'string', 'max:500'],
        ];
    }
}
