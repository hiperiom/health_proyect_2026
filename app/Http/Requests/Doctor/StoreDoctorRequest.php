<?php

namespace App\Http\Requests\Doctor;

use App\Enums\DoctorPrefix;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Http\Requests\Doctor\Concerns\ValidatesDoctorFacilities;
use App\Models\Doctor;
use App\Rules\TransparentPng;
use App\Support\AvatarCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDoctorRequest extends FormRequest
{
    use ValidatesDoctorFacilities;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Doctor::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['existing_user_id', 'professional_prefix', 'state_id', 'municipality_id', 'parish_id', 'license_number', 'hire_date', 'phone_landline', 'address', 'bio', 'avatar_preset'] as $nullable) {
            if ($this->has($nullable) && trim((string) $this->input($nullable)) === '') {
                $merge[$nullable] = null;
            }
        }

        if ($this->has('is_active') && is_string($this->input('is_active'))) {
            $parsed = filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $merge['is_active'] = $parsed;
            }
        }

        if ($this->has('titles') && is_string($this->input('titles'))) {
            $decoded = json_decode($this->input('titles'), true);
            $merge['titles'] = is_array($decoded) ? $decoded : [];
        }

        if ($this->has('specialty_ids') && is_string($this->input('specialty_ids'))) {
            $decoded = json_decode($this->input('specialty_ids'), true);
            $merge['specialty_ids'] = is_array($decoded) ? $decoded : [];
        }

        $merge = array_merge($merge, $this->prepareFacilityInputs());

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $existingUserId = $this->filled('existing_user_id') ? (int) $this->input('existing_user_id') : null;
        $maxYear = (int) date('Y') + 1;

        $emailUnique = Rule::unique('users', 'email');
        $dniUnique = Rule::unique('users_profiles', 'dni');

        if ($existingUserId !== null) {
            $emailUnique = $emailUnique->ignore($existingUserId);
            $dniUnique = $dniUnique->ignore($existingUserId, 'user_id');
        }

        return [
            'existing_user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id'),
                Rule::unique('doctors', 'user_id')->whereNull('deleted_at'),
            ],
            'email' => ['required', 'string', 'email', 'max:255', $emailUnique],
            'status' => ['required', 'string', Rule::in(array_map(fn (UserStatus $s): string => $s->value, UserStatus::cases()))],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'nacionality' => ['required', 'string', Rule::in(array_map(fn (Nacionality $n): string => $n->value, Nacionality::cases()))],
            'dni' => ['required', 'string', 'regex:/^\d+$/', 'max:30', $dniUnique],
            'birth_date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:1900-01-01'],
            'gender' => ['required', 'string', Rule::in(array_map(fn (Gender $g): string => $g->value, Gender::cases()))],
            'phone_mobile' => ['required', 'string', 'max:30'],
            'phone_landline' => ['nullable', 'string', 'max:30'],
            'state_id' => ['nullable', 'integer', Rule::exists('states', 'id')],
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')],
            'parish_id' => ['nullable', 'integer', Rule::exists('parishes', 'id')->whereNull('deleted_at')],
            'address' => ['nullable', 'string', 'max:500'],

            'professional_prefix' => ['nullable', 'string', Rule::in(DoctorPrefix::values())],
            'license_number' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('doctors', 'license_number')->whereNull('deleted_at'),
            ],
            'hire_date' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:1950-01-01'],
            'bio' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
            'specialty_ids' => ['required', 'array', 'min:1'],
            'specialty_ids.*' => ['integer', Rule::exists('medical_specialties', 'id')->whereNull('deleted_at')],
            ...$this->facilityRules(),
            'titles' => ['nullable', 'array'],
            'titles.*.title' => ['required', 'string', 'max:255'],
            'titles.*.institution' => ['nullable', 'string', 'max:255'],
            'titles.*.year' => ['nullable', 'integer', 'min:1950', "max:{$maxYear}"],
            'titles.*.is_verified' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'avatar_preset' => ['nullable', 'string', Rule::in(AvatarCatalog::pathsFor('doctor'))],
            'signature' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'stamp' => ['nullable', 'file', 'image', 'mimes:png', 'max:5120', new TransparentPng],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateFacilityAssignments($validator);
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'existing_user_id.unique' => 'El usuario seleccionado ya se encuentra registrado como doctor.',
            'specialty_ids.required' => 'Debes seleccionar al menos una especialidad médica.',
            'specialty_ids.min' => 'Debes seleccionar al menos una especialidad médica.',
            ...$this->facilityMessages(),
            'dni.regex' => 'El número de documento debe contener solo dígitos.',
            'license_number.unique' => 'Este número de matrícula / MPPS ya está registrado.',
            'titles.*.title.required' => 'Cada título profesional debe tener un nombre.',
            'stamp.mimes' => 'El sello debe ser exclusivamente una imagen en formato PNG.',
        ];
    }
}
