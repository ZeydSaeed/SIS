<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

/** «البوابات الأكاديمية»: the ID code as typed (any form; the handler normalises it) and «تذكّر هذا الجهاز». */
final class OpenPortalRequest extends FormRequest
{
    /**
     * @security-exception PD-038: the portals' public sign-in form — anyone may submit a code; the handler admits only
     * the active code of an active holder of this portal's kind, with the wrong-code limits checked first.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'اكتب رقمك التعريفي.',
            'code.max' => 'هذا الرقم التعريفي غير معروف.',
        ];
    }
}
