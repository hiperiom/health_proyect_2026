<?php

namespace App\Services\NewAppointment;

use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\NonWorkingDay;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentBookingRegistrationService implements AppointmentBookingRegistrationServiceInterface
{
    public function __construct(
        protected PatientDocumentServiceInterface $patientDocuments,
        protected SystemParameterServiceInterface $systemParameters,
        protected AppointmentLifecycleServiceInterface $lifecycleService,
        protected PatientRelativeServiceInterface $relativeService,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
        protected ProvisionAppointmentEncounterAction $provisionAppointmentEncounter,
    ) {}

    /**
     * Visual icon and tonal mapping for known medical specialties.
     *
     * @var array<string, array{icon: string, tone: string, subtitle: string}>
     */
    private const SPECIALTY_META = [
        'cardiología' => ['icon' => 'heart', 'tone' => 'rose', 'subtitle' => 'Corazón'],
        'cardiología pediátrica' => ['icon' => 'heart', 'tone' => 'rose', 'subtitle' => 'Corazón infantil'],
        'dermatología' => ['icon' => 'sparkles', 'tone' => 'amber', 'subtitle' => 'Piel'],
        'pediatría' => ['icon' => 'baby', 'tone' => 'sky', 'subtitle' => 'Niños'],
        'neonatología' => ['icon' => 'baby', 'tone' => 'sky', 'subtitle' => 'Recién nacidos'],
        'traumatología' => ['icon' => 'bone', 'tone' => 'purple', 'subtitle' => 'Huesos y articulaciones'],
        'traumatología y ortopedia' => ['icon' => 'bone', 'tone' => 'purple', 'subtitle' => 'Huesos y articulaciones'],
        'oftalmología' => ['icon' => 'eye', 'tone' => 'teal', 'subtitle' => 'Ojos'],
        'neurología' => ['icon' => 'brain', 'tone' => 'indigo', 'subtitle' => 'Sistema nervioso'],
        'ginecología' => ['icon' => 'heart-pulse', 'tone' => 'pink', 'subtitle' => 'Salud femenina'],
        'ginecología y obstetricia' => ['icon' => 'heart-pulse', 'tone' => 'pink', 'subtitle' => 'Salud femenina'],
        'urología' => ['icon' => 'shield-plus', 'tone' => 'blue', 'subtitle' => 'Sistema urinario'],
        'endocrinología' => ['icon' => 'activity', 'tone' => 'emerald', 'subtitle' => 'Hormonas'],
        'medicina interna' => ['icon' => 'stethoscope', 'tone' => 'teal', 'subtitle' => 'Atención integral'],
    ];

    /**
     * Curated clinical consultation reasons grouped by medical specialty.
     *
     * @var array<string, list<string>>
     */
    private const SPECIALTY_CONSULTATION_REASONS = [
        'cardiología pediátrica' => [
            'Evaluación de soplo cardíaco infantil',
            'Control de cardiopatía congénita',
            'Palpitaciones o fatiga al esfuerzo en niños',
            'Revisión de ecocardiograma pediátrico',
            'Evaluación cardiovascular escolar o deportiva',
            'Seguimiento cardiológico pediátrico',
        ],
        'cardiología' => [
            'Control de presión arterial / hipertensión',
            'Dolor en el pecho o palpitaciones',
            'Revisión de electrocardiograma o ecocardiograma',
            'Evaluación preoperatoria cardiovascular',
            'Control de arritmias o marcapasos',
            'Falta de aire al esfuerzo o fatiga',
            'Control de colesterol y riesgo cardiovascular',
            'Seguimiento de tratamiento cardiológico',
        ],
        'medicina interna' => [
            'Control médico general del adulto',
            'Control de hipertensión arterial',
            'Control de diabetes o glucosa',
            'Revisión de resultados de laboratorio',
            'Fatiga persistente o pérdida de peso',
            'Chequeo preventivo anual',
            'Seguimiento de enfermedades crónicas',
            'Fiebre o malestar general prolongado',
        ],
        'medicina general' => [
            'Control médico general',
            'Fiebre, resfriado o malestar general',
            'Revisión de resultados de laboratorio',
            'Certificado o constancia médica',
            'Dolor de garganta, oído o tos',
            'Renovación de récipe o tratamiento',
            'Chequeo preventivo básico',
            'Molestias digestivas leves',
        ],
        'neonatología' => [
            'Control del recién nacido sano',
            'Seguimiento de peso y lactancia materna',
            'Revisión de ictericia neonatal',
            'Control de recién nacido prematuro',
            'Cuidado del cordón umbilical y piel',
            'Tamizaje y vacunación neonatal',
        ],
        'pediatría' => [
            'Control de niño sano y crecimiento',
            'Vacunación y esquema pediátrico',
            'Fiebre, tos o congestión nasal',
            'Dolor de oído o garganta en niños',
            'Erupciones cutáneas o alergias infantiles',
            'Malestar digestivo o diarrea infantil',
            'Evaluación escolar o constancia pediátrica',
            'Seguimiento de desarrollo infantil',
        ],
        'ginecología y obstetricia' => [
            'Control ginecológico anual y citología',
            'Control prenatal y seguimiento de embarazo',
            'Alteraciones del ciclo menstrual',
            'Planificación familiar y anticoncepción',
            'Infección o molestia vaginal',
            'Revisión de ecografía pélvica o mamaria',
            'Evaluación de síntomas de menopausia',
            'Dolor pélvico o dismenorrea',
        ],
        'ginecología' => [
            'Control ginecológico anual y citología',
            'Alteraciones del ciclo menstrual',
            'Planificación familiar y anticoncepción',
            'Infección o molestia vaginal',
            'Revisión de ecografía pélvica o mamaria',
            'Evaluación de síntomas de menopausia',
            'Dolor pélvico o dismenorrea',
        ],
        'traumatología y ortopedia' => [
            'Dolor lumbar, cervical o de espalda',
            'Dolor de rodilla, hombro o articulaciones',
            'Evaluación de esguince, caída o traumatismo',
            'Control de fractura o retiro de yeso',
            'Revisión de radiografía o resonancia',
            'Lesión deportiva o sobrecarga muscular',
            'Control postoperatorio traumatológico',
            'Molestia al caminar o postura',
        ],
        'traumatología' => [
            'Dolor lumbar, cervical o de espalda',
            'Dolor de rodilla, hombro o articulaciones',
            'Evaluación de esguince, caída o traumatismo',
            'Control de fractura o retiro de yeso',
            'Revisión de radiografía o resonancia',
            'Lesión deportiva o sobrecarga muscular',
            'Control postoperatorio traumatológico',
            'Molestia al caminar o postura',
        ],
        'neurología' => [
            'Dolor de cabeza frecuente o migraña',
            'Mareos, vértigo o pérdida de equilibrio',
            'Hormigueo o debilidad en extremidades',
            'Trastornos del sueño o insomnio',
            'Evaluación de memoria o concentración',
            'Control de epilepsia o convulsiones',
            'Revisión de resonancia o electroencefalograma',
            'Seguimiento neurológico',
        ],
        'dermatología' => [
            'Acné o imperfecciones de la piel',
            'Erupción cutánea, picazón o alergia',
            'Revisión de lunares o manchas',
            'Caída de cabello o problemas del cuero cabelludo',
            'Infección por hongos en piel o uñas',
            'Dermatitis o piel seca/sensible',
            'Revisión de cicatrices o lesiones',
            'Seguimiento dermatológico',
        ],
        'oftalmología' => [
            'Visión borrosa o cambio de fórmula de lentes',
            'Control visual anual',
            'Ojo rojo, irritación o sequedad ocular',
            'Dolor ocular o sensibilidad a la luz',
            'Revisión de presión ocular o glaucoma',
            'Evaluación de cataratas o fondo de ojo',
            'Seguimiento postoperatorio oftalmológico',
        ],
        'urología' => [
            'Ardor o molestia al orinar',
            'Control prostático preventivo',
            'Evaluación de cálculos renales o cólico nefrítico',
            'Infección urinaria recurrente',
            'Revisión de ecografía renal o PSA',
            'Control urológico de seguimiento',
        ],
        'endocrinología' => [
            'Control de diabetes y glucosa',
            'Evaluación de tiroides',
            'Revisión de perfil hormonal y metabólico',
            'Control de peso y síndrome metabólico',
            'Alteraciones de colesterol o triglicéridos',
            'Evaluación de osteoporosis o calcio',
            'Seguimiento endocrinológico',
        ],
    ];

    /**
     * {@inheritDoc}
     */
    public function getRegistrationCatalog(User $user, ?string $modality = null): array
    {
        $validModality = ($modality !== null && in_array($modality, AppointmentModality::values(), true))
            ? $modality
            : null;

        $availableSpecialtiesByDoctor = $this->resolveAvailableSpecialtiesByDoctor($validModality);
        $healthCenters = $this->resolveHealthCenters();
        $branches = $this->resolveBranches();

        $branchSpecialtyIds = [];
        $branchCenterMap = [];
        foreach ($branches as $branch) {
            $branchId = (int) $branch['id'];
            $branchCenterMap[$branchId] = (int) $branch['health_center_id'];
            $branchSpecialtyIds[$branchId] = array_fill_keys(
                array_map('intval', $branch['specialty_ids']),
                true,
            );
        }

        $doctors = $this->resolveDoctors($availableSpecialtiesByDoctor, $branchSpecialtyIds, $branchCenterMap);
        $specialties = $this->resolveSpecialties($doctors, $branchSpecialtyIds, $branchCenterMap);

        $availableSpecialtyLookup = array_fill_keys(
            array_map(static fn (array $spec): int => (int) $spec['id'], $specialties),
            true,
        );
        $availableDoctorLookup = array_fill_keys(
            array_map(static fn (array $doc): int => (int) $doc['id'], $doctors),
            true,
        );

        $branches = array_map(static function (array $branch) use ($availableSpecialtyLookup, $availableDoctorLookup): array {
            $branch['specialty_ids'] = array_values(array_filter(
                $branch['specialty_ids'],
                static fn (int $id): bool => isset($availableSpecialtyLookup[$id]),
            ));
            $branch['doctor_ids'] = array_values(array_filter(
                $branch['doctor_ids'],
                static fn (int $id): bool => isset($availableDoctorLookup[$id]),
            ));

            return $branch;
        }, $branches);

        return [
            'healthCenters' => $healthCenters,
            'branches' => $branches,
            'specialties' => $specialties,
            'doctors' => $doctors,
            'consultationReasons' => $this->consultationReasons(),
            'featuredReasons' => array_slice($this->consultationReasons(), 0, 8),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getDoctorAvailability(
        int $doctorId,
        ?int $specialtyId = null,
        ?string $month = null,
        ?string $modality = null,
    ): array {
        $today = CarbonImmutable::today();
        $nowTime = CarbonImmutable::now()->format('H:i');

        $requestedMonth = $this->parseMonth($month) ?? $today->startOfMonth();
        if ($requestedMonth->lt($today->startOfMonth())) {
            $requestedMonth = $today->startOfMonth();
        }

        if (
            $specialtyId !== null
            && ! MedicalSpecialty::query()->whereKey($specialtyId)->where('is_active', true)->exists()
        ) {
            return [
                'month' => $requestedMonth->format('Y-m'),
                'first_available_date' => null,
                'available_months' => [],
                'days' => [],
                'day_summaries' => [],
            ];
        }

        // Scan up to 6 months ahead so we can report available months & first available date.
        $scanStart = $today;
        $scanEnd = $today->addMonths(6)->endOfMonth();

        $slotsQuery = AppointmentSlot::query()
            ->where('doctor_id', $doctorId)
            ->where('slot_type', SlotType::Attention->value)
            ->where('visibility', SlotVisibility::Public->value)
            ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('capacity', '>', 0)
            ->whereDate('slot_date', '>=', $scanStart->toDateString())
            ->whereDate('slot_date', '<=', $scanEnd->toDateString())
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->whereHas('medicalSpecialty', fn ($q) => $q->where('is_active', true))
            ->where(static function ($q): void {
                $q->whereNull('health_center_id')
                    ->orWhereHas('healthCenter', static fn ($hc) => $hc->effectivelyActive());
            })
            ->where(static function ($q): void {
                $q->whereNull('ambulatory_id')
                    ->orWhereHas('ambulatory', static fn ($br) => $br->effectivelyActive());
            })
            ->where(static function ($q): void {
                $q->whereNull('facility_space_id')
                    ->orWhereHas('facilitySpace', static fn ($sp) => $sp->effectivelyActive());
            })
            ->where(static function ($q): void {
                $q->whereNull('consulting_room_id')
                    ->orWhereHas('consultingRoom', static fn ($cr) => $cr->effectivelyActive());
            })
            ->with('schedule:id,start_time,end_time,break_start_time,break_end_time')
            ->orderBy('slot_date')
            ->orderBy('queue_number')
            ->orderBy('start_time');

        if ($specialtyId !== null) {
            $slotsQuery->where('medical_specialty_id', $specialtyId);
        }

        $normalizedModality = ($modality !== null && in_array($modality, AppointmentModality::values(), true))
            ? $modality
            : null;

        $slots = $slotsQuery->get([
            'id',
            'appointment_schedule_id',
            'slot_date',
            'start_time',
            'end_time',
            'appointment_modality',
            'queue_number',
            'consulting_room',
            'capacity',
            'status',
        ]);

        if ($slots->isEmpty()) {
            return [
                'month' => $requestedMonth->format('Y-m'),
                'first_available_date' => null,
                'available_months' => [],
                'days' => [],
                'day_summaries' => [],
            ];
        }

        // Load non-working / holiday rules applicable globally, to this doctor, or to this specialty.
        $nonWorkingDays = NonWorkingDay::query()
            ->where(function ($q) use ($doctorId, $specialtyId): void {
                $q->where(function ($global): void {
                    $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                })
                    ->orWhere('doctor_id', $doctorId);

                if ($specialtyId !== null) {
                    $q->orWhere(function ($spec) use ($specialtyId): void {
                        $spec->whereNull('doctor_id')->where('medical_specialty_id', $specialtyId);
                    });
                }
            })
            ->get(['date', 'is_recurring']);

        $blockedExactDates = [];
        $blockedRecurringMonthDays = [];

        foreach ($nonWorkingDays as $nwd) {
            if (! $nwd->date) {
                continue;
            }
            $blockedExactDates[$nwd->date->toDateString()] = true;
            if ($nwd->is_recurring) {
                $blockedRecurringMonthDays[$nwd->date->format('m-d')] = true;
            }
        }

        // Load existing non-cancelled/non-expired bookings for this doctor across the scan window.
        $existingBookings = AppointmentBooking::query()
            ->where('doctor_id', $doctorId)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->whereDate('appointment_date', '>=', $scanStart->toDateString())
            ->whereDate('appointment_date', '<=', $scanEnd->toDateString())
            ->get(['appointment_slot_id', 'appointment_date', 'appointment_time', 'appointment_modality']);

        $bookingsBySlotId = [];
        $bookingsByDateTime = [];
        $bookingsByDate = [];
        $bookingsByDateModality = [];

        foreach ($existingBookings as $booking) {
            if ($booking->appointment_slot_id !== null) {
                $bookingsBySlotId[$booking->appointment_slot_id] = ($bookingsBySlotId[$booking->appointment_slot_id] ?? 0) + 1;
            }

            if ($booking->appointment_date !== null) {
                $bookingDateStr = $booking->appointment_date->toDateString();
                $dtKey = $bookingDateStr.'|'.$this->normalizeTime((string) $booking->appointment_time);
                $bookingsByDateTime[$dtKey] = ($bookingsByDateTime[$dtKey] ?? 0) + 1;
                $bookingsByDate[$bookingDateStr] = ($bookingsByDate[$bookingDateStr] ?? 0) + 1;

                $bookingModality = $booking->appointment_modality instanceof AppointmentModality
                    ? $booking->appointment_modality->value
                    : (is_string($booking->appointment_modality) ? $booking->appointment_modality : AppointmentModality::InPerson->value);
                $bookingsByDateModality[$bookingDateStr][$bookingModality] = ($bookingsByDateModality[$bookingDateStr][$bookingModality] ?? 0) + 1;
            }
        }

        $slotsByDate = [];
        foreach ($slots as $slot) {
            if (! $slot->slot_date) {
                continue;
            }

            $dateStr = $slot->slot_date->toDateString();
            $monthDay = $slot->slot_date->format('m-d');

            // Exclude holidays / non-working days completely.
            if (isset($blockedExactDates[$dateStr]) || isset($blockedRecurringMonthDays[$monthDay])) {
                continue;
            }

            $slotsByDate[$dateStr][] = $slot;
        }

        $allAvailableDays = [];
        $allDaySummaries = [];
        $availableMonthsSet = [];
        $firstAvailableDate = null;

        foreach ($slotsByDate as $dateStr => $daySlots) {
            $totalPlannedMax = 0;
            $totalSlotOccupied = 0;

            foreach ($daySlots as $slot) {
                $totalPlannedMax += (int) $slot->capacity;
                $startTime = $this->normalizeTime((string) $slot->start_time);
                $dtKey = $dateStr.'|'.$startTime;
                $slotBookings = max(
                    $bookingsBySlotId[$slot->id] ?? 0,
                    $bookingsByDateTime[$dtKey] ?? 0,
                );

                if ($slot->status === SlotStatus::Booked) {
                    $totalSlotOccupied += max((int) $slot->capacity, $slotBookings);
                } else {
                    $totalSlotOccupied += min((int) $slot->capacity, $slotBookings);
                }
            }

            $totalDailyBooked = max($totalSlotOccupied, $bookingsByDate[$dateStr] ?? 0);
            $doctorRemainingSpots = max(0, $totalPlannedMax - $totalDailyBooked);

            $modalitySlots = $normalizedModality !== null
                ? array_values(array_filter(
                    $daySlots,
                    static fn (AppointmentSlot $slot): bool => ($slot->appointment_modality ?? AppointmentModality::InPerson)->value === $normalizedModality,
                ))
                : $daySlots;

            if ($modalitySlots === []) {
                continue;
            }

            $modalityMaxPatients = 0;
            $modalitySlotOccupied = 0;
            $openSlots = [];
            $seenTimes = [];
            $fallbackCounter = 0;

            foreach ($modalitySlots as $slot) {
                $modalityMaxPatients += (int) $slot->capacity;
                $startTime = $this->normalizeTime((string) $slot->start_time);
                $dtKey = $dateStr.'|'.$startTime;
                $slotBookings = max(
                    $bookingsBySlotId[$slot->id] ?? 0,
                    $bookingsByDateTime[$dtKey] ?? 0,
                );

                if ($slot->status === SlotStatus::Booked) {
                    $modalitySlotOccupied += max((int) $slot->capacity, $slotBookings);

                    continue;
                }

                $modalitySlotOccupied += min((int) $slot->capacity, $slotBookings);

                // Exclude past times on today's date.
                if ($dateStr === $today->toDateString() && $startTime <= $nowTime) {
                    continue;
                }

                $remainingCapacity = (int) $slot->capacity - $slotBookings;
                if ($remainingCapacity <= 0) {
                    continue;
                }

                // Avoid duplicate time entries for the same date.
                if (isset($seenTimes[$startTime])) {
                    continue;
                }
                $seenTimes[$startTime] = true;

                $fallbackCounter += 1;
                $queueNumber = $slot->queue_number ?? $fallbackCounter;
                $slotModality = $slot->appointment_modality ?? AppointmentModality::InPerson;

                $hourInt = (int) substr($startTime, 0, 2);
                $isMorning = $hourInt < 12;
                $shiftLabel = $isMorning ? 'Turno Mañana' : 'Turno Tarde';
                $shiftWindow = $this->resolveShiftWindow($slot, $isMorning);

                $openSlots[] = [
                    'slot_id' => $slot->id,
                    'queue_number' => $queueNumber,
                    'value' => $startTime,
                    'label' => "Turno #{$queueNumber}",
                    'end_time' => $this->normalizeTime((string) $slot->end_time),
                    'shift_label' => $shiftLabel,
                    'shift_window' => $shiftWindow,
                    'appointment_modality' => $slotModality->value,
                    'appointment_modality_label' => $slotModality->shortLabel(),
                    'consulting_room' => $slot->consulting_room,
                    'remaining_capacity' => $remainingCapacity,
                ];
            }

            $modalityDirectBooked = $normalizedModality !== null
                ? ($bookingsByDateModality[$dateStr][$normalizedModality] ?? 0)
                : ($bookingsByDate[$dateStr] ?? 0);
            $modalityBookedCount = max($modalitySlotOccupied, $modalityDirectBooked);
            $modalityRemainingSpots = max(0, $modalityMaxPatients - $modalityBookedCount);
            $openSlotsCapacity = array_sum(array_column($openSlots, 'remaining_capacity'));

            $availableSpots = min($openSlotsCapacity, $modalityRemainingSpots, $doctorRemainingSpots);

            if ($availableSpots <= 0 || $openSlots === []) {
                continue;
            }

            usort(
                $openSlots,
                static fn (array $a, array $b): int => [$a['queue_number'], $a['value']] <=> [$b['queue_number'], $b['value']],
            );

            if (count($openSlots) > $availableSpots) {
                $openSlots = array_slice($openSlots, 0, $availableSpots);
            }

            $allAvailableDays[$dateStr] = $openSlots;
            $allDaySummaries[$dateStr] = [
                'date' => $dateStr,
                'max_patients' => $modalityMaxPatients,
                'booked_count' => min($modalityMaxPatients, max(0, $modalityMaxPatients - $availableSpots)),
                'available_spots' => $availableSpots,
                'next_queue_number' => $openSlots[0]['queue_number'] ?? null,
                'shift_label' => $openSlots[0]['shift_label'] ?? null,
                'consulting_room' => $openSlots[0]['consulting_room'] ?? null,
            ];

            $monthKey = substr($dateStr, 0, 7);
            $availableMonthsSet[$monthKey] = true;

            if ($firstAvailableDate === null) {
                $firstAvailableDate = $dateStr;
            }
        }

        $availableMonths = array_keys($availableMonthsSet);
        sort($availableMonths);

        // If no explicit month was passed and current month has no availability, jump to first available month.
        $activeMonthKey = $requestedMonth->format('Y-m');
        if ($month === null && $firstAvailableDate !== null && ! isset($availableMonthsSet[$activeMonthKey])) {
            $activeMonthKey = substr($firstAvailableDate, 0, 7);
        }

        // Return days belonging to the active month (only days with >= 1 open spot).
        $monthDays = [];
        $monthDaySummaries = [];
        foreach ($allAvailableDays as $dateStr => $dayOpenSlots) {
            if (! str_starts_with($dateStr, $activeMonthKey.'-')) {
                continue;
            }

            $monthDays[$dateStr] = $dayOpenSlots;
            if (isset($allDaySummaries[$dateStr])) {
                $monthDaySummaries[$dateStr] = $allDaySummaries[$dateStr];
            }
        }

        ksort($monthDays);
        ksort($monthDaySummaries);

        return [
            'month' => $activeMonthKey,
            'first_available_date' => $firstAvailableDate,
            'available_months' => $availableMonths,
            'days' => $monthDays,
            'day_summaries' => $monthDaySummaries,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function registerBooking(User $user, array $payload, array $examFiles = [], array $documentFiles = []): AppointmentBooking
    {
        $beneficiaryId = isset($payload['beneficiary_user_id']) && $payload['beneficiary_user_id'] !== ''
            ? (int) $payload['beneficiary_user_id']
            : null;
        $beneficiary = $this->relativeService->resolveAuthorizedBeneficiary($user, $beneficiaryId);

        return DB::transaction(function () use ($user, $beneficiary, $payload, $examFiles, $documentFiles): AppointmentBooking {
            $penalty = $this->lifecycleService->isBeneficiaryPenalized($beneficiary);

            if ($penalty['isPenalized']) {
                $until = $penalty['penaltyUntilFormatted'] ?? 'próximo mes';

                throw ValidationException::withMessages([
                    'appointment_date' => "No es posible agendar citas para este paciente hasta el {$until} por acumular 3 inasistencias consecutivas.",
                ]);
            }

            $healthCenter = HealthCenter::query()
                ->where('is_active', true)
                ->find((int) $payload['health_center_id']);

            if ($healthCenter === null) {
                throw ValidationException::withMessages([
                    'health_center_id' => 'El centro de salud seleccionado no existe o está inactivo.',
                ]);
            }

            $branch = Ambulatory::query()
                ->where('is_active', true)
                ->where('health_center_id', $healthCenter->id)
                ->find((int) $payload['ambulatory_id']);

            if ($branch === null) {
                throw ValidationException::withMessages([
                    'ambulatory_id' => 'La sucursal seleccionada no pertenece al centro de salud indicado o está inactiva.',
                ]);
            }

            $specialtyId = (int) $payload['medical_specialty_id'];
            $specialty = $branch->medicalSpecialties()
                ->where('medical_specialties.id', $specialtyId)
                ->where('medical_specialties.is_active', true)
                ->first();

            if ($specialty === null) {
                throw ValidationException::withMessages([
                    'medical_specialty_id' => 'La especialidad seleccionada no está habilitada para esta sucursal o se encuentra inactiva.',
                ]);
            }

            $existingSpecialtyBooking = AppointmentBooking::query()
                ->where('patient_user_id', $beneficiary->id)
                ->where('medical_specialty_id', $specialty->id)
                ->whereIn('status', AppointmentBookingStatus::activeValues())
                ->lockForUpdate()
                ->first();

            if ($existingSpecialtyBooking !== null) {
                throw ValidationException::withMessages([
                    'medical_specialty_id' => "Ya existe una cita activa en {$specialty->name} ({$existingSpecialtyBooking->code}). Debes finalizarla o cancelarla antes de solicitar otra en la misma especialidad.",
                ]);
            }

            $doctorId = (int) $payload['doctor_id'];
            $doctor = Doctor::query()
                ->where('is_active', true)
                ->with('user:id,name')
                ->find($doctorId);

            if (
                $doctor === null
                || ! $doctor->isAssignedToFacility($healthCenter->id, $branch->id)
                || ! $doctor->offersSpecialtyAtBranch($branch->id, $specialty->id)
            ) {
                throw ValidationException::withMessages([
                    'doctor_id' => 'El médico seleccionado no está asociado a esta especialidad, centro de salud y sucursal.',
                ]);
            }

            $appointmentDate = CarbonImmutable::parse((string) $payload['appointment_date']);
            $dateStr = $appointmentDate->toDateString();
            $timeStr = ! empty($payload['appointment_time'])
                ? $this->normalizeTime((string) $payload['appointment_time'])
                : null;
            $hasExplicitSlotOrTime = ! empty($payload['appointment_slot_id']) || $timeStr !== null;

            // Reject holidays / non-working days.
            $isBlockedDay = NonWorkingDay::query()
                ->where(function ($q) use ($doctor, $specialty): void {
                    $q->where(function ($global): void {
                        $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                    })
                        ->orWhere('doctor_id', $doctor->id)
                        ->orWhere(function ($spec) use ($specialty): void {
                            $spec->whereNull('doctor_id')->where('medical_specialty_id', $specialty->id);
                        });
                })
                ->get(['date', 'is_recurring'])
                ->contains(fn (NonWorkingDay $nwd): bool => $nwd->date !== null && (
                    $nwd->date->toDateString() === $dateStr
                    || ($nwd->is_recurring && $nwd->date->format('m-d') === $appointmentDate->format('m-d'))
                ));

            if ($isBlockedDay) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'La fecha seleccionada corresponde a un día feriado o no laborable.',
                ]);
            }

            $requestedModality = ! empty($payload['appointment_modality'])
                ? (string) $payload['appointment_modality']
                : null;
            $validModality = ($requestedModality !== null && in_array($requestedModality, AppointmentModality::values(), true))
                ? $requestedModality
                : null;
            $effectiveModality = $validModality ?? AppointmentModality::InPerson->value;

            if (! app(SystemParameterServiceInterface::class)->isAppointmentModalityEnabled($effectiveModality)) {
                throw ValidationException::withMessages([
                    'appointment_modality' => 'La modalidad de cita seleccionada está desactivada actualmente en los parámetros del sistema.',
                ]);
            }

            // Lock all public attention slots for this doctor/specialty/date to enforce planned daily maximums safely.
            $dayAttentionSlots = AppointmentSlot::query()
                ->where('doctor_id', $doctor->id)
                ->where('medical_specialty_id', $specialty->id)
                ->whereDate('slot_date', $dateStr)
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
                ->where('capacity', '>', 0)
                ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
                ->where(static function ($q): void {
                    $q->whereNull('facility_space_id')
                        ->orWhereHas('facilitySpace', static fn ($sp) => $sp->effectivelyActive());
                })
                ->where(static function ($q): void {
                    $q->whereNull('consulting_room_id')
                        ->orWhereHas('consultingRoom', static fn ($cr) => $cr->effectivelyActive());
                })
                ->orderBy('queue_number')
                ->orderBy('start_time')
                ->lockForUpdate()
                ->get();

            $dayBookings = AppointmentBooking::query()
                ->where('doctor_id', $doctor->id)
                ->whereDate('appointment_date', $dateStr)
                ->whereNotIn('status', [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                ])
                ->get(['appointment_slot_id', 'appointment_time', 'appointment_modality']);

            $slotBookingCounts = [];
            $timeBookingCounts = [];
            $modalityDirectBooked = 0;

            foreach ($dayBookings as $existing) {
                if ($existing->appointment_slot_id !== null) {
                    $slotBookingCounts[$existing->appointment_slot_id] = ($slotBookingCounts[$existing->appointment_slot_id] ?? 0) + 1;
                }

                $existingTime = $this->normalizeTime((string) $existing->appointment_time);
                $timeBookingCounts[$existingTime] = ($timeBookingCounts[$existingTime] ?? 0) + 1;

                if ($validModality !== null) {
                    $existingModality = $existing->appointment_modality instanceof AppointmentModality
                        ? $existing->appointment_modality->value
                        : (is_string($existing->appointment_modality) ? $existing->appointment_modality : AppointmentModality::InPerson->value);

                    if ($existingModality === $validModality) {
                        $modalityDirectBooked += 1;
                    }
                }
            }

            $dailyMaxPatients = 0;
            $dailySlotOccupied = 0;
            $modalityMaxPatients = 0;
            $modalitySlotOccupied = 0;

            foreach ($dayAttentionSlots as $daySlot) {
                $slotCap = (int) $daySlot->capacity;
                $slotStart = $this->normalizeTime((string) $daySlot->start_time);
                $slotOccupied = max(
                    $slotBookingCounts[$daySlot->id] ?? 0,
                    $timeBookingCounts[$slotStart] ?? 0,
                );
                $effectiveSlotOccupied = $daySlot->status === SlotStatus::Booked
                    ? max($slotCap, $slotOccupied)
                    : min($slotCap, $slotOccupied);

                $dailyMaxPatients += $slotCap;
                $dailySlotOccupied += $effectiveSlotOccupied;

                $daySlotModality = ($daySlot->appointment_modality ?? AppointmentModality::InPerson)->value;
                if ($validModality !== null && $daySlotModality === $validModality) {
                    $modalityMaxPatients += $slotCap;
                    $modalitySlotOccupied += $effectiveSlotOccupied;
                }
            }

            $effectiveDailyBooked = max($dailySlotOccupied, $dayBookings->count());
            $effectiveModalityBooked = $validModality !== null
                ? max($modalitySlotOccupied, $modalityDirectBooked)
                : $effectiveDailyBooked;

            $todayStr = CarbonImmutable::today()->toDateString();
            $nowTimeStr = CarbonImmutable::now()->format('H:i');

            /** @var AppointmentSlot|null $slot */
            $slot = null;
            $alreadyBooked = 0;

            if ($hasExplicitSlotOrTime) {
                $slot = $dayAttentionSlots->first(function (AppointmentSlot $candidate) use ($payload, $timeStr, $validModality): bool {
                    if ($candidate->status !== SlotStatus::Available) {
                        return false;
                    }

                    if (! empty($payload['appointment_slot_id'])) {
                        if ($candidate->id !== (int) $payload['appointment_slot_id']) {
                            return false;
                        }
                    } elseif ($this->normalizeTime((string) $candidate->start_time) !== $timeStr) {
                        return false;
                    }

                    if ($validModality !== null) {
                        $candidateModality = ($candidate->appointment_modality ?? AppointmentModality::InPerson)->value;
                        if ($candidateModality !== $validModality) {
                            return false;
                        }
                    }

                    return true;
                });

                if ($slot === null) {
                    throw ValidationException::withMessages([
                        'appointment_time' => 'El turno seleccionado no pertenece a la agenda disponible para este tipo de cita o ya fue ocupado.',
                    ]);
                }

                $normalizedSlotTime = $this->normalizeTime((string) $slot->start_time);

                if ($dateStr === $todayStr && $normalizedSlotTime <= $nowTimeStr) {
                    throw ValidationException::withMessages([
                        'appointment_time' => 'La hora seleccionada ya transcurrió. Elige otro horario disponible.',
                    ]);
                }

                $alreadyBooked = max(
                    $slotBookingCounts[$slot->id] ?? 0,
                    $timeBookingCounts[$normalizedSlotTime] ?? 0,
                );

                if ($alreadyBooked >= $slot->capacity) {
                    throw ValidationException::withMessages([
                        'appointment_time' => 'Los cupos para esta hora ya están copados. Selecciona otro horario disponible.',
                    ]);
                }

                if ($dailyMaxPatients <= 0 || $effectiveDailyBooked >= $dailyMaxPatients) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'Este día ya alcanzó el máximo de pacientes planificado por el médico. Selecciona otra fecha con cupos disponibles.',
                    ]);
                }

                if ($validModality !== null && ($modalityMaxPatients <= 0 || $effectiveModalityBooked >= $modalityMaxPatients)) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'No quedan cupos disponibles para este tipo de cita en la fecha seleccionada.',
                    ]);
                }
            } else {
                if ($dailyMaxPatients <= 0 || $effectiveDailyBooked >= $dailyMaxPatients) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'Este día ya alcanzó el máximo de pacientes planificado por el médico. Selecciona otra fecha con cupos disponibles.',
                    ]);
                }

                if ($validModality !== null && ($modalityMaxPatients <= 0 || $effectiveModalityBooked >= $modalityMaxPatients)) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'No quedan cupos disponibles para este tipo de cita en la fecha seleccionada.',
                    ]);
                }

                $slot = $dayAttentionSlots->first(function (AppointmentSlot $candidate) use (
                    $validModality,
                    $dateStr,
                    $todayStr,
                    $nowTimeStr,
                    $slotBookingCounts,
                    $timeBookingCounts,
                ): bool {
                    if ($candidate->status !== SlotStatus::Available) {
                        return false;
                    }

                    if ($validModality !== null) {
                        $candidateModality = ($candidate->appointment_modality ?? AppointmentModality::InPerson)->value;
                        if ($candidateModality !== $validModality) {
                            return false;
                        }
                    }

                    $candidateTime = $this->normalizeTime((string) $candidate->start_time);
                    if ($dateStr === $todayStr && $candidateTime <= $nowTimeStr) {
                        return false;
                    }

                    $occupied = max(
                        $slotBookingCounts[$candidate->id] ?? 0,
                        $timeBookingCounts[$candidateTime] ?? 0,
                    );

                    return $occupied < (int) $candidate->capacity;
                });

                if ($slot === null) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'No quedan cupos disponibles para la fecha seleccionada. Elige otro día.',
                    ]);
                }

                $normalizedSlotTime = $this->normalizeTime((string) $slot->start_time);
                $alreadyBooked = max(
                    $slotBookingCounts[$slot->id] ?? 0,
                    $timeBookingCounts[$normalizedSlotTime] ?? 0,
                );
            }

            $storedExams = $this->storeOptionalExams($payload['exams'] ?? null, $examFiles);

            $sequence = str_pad((string) (AppointmentBooking::withTrashed()->count() + 1), 4, '0', STR_PAD_LEFT);
            $code = 'CIT-'.now()->format('Y').'-'.$sequence;

            while (AppointmentBooking::withTrashed()->where('code', $code)->exists()) {
                $code = 'CIT-'.now()->format('Y').'-'.strtoupper(Str::random(4));
            }

            $resolvedModality = ($slot->appointment_modality ?? AppointmentModality::InPerson)->value;
            $resolvedQueueNumber = $slot->queue_number ?? ((int) AppointmentBooking::query()
                ->where('doctor_id', $doctor->id)
                ->whereDate('appointment_date', $dateStr)
                ->whereNotIn('status', [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                ])
                ->count() + 1);

            $initialStatus = $this->systemParameters->isAutoConfirmAppointmentsEnabled()
                ? AppointmentBookingStatus::Confirmed
                : AppointmentBookingStatus::PendingConfirmation;

            $booking = $this->bookingAudit->withoutCreationObserverAudit(fn (): AppointmentBooking => AppointmentBooking::query()->create([
                'code' => $code,
                'patient_user_id' => $beneficiary->id,
                'booked_by_user_id' => $user->id,
                'sequence_number' => 1,
                'health_center_id' => $healthCenter->id,
                'ambulatory_id' => $branch->id,
                'outpatient_center' => $branch->name,
                'outpatient_location' => $healthCenter->name,
                'medical_specialty_id' => $specialty->id,
                'specialty_name' => $specialty->name,
                'doctor_id' => $doctor->id,
                'appointment_slot_id' => $slot->id,
                'appointment_modality' => $resolvedModality,
                'queue_number' => $resolvedQueueNumber,
                'doctor_name' => $doctor->user?->name ?? 'Médico especialista',
                'doctor_specialty_label' => $specialty->name,
                'appointment_date' => $dateStr,
                'appointment_time' => $normalizedSlotTime,
                'consultation_reason' => trim((string) $payload['consultation_reason']),
                'lab_exams' => $storedExams,
                'status' => $initialStatus->value,
                'confirmed_at' => $initialStatus === AppointmentBookingStatus::Confirmed ? now() : null,
            ]));

            $this->lifecycleService->recordInitialCreation($booking, $user);

            // Atomically verify/provision unique patient MRN and link this booking as a clinical Encounter
            $this->provisionAppointmentEncounter->execute($booking, $user);

            // Mark slot as booked once its capacity is reached so Organizador de Citas reflects it.
            if (($alreadyBooked + 1) >= $slot->capacity) {
                $slot->update([
                    'status' => SlotStatus::Booked,
                    'patient_name' => $beneficiary->name,
                ]);
            }

            if (is_array($payload['documents'] ?? null) && $payload['documents'] !== []) {
                $this->patientDocuments->storeManyForBooking(
                    patient: $beneficiary,
                    booking: $booking,
                    documents: $payload['documents'],
                    files: $documentFiles,
                    actor: $user,
                );
            }

            if (is_array($payload['existing_document_ids'] ?? null) && $payload['existing_document_ids'] !== []) {
                $this->patientDocuments->attachExistingToBooking(
                    patient: $beneficiary,
                    booking: $booking,
                    documentIds: array_values(array_map('intval', $payload['existing_document_ids'])),
                );
            }

            return $booking;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function resolveHealthCenters(): array
    {
        return HealthCenter::query()
            ->where('is_active', true)
            ->withCount(['branches' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'subtitle' => $center->center_type_label,
                'description' => RichTextSanitizer::toPlainText($center->description) ?: null,
                'image' => $center->image_url,
                'branches_count' => (int) ($center->branches_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Pre-filter and validate (doctor_id, medical_specialty_id) pairs that have
     * at least one open upcoming day in an active public agenda.
     *
     * @return array<int, list<int>>
     */
    protected function resolveAvailableSpecialtiesByDoctor(?string $modality): array
    {
        $today = CarbonImmutable::today();
        $scanEnd = $today->addMonths(6)->endOfMonth();

        $candidates = AppointmentSlot::query()
            ->select(['doctor_id', 'medical_specialty_id'])
            ->distinct()
            ->whereNotNull('doctor_id')
            ->whereNotNull('medical_specialty_id')
            ->where('slot_type', SlotType::Attention->value)
            ->where('visibility', SlotVisibility::Public->value)
            ->where('status', SlotStatus::Available->value)
            ->where('capacity', '>', 0)
            ->whereDate('slot_date', '>=', $today->toDateString())
            ->whereDate('slot_date', '<=', $scanEnd->toDateString())
            ->when(
                $modality !== null,
                fn ($q) => $q->where('appointment_modality', $modality),
            )
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->whereHas('medicalSpecialty', fn ($q) => $q->where('is_active', true))
            ->get();

        $availableByDoctor = [];

        foreach ($candidates as $candidate) {
            $doctorId = (int) $candidate->doctor_id;
            $specialtyId = (int) $candidate->medical_specialty_id;

            $availability = $this->getDoctorAvailability(
                doctorId: $doctorId,
                specialtyId: $specialtyId,
                modality: $modality,
            );

            if ($availability['first_available_date'] !== null) {
                $availableByDoctor[$doctorId][] = $specialtyId;
            }
        }

        foreach ($availableByDoctor as $doctorId => $specIds) {
            $availableByDoctor[$doctorId] = array_values(array_unique($specIds));
        }

        return $availableByDoctor;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function resolveBranches(): array
    {
        return Ambulatory::query()
            ->where('is_active', true)
            ->whereNotNull('health_center_id')
            ->whereHas('healthCenter', fn ($q) => $q->where('is_active', true))
            ->with([
                'healthCenter:id,name',
                'medicalSpecialties' => fn ($q) => $q->where('medical_specialties.is_active', true)->select('medical_specialties.id'),
                'doctors' => fn ($q) => $q->where('is_active', true)->select('doctors.id'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'health_center_id' => $branch->health_center_id,
                'health_center_name' => $branch->healthCenter?->name,
                'name' => $branch->name,
                'subtitle' => ($plainBranchDesc = RichTextSanitizer::toPlainText($branch->description)) !== ''
                    ? Str::limit($plainBranchDesc, 44)
                    : ($branch->healthCenter?->name ?? 'Sucursal operativa'),
                'image' => $branch->image_url,
                'opening_time' => $branch->opening_time,
                'closing_time' => $branch->closing_time,
                'opening_time_label' => $branch->formattedOpeningTime(),
                'closing_time_label' => $branch->formattedClosingTime(),
                'specialty_ids' => $branch->medicalSpecialties
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
                'doctor_ids' => $branch->doctors
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $doctors
     * @param  array<int, array<int, true>>  $branchSpecialtyIds
     * @param  array<int, int>  $branchCenterMap
     * @return list<array<string, mixed>>
     */
    protected function resolveSpecialties(array $doctors, array $branchSpecialtyIds, array $branchCenterMap): array
    {
        $availableBranchesBySpecialty = [];
        $availableCentersBySpecialty = [];

        foreach ($doctors as $doctor) {
            foreach ($doctor['ambulatory_ids'] as $branchId) {
                $branchId = (int) $branchId;
                $doctorBranchSpecIds = $doctor['branch_specialties'][$branchId] ?? $doctor['specialty_ids'];

                foreach ($doctorBranchSpecIds as $specId) {
                    $specId = (int) $specId;

                    if (! isset($branchSpecialtyIds[$branchId][$specId])) {
                        continue;
                    }

                    $availableBranchesBySpecialty[$specId][$branchId] = $branchId;

                    if (isset($branchCenterMap[$branchId])) {
                        $centerId = $branchCenterMap[$branchId];
                        $availableCentersBySpecialty[$specId][$centerId] = $centerId;
                    }
                }
            }
        }

        if ($availableBranchesBySpecialty === []) {
            return [];
        }

        return MedicalSpecialty::query()
            ->where('is_active', true)
            ->whereIn('id', array_keys($availableBranchesBySpecialty))
            ->with(['parent:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'parent_id'])
            ->map(function (MedicalSpecialty $spec) use ($availableBranchesBySpecialty, $availableCentersBySpecialty): array {
                $meta = self::SPECIALTY_META[mb_strtolower(trim($spec->name))] ?? [
                    'icon' => 'stethoscope',
                    'tone' => 'teal',
                    'subtitle' => Str::words(
                        RichTextSanitizer::toPlainText($spec->description) ?: 'Consulta médica',
                        3,
                        '…',
                    ),
                ];

                return [
                    'id' => $spec->id,
                    'name' => $spec->name,
                    'subtitle' => $meta['subtitle'],
                    'icon' => $meta['icon'],
                    'tone' => $meta['tone'],
                    'ambulatory_ids' => array_values($availableBranchesBySpecialty[$spec->id] ?? []),
                    'health_center_ids' => array_values($availableCentersBySpecialty[$spec->id] ?? []),
                    'consultation_reasons' => $this->resolveConsultationReasonsForSpecialty($spec),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, list<int>>  $availableSpecialtiesByDoctor
     * @param  array<int, array<int, true>>  $branchSpecialtyIds
     * @param  array<int, int>  $branchCenterMap
     * @return list<array<string, mixed>>
     */
    protected function resolveDoctors(
        array $availableSpecialtiesByDoctor,
        array $branchSpecialtyIds,
        array $branchCenterMap,
    ): array {
        if ($availableSpecialtiesByDoctor === []) {
            return [];
        }

        return Doctor::query()
            ->where('is_active', true)
            ->whereIn('id', array_keys($availableSpecialtiesByDoctor))
            ->with([
                'user:id,name',
                'specialties' => fn ($q) => $q->where('medical_specialties.is_active', true)->select(['medical_specialties.id', 'medical_specialties.name']),
                'healthCenters' => fn ($q) => $q->where('is_active', true)->select('health_centers.id'),
                'ambulatories' => fn ($q) => $q->where('is_active', true)->select(['ambulatories.id', 'ambulatories.health_center_id']),
                'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            ])
            ->orderBy('id')
            ->get()
            ->filter(fn (Doctor $doc): bool => $doc->user !== null)
            ->map(function (Doctor $doctor) use ($availableSpecialtiesByDoctor, $branchSpecialtyIds, $branchCenterMap): ?array {
                $directCenterIds = array_fill_keys(
                    $doctor->healthCenters->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                    true,
                );

                if ($directCenterIds === []) {
                    return null;
                }

                $ambulatoryIds = $doctor->ambulatories
                    ->filter(static fn (Ambulatory $branch): bool => $branch->health_center_id !== null && isset($directCenterIds[(int) $branch->health_center_id]))
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->filter(static fn (int $branchId): bool => isset($branchSpecialtyIds[$branchId]))
                    ->values()
                    ->all();

                if ($ambulatoryIds === []) {
                    return null;
                }

                $availableForDoctor = array_fill_keys($availableSpecialtiesByDoctor[$doctor->id] ?? [], true);
                $rawBranchSpecialties = $doctor->specialtyIdsByBranch();
                $filteredBranchSpecialties = [];
                $doctorSpecIdsAtBranches = [];
                $survivingCenterIds = [];

                foreach ($ambulatoryIds as $branchId) {
                    $branchSpecs = array_values(array_filter(
                        $rawBranchSpecialties[$branchId] ?? [],
                        static fn (int $specId): bool => isset($availableForDoctor[$specId]) && isset($branchSpecialtyIds[$branchId][$specId]),
                    ));

                    if ($branchSpecs === []) {
                        continue;
                    }

                    $filteredBranchSpecialties[$branchId] = $branchSpecs;

                    foreach ($branchSpecs as $specId) {
                        $doctorSpecIdsAtBranches[$specId] = true;
                    }

                    if (isset($branchCenterMap[$branchId])) {
                        $survivingCenterIds[$branchCenterMap[$branchId]] = true;
                    }
                }

                $ambulatoryIds = array_keys($filteredBranchSpecialties);

                if ($ambulatoryIds === [] || $survivingCenterIds === []) {
                    return null;
                }

                $matchingSpecialties = $doctor->specialties
                    ->filter(static fn (MedicalSpecialty $spec): bool => isset($doctorSpecIdsAtBranches[$spec->id]))
                    ->values();

                if ($matchingSpecialties->isEmpty()) {
                    return null;
                }

                $healthCenterIds = array_values(array_map('intval', array_keys($survivingCenterIds)));

                $name = (string) $doctor->user->name;
                $specialtyIds = $matchingSpecialties->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
                $specialtyNames = $matchingSpecialties->pluck('name')->values()->all();

                return [
                    'id' => $doctor->id,
                    'name' => $name,
                    'subtitle' => $specialtyNames[0] ?? 'Medicina General',
                    'license_number' => $doctor->license_number,
                    'rating' => round((float) ($doctor->rating_average ?? 0), 1),
                    'rating_count' => (int) ($doctor->rating_count ?? 0),
                    'specialty_ids' => $specialtyIds,
                    'specialty_names' => $specialtyNames,
                    'branch_specialties' => $filteredBranchSpecialties,
                    'ambulatory_ids' => $ambulatoryIds,
                    'health_center_ids' => $healthCenterIds,
                    'avatar' => null,
                    'initials' => $this->extractInitials($name),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, UploadedFile|null>  $examFiles
     * @return list<array<string, mixed>>
     */
    protected function storeOptionalExams(mixed $rawExams, array $examFiles): array
    {
        if (! is_array($rawExams)) {
            return [];
        }

        $storedExams = [];

        foreach ($rawExams as $index => $exam) {
            if (! is_array($exam)) {
                continue;
            }

            $title = trim((string) ($exam['title'] ?? ''));
            $examDate = trim((string) ($exam['exam_date'] ?? ''));
            $observations = trim((string) ($exam['observations'] ?? ''));
            $uploadedFile = $examFiles[$index] ?? null;

            if ($title === '' && ! $uploadedFile instanceof UploadedFile && $observations === '') {
                continue;
            }

            $fileName = null;
            $filePath = null;
            $fileSize = null;

            if ($uploadedFile instanceof UploadedFile) {
                $filePath = Storage::disk('public')->putFile('appointments/exams', $uploadedFile);
                $fileName = $uploadedFile->getClientOriginalName();
                $fileSize = $uploadedFile->getSize();
            }

            $storedExams[] = [
                'id' => 'exm-'.Str::uuid()->toString(),
                'title' => $title !== '' ? $title : 'Examen de laboratorio',
                'exam_date' => $examDate !== '' ? $examDate : null,
                'observations' => $observations !== '' ? $observations : null,
                'file_name' => $fileName,
                'file_path' => $filePath,
                'file_size' => $fileSize,
            ];
        }

        return $storedExams;
    }

    /**
     * Resolve specific consultation reasons for a given specialty (matching exact name,
     * longest keyword match, or parent specialty name before falling back to general reasons).
     *
     * @return list<string>
     */
    protected function resolveConsultationReasonsForSpecialty(MedicalSpecialty $specialty): array
    {
        $matched = $this->matchReasonsBySpecialtyName((string) $specialty->name);
        if ($matched !== null) {
            return $matched;
        }

        if ($specialty->parent !== null) {
            $parentMatched = $this->matchReasonsBySpecialtyName((string) $specialty->parent->name);
            if ($parentMatched !== null) {
                return $parentMatched;
            }
        }

        return $this->consultationReasons();
    }

    /**
     * @return list<string>|null
     */
    private function matchReasonsBySpecialtyName(string $name): ?array
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
        if ($normalized === '') {
            return null;
        }

        if (isset(self::SPECIALTY_CONSULTATION_REASONS[$normalized])) {
            return self::SPECIALTY_CONSULTATION_REASONS[$normalized];
        }

        $keys = array_keys(self::SPECIALTY_CONSULTATION_REASONS);
        usort($keys, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($keys as $key) {
            if (str_contains($normalized, $key)) {
                return self::SPECIALTY_CONSULTATION_REASONS[$key];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function consultationReasons(): array
    {
        return [
            'Control médico general',
            'Control de presión arterial',
            'Dolor en el pecho o palpitaciones',
            'Control de diabetes o glucosa',
            'Revisión de resultados de laboratorio',
            'Seguimiento de tratamiento',
            'Dolor de cabeza persistente',
            'Fiebre o malestar general',
            'Dolor abdominal o digestivo',
            'Dolor articular o lumbar',
            'Dificultad para respirar o tos',
            'Control pediátrico / niño sano',
            'Control ginecológico o prenatal',
            'Mareos o vértigo',
            'Erupción cutánea o alergia',
            'Ansiedad o problemas de sueño',
            'Vacunación o certificado médico',
            'Dolor de garganta u oído',
        ];
    }

    protected function parseMonth(?string $month): ?CarbonImmutable
    {
        if (! is_string($month) || ! preg_match('/^\d{4}-\d{2}$/', trim($month))) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', trim($month).'-01')->startOfMonth();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function normalizeTime(string $time): string
    {
        $trimmed = trim($time);

        return strlen($trimmed) >= 5 ? substr($trimmed, 0, 5) : $trimmed;
    }

    protected function formatTime12h(string $hhmm): string
    {
        try {
            return CarbonImmutable::createFromFormat('H:i', $hhmm)->format('h:i A');
        } catch (\Throwable) {
            return $hhmm;
        }
    }

    protected function resolveShiftWindow(AppointmentSlot $slot, bool $isMorning): string
    {
        $schedule = $slot->schedule;
        if ($schedule === null) {
            return $isMorning ? '08:00 AM – 12:00 PM' : '01:00 PM – 05:00 PM';
        }

        $start = $this->normalizeTime((string) $schedule->start_time);
        $end = $this->normalizeTime((string) $schedule->end_time);
        $breakStart = $schedule->break_start_time ? $this->normalizeTime((string) $schedule->break_start_time) : null;
        $breakEnd = $schedule->break_end_time ? $this->normalizeTime((string) $schedule->break_end_time) : null;

        if ($isMorning) {
            $windowEnd = $breakStart !== null && $breakStart > $start ? $breakStart : ($end <= '12:30' ? $end : '12:00');

            return $this->formatTime12h($start).' – '.$this->formatTime12h($windowEnd);
        }

        $windowStart = $breakEnd !== null && $breakEnd < $end ? $breakEnd : ($start >= '12:00' ? $start : '13:00');

        return $this->formatTime12h($windowStart).' – '.$this->formatTime12h($end);
    }

    protected function extractInitials(string $name): string
    {
        $cleaned = preg_replace('/^(Dr\.|Dra\.)\s+/i', '', trim($name)) ?? trim($name);
        $parts = preg_split('/\s+/', $cleaned) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : 'MD';
    }
}
