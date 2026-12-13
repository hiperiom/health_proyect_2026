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
        $rawAppName = $this->input('app_name');

        if (is_string($rawAppName)) {
            $normalized = trim((string) (preg_replace('/\s+/', ' ', $rawAppName) ?? $rawAppName));
            $this->merge([
                'app_name' => $normalized,
            ]);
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'app_name' => 'nombre de la aplicación',
        ];
    }
}
