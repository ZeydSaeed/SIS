<?php

namespace App\Http\Requests\Committee;

class CancelDeadlinesRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.deadlines';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'deadline_ids' => ['required', 'array', 'min:1', 'max:200'],
            'deadline_ids.*' => ['integer', 'min:1'],
        ];
    }
}
