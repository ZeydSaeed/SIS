<?php

namespace App\Http\Requests\Committee;

class GrantExtensionRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.extensions';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'deadline_id' => ['required', 'integer', 'min:1'],
            'teacher_ids' => ['required', 'array', 'min:1', 'max:200'],
            'teacher_ids.*' => ['integer', 'min:1'],
            'until' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
