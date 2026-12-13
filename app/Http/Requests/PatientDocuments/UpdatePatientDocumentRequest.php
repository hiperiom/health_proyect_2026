<?php

namespace App\Http\Requests\PatientDocuments;

use App\Models\PatientDocument;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var PatientDocument|null $document */
        $document = $this->route('document');

        return $document !== null && ($this->user()?->can('update', $document) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'min:3', 'max:255'],
            'document_date' => ['required', 'date', 'before_or_equal:today'],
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
        ];
    }
}
