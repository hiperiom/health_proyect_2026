<?php

declare(strict_types=1);

namespace App\Http\Requests\PatientDashboard;

use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Models\PatientRelative;
use Illuminate\Foundation\Http\FormRequest;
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
        foreach (['state_id', 'municipality_id'] as $field) {
            if ($this->has($field) && $this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->has('address') && $this->input('address') === '') {
            $this->merge(['address' => null]);
        }

        if ($this->has('phone_landline') && $this->input('phone_landline') === '') {
            $this->merge(['phone_landline' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'relationship_type' => ['required', 'string', Rule::in(FamilyRelationshipType::values())],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'nacionality' => ['required', 'string', Rule::in(Nacionality::values())],
            'dni' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/', Rule::unique('users_profiles', 'dni')],
            'birth_date' => ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:'.now()->toDateString()],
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
            'address' => ['nullable', 'string', 'max:500'],
        ];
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
        ];
    }
}
