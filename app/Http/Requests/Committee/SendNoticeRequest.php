<?php

namespace App\Http\Requests\Committee;

class SendNoticeRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.notify';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'deadline_id' => ['nullable', 'integer', 'min:1'],
            'kind' => ['required', 'integer', 'in:1,2,3,4'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
            // Missing = every teacher of the year.
            'teacher_ids' => ['nullable', 'array', 'max:1000'],
            'teacher_ids.*' => ['integer', 'min:1'],
        ];
    }
}
