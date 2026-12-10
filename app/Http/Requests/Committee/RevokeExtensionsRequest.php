<?php

namespace App\Http\Requests\Committee;

class RevokeExtensionsRequest extends CommitteeFormRequest
{
    protected function permission(): string
    {
        return 'committee.extensions';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'extension_ids' => ['required', 'array', 'min:1', 'max:200'],
            'extension_ids.*' => ['integer', 'min:1'],
        ];
    }
}
