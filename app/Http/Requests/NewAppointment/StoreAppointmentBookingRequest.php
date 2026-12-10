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
            'outpatient_center' => ['required', 'string', 'max:160'],
            'outpatient_location' => ['nullable', 'string', 'max:160'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'specialty_name' => ['required', 'string', 'max:140'],
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'doctor_name' => ['required', 'string', 'max:160'],
            'doctor_specialty_label' => ['nullable', 'string', 'max:140'],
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
            'outpatient_center.required' => 'Selecciona un ambulatorio para continuar.',
            'specialty_name.required' => 'Selecciona una especialidad médica.',
            'doctor_name.required' => 'Selecciona un médico disponible.',
            'appointment_date.required' => 'Selecciona la fecha de la cita.',
            'appointment_date.after_or_equal' => 'La fecha de la cita no puede ser anterior a hoy.',
            'appointment_time.required' => 'Selecciona una hora para la cita.',
            'appointment_time.regex' => 'El formato de hora seleccionado no es válido.',
            'consultation_reason.required' => 'Indica el motivo principal de la consulta.',
            'consultation_reason.min' => 'El motivo de consulta debe tener al menos 3 caracteres.',
            'exams.*.exam_date.before_or_equal' => 'La fecha del examen no puede ser futura.',
            'exams.*.file.mimes' => 'Solo se permiten archivos PDF en los exámenes.',
            'exams.*.file.max' => 'Cada archivo PDF no debe superar los 10 MB.',
        ];
    }
}
