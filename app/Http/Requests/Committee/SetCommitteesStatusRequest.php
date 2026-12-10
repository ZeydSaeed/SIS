<?php

namespace App\Http\Requests\Committee;

class SetCommitteesStatusRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'committee_ids' => ['required', 'array', 'min:1', 'max:100'],
            'committee_ids.*' => ['integer', 'min:1'],
            'status' => ['required', 'integer', 'in:1,2'],
        ];
    }
}
