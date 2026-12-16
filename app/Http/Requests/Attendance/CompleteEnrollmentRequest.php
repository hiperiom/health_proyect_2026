<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class CompleteEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewStaffAttendance') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:16', 'max:128'],
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
            'public_key_pem' => ['required', 'string', 'min:64', 'max:4096'],
            'pin' => ['required', 'string', 'regex:/^\d{4,8}$/'],
            'device_label' => ['required', 'string', 'min:2', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => 'Ingresa el token de enrolamiento de un solo uso.',
            'otp.required' => 'Ingresa el código OTP de 6 dígitos.',
            'otp.regex' => 'El OTP debe tener exactamente 6 dígitos numéricos.',
            'public_key_pem.required' => 'No se generó la clave pública ECDSA en el dispositivo.',
            'pin.required' => 'Define un PIN de fichaje entre 4 y 8 dígitos.',
            'pin.regex' => 'El PIN de fichaje debe contener entre 4 y 8 dígitos numéricos.',
            'device_label.required' => 'Asigna un nombre identificador al dispositivo.',
        ];
    }
}
