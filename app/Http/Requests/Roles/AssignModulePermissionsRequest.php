<?php

namespace App\Http\Requests\Roles;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class AssignModulePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');
        $role = $item instanceof Role ? $item : Role::query()->find($item);

        return $role !== null && ($this->user()?->can('assignModulePermissions', $role) ?? false);
    }

    public function rules(): array
    {
        return [
            'module_id' => ['required', 'integer', 'exists:modules,id'],
            'permission_ids' => ['present', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ];
    }
}
