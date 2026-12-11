<?php

namespace App\Http\Requests\NewAppointment;

use App\Models\AppointmentBooking;
use Illuminate\Foundation\Http\FormRequest;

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
        return [
            'health_center_id' => ['required', 'integer', 'exists:health_centers,id'],
            'ambulatory_id' => ['required', 'integer', 'exists:ambulatories,id'],
            'medical_specialty_id' => ['required', 'integer', 'exists:medical_specialties,id'],
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'appointment_slot_id' => ['nullable', 'integer', 'exists:appointment_slots,id'],
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'appointment_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'consultation_reason' => ['required', 'string', 'min:3', 'max:255'],
            'exams' => ['nullable', 'array', 'max:10'],
            'exams.*.exam_date' => ['nullable', 'date', 'before_or_equal:today'],
            'exams.*.title' => ['nullable', 'string', 'max:160'],
            'exams.*.observations' => ['nullable', 'string', 'max:1000'],
            'exams.*.file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'health_center_id.required' => 'Selecciona un centro de salud para continuar.',
            'health_center_id.exists' => 'El centro de salud seleccionado no es válido.',
            'ambulatory_id.required' => 'Selecciona una sucursal del centro de salud.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no es válida.',
            'medical_specialty_id.required' => 'Selecciona una especialidad disponible en la sucursal.',
            'medical_specialty_id.exists' => 'La especialidad seleccionada no es válida.',
            'doctor_id.required' => 'Selecciona un médico disponible para esta especialidad y sucursal.',
            'doctor_id.exists' => 'El médico seleccionado no es válido.',
            'appointment_date.required' => 'Selecciona una fecha disponible en el calendario del médico.',
            'appointment_date.after_or_equal' => 'La fecha de la cita no puede ser anterior a hoy.',
            'appointment_time.required' => 'Selecciona una hora disponible para la cita.',
            'appointment_time.regex' => 'El formato de hora seleccionado no es válido.',
            'consultation_reason.required' => 'Indica el motivo principal de la consulta.',
            'consultation_reason.min' => 'El motivo de consulta debe tener al menos 3 caracteres.',
            'exams.*.exam_date.before_or_equal' => 'La fecha del examen no puede ser futura.',
            'exams.*.file.mimes' => 'Solo se permiten archivos PDF en los exámenes.',
            'exams.*.file.max' => 'Cada archivo PDF no debe superar los 10 MB.',
        ];
    }
}
