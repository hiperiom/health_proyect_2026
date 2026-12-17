<?php

namespace App\Http\Requests\PatientDocuments;

use App\Contracts\PatientDocumentServiceInterface;
use App\Models\PatientDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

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
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $file = $this->file('file');
                $user = $this->user();

                if (! $file instanceof UploadedFile || $user === null) {
                    return;
                }

                $incomingBytes = max(0, (int) $file->getSize());

                if ($incomingBytes <= 0) {
                    return;
                }

                $documentsService = app(PatientDocumentServiceInterface::class);
                $usage = $documentsService->storageUsageForPatient($user);

                if (($usage['usedBytes'] + $incomingBytes) > $usage['quotaBytes']) {
                    $validator->errors()->add(
                        'file',
                        "No es posible subir el archivo porque supera tu cuota máxima de almacenamiento privado de {$usage['quotaMb']} MB (en uso: {$usage['usedFormatted']}). Elimina archivos antiguos para liberar espacio."
                    );
                }
            },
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
