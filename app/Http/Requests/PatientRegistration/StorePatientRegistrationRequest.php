<?php

namespace App\Http\Requests\PatientRegistration;

use App\Enums\Gender;
use App\Enums\Nacionality;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StorePatientRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::forUser($this->user())->allows('createPatientRegistration');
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

        if ($this->has('email') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $currentYear = (int) date('Y');

        return [
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'nacionality' => ['required', 'string', Rule::in(Nacionality::values())],
            'dni' => [
                'required',
                'string',
                'max:50',
                'regex:/^\d+$/',
                Rule::unique('users_profiles', 'dni'),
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
            'email.required' => 'Ingresa el correo electrónico del paciente.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.unique' => 'Este correo electrónico ya está registrado en el sistema.',
            'first_name.required' => 'Ingresa los nombres del paciente.',
            'last_name.required' => 'Ingresa los apellidos del paciente.',
            'nacionality.required' => 'Selecciona la nacionalidad.',
            'dni.required' => 'Ingresa el documento de identidad.',
            'dni.regex' => 'El número de documento debe contener solo dígitos.',
            'dni.unique' => 'Este número de documento ya está registrado.',
            'birth_date.required' => 'Selecciona la fecha de nacimiento.',
            'gender.required' => 'Selecciona el género.',
            'phone_mobile.required' => 'Ingresa el teléfono móvil.',
        ];
    }
}
