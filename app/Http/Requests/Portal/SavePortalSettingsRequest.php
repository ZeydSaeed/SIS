<?php

namespace App\Http\Requests\Portal;

use App\Domain\Portal\ValueObjects\PortalSettings;
use Illuminate\Foundation\Http\FormRequest;

/** «البوابات الأكاديمية» › الإعدادات (the permission is checked by the controller, on the server). */
final class SavePortalSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'students_open' => ['required', 'boolean'],
            'teachers_open' => ['required', 'boolean'],
            'remember_days' => ['required', 'integer', 'min:0', 'max:'.PortalSettings::MAX_REMEMBER_DAYS],
            'attempts_per_minute' => ['required', 'integer', 'min:1', 'max:100'],
            'attempts_per_hour' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
