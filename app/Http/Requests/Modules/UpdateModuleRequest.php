<?php

namespace App\Http\Requests\Modules;

use App\Enums\ModuleType;
use App\Models\Module;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof Module && ($this->user()?->can('update', $item) ?? false);
    }

    public function rules(): array
    {
        $itemId = $this->route('item');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'regex:/^[A-Za-z][A-Za-z0-9_-]*$/',
                Rule::unique('modules', 'name')->ignore($itemId),
            ],
            'display_name' => ['nullable', 'string', 'max:100'],
            'type' => ['sometimes', 'required', 'string', Rule::in(array_map(fn (ModuleType $t): string => $t->value, ModuleType::cases()))],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
