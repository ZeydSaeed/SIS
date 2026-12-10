<?php

namespace App\Http\Requests\Committee;

class SaveCommitteeRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', 'integer', 'in:1,2'],
            'decree_no' => ['nullable', 'string', 'max:60'],
            'formed_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
