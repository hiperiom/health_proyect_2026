<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class VerifyPasswordResetCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawCode = (string) $this->input('otp_code', '');

        $this->merge([
            'otp_code' => preg_replace('/\D+/', '', $rawCode) ?? '',
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'otp_code' => ['required', 'string', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'otp_code.required' => 'Ingresa el código de verificación de 6 dígitos.',
            'otp_code.string' => 'El código de verificación no es válido.',
            'otp_code.digits' => 'El código de verificación debe contener exactamente 6 dígitos numéricos.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $email = $this->session()->get('password_recovery.email');

                if (! is_string($email) || trim($email) === '') {
                    $validator->errors()->add(
                        'otp_code',
                        'Tu sesión de recuperación expiró. Ingresa tu correo electrónico nuevamente.',
                    );
                }
            },
        ];
    }
}
