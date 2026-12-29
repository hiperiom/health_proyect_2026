<?php

namespace App\Http\Requests\Ocr;

use App\Enums\OcrPreset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class ScanDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewDocumentScanner') ?? false;
    }

    /**
     * @return array<string, list<string|In>>
     */
    public function rules(): array
    {
        return [
            'documento' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'preset' => ['nullable', 'string', Rule::in(OcrPreset::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'documento.required' => 'Debes seleccionar una imagen o documento PDF para escanear.',
            'documento.file' => 'El elemento enviado no es un archivo válido.',
            'documento.mimes' => 'Formato no soportado. Solo se permiten archivos JPG, JPEG, PNG o PDF.',
            'documento.max' => 'El archivo supera el tamaño máximo permitido de 10 MB.',
            'preset.in' => 'La configuración preestablecida seleccionada no es válida.',
        ];
    }
}
