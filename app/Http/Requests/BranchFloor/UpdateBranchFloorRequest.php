<?php

namespace App\Http\Requests\BranchFloor;

use App\Models\BranchFloor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $floor = $this->route('floor');

        return $floor instanceof BranchFloor
            && ($this->user()?->can('update', $floor) ?? false);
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
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $floor = $this->route('floor');
        $floorId = $floor instanceof BranchFloor ? $floor->id : null;
        $branchId = $floor instanceof BranchFloor ? $floor->ambulatory_id : 0;

        return [
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9\-_]+$/',
                Rule::unique('branch_floors', 'code')
                    ->ignore($floorId)
                    ->where('ambulatory_id', $branchId)
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'floor_order' => [
                'required',
                'integer',
                'between:-20,100',
                Rule::unique('branch_floors', 'floor_order')
                    ->ignore($floorId)
                    ->where('ambulatory_id', $branchId)
                    ->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'El código del piso es obligatorio.',
            'code.regex' => 'El código solo puede contener letras mayúsculas, números y guiones.',
            'code.unique' => 'Ya existe un piso con ese código en esta sucursal.',
            'name.required' => 'El nombre del piso es obligatorio.',
            'floor_order.required' => 'El orden numérico del piso es obligatorio.',
            'floor_order.unique' => 'Ya existe un nivel registrado con ese orden en esta sucursal.',
        ];
    }
}
