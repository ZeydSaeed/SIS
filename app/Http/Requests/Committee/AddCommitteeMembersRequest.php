<?php

namespace App\Http\Requests\Committee;

class AddCommitteeMembersRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'committee_id' => ['required', 'integer', 'min:1'],
            'teacher_ids' => ['required', 'array', 'min:1', 'max:100'],
            'teacher_ids.*' => ['integer', 'min:1'],
            'role' => ['required', 'integer', 'in:1,2,3,4'],
        ];
    }
}
