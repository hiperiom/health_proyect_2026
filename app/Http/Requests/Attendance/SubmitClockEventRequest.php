<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitClockEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewStaffAttendance') ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'device_uuid' => ['required', 'uuid'],
            'challenge_uuid' => ['required', 'uuid'],
            'nonce' => ['required', 'string', 'min:16', 'max:96'],
            'event_type' => ['required', 'string', Rule::in(AttendanceEventType::operationalValues())],
            'pin' => ['required', 'string', 'regex:/^\d{4,8}$/'],
            'signature' => ['required', 'string', 'min:32', 'max:1024'],
            'client_timestamp' => ['required', 'string', 'max:64'],
            'client_reported_at' => ['nullable', 'date'],
            'is_coverage_shift' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.required' => 'Ingresa tu PIN de fichaje.',
            'pin.regex' => 'El PIN debe tener entre 4 y 8 dígitos numéricos.',
            'event_type.in' => 'El tipo de evento debe ser clock_in, pause_start, pause_end o clock_out.',
            'signature.required' => 'Se requiere la firma criptográfica del dispositivo.',
        ];
    }
}
