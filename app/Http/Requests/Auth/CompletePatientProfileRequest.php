<?php

namespace App\Http\Requests\Auth;

use App\Enums\Gender;
use App\Enums\Nacionality;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompletePatientProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->needsPatientProfileCompletion()) {
            return false;
        }

        return $user->roles()->where('slug', 'paciente')->exists();
    }

    protected function prepareForValidation(): void
    {
        foreach (['state_id', 'municipality_id'] as $field) {
            if ($this->has($field) && $this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }

        foreach (['address', 'phone_landline'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim((string) $this->input($field));
                $this->merge([$field => $trimmed === '' ? null : $trimmed]);
            }
        }

        foreach (['first_name', 'last_name', 'dni', 'phone_mobile'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $this->merge([$field => trim((string) $this->input($field))]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $profileId = $user?->usersProfile()->value('id');
        $currentYear = (int) date('Y');

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'nacionality' => ['required', 'string', Rule::in(Nacionality::values())],
            'dni' => [
                'required',
                'string',
                'max:50',
                'regex:/^\d+$/',
                Rule::unique('users_profiles', 'dni')->ignore($profileId),
            ],
            'birth_date' => [
                'required',
                'date',
                'after_or_equal:1900-01-01',
                'before_or_equal:'.$currentYear.'-12-31',
            ],
            'gender' => ['required', 'string', Rule::in(Gender::values())],
            'phone_mobile' => ['required', 'string', 'max:30'],
            'phone_landline' => ['nullable', 'string', 'max:30'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'municipality_id' => [
                'nullable',
                'integer',
                $this->filled('state_id')
                    ? Rule::exists('municipalities', 'id')->where('state_id', $this->input('state_id'))
                    : 'exists:municipalities,id',
            ],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Ingresa tu nombre.',
            'last_name.required' => 'Ingresa tu apellido.',
            'nacionality.required' => 'Selecciona tu nacionalidad.',
            'dni.required' => 'Ingresa tu documento de identidad.',
            'dni.regex' => 'El número de documento debe contener solo dígitos.',
            'dni.unique' => 'Este número de documento ya está registrado.',
            'birth_date.required' => 'Selecciona tu fecha de nacimiento.',
            'gender.required' => 'Selecciona tu género.',
            'phone_mobile.required' => 'Ingresa tu teléfono móvil.',
        ];
    }
}
