<?php

namespace App\Http\Requests\Committee;

class MarkNoticesReadRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'grades.view';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notice_ids' => ['required', 'array', 'min:1', 'max:500'],
            'notice_ids.*' => ['integer', 'min:1'],
        ];
    }
}
