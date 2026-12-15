<?php

namespace App\Http\Requests\NewAppointment;

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AppointmentBooking::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxFileSizeKb = app(SystemParameterServiceInterface::class)->getAppointmentMaxFileSizeKb();

        return [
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
            'appointment_modality' => ['sometimes', 'nullable', 'string', Rule::in(AppointmentModality::values())],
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
        ];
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
        ];
    }
}
