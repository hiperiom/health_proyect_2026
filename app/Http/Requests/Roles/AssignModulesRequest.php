<?php

namespace App\Http\Requests\Roles;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class AssignModulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');
        $role = $item instanceof Role ? $item : Role::query()->find($item);

        return $role !== null && ($this->user()?->can('assignModules', $role) ?? false);
    }

    public function rules(): array
    {
        return [
            'module_ids' => ['present', 'array'],
            'module_ids.*' => ['integer', 'exists:modules,id'],
        ];
    }
}
