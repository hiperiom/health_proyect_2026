<?php

declare(strict_types=1);

namespace App\Http\Controllers\MedicalConsultation;

use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Models\AppointmentBooking;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MedicalConsultationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewMedicalConsultation');

        $activeBooking = null;
        $bookingId = $request->integer('booking') ?: null;

        if ($bookingId !== null) {
            /** @var User $user */
            $user = $request->user();
            $booking = AppointmentBooking::query()
                ->with([
                    'patient:id,name,email',
                    'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,gender,birth_date',
                    'specialty:id,name',
                    'doctor:id,user_id',
                    'healthCenter:id,name',
                    'ambulatory:id,name',
                    'appointmentSlot.facilitySpace:id,name,code',
                    'appointmentSlot.consultingRoom:id,name,code',
                ])
                ->findOrFail($bookingId);

            $isSuperuser = $user->activeRole?->slug === Role::SUPERUSER_SLUG;
            if (! $isSuperuser && ($booking->doctor === null || (int) $booking->doctor->user_id !== (int) $user->id)) {
                abort(403, 'No tienes permiso para acceder a esta consulta.');
            }

            $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
            $profile = $booking->patient?->usersProfile?->first();
            $documentId = 'Sin documento';
            if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
                $prefix = $profile->nacionality?->value ?? 'V';
                $documentId = "{$prefix}-".trim($profile->dni);
            }

            $ageLabel = null;
            if ($profile?->birth_date !== null) {
                $birth = CarbonImmutable::instance($profile->birth_date)->setTimezone($clinicTimezone)->startOfDay();
                $now = CarbonImmutable::now($clinicTimezone)->startOfDay();
                $years = (int) $birth->diffInYears($now);
                $ageLabel = $years >= 1
                    ? ($years === 1 ? '1 año' : "{$years} años")
                    : ((int) $birth->diffInMonths($now)).' meses';
            }

            $modalityEnum = $booking->appointment_modality instanceof AppointmentModality
                ? $booking->appointment_modality
                : (AppointmentModality::tryFrom((string) $booking->appointment_modality) ?? AppointmentModality::InPerson);

            $roomLabel = $modalityEnum === AppointmentModality::Video
                ? 'Sala Telemedicina'
                : ($booking->appointmentSlot?->facilitySpace?->name
                    ?? $booking->appointmentSlot?->consultingRoom?->name
                    ?? $booking->appointmentSlot?->consulting_room
                    ?? $booking->outpatient_location
                    ?? 'Por asignar');

            $timeFormatted = '--:--';
            $rawTime = trim((string) ($booking->appointment_time ?? ''));
            if (preg_match('/^(\d{1,2}):(\d{2})/', $rawTime, $matches) === 1) {
                $hour = (int) $matches[1];
                $period = $hour >= 12 ? 'PM' : 'AM';
                $hour12 = $hour % 12 ?: 12;
                $timeFormatted = str_pad((string) $hour12, 2, '0', STR_PAD_LEFT).":{$matches[2]} {$period}";
            }

            $activeBooking = [
                'id' => $booking->id,
                'code' => (string) $booking->code,
                'patientName' => $booking->patient?->name ?? 'Paciente',
                'documentId' => $documentId,
                'ageLabel' => $ageLabel,
                'genderLabel' => $profile?->gender?->label(),
                'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Medicina General',
                'modality' => $modalityEnum->value,
                'modalityLabel' => $modalityEnum->shortLabel(),
                'status' => $booking->statusEnum()->value,
                'statusLabel' => $booking->statusEnum()->label(),
                'consultationReason' => $booking->consultation_reason,
                'formattedDate' => $booking->appointment_date !== null
                    ? CarbonImmutable::parse($booking->appointment_date->toDateString(), $clinicTimezone)->format('d/m/Y')
                    : null,
                'formattedTime' => $timeFormatted,
                'roomLabel' => $roomLabel,
            ];
        }

        return Inertia::render('medical_consultation/Index', [
            'activeBooking' => $activeBooking,
        ]);
    }
}
