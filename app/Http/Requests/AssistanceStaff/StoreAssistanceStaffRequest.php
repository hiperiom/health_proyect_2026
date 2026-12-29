<?php

namespace App\Http\Requests\AssistanceStaff;

use App\Enums\AssistanceArea;
use App\Enums\AssistancePosition;
use App\Enums\EmploymentType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Enums\WorkShift;
use App\Models\Ambulatory;
use App\Models\AssistanceStaff;
use App\Support\AvatarCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAssistanceStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AssistanceStaff::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach ([
            'existing_user_id',
            'state_id',
            'municipality_id',
            'parish_id',
            'employee_code',
            'service_area',
            'shift',
            'employment_type',
            'hire_date',
            'workstation',
            'internal_extension',
            'supervisor_name',
            'emergency_contact_name',
            'emergency_contact_phone',
            'operational_notes',
            'phone_landline',
            'address',
            'avatar_preset',
        ] as $nullable) {
            if ($this->has($nullable) && trim((string) $this->input($nullable)) === '') {
                $merge[$nullable] = null;
            }
        }

        foreach (['is_active', 'has_biosecurity_training'] as $boolField) {
            if ($this->has($boolField) && is_string($this->input($boolField))) {
                $parsed = filter_var($this->input($boolField), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $merge[$boolField] = $parsed;
                }
            }
        }

        foreach (['health_center_ids', 'ambulatory_ids'] as $arrayField) {
            if ($this->has($arrayField) && is_string($this->input($arrayField))) {
                $decoded = json_decode((string) $this->input($arrayField), true);
                $merge[$arrayField] = is_array($decoded) ? $decoded : [];
            }
        }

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
                Rule::unique('assistance_staff', 'user_id')->whereNull('deleted_at'),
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

            'employee_code' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('assistance_staff', 'employee_code')->whereNull('deleted_at'),
            ],
            'position' => ['required', 'string', Rule::in(array_map(fn (AssistancePosition $p): string => $p->value, AssistancePosition::cases()))],
            'service_area' => ['nullable', 'string', Rule::in(array_map(fn (AssistanceArea $a): string => $a->value, AssistanceArea::cases()))],
            'shift' => ['nullable', 'string', Rule::in(array_map(fn (WorkShift $w): string => $w->value, WorkShift::cases()))],
            'employment_type' => ['nullable', 'string', Rule::in(array_map(fn (EmploymentType $e): string => $e->value, EmploymentType::cases()))],
            'hire_date' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:1950-01-01'],
            'workstation' => ['nullable', 'string', 'max:120'],
            'internal_extension' => ['nullable', 'string', 'max:30'],
            'supervisor_name' => ['nullable', 'string', 'max:120'],
            'has_biosecurity_training' => ['sometimes', 'boolean'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'operational_notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'avatar_preset' => ['nullable', 'string', Rule::in(AvatarCatalog::pathsFor('assistance-staff'))],
            'health_center_ids' => ['nullable', 'array'],
            'health_center_ids.*' => ['integer', Rule::exists('health_centers', 'id')],
            'ambulatory_ids' => ['nullable', 'array'],
            'ambulatory_ids.*' => ['integer', Rule::exists('ambulatories', 'id')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $branchIds = array_values(array_unique(array_map(
                static fn ($id): int => (int) $id,
                is_array($this->input('ambulatory_ids')) ? $this->input('ambulatory_ids') : [],
            )));

            if ($branchIds === []) {
                return;
            }

            $centerIds = array_values(array_unique(array_map(
                static fn ($id): int => (int) $id,
                is_array($this->input('health_center_ids')) ? $this->input('health_center_ids') : [],
            )));

            $invalidExists = Ambulatory::query()
                ->whereIn('id', $branchIds)
                ->when(
                    $centerIds !== [],
                    static fn ($query) => $query->where(static function ($sub) use ($centerIds): void {
                        $sub->whereNull('health_center_id')
                            ->orWhereNotIn('health_center_id', $centerIds);
                    }),
                )
                ->exists();

            if ($centerIds === [] || $invalidExists) {
                $validator->errors()->add(
                    'ambulatory_ids',
                    'Cada sucursal debe pertenecer a uno de los centros de salud seleccionados.',
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'existing_user_id.unique' => 'El usuario seleccionado ya se encuentra registrado en Personal Asistencial.',
            'dni.regex' => 'El número de documento debe contener solo dígitos.',
            'employee_code.unique' => 'Este código de empleado / carnet ya está registrado.',
            'position.required' => 'Debes seleccionar el cargo o función asistencial.',
        ];
    }
}
