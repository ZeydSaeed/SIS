<?php

namespace App\Http\Requests\Grading;

/** Approve (2), reject (3) or cancel (4) an adjustment or exemption. */
final class DecideRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'decision' => ['required', 'integer', 'in:2,3,4'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
