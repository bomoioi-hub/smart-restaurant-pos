<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('users.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => mb_strtolower(trim((string) $this->input('username'))),
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null,
            'is_active' => $this->boolean('is_active'),
            'must_change_password' => $this->boolean('must_change_password'),
        ]);
    }

    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->route('user');
        $creating = $target === null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($target?->id)],
            'email' => ['nullable', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($target?->id)],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'password' => [$creating ? 'required' : 'nullable', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
            'must_change_password' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama', 'role_id' => 'peran', 'is_active' => 'status aktif'];
    }

    public function messages(): array
    {
        return ['username.regex' => 'Username hanya boleh huruf kecil, angka, titik, garis bawah, atau tanda hubung.'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $actor = $this->user();
            /** @var User|null $target */
            $target = $this->route('user');
            $role = Role::find($this->input('role_id'));

            // Hanya Super Admin yang boleh memberikan atau mencabut peran Super Admin.
            $touchesSuperAdmin = $role?->isSuperAdmin() || $target?->isSuperAdmin();
            if ($touchesSuperAdmin && ! $actor->isSuperAdmin()) {
                $validator->errors()->add('role_id', 'Hanya Super Admin yang dapat mengelola akun Super Admin.');
            }

            if ($target && $target->is($actor)) {
                if ((int) $this->input('role_id') !== $actor->role_id) {
                    $validator->errors()->add('role_id', 'Anda tidak dapat mengubah peran akun sendiri.');
                }
                if (! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', 'Anda tidak dapat menonaktifkan akun sendiri.');
                }
            }
        }];
    }
}
