<?php

namespace App\Http\Requests\PatientDashboard;

use App\Contracts\PatientDocumentServiceInterface;
use App\Models\AppointmentBooking;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UploadVideoRoomDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        $user = $this->user();

        if (! $booking instanceof AppointmentBooking || ! $user instanceof User) {
            return false;
        }

        return Gate::forUser($user)->allows('accessPatientVideoRoom', [TelemedicineSession::class, $booking]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:255'],
            'document_date' => ['nullable', 'date', 'before_or_equal:today'],
            'file' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'mimetypes:application/pdf,image/jpeg,image/png',
                'max:10240',
            ],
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
                $booking = $this->route('booking');

                if (! $file instanceof UploadedFile || ! $booking instanceof AppointmentBooking) {
                    return;
                }

                $beneficiary = $booking->patient ?? $this->user();

                if (! $beneficiary instanceof User) {
                    return;
                }

                $incomingBytes = max(0, (int) $file->getSize());

                if ($incomingBytes <= 0) {
                    return;
                }

                $documentsService = app(PatientDocumentServiceInterface::class);
                $usage = $documentsService->storageUsageForPatient($beneficiary);

                if (($usage['usedBytes'] + $incomingBytes) > $usage['quotaBytes']) {
                    $validator->errors()->add(
                        'file',
                        "No es posible subir el archivo porque supera la cuota máxima de almacenamiento privado de {$usage['quotaMb']} MB (en uso: {$usage['usedFormatted']}). Elimina archivos antiguos para liberar espacio."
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
            'description.max' => 'La descripción no puede superar los 255 caracteres.',
            'document_date.date' => 'La fecha del estudio no es válida.',
            'document_date.before_or_equal' => 'La fecha del estudio no puede ser futura.',
            'file.required' => 'Selecciona un archivo PDF, JPG o PNG para subir.',
            'file.file' => 'El archivo seleccionado no es válido.',
            'file.mimes' => 'Solo se permiten estudios en formato PDF, JPG o PNG.',
            'file.mimetypes' => 'El archivo debe ser un documento PDF o una imagen JPG/PNG válida.',
            'file.max' => 'El archivo no debe superar los 10 MB.',
        ];
    }
}
