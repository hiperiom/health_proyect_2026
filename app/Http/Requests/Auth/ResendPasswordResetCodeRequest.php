<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ResendPasswordResetCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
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
