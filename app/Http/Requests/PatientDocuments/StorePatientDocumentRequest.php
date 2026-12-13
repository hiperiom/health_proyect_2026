<?php

namespace App\Http\Requests\PatientDocuments;

use App\Models\PatientDocument;
use Illuminate\Foundation\Http\FormRequest;

class StorePatientDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PatientDocument::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'min:3', 'max:255'],
            'document_date' => ['required', 'date', 'before_or_equal:today'],
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'description.required' => 'Ingresa una descripción para identificar el informe.',
            'description.min' => 'La descripción debe tener al menos 3 caracteres.',
            'description.max' => 'La descripción no puede superar los 255 caracteres.',
            'document_date.required' => 'Selecciona la fecha del informe.',
            'document_date.date' => 'La fecha del informe no es válida.',
            'document_date.before_or_equal' => 'La fecha del informe no puede ser futura.',
            'file.required' => 'Selecciona un archivo PDF para subir.',
            'file.file' => 'El archivo seleccionado no es válido.',
            'file.mimes' => 'Solo se permiten archivos en formato PDF.',
            'file.mimetypes' => 'El archivo debe ser un documento PDF válido.',
            'file.max' => 'El archivo PDF no debe superar los 5 MB.',
        ];
    }
}
