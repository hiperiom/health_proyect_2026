<?php

namespace App\Services\NewAppointment;

use App\Contracts\AppointmentBookingRegistrationServiceInterface;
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
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentBookingRegistrationService implements AppointmentBookingRegistrationServiceInterface
{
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
     * {@inheritDoc}
     */
    public function getRegistrationCatalog(User $user): array
    {
        $healthCenters = $this->resolveHealthCenters();
        $branches = $this->resolveBranches();
        $specialties = $this->resolveSpecialties();
        $doctors = $this->resolveDoctors();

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
    public function getDoctorAvailability(int $doctorId, ?int $specialtyId = null, ?string $month = null): array
    {
        $today = CarbonImmutable::today();
        $nowTime = CarbonImmutable::now()->format('H:i');

        $requestedMonth = $this->parseMonth($month) ?? $today->startOfMonth();
        if ($requestedMonth->lt($today->startOfMonth())) {
            $requestedMonth = $today->startOfMonth();
        }

        // Scan up to 6 months ahead so we can report available months & first available date.
        $scanStart = $today;
        $scanEnd = $today->addMonths(6)->endOfMonth();

        $slotsQuery = AppointmentSlot::query()
            ->where('doctor_id', $doctorId)
            ->where('slot_type', SlotType::Attention->value)
            ->where('visibility', SlotVisibility::Public->value)
            ->where('status', SlotStatus::Available->value)
            ->where('capacity', '>', 0)
            ->whereDate('slot_date', '>=', $scanStart->toDateString())
            ->whereDate('slot_date', '<=', $scanEnd->toDateString())
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->orderBy('slot_date')
            ->orderBy('start_time');

        if ($specialtyId !== null) {
            $slotsQuery->where('medical_specialty_id', $specialtyId);
        }

        $slots = $slotsQuery->get([
            'id',
            'slot_date',
            'start_time',
            'end_time',
            'consulting_room',
            'capacity',
        ]);

        if ($slots->isEmpty()) {
            return [
                'month' => $requestedMonth->format('Y-m'),
                'first_available_date' => null,
                'available_months' => [],
                'days' => [],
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

        // Load existing non-cancelled bookings for this doctor across the scan window.
        $existingBookings = AppointmentBooking::query()
            ->where('doctor_id', $doctorId)
            ->where('status', '!=', 'cancelled')
            ->whereDate('appointment_date', '>=', $scanStart->toDateString())
            ->whereDate('appointment_date', '<=', $scanEnd->toDateString())
            ->get(['appointment_slot_id', 'appointment_date', 'appointment_time']);

        $bookingsBySlotId = [];
        $bookingsByDateTime = [];

        foreach ($existingBookings as $booking) {
            if ($booking->appointment_slot_id !== null) {
                $bookingsBySlotId[$booking->appointment_slot_id] = ($bookingsBySlotId[$booking->appointment_slot_id] ?? 0) + 1;
            }

            if ($booking->appointment_date !== null) {
                $dtKey = $booking->appointment_date->toDateString().'|'.$this->normalizeTime((string) $booking->appointment_time);
                $bookingsByDateTime[$dtKey] = ($bookingsByDateTime[$dtKey] ?? 0) + 1;
            }
        }

        $allAvailableDays = [];
        $availableMonthsSet = [];
        $firstAvailableDate = null;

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

            $startTime = $this->normalizeTime((string) $slot->start_time);

            // Exclude past times on today's date.
            if ($dateStr === $today->toDateString() && $startTime <= $nowTime) {
                continue;
            }

            $dtKey = $dateStr.'|'.$startTime;
            $occupiedCount = max(
                $bookingsBySlotId[$slot->id] ?? 0,
                $bookingsByDateTime[$dtKey] ?? 0,
            );
            $remainingCapacity = $slot->capacity - $occupiedCount;

            // Exclude fully booked slots completely.
            if ($remainingCapacity <= 0) {
                continue;
            }

            // Avoid duplicate time entries for the same date.
            if (isset($allAvailableDays[$dateStr][$startTime])) {
                continue;
            }

            $allAvailableDays[$dateStr][$startTime] = [
                'slot_id' => $slot->id,
                'value' => $startTime,
                'label' => $this->formatTime12h($startTime),
                'end_time' => $this->normalizeTime((string) $slot->end_time),
                'consulting_room' => $slot->consulting_room,
                'remaining_capacity' => $remainingCapacity,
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

        // Return days belonging to the active month (only days with >= 1 open slot).
        $monthDays = [];
        foreach ($allAvailableDays as $dateStr => $timeMap) {
            if (! str_starts_with($dateStr, $activeMonthKey.'-')) {
                continue;
            }

            ksort($timeMap);
            $monthDays[$dateStr] = array_values($timeMap);
        }

        ksort($monthDays);

        return [
            'month' => $activeMonthKey,
            'first_available_date' => $firstAvailableDate,
            'available_months' => $availableMonths,
            'days' => $monthDays,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function registerBooking(User $user, array $payload, array $examFiles = []): AppointmentBooking
    {
        return DB::transaction(function () use ($user, $payload, $examFiles): AppointmentBooking {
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
                ->first();

            if ($specialty === null) {
                throw ValidationException::withMessages([
                    'medical_specialty_id' => 'La especialidad seleccionada no está habilitada para esta sucursal.',
                ]);
            }

            $doctorId = (int) $payload['doctor_id'];
            $doctor = Doctor::query()
                ->where('is_active', true)
                ->whereHas('ambulatories', fn ($q) => $q->where('ambulatories.id', $branch->id))
                ->whereHas('specialties', fn ($q) => $q->where('medical_specialties.id', $specialty->id))
                ->with('user:id,name')
                ->find($doctorId);

            if ($doctor === null) {
                throw ValidationException::withMessages([
                    'doctor_id' => 'El médico seleccionado no está asociado a esta especialidad y sucursal.',
                ]);
            }

            $appointmentDate = CarbonImmutable::parse((string) $payload['appointment_date']);
            $dateStr = $appointmentDate->toDateString();
            $timeStr = $this->normalizeTime((string) $payload['appointment_time']);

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

            // Lock the matching physician slot to prevent concurrent double-booking.
            $slotQuery = AppointmentSlot::query()
                ->where('doctor_id', $doctor->id)
                ->where('medical_specialty_id', $specialty->id)
                ->whereDate('slot_date', $dateStr)
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->where('status', SlotStatus::Available->value)
                ->whereHas('schedule', fn ($q) => $q->where('is_active', true));

            if (! empty($payload['appointment_slot_id'])) {
                $slotQuery->where('id', (int) $payload['appointment_slot_id']);
            } else {
                $slotQuery->where('start_time', $timeStr);
            }

            /** @var AppointmentSlot|null $slot */
            $slot = $slotQuery->lockForUpdate()->first();

            if ($slot === null) {
                throw ValidationException::withMessages([
                    'appointment_time' => 'El horario seleccionado no pertenece a la planificación disponible del médico o ya fue ocupado.',
                ]);
            }

            $normalizedSlotTime = $this->normalizeTime((string) $slot->start_time);

            if ($dateStr === CarbonImmutable::today()->toDateString() && $normalizedSlotTime <= CarbonImmutable::now()->format('H:i')) {
                throw ValidationException::withMessages([
                    'appointment_time' => 'La hora seleccionada ya transcurrió. Elige otro horario disponible.',
                ]);
            }

            $alreadyBooked = AppointmentBooking::query()
                ->where('doctor_id', $doctor->id)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($slot, $dateStr, $normalizedSlotTime): void {
                    $q->where('appointment_slot_id', $slot->id)
                        ->orWhere(function ($byTime) use ($dateStr, $normalizedSlotTime): void {
                            $byTime->whereDate('appointment_date', $dateStr)
                                ->where('appointment_time', $normalizedSlotTime);
                        });
                })
                ->count();

            if ($alreadyBooked >= $slot->capacity) {
                throw ValidationException::withMessages([
                    'appointment_time' => 'Los cupos para esta hora ya están copados. Selecciona otro horario disponible.',
                ]);
            }

            $storedExams = $this->storeOptionalExams($payload['exams'] ?? null, $examFiles);

            $sequence = str_pad((string) (AppointmentBooking::withTrashed()->count() + 1), 4, '0', STR_PAD_LEFT);
            $code = 'CIT-'.now()->format('Y').'-'.$sequence;

            while (AppointmentBooking::withTrashed()->where('code', $code)->exists()) {
                $code = 'CIT-'.now()->format('Y').'-'.strtoupper(Str::random(4));
            }

            $booking = AppointmentBooking::query()->create([
                'code' => $code,
                'patient_user_id' => $user->id,
                'health_center_id' => $healthCenter->id,
                'ambulatory_id' => $branch->id,
                'outpatient_center' => $branch->name,
                'outpatient_location' => $healthCenter->name,
                'medical_specialty_id' => $specialty->id,
                'specialty_name' => $specialty->name,
                'doctor_id' => $doctor->id,
                'appointment_slot_id' => $slot->id,
                'doctor_name' => $doctor->user?->name ?? 'Médico especialista',
                'doctor_specialty_label' => $specialty->name,
                'appointment_date' => $dateStr,
                'appointment_time' => $normalizedSlotTime,
                'consultation_reason' => trim((string) $payload['consultation_reason']),
                'lab_exams' => $storedExams,
                'status' => 'confirmed',
            ]);

            // Mark slot as booked once its capacity is reached so Organizador de Citas reflects it.
            if (($alreadyBooked + 1) >= $slot->capacity) {
                $slot->update([
                    'status' => SlotStatus::Booked,
                    'patient_name' => $user->name,
                ]);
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
                'description' => $center->description,
                'image' => $center->image_url,
                'branches_count' => (int) ($center->branches_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function resolveBranches(): array
    {
        return Ambulatory::query()
            ->where('is_active', true)
            ->whereNotNull('health_center_id')
            ->with([
                'healthCenter:id,name',
                'medicalSpecialties:id',
                'doctors' => fn ($q) => $q->where('is_active', true)->select('doctors.id'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'health_center_id' => $branch->health_center_id,
                'health_center_name' => $branch->healthCenter?->name,
                'name' => $branch->name,
                'subtitle' => $branch->description
                    ? Str::limit($branch->description, 44)
                    : ($branch->healthCenter?->name ?? 'Sucursal operativa'),
                'image' => $branch->image_url,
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
     * @return list<array<string, mixed>>
     */
    protected function resolveSpecialties(): array
    {
        return MedicalSpecialty::query()
            ->with(['ambulatories' => fn ($q) => $q->where('is_active', true)->select('ambulatories.id')])
            ->orderBy('name')
            ->get(['id', 'name', 'description'])
            ->map(function (MedicalSpecialty $spec): array {
                $meta = self::SPECIALTY_META[mb_strtolower(trim($spec->name))] ?? [
                    'icon' => 'stethoscope',
                    'tone' => 'teal',
                    'subtitle' => Str::words((string) ($spec->description ?: 'Consulta médica'), 3, '…'),
                ];

                return [
                    'id' => $spec->id,
                    'name' => $spec->name,
                    'subtitle' => $meta['subtitle'],
                    'icon' => $meta['icon'],
                    'tone' => $meta['tone'],
                    'ambulatory_ids' => $spec->ambulatories
                        ->pluck('id')
                        ->map(fn ($id): int => (int) $id)
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function resolveDoctors(): array
    {
        return Doctor::query()
            ->where('is_active', true)
            ->with([
                'user:id,name',
                'specialties:id,name',
                'ambulatories' => fn ($q) => $q->where('is_active', true)->select(['ambulatories.id', 'ambulatories.health_center_id']),
            ])
            ->orderBy('id')
            ->get()
            ->filter(fn (Doctor $doc): bool => $doc->user !== null)
            ->map(function (Doctor $doctor): array {
                $name = (string) $doctor->user->name;
                $specialtyIds = $doctor->specialties->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
                $specialtyNames = $doctor->specialties->pluck('name')->values()->all();
                $ambulatoryIds = $doctor->ambulatories->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
                $healthCenterIds = $doctor->ambulatories
                    ->pluck('health_center_id')
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'id' => $doctor->id,
                    'name' => $name,
                    'subtitle' => $specialtyNames[0] ?? 'Medicina General',
                    'license_number' => $doctor->license_number,
                    'specialty_ids' => $specialtyIds,
                    'specialty_names' => $specialtyNames,
                    'ambulatory_ids' => $ambulatoryIds,
                    'health_center_ids' => $healthCenterIds,
                    'avatar' => null,
                    'initials' => $this->extractInitials($name),
                ];
            })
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
