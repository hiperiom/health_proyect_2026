<?php

namespace App\Http\Requests\Roles;

use App\Models\Role;
use App\Support\SvgSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');
        $role = $item instanceof Role ? $item : Role::query()->find($item);

        return $role !== null && ($this->user()?->can('update', $role) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $roleId = $this->route('item');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('roles', 'slug')->ignore($roleId),
            ],
            'color_class' => ['nullable', 'string', 'max:255'],
            'text_class' => ['nullable', 'string', 'max:255'],
            'icon_svg' => [
                'nullable',
                'string',
                'max:4096',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && ! SvgSanitizer::isSafeOrEmpty($value)) {
                        $fail('El icono SVG contiene etiquetas o atributos no permitidos.');
                    }
                },
            ],
            'description' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'El slug solo puede contener letras minúsculas, números y guiones.',
            'slug.unique' => 'Ya existe un rol con este slug.',
        ];
    }
}
