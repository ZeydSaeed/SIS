<?php

namespace App\Http\Requests\Committee;

class RecordSheetAuditsRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.audit';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sheet_ids' => ['required', 'array', 'min:1', 'max:300'],
            'sheet_ids.*' => ['integer', 'min:1'],
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'verdict' => ['required', 'integer', 'in:1,2'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
