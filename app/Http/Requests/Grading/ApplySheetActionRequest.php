<?php

namespace App\Http\Requests\Grading;

/** «الإجراءات»: set one state on the chosen sheets (a reason when going back). */
final class ApplySheetActionRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            // The state to set (owner's request, 2026-12-05): مسودة، قيد المراجعة، معتمد، مقفل. Going back needs a reason
            // (checked per sheet by the workflow); «مُرسل» is the teacher's own step.
            'target' => ['required', 'integer', 'in:1,3,4,5'],
            'note' => ['nullable', 'string', 'max:500'],
            'sheet_ids' => ['required', 'array', 'min:1', 'max:500'],
            'sheet_ids.*' => ['integer', 'min:1'],
        ];
    }
}
