<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ResolveBarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && Gate::forUser($user)->allows('viewHealthScanner');
    }

    protected function prepareForValidation(): void
    {
        $codigo = $this->input('codigo');

        if (is_string($codigo)) {
            // Trim only outer whitespace/CR/LF so internal GS1 FNC1 (\x1D) separators remain intact.
            $this->merge([
                'codigo' => trim($codigo, " \t\r\n"),
            ]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'min:2', 'max:255'],
            'source' => ['nullable', 'string', 'in:hid,camera,manual'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.required' => 'Debes escanear o ingresar un código para resolver.',
            'codigo.string' => 'El código enviado debe ser una cadena de texto válida.',
            'codigo.min' => 'El código escaneado debe tener al menos :min caracteres.',
            'codigo.max' => 'El código escaneado excede la longitud máxima permitida (:max caracteres).',
            'source.in' => 'El origen de lectura debe ser hid, camera o manual.',
        ];
    }
}
