<?php

namespace App\Http\Resources\Doctor;

use App\Enums\AppointmentModality;
use App\Enums\ScheduleShiftPreset;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Models\DoctorTitle;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @mixin Doctor
 */
class DoctorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->relationLoaded('user') ? $this->user : null;
        $profile = $user !== null && $user->relationLoaded('usersProfile')
            ? $user->usersProfile->first()
            : null;

        $specialties = $this->relationLoaded('specialties')
            ? $this->specialties->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'parent_id' => $specialty->parent_id,
            ])->values()->all()
            : [];

        $titles = $this->relationLoaded('titles')
            ? $this->titles->map(fn (DoctorTitle $title): array => [
                'id' => $title->id,
                'title' => $title->title,
                'institution' => $title->institution,
                'year' => $title->year,
                'is_verified' => (bool) $title->is_verified,
                'sort_order' => (int) $title->sort_order,
            ])->values()->all()
            : [];

        $branchSpecialties = $this->specialtyIdsByBranch();

        $healthCenters = $this->relationLoaded('healthCenters')
            ? $this->healthCenters->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
            ])->values()->all()
            : [];

        $practiceLocations = $this->relationLoaded('ambulatories')
            ? $this->ambulatories->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'healthCenterId' => $branch->health_center_id !== null ? (int) $branch->health_center_id : null,
                'healthCenterName' => $branch->relationLoaded('healthCenter') ? $branch->healthCenter?->name : null,
                'specialtyIds' => $branchSpecialties[$branch->id] ?? array_map(fn (array $s): int => $s['id'], $specialties),
            ])->values()->all()
            : [];

        $attentionDays = $this->relationLoaded('appointmentSchedules')
            ? $this->appointmentSchedules
                ->flatMap(fn (AppointmentSchedule $schedule): array => is_array($schedule->work_days) ? $schedule->work_days : [])
                ->map(fn (mixed $day): int => (int) $day)
                ->filter(fn (int $day): bool => $day >= 1 && $day <= 7)
                ->unique()
                ->sort()
                ->values()
                ->all()
            : [];

        $scheduleSummaries = [];
        $modalitiesMap = [];
        $distinctShiftLabels = [];

        if ($this->relationLoaded('appointmentSchedules')) {
            foreach ($this->appointmentSchedules as $schedule) {
                $shiftPreset = $schedule->shift_preset instanceof ScheduleShiftPreset
                    ? $schedule->shift_preset
                    : (is_string($schedule->shift_preset) ? ScheduleShiftPreset::tryFrom($schedule->shift_preset) : null);

                $shiftValue = $shiftPreset?->value ?? (string) ($schedule->shift_preset ?? 'full_day');
                $shiftLabel = $shiftPreset?->label() ?? 'Horario';

                $modalityEnum = $schedule->appointment_modality instanceof AppointmentModality
                    ? $schedule->appointment_modality
                    : (is_string($schedule->appointment_modality) ? AppointmentModality::tryFrom($schedule->appointment_modality) : null);
                $modalityEnum ??= AppointmentModality::InPerson;

                $startTime = (string) ($schedule->start_time ?? '');
                $endTime = (string) ($schedule->end_time ?? '');
                $timeRangeFormatted = $this->formatTimeRange($startTime, $endTime);

                $workDays = is_array($schedule->work_days)
                    ? collect($schedule->work_days)
                        ->map(fn (mixed $d): int => (int) $d)
                        ->filter(fn (int $d): bool => $d >= 1 && $d <= 7)
                        ->unique()
                        ->sort()
                        ->values()
                        ->all()
                    : [];

                $scheduleSummaries[] = [
                    'id' => (int) $schedule->id,
                    'shiftPreset' => $shiftValue,
                    'shiftLabel' => $shiftLabel,
                    'startTime' => $startTime,
                    'endTime' => $endTime,
                    'timeRangeFormatted' => $timeRangeFormatted,
                    'modality' => $modalityEnum->value,
                    'modalityLabel' => $modalityEnum->shortLabel(),
                    'workDays' => $workDays,
                    'consultingRoom' => $schedule->consulting_room,
                ];

                $modalitiesMap[$modalityEnum->value] = [
                    'value' => $modalityEnum->value,
                    'label' => $modalityEnum->shortLabel(),
                ];

                $combinedShift = $timeRangeFormatted !== ''
                    ? "{$shiftLabel} ({$timeRangeFormatted})"
                    : $shiftLabel;
                $distinctShiftLabels[$combinedShift] = $combinedShift;
            }
        }

        $primaryShiftLabel = $distinctShiftLabels !== []
            ? implode(' · ', array_slice(array_values($distinctShiftLabels), 0, 2))
            : null;

        /** @var array<int, int> $weekdayCounts */
        $weekdayCounts = is_array($this->getAttribute('weekday_booking_counts'))
            ? $this->getAttribute('weekday_booking_counts')
            : [];

        $dayMeta = [
            1 => ['short' => 'L', 'label' => 'Lunes'],
            2 => ['short' => 'M', 'label' => 'Martes'],
            3 => ['short' => 'X', 'label' => 'Miércoles'],
            4 => ['short' => 'J', 'label' => 'Jueves'],
            5 => ['short' => 'V', 'label' => 'Viernes'],
            6 => ['short' => 'S', 'label' => 'Sábado'],
            7 => ['short' => 'D', 'label' => 'Domingo'],
        ];

        $attentionDaysSummary = [];
        $totalUpcomingBookings = 0;

        foreach ($dayMeta as $isoDay => $meta) {
            $count = (int) ($weekdayCounts[$isoDay] ?? 0);
            $totalUpcomingBookings += $count;

            $attentionDaysSummary[] = [
                'day' => $isoDay,
                'short' => $meta['short'],
                'label' => $meta['label'],
                'attends' => in_array($isoDay, $attentionDays, true),
                'bookingsCount' => $count,
            ];
        }

        $hasActiveSchedule = $this->relationLoaded('appointmentSchedules')
            && $this->appointmentSchedules->isNotEmpty()
            && $attentionDays !== [];

        $profileChecks = [
            'Fotografía' => ! empty($profile?->photo_url),
            'DNI' => ! empty($profile?->dni),
            'Teléfono móvil' => ! empty($profile?->phone_mobile),
            'Ubicación' => ! empty($profile?->state_id) && ! empty(trim((string) ($profile?->address ?? ''))),
            'Matrícula / MPPS' => ! empty(trim((string) ($this->license_number ?? ''))),
            'Fecha de ingreso' => $this->hire_date !== null,
            'Especialidades' => count($specialties) > 0,
            'Sedes asignadas' => count($practiceLocations) > 0,
            'Títulos' => count($titles) > 0,
            'Firma digital' => ! empty($this->signature_url),
            'Sello médico' => ! empty($this->stamp_url),
        ];

        $completedCriteria = 0;
        $missingLabels = [];

        foreach ($profileChecks as $label => $passed) {
            if ($passed) {
                $completedCriteria += 1;
            } else {
                $missingLabels[] = $label;
            }
        }

        $totalCriteria = count($profileChecks);
        $completionPercentage = $totalCriteria > 0
            ? (int) round(($completedCriteria / $totalCriteria) * 100)
            : 0;

        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'name' => $user?->name ?? '',
            'email' => $user?->email ?? '',
            'status' => $user?->status?->value,
            'statusLabel' => $user?->status?->label(),
            'statusColorClass' => $user?->status?->colorClass(),
            'professionalPrefix' => $this->professional_prefix?->value,
            'resolvedPrefix' => $this->resolvedPrefix($profile),
            'licenseNumber' => $this->license_number,
            'hireDate' => $this->hire_date?->toDateString(),
            'bio' => $this->bio,
            'ratingAverage' => round((float) ($this->rating_average ?? 0), 1),
            'ratingCount' => (int) ($this->rating_count ?? 0),
            'signatureUrl' => $this->signature_url,
            'stampUrl' => $this->stamp_url,
            'isActive' => (bool) $this->is_active,
            'usersProfileId' => $profile?->id,
            'photoUrl' => $profile?->photo_url,
            'firstName' => $profile?->first_name,
            'lastName' => $profile?->last_name,
            'nacionality' => $profile?->nacionality?->value,
            'dni' => $profile?->dni,
            'birthDate' => $profile?->birth_date?->toDateString(),
            'gender' => $profile?->gender?->value,
            'phoneMobile' => $profile?->phone_mobile,
            'phoneLandline' => $profile?->phone_landline,
            'stateId' => $profile?->state_id,
            'stateName' => $profile && $profile->relationLoaded('state') ? $profile->state?->name : null,
            'municipalityId' => $profile?->municipality_id,
            'municipalityName' => $profile && $profile->relationLoaded('municipality') ? $profile->municipality?->name : null,
            'parishId' => $profile?->parish_id,
            'parishName' => $profile && $profile->relationLoaded('parish') ? $profile->parish?->name : null,
            'address' => $profile?->address,
            'specialtyIds' => array_map(fn (array $s): int => $s['id'], $specialties),
            'specialties' => $specialties,
            'healthCenterIds' => array_map(fn (array $c): int => $c['id'], $healthCenters),
            'healthCenters' => $healthCenters,
            'ambulatoryIds' => array_map(fn (array $loc): int => $loc['id'], $practiceLocations),
            'branchSpecialties' => $branchSpecialties,
            'practiceLocations' => $practiceLocations,
            'attentionDays' => $attentionDays,
            'scheduleSummaries' => $scheduleSummaries,
            'primaryShiftLabel' => $primaryShiftLabel,
            'modalities' => array_values($modalitiesMap),
            'attentionSummary' => [
                'hasActiveSchedule' => $hasActiveSchedule,
                'totalUpcomingBookings' => $totalUpcomingBookings,
                'days' => $attentionDaysSummary,
            ],
            'profileCompletion' => [
                'percentage' => $completionPercentage,
                'completed' => $completedCriteria,
                'total' => $totalCriteria,
                'hasSignature' => ! empty($this->signature_url),
                'hasStamp' => ! empty($this->stamp_url),
                'missingLabels' => $missingLabels,
            ],
            'hasAgenda' => (bool) ($this->is_active && ($this->has_bookable_agenda ?? false)),
            'renewableSchedulesCount' => (int) ($this->getAttribute('renewable_schedules_count') ?? 0),
            'hasRenewableSchedule' => ((int) ($this->getAttribute('renewable_schedules_count') ?? 0)) > 0,
            'latestScheduleEndDate' => $this->getAttribute('latest_schedule_end_date') ? (string) $this->getAttribute('latest_schedule_end_date') : null,
            'hasExpiredSchedule' => (bool) ($this->getAttribute('has_expired_schedule') ?? false),
            'bookableSpecialtyId' => isset($this->bookable_specialty_id)
                ? (int) $this->bookable_specialty_id
                : null,
            'titles' => $titles,
            'titlesCount' => count($titles),
            'verifiedTitlesCount' => count(array_filter($titles, fn (array $t): bool => $t['is_verified'])),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }

    private function formatTimeRange(string $startTime, string $endTime): string
    {
        $start = $this->formatClockTime($startTime);
        $end = $this->formatClockTime($endTime);

        if ($start === '' || $end === '') {
            return '';
        }

        return "{$start} - {$end}";
    }

    private function formatClockTime(string $time): string
    {
        $trimmed = trim($time);
        if ($trimmed === '') {
            return '';
        }

        try {
            return Carbon::createFromFormat('H:i', substr($trimmed, 0, 5))->format('g:i A');
        } catch (\Throwable) {
            return $trimmed;
        }
    }
}
