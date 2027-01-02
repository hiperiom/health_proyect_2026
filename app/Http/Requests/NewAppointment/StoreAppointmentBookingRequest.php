<?php

namespace App\Http\Requests\NewAppointment;

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAppointmentBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('create', AppointmentBooking::class)) {
            return false;
        }

        $rawBeneficiaryId = $this->input('beneficiary_user_id');

        if ($rawBeneficiaryId !== null && $rawBeneficiaryId !== '') {
            $beneficiaryId = (int) $rawBeneficiaryId;

            if ($beneficiaryId > 0 && ! app(PatientRelativeServiceInterface::class)->canManageBeneficiary($user, $beneficiaryId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxFileSizeKb = app(SystemParameterServiceInterface::class)->getAppointmentMaxFileSizeKb();
        $enabledModalities = app(SystemParameterServiceInterface::class)->getEnabledAppointmentModalities();

        $beneficiary = $this->resolveTargetBeneficiary();
        $patientUserId = $beneficiary !== null ? $beneficiary->id : 0;

        return [
            'beneficiary_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'health_center_id' => ['required', 'integer', 'exists:health_centers,id'],
            'ambulatory_id' => ['required', 'integer', 'exists:ambulatories,id'],
            'medical_specialty_id' => [
                'required',
                'integer',
                Rule::exists('medical_specialties', 'id')
                    ->whereNull('deleted_at')
                    ->where('is_active', true),
            ],
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'appointment_slot_id' => ['nullable', 'integer', 'exists:appointment_slots,id'],
            'appointment_modality' => ['sometimes', 'nullable', 'string', Rule::in($enabledModalities)],
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'appointment_time' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'consultation_reason' => ['required', 'string', 'min:3', 'max:255'],
            'exams' => ['nullable', 'array', 'max:10'],
            'exams.*.exam_date' => ['nullable', 'date', 'before_or_equal:today'],
            'exams.*.title' => ['nullable', 'string', 'max:160'],
            'exams.*.observations' => ['nullable', 'string', 'max:1000'],
            'exams.*.file' => ['nullable', 'file', 'mimes:pdf', "max:{$maxFileSizeKb}"],
            'documents' => ['nullable', 'array', 'max:3'],
            'documents.*.description' => ['required', 'string', 'min:3', 'max:255'],
            'documents.*.document_date' => ['required', 'date', 'before_or_equal:today'],
            'documents.*.file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', "max:{$maxFileSizeKb}"],
            'existing_document_ids' => ['nullable', 'array', 'max:3'],
            'existing_document_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('patient_documents', 'id')
                    ->where('patient_user_id', $patientUserId)
                    ->whereNull('deleted_at'),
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
                $rawModality = $this->input('appointment_modality');
                if ($rawModality === null || $rawModality === '') {
                    $systemParameters = app(SystemParameterServiceInterface::class);
                    if (! $systemParameters->isAppointmentModalityEnabled(AppointmentModality::InPerson)) {
                        $validator->errors()->add(
                            'appointment_modality',
                            'La modalidad presencial está desactivada actualmente. Selecciona una modalidad habilitada.'
                        );
                    }
                }

                $newDocs = $this->input('documents', []);
                $existingIds = $this->input('existing_document_ids', []);

                $totalCount = (is_array($newDocs) ? count($newDocs) : 0)
                    + (is_array($existingIds) ? count($existingIds) : 0);

                if ($totalCount > 3) {
                    $validator->errors()->add(
                        'documents',
                        'Puedes adjuntar un máximo de 3 informes PDF en total por cita.'
                    );
                }

                $rawDocumentInputs = $this->input('documents', []);
                $allFiles = $this->allFiles();
                $rawDocumentFiles = $allFiles['documents'] ?? null;
                $documentIndices = array_unique(array_merge(
                    is_array($rawDocumentInputs) ? array_keys($rawDocumentInputs) : [],
                    is_array($rawDocumentFiles) ? array_keys($rawDocumentFiles) : [],
                ));

                $incomingBytes = 0;

                foreach ($documentIndices as $index) {
                    $file = $this->file("documents.{$index}.file");

                    if ($file instanceof UploadedFile) {
                        $incomingBytes += max(0, (int) $file->getSize());
                    }
                }

                $beneficiary = $this->resolveTargetBeneficiary();

                if ($beneficiary !== null && $incomingBytes > 0) {
                    $documentsService = app(PatientDocumentServiceInterface::class);
                    $usage = $documentsService->storageUsageForPatient($beneficiary);

                    if (($usage['usedBytes'] + $incomingBytes) > $usage['quotaBytes']) {
                        $incomingFormatted = $documentsService->formatBytes($incomingBytes);
                        $quotaMessage = "No es posible crear la cita porque los archivos adjuntos superan tu cuota máxima de almacenamiento privado de {$usage['quotaMb']} MB (en uso: {$usage['usedFormatted']}, archivos nuevos: {$incomingFormatted}).";

                        $validator->errors()->add('documents', $quotaMessage);
                        $validator->errors()->add('storage_quota', $quotaMessage);
                    }
                }

                if ($beneficiary !== null) {
                    $penalty = app(AppointmentLifecycleServiceInterface::class)->isBeneficiaryPenalized($beneficiary);

                    if ($penalty['isPenalized']) {
                        $until = $penalty['penaltyUntilFormatted'] ?? 'próximo mes';
                        $penaltyMsg = "No es posible agendar citas para este usuario hasta el {$until} debido a 3 inasistencias consecutivas.";
                        $validator->errors()->add('beneficiary_user_id', $penaltyMsg);
                        $validator->errors()->add('appointment_date', $penaltyMsg);
                    }

                    $specialtyId = (int) $this->input('medical_specialty_id', 0);

                    if ($specialtyId > 0) {
                        $activeSpecialtyBooking = AppointmentBooking::query()
                            ->where('patient_user_id', $beneficiary->id)
                            ->where('medical_specialty_id', $specialtyId)
                            ->whereIn('status', AppointmentBookingStatus::activeValues())
                            ->first();

                        if ($activeSpecialtyBooking !== null) {
                            $dateText = $activeSpecialtyBooking->appointment_date?->translatedFormat('d M Y') ?? '';
                            $validator->errors()->add(
                                'medical_specialty_id',
                                "Ya existe una cita activa en esta especialidad ({$activeSpecialtyBooking->code}"
                                .($dateText !== '' ? " · {$dateText}" : '')
                                .'). Debes finalizarla o cancelarla antes de agendar otra.'
                            );
                        }
                    }
                }
            },
        ];
    }

    private function resolveTargetBeneficiary(): ?User
    {
        $actor = $this->user();

        if ($actor === null) {
            return null;
        }

        $rawBeneficiaryId = $this->input('beneficiary_user_id');

        if ($rawBeneficiaryId === null || $rawBeneficiaryId === '') {
            return $actor;
        }

        $beneficiaryId = (int) $rawBeneficiaryId;

        if ($beneficiaryId <= 0 || $beneficiaryId === (int) $actor->id) {
            return $actor;
        }

        return User::query()->find($beneficiaryId);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxFileSizeMb = app(SystemParameterServiceInterface::class)->getAppointmentMaxFileSizeMb();

        return [
            'health_center_id.required' => 'Selecciona un centro de salud para continuar.',
            'health_center_id.exists' => 'El centro de salud seleccionado no es válido.',
            'ambulatory_id.required' => 'Selecciona una sucursal del centro de salud.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no es válida.',
            'medical_specialty_id.required' => 'Selecciona una especialidad disponible en la sucursal.',
            'medical_specialty_id.exists' => 'La especialidad seleccionada no es válida o está inactiva.',
            'doctor_id.required' => 'Selecciona un médico disponible para esta especialidad y sucursal.',
            'doctor_id.exists' => 'El médico seleccionado no es válido.',
            'appointment_date.required' => 'Selecciona una fecha con cupos disponibles en el calendario del médico.',
            'appointment_date.after_or_equal' => 'La fecha de la cita no puede ser anterior a hoy.',
            'appointment_modality.in' => 'La modalidad de cita seleccionada está desactivada actualmente en los parámetros del sistema.',
            'appointment_time.regex' => 'El formato de hora seleccionado no es válido.',
            'consultation_reason.required' => 'Indica el motivo principal de la consulta.',
            'consultation_reason.min' => 'El motivo de consulta debe tener al menos 3 caracteres.',
            'exams.*.exam_date.before_or_equal' => 'La fecha del examen no puede ser futura.',
            'exams.*.file.mimes' => 'Solo se permiten archivos PDF en los exámenes.',
            'exams.*.file.max' => "Cada archivo PDF no debe superar los {$maxFileSizeMb} MB.",
            'documents.max' => 'Puedes adjuntar un máximo de 3 informes PDF por cita.',
            'documents.*.description.required' => 'Ingresa una descripción para cada informe PDF adjunto.',
            'documents.*.description.min' => 'La descripción del informe debe tener al menos 3 caracteres.',
            'documents.*.description.max' => 'La descripción del informe no puede superar los 255 caracteres.',
            'documents.*.document_date.required' => 'Selecciona la fecha de cada informe PDF adjunto.',
            'documents.*.document_date.date' => 'La fecha de uno de los informes PDF no es válida.',
            'documents.*.document_date.before_or_equal' => 'La fecha del informe PDF no puede ser futura.',
            'documents.*.file.required' => 'Adjunta el archivo PDF correspondiente al informe.',
            'documents.*.file.file' => 'Uno de los archivos adjuntos no es válido.',
            'documents.*.file.mimes' => 'Solo se permiten documentos en formato PDF.',
            'documents.*.file.mimetypes' => 'Cada archivo adjunto debe ser un documento PDF válido.',
            'documents.*.file.max' => "Cada informe PDF no debe superar los {$maxFileSizeMb} MB.",
            'existing_document_ids.array' => 'La selección de documentos del historial no es válida.',
            'existing_document_ids.max' => 'Puedes adjuntar un máximo de 3 informes PDF del historial por cita.',
            'existing_document_ids.*.integer' => 'El identificador del documento seleccionado no es válido.',
            'existing_document_ids.*.distinct' => 'No puedes adjuntar el mismo documento del historial más de una vez.',
            'existing_document_ids.*.exists' => 'Uno de los documentos seleccionados no pertenece a tu historial o ya no está disponible.',
        ];
    }
}
