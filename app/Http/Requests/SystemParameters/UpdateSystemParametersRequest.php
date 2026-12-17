<?php

namespace App\Http\Requests\SystemParameters;

use App\Models\SystemParameter;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemParametersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', SystemParameter::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        $rawAppName = $this->input('app_name');

        if (is_string($rawAppName)) {
            $merge['app_name'] = trim((string) (preg_replace('/\s+/', ' ', $rawAppName) ?? $rawAppName));
        }

        if ($this->has('appointment_max_file_size_mb') && is_string($this->input('appointment_max_file_size_mb'))) {
            $merge['appointment_max_file_size_mb'] = trim($this->input('appointment_max_file_size_mb'));
        }

        if ($this->has('user_private_storage_quota_mb') && is_string($this->input('user_private_storage_quota_mb'))) {
            $merge['user_private_storage_quota_mb'] = trim($this->input('user_private_storage_quota_mb'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'app_name' => [
                'required',
                'string',
                'min:2',
                'max:80',
                'regex:/^[\p{L}\p{N}\s\.\-\_&\/\(\)\+]+$/u',
            ],
            'appointment_max_file_size_mb' => [
                'sometimes',
                'required',
                'integer',
                'min:'.SystemParameter::MIN_APPOINTMENT_MAX_FILE_SIZE_MB,
                'max:'.SystemParameter::MAX_APPOINTMENT_MAX_FILE_SIZE_MB,
            ],
            'user_private_storage_quota_mb' => [
                'sometimes',
                'required',
                'integer',
                'min:'.SystemParameter::MIN_USER_PRIVATE_STORAGE_QUOTA_MB,
                'max:'.SystemParameter::MAX_USER_PRIVATE_STORAGE_QUOTA_MB,
            ],
            'auto_confirm_appointments' => [
                'sometimes',
                'boolean',
            ],
            'no_show_penalty_enabled' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'app_name.required' => 'El nombre de la aplicación es obligatorio.',
            'app_name.string' => 'El nombre de la aplicación debe ser una cadena de texto válida.',
            'app_name.min' => 'El nombre de la aplicación debe tener al menos :min caracteres.',
            'app_name.max' => 'El nombre de la aplicación no puede superar los :max caracteres.',
            'app_name.regex' => 'El nombre de la aplicación solo puede contener letras, números, espacios y los símbolos . - _ & / ( ) +.',
            'appointment_max_file_size_mb.required' => 'El peso máximo por archivo en Nueva Cita es obligatorio.',
            'appointment_max_file_size_mb.integer' => 'El peso máximo por archivo debe ser un número entero en megabytes.',
            'appointment_max_file_size_mb.min' => 'El peso máximo por archivo debe ser de al menos :min MB.',
            'appointment_max_file_size_mb.max' => 'El peso máximo por archivo no puede superar los :max MB.',
            'user_private_storage_quota_mb.required' => 'La cuota máxima de almacenamiento privado por usuario es obligatoria.',
            'user_private_storage_quota_mb.integer' => 'La cuota máxima de almacenamiento privado debe ser un número entero en megabytes.',
            'user_private_storage_quota_mb.min' => 'La cuota máxima de almacenamiento privado debe ser de al menos :min MB.',
            'user_private_storage_quota_mb.max' => 'La cuota máxima de almacenamiento privado no puede superar los :max MB.',
            'auto_confirm_appointments.boolean' => 'La confirmación automática de citas debe ser verdadero o falso.',
            'no_show_penalty_enabled.boolean' => 'La penalización por inasistencias debe ser verdadero o falso.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'app_name' => 'nombre de la aplicación',
            'appointment_max_file_size_mb' => 'peso máximo por archivo en citas',
            'user_private_storage_quota_mb' => 'cuota máxima de almacenamiento privado por usuario',
            'auto_confirm_appointments' => 'confirmación automática de citas',
            'no_show_penalty_enabled' => 'penalización por inasistencias consecutivas',
        ];
    }
}
