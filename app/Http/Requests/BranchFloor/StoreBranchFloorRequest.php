<?php

namespace App\Http\Requests\BranchFloor;

use App\Models\Ambulatory;
use App\Models\BranchFloor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', BranchFloor::class) ?? false;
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
        $branch = $this->route('branch');
        $branchId = $branch instanceof Ambulatory ? $branch->id : 0;

        return [
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9\-_]+$/',
                Rule::unique('branch_floors', 'code')
                    ->where('ambulatory_id', $branchId)
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'floor_order' => [
                'required',
                'integer',
                'between:-20,100',
                Rule::unique('branch_floors', 'floor_order')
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
            'code.required' => 'El código del piso es obligatorio (ej. P1, S1).',
            'code.regex' => 'El código solo puede contener letras mayúsculas, números y guiones.',
            'code.unique' => 'Ya existe un piso con ese código en esta sucursal.',
            'name.required' => 'El nombre del piso es obligatorio.',
            'floor_order.required' => 'El orden numérico del piso es obligatorio.',
            'floor_order.unique' => 'Ya existe un nivel registrado con ese orden en esta sucursal.',
        ];
    }
}
