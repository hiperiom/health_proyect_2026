<?php

namespace App\Http\Requests\Icd11;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class ImportIcd11Request extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        $activeRoleSlug = ($user->activeRole ?? $user->primaryRole())?->slug;

        return in_array($activeRoleSlug, [Role::SUPERUSER_SLUG, 'administrador'], true);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'catalog_file' => ['required', 'file', 'mimes:csv,txt,tsv', 'max:20480'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'catalog_file.required' => 'Debes seleccionar un archivo TSV o CSV oficial de la OMS.',
            'catalog_file.file' => 'El archivo cargado no es válido.',
            'catalog_file.mimes' => 'El archivo debe estar en formato TSV, CSV o TXT.',
            'catalog_file.max' => 'El archivo supera el tamaño máximo permitido de 20 MB.',
        ];
    }
}
