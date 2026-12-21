<?php

namespace App\Http\Requests\FacilitySpace;

use App\Enums\FacilitySpaceType;
use App\Http\Requests\FacilitySpace\Concerns\ValidatesFacilitySpaceAttributes;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacilitySpaceRequest extends FormRequest
{
    use ValidatesFacilitySpaceAttributes;

    public function authorize(): bool
    {
        return $this->user()?->can('create', FacilitySpace::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }

        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            ]);
        }

        if ($this->has('is_bookable')) {
            $this->merge([
                'is_bookable' => filter_var($this->input('is_bookable'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $floor = $this->route('floor');
        $floorId = $floor instanceof BranchFloor ? $floor->id : 0;
        $spaceType = FacilitySpaceType::tryFrom((string) $this->input('space_type'));

        return array_merge([
            'space_type' => ['required', 'string', Rule::in(FacilitySpaceType::values())],
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9\-_]+$/',
                Rule::unique('facility_spaces', 'code')
                    ->where('branch_floor_id', $floorId)
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'wing' => ['nullable', 'string', 'max:80'],
            'operational_status' => $this->operationalStatusRules($spaceType),
            'capacity' => ['nullable', 'integer', 'between:1,100'],
            'is_bookable' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->spaceAttributeRules($spaceType));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'space_type.required' => 'Selecciona el tipo de espacio operativo.',
            'code.required' => 'El código del espacio es obligatorio.',
            'code.regex' => 'El código solo puede contener letras mayúsculas, números y guiones.',
            'code.unique' => 'Ya existe un espacio con ese código en este piso.',
            'name.required' => 'El nombre del espacio es obligatorio.',
        ];
    }
}
