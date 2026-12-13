<?php

namespace App\Http\Requests\Sidebar;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSidebarVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();

        return $activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'hidden_items' => ['present', 'array', 'max:200'],
            'hidden_items.*' => ['string', 'min:2', 'max:120', 'regex:/^[a-z0-9:_-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hidden_items.present' => 'Debes enviar la configuración de visibilidad del menú.',
            'hidden_items.array' => 'El formato de visibilidad del menú no es válido.',
            'hidden_items.*.regex' => 'Uno de los identificadores de opción del menú no es válido.',
        ];
    }
}
