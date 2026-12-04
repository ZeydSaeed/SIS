<?php

namespace App\Http\Requests\Grading;

/** One workflow step of a sheet. */
final class SheetTransitionRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'action' => ['required', 'string', 'in:submit,take,approve,return,lock,reopen'],
            'note' => ['nullable', 'string', 'max:500'],
            'lock_version' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
