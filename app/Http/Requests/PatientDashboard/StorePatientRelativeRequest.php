<?php

declare(strict_types=1);

namespace App\Http\Requests\PatientDashboard;

use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\RelativeDelegationReason;
use App\Models\PatientRelative;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePatientRelativeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PatientRelative::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['state_id', 'municipality_id', 'dni', 'email', 'phone_mobile', 'delegation_reason', 'delegation_notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->has('address') && $this->input('address') === '') {
            $this->merge(['address' => null]);
        }

        if ($this->has('phone_landline') && $this->input('phone_landline') === '') {
            $this->merge(['phone_landline' => null]);
        }

        if ($this->has('enable_delegation')) {
            $this->merge([
                'enable_delegation' => filter_var($this->input('enable_delegation'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        if ($this->has('sworn_declaration_accepted')) {
            $this->merge([
                'sworn_declaration_accepted' => filter_var($this->input('sworn_declaration_accepted'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isMinorChild = $this->isMinorChildSubmission();
        $enableDelegation = ! $isMinorChild && filter_var($this->input('enable_delegation', false), FILTER_VALIDATE_BOOLEAN);

        return [
            'relationship_type' => ['required', 'string', Rule::in(FamilyRelationshipType::values())],
            'email' => [
                $isMinorChild ? 'nullable' : 'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'nacionality' => ['required', 'string', Rule::in(Nacionality::values())],
            'dni' => [
                $isMinorChild ? 'nullable' : 'required',
                'string',
                'max:20',
                'regex:/^[0-9]+$/',
                Rule::unique('users_profiles', 'dni'),
            ],
            'birth_date' => ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:'.now()->toDateString()],
            'gender' => ['required', 'string', Rule::in(Gender::values())],
            'phone_mobile' => [$isMinorChild ? 'nullable' : 'required', 'string', 'max:30'],
            'phone_landline' => ['nullable', 'string', 'max:30'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'municipality_id' => [
                'nullable',
                'integer',
                $this->filled('state_id')
                    ? Rule::exists('municipalities', 'id')->where('state_id', $this->input('state_id'))
                    : 'exists:municipalities,id',
            ],
            'address' => ['nullable', 'string', 'max:500'],
            'enable_delegation' => ['sometimes', 'boolean'],
            'delegation_reason' => [
                $enableDelegation ? 'required' : 'nullable',
                'string',
                Rule::in(RelativeDelegationReason::values()),
            ],
            'delegation_notes' => ['nullable', 'string', 'max:500'],
            'sworn_declaration_accepted' => $enableDelegation ? ['required', 'accepted'] : ['nullable', 'boolean'],
            'support_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    private function isMinorChildSubmission(): bool
    {
        $relationship = FamilyRelationshipType::tryFrom((string) $this->input('relationship_type'));
        $rawBirthDate = $this->input('birth_date');

        if ($relationship !== FamilyRelationshipType::Child || ! is_string($rawBirthDate) || trim($rawBirthDate) === '') {
            return false;
        }

        try {
            $parsed = Carbon::parse($rawBirthDate);

            return ! $parsed->isFuture() && $parsed->age < 18;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();
                $relationship = FamilyRelationshipType::tryFrom((string) $this->input('relationship_type'));

                if ($user === null || $relationship === null || ! $relationship->isUniquePerPatient()) {
                    return;
                }

                $alreadyExists = PatientRelative::query()
                    ->where('user_id', $user->id)
                    ->where('relationship_type', $relationship->value)
                    ->exists();

                if ($alreadyExists) {
                    $label = strtolower($relationship->label());
                    $validator->errors()->add(
                        'relationship_type',
                        "Ya tienes un familiar registrado como {$label}. Solo puedes registrar uno en esta relación."
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'relationship_type.required' => 'Selecciona el tipo de parentesco.',
            'relationship_type.in' => 'El tipo de parentesco debe ser Padre, Madre o Hijo.',
            'dni.regex' => 'El número de documento debe contener solo dígitos.',
            'dni.unique' => 'Ya existe una persona registrada con esta cédula o documento.',
            'email.unique' => 'Este correo electrónico ya se encuentra registrado en el sistema.',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'delegation_reason.required' => 'Selecciona el motivo por el cual el familiar requiere gestión delegada.',
            'delegation_reason.in' => 'El motivo de delegación seleccionado no es válido.',
            'sworn_declaration_accepted.required' => 'Debes aceptar la declaración jurada para activar la gestión delegada de citas.',
            'sworn_declaration_accepted.accepted' => 'Debes aceptar la declaración jurada para activar la gestión delegada de citas.',
            'support_document.mimes' => 'El documento de respaldo debe estar en formato PDF, JPG o PNG.',
            'support_document.max' => 'El documento de respaldo no puede superar los 5 MB.',
        ];
    }
}
