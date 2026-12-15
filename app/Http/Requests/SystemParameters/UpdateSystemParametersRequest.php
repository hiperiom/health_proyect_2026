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
        ];
    }
}
