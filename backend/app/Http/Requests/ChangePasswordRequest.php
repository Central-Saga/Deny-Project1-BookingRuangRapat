<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Audit 496 Parameter SEC (Issue #177):
 * FormRequest untuk perubahan password dengan Password::min(8).
 */
class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        $currentPassword = $this->input('current_password')
            ?? $this->input('old_password')
            ?? $this->input('currentPassword')
            ?? $this->input('oldPassword')
            ?? $this->input('password_lama');

        $newPassword = $this->input('new_password')
            ?? $this->input('newPassword')
            ?? $this->input('password_baru');

        // Jika klien mengirim { password: <lama>, new_password: <baru> }
        if ($currentPassword === null && $newPassword !== null && $this->filled('password')) {
            $currentPassword = $this->input('password');
        }

        if ($currentPassword !== null) {
            $merge['current_password'] = $currentPassword;
        }

        if ($newPassword !== null) {
            $merge['password'] = $newPassword;
        }

        $confirmation = $this->input('password_confirmation')
            ?? $this->input('new_password_confirmation')
            ?? $this->input('confirm_password')
            ?? $this->input('confirmPassword')
            ?? $this->input('newPasswordConfirmation');

        if ($confirmation !== null) {
            $merge['password_confirmation'] = $confirmation;
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::min(8)],
            'password_confirmation' => ['sometimes', 'nullable', 'string', 'same:password'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password minimal harus 8 karakter.',
            'password_confirmation.same' => 'Konfirmasi password tidak cocok.',
        ];
    }
}
