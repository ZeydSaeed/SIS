<?php

namespace App\Http\Requests\Users;

/** «إضافة مستخدم» / «تعديل المستخدم». Linking a teacher and giving roles need their own permissions too. */
class SaveUserAccountRequest extends UsersFormRequest
{
    protected function permissions(): array
    {
        $codes = [$this->route('user') === null ? 'security.users.create' : 'security.users.update'];
        if ($this->filled('teacher_id')) {
            $codes[] = 'security.users.link_teacher';
        }
        if ($this->filled('password') && $this->route('user') !== null) {
            $codes[] = 'security.users.password';
        }
        if ((array) $this->input('role_ids', []) !== []) {
            $codes[] = 'security.users.roles';
        }

        return $codes;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'staff_code' => ['nullable', 'string', 'max:30'],
            'password' => [$this->route('user') === null ? 'required' : 'nullable', 'string', 'max:128'],
            'must_change_password' => ['boolean'],
            'teacher_id' => ['nullable', 'integer', 'min:1'],
            'role_ids' => ['array', 'max:20'],
            'role_ids.*' => ['integer', 'min:1'],
            'status' => ['prohibited'],
            'school_id' => ['prohibited'],
        ];
    }
}
