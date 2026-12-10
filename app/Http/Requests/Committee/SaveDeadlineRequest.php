<?php

namespace App\Http\Requests\Committee;

class SaveDeadlineRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.deadlines';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:150'],
            'item_id' => ['nullable', 'integer', 'min:1'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['nullable', 'integer', 'min:1'],
            'section_id' => ['nullable', 'integer', 'min:1'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['required', 'date'],
            'submit_by' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
