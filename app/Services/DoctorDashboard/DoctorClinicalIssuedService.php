<?php

declare(strict_types=1);

namespace App\Services\DoctorDashboard;

use App\Enums\AppointmentModality;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Models\DiagnosticReport;
use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;

class DoctorClinicalIssuedService
{
    /**
     * @param  array{search?: string|null, origin?: string|null, status?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     * @return array{items: list<array<string, mixed>>, summary: array{total: int, todayCount: int, hceCount: int, telemedicineCount: int}, filters: array{search: string, origin: string, status: string, dateFrom: string, dateTo: string}}
     */
    public function listPrescriptions(User $actor, array $filters): array
    {
        $isSuperuser = $actor->activeRole?->slug === Role::SUPERUSER_SLUG;
        $doctorId = $actor->doctor?->id;
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $todayIso = CarbonImmutable::now($clinicTimezone)->toDateString();

        $search = trim((string) ($filters['search'] ?? ''));
        $originFilter = in_array($filters['origin'] ?? 'all', ['all', 'hce', 'telemedicine'], true)
            ? (string) ($filters['origin'] ?? 'all')
            : 'all';
        $statusFilter = trim((string) ($filters['status'] ?? 'all')) ?: 'all';
        $dateFrom = $this->normalizeDate($filters['date_from'] ?? null);
        $dateTo = $this->normalizeDate($filters['date_to'] ?? null);

        $rxQuery = Prescription::query()
            ->with([
                'items',
                'medicalRecord:id,mrn,patient_user_id',
                'medicalRecord.patient:id,name,email',
                'medicalRecord.patient.usersProfile:id,user_id,nacionality,dni',
                'specialty:id,name',
                'doctor.user:id,name',
                'author:id,name',
                'appointmentBooking:id,appointment_modality',
            ])
            ->latest('issued_at')
            ->limit(200);

        if (! $isSuperuser) {
            $rxQuery->where(function ($builder) use ($actor, $doctorId): void {
                $builder->where('author_user_id', $actor->id);
                if ($doctorId !== null) {
                    $builder->orWhere('doctor_id', $doctorId);
                }
            });
        }

        $hcePrescriptions = $rxQuery->get();
        $seenCodes = [];
        $seenBookingDrugs = [];
        $allItems = [];

        foreach ($hcePrescriptions as $rx) {
            $issuedCarbon = $rx->issued_at ?? $rx->created_at ?? now();
            $issuedLocal = CarbonImmutable::instance($issuedCarbon)->setTimezone($clinicTimezone);
            $patient = $rx->medicalRecord?->patient;
            $profile = $patient?->usersProfile?->first();

            $modalityValue = $rx->appointmentBooking?->appointment_modality;
            $isVideo = $modalityValue instanceof AppointmentModality
                ? $modalityValue === AppointmentModality::Video
                : (string) $modalityValue === AppointmentModality::Video->value;

            $itemsPayload = $rx->items->map(static function ($item): array {
                $durationText = $item->duration_days !== null
                    ? ($item->duration_days === 1 ? '1 día' : "{$item->duration_days} días")
                    : 'Según indicación';

                return [
                    'drug' => (string) $item->medication_name,
                    'presentation' => (string) ($item->route ?: 'Oral'),
                    'dosage' => (string) $item->dosage,
                    'frequency' => (string) $item->frequency,
                    'duration' => $durationText,
                    'instructions' => (string) ($item->instructions ?? ''),
                ];
            })->values()->all();

            $seenCodes[strtoupper($rx->prescription_code)] = true;
            if ($rx->appointment_booking_id !== null) {
                $drugKey = implode('|', array_map(
                    static fn (array $i): string => mb_strtolower(trim($i['drug'])),
                    $itemsPayload,
                ));
                $seenBookingDrugs[$rx->appointment_booking_id.'::'.$drugKey] = true;
            }

            $allItems[] = [
                'id' => 'hce-rx-'.$rx->id,
                'code' => (string) $rx->prescription_code,
                'origin' => $isVideo ? 'telemedicine' : 'hce',
                'originLabel' => $isVideo ? 'Telemedicina (HCE)' : 'HCE Presencial',
                'issuedAt' => $issuedLocal->format('d/m/Y h:i A'),
                'issuedDate' => $issuedLocal->toDateString(),
                'sortTimestamp' => $issuedLocal->getTimestamp(),
                'patientName' => $patient?->name ?? 'Paciente',
                'patientEmail' => $patient?->email ?? '',
                'patientDocumentId' => $this->formatDocumentId($profile),
                'mrn' => $rx->medicalRecord?->mrn,
                'medicalRecordId' => $rx->medical_record_id,
                'specialtyName' => $rx->specialty?->name ?? 'Medicina General',
                'doctorName' => $rx->doctor?->user?->name ?? $rx->author?->name ?? $actor->name,
                'status' => $rx->status->value,
                'statusLabel' => $rx->status->label(),
                'diagnosisCode' => $rx->diagnosis_code,
                'diagnosisName' => $rx->diagnosis_name,
                'notes' => (string) ($rx->general_instructions ?? ''),
                'validUntil' => $rx->valid_until?->format('d/m/Y'),
                'printUrl' => $rx->medical_record_id !== null
                    ? route('clinical-timeline.prescriptions.print', [
                        'medicalRecord' => $rx->medical_record_id,
                        'prescription' => $rx->id,
                    ], false)
                    : null,
                'items' => $itemsPayload,
            ];
        }

        $tlmQuery = TelemedicineSession::query()
            ->with([
                'doctor:id,name',
                'patient:id,name,email',
                'patient.usersProfile:id,user_id,nacionality,dni',
            ])
            ->whereNotNull('prescriptions')
            ->latest('updated_at')
            ->limit(200);

        if (! $isSuperuser) {
            $tlmQuery->where('doctor_user_id', $actor->id);
        }

        $tlmSessions = $tlmQuery->get();
        $recordsByPatient = $this->resolveRecordsByPatientIds(
            $tlmSessions->pluck('patient_user_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all(),
        );

        foreach ($tlmSessions as $session) {
            $rxList = is_array($session->prescriptions) ? $session->prescriptions : [];
            if ($rxList === []) {
                continue;
            }

            $patient = $session->patient;
            $profile = $patient?->usersProfile?->first();
            $record = $recordsByPatient[(int) $session->patient_user_id] ?? null;

            foreach ($rxList as $idx => $rx) {
                if (! is_array($rx)) {
                    continue;
                }

                $code = (string) ($rx['code'] ?? 'TLM-RX-'.$session->id.'-'.($idx + 1));
                $rawItems = is_array($rx['items'] ?? null) ? $rx['items'] : [];
                $itemsPayload = array_values(array_map(static fn (array $i): array => [
                    'drug' => (string) ($i['drug'] ?? ''),
                    'presentation' => (string) ($i['presentation'] ?? ''),
                    'dosage' => (string) ($i['dosage'] ?? ''),
                    'frequency' => (string) ($i['frequency'] ?? ''),
                    'duration' => (string) ($i['duration'] ?? ''),
                    'instructions' => (string) ($i['instructions'] ?? ''),
                ], array_filter($rawItems, 'is_array')));

                if (isset($seenCodes[strtoupper($code)])) {
                    continue;
                }

                if ($session->appointment_booking_id !== null) {
                    $drugKey = implode('|', array_map(
                        static fn (array $i): string => mb_strtolower(trim($i['drug'])),
                        $itemsPayload,
                    ));
                    if (isset($seenBookingDrugs[$session->appointment_booking_id.'::'.$drugKey])) {
                        continue;
                    }
                }

                $issuedLocal = $this->parseSessionTimestamp($rx['issued_at'] ?? null, $session->updated_at ?? now(), $clinicTimezone);

                $allItems[] = [
                    'id' => 'tlm-rx-'.$session->id.'-'.($rx['id'] ?? $idx),
                    'code' => $code,
                    'origin' => 'telemedicine',
                    'originLabel' => 'Telemedicina',
                    'issuedAt' => $issuedLocal->format('d/m/Y h:i A'),
                    'issuedDate' => $issuedLocal->toDateString(),
                    'sortTimestamp' => $issuedLocal->getTimestamp(),
                    'patientName' => $patient?->name ?? 'Paciente',
                    'patientEmail' => $patient?->email ?? '',
                    'patientDocumentId' => $this->formatDocumentId($profile),
                    'mrn' => $record?->mrn,
                    'medicalRecordId' => $record?->id,
                    'specialtyName' => $session->specialty_name ?: 'Telemedicina',
                    'doctorName' => (string) ($rx['doctor_name'] ?? $session->doctor?->name ?? $actor->name),
                    'status' => 'signed',
                    'statusLabel' => 'Emitido',
                    'diagnosisCode' => null,
                    'diagnosisName' => null,
                    'notes' => (string) ($rx['notes'] ?? ''),
                    'validUntil' => null,
                    'printUrl' => null,
                    'items' => $itemsPayload,
                ];
            }
        }

        usort($allItems, static fn (array $a, array $b): int => $b['sortTimestamp'] <=> $a['sortTimestamp']);

        $summary = [
            'total' => count($allItems),
            'todayCount' => count(array_filter($allItems, static fn (array $i): bool => $i['issuedDate'] === $todayIso)),
            'hceCount' => count(array_filter($allItems, static fn (array $i): bool => $i['origin'] === 'hce')),
            'telemedicineCount' => count(array_filter($allItems, static fn (array $i): bool => $i['origin'] === 'telemedicine')),
        ];

        $filtered = array_values(array_filter($allItems, function (array $item) use ($search, $originFilter, $statusFilter, $dateFrom, $dateTo): bool {
            if ($originFilter !== 'all' && $item['origin'] !== $originFilter) {
                return false;
            }

            if ($statusFilter !== 'all' && $item['status'] !== $statusFilter) {
                return false;
            }

            if ($dateFrom !== null && $item['issuedDate'] < $dateFrom) {
                return false;
            }

            if ($dateTo !== null && $item['issuedDate'] > $dateTo) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $drugs = implode(' ', array_map(static fn (array $i): string => $i['drug'], $item['items']));
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $item['code'],
                    $item['patientName'],
                    $item['patientDocumentId'],
                    $item['mrn'],
                    $item['diagnosisCode'],
                    $item['diagnosisName'],
                    $item['specialtyName'],
                    $drugs,
                ])));

                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        }));

        return [
            'items' => $filtered,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'origin' => $originFilter,
                'status' => $statusFilter,
                'dateFrom' => $dateFrom ?? '',
                'dateTo' => $dateTo ?? '',
            ],
        ];
    }

    /**
     * @param  array{search?: string|null, origin?: string|null, status?: string|null, order_type?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     * @return array{items: list<array<string, mixed>>, summary: array{total: int, pendingCount: int, finalCount: int, telemedicineCount: int}, filters: array{search: string, origin: string, status: string, orderType: string, dateFrom: string, dateTo: string}}
     */
    public function listLabOrders(User $actor, array $filters): array
    {
        $isSuperuser = $actor->activeRole?->slug === Role::SUPERUSER_SLUG;
        $doctorId = $actor->doctor?->id;
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');

        $search = trim((string) ($filters['search'] ?? ''));
        $originFilter = in_array($filters['origin'] ?? 'all', ['all', 'hce', 'telemedicine'], true)
            ? (string) ($filters['origin'] ?? 'all')
            : 'all';
        $statusFilter = trim((string) ($filters['status'] ?? 'all')) ?: 'all';
        $orderTypeFilter = trim((string) ($filters['order_type'] ?? 'all')) ?: 'all';
        $dateFrom = $this->normalizeDate($filters['date_from'] ?? null);
        $dateTo = $this->normalizeDate($filters['date_to'] ?? null);

        $drQuery = DiagnosticReport::query()
            ->with([
                'medicalRecord:id,mrn,patient_user_id',
                'medicalRecord.patient:id,name,email',
                'medicalRecord.patient.usersProfile:id,user_id,nacionality,dni',
                'specialty:id,name',
                'appointmentBooking:id,appointment_modality',
            ])
            ->latest('occurred_at')
            ->limit(200);

        if (! $isSuperuser) {
            $drQuery->where(function ($builder) use ($actor, $doctorId): void {
                $builder->where('author_user_id', $actor->id);
                if ($doctorId !== null) {
                    $builder->orWhere('ordered_by_doctor_id', $doctorId);
                }
            });
        }

        $reports = $drQuery->get();
        $seenBookingStudies = [];
        $allItems = [];

        foreach ($reports as $dr) {
            $occurredCarbon = $dr->occurred_at ?? $dr->created_at ?? now();
            $occurredLocal = CarbonImmutable::instance($occurredCarbon)->setTimezone($clinicTimezone);
            $patient = $dr->medicalRecord?->patient;
            $profile = $patient?->usersProfile?->first();

            $modalityValue = $dr->appointmentBooking?->appointment_modality;
            $isVideo = $modalityValue instanceof AppointmentModality
                ? $modalityValue === AppointmentModality::Video
                : (string) $modalityValue === AppointmentModality::Video->value;

            $interpretation = (string) ($dr->clinical_interpretation ?? '');
            $isUrgent = str_contains(mb_strtolower($interpretation), 'urgente');

            if ($dr->appointment_booking_id !== null) {
                $seenBookingStudies[$dr->appointment_booking_id.'::'.mb_strtolower(trim($dr->test_name))] = true;
            }

            $allItems[] = [
                'id' => 'hce-dr-'.$dr->id,
                'code' => (string) $dr->order_code,
                'origin' => $isVideo ? 'telemedicine' : 'hce',
                'originLabel' => $isVideo ? 'Telemedicina (HCE)' : 'HCE Presencial',
                'orderType' => $dr->order_type->value,
                'orderTypeLabel' => $dr->order_type->label(),
                'testName' => (string) $dr->test_name,
                'studies' => [(string) $dr->test_name],
                'priority' => $isUrgent ? 'urgente' : 'rutina',
                'orderStatus' => $dr->order_status->value,
                'orderStatusLabel' => $dr->order_status->label(),
                'resultSummary' => $dr->result_summary,
                'referenceRange' => $dr->reference_range,
                'abnormalFlag' => $dr->abnormal_flag,
                'observations' => $interpretation,
                'occurredAt' => $occurredLocal->format('d/m/Y h:i A'),
                'occurredDate' => $occurredLocal->toDateString(),
                'sortTimestamp' => $occurredLocal->getTimestamp(),
                'patientName' => $patient?->name ?? 'Paciente',
                'patientDocumentId' => $this->formatDocumentId($profile),
                'mrn' => $dr->medicalRecord?->mrn,
                'medicalRecordId' => $dr->medical_record_id,
                'specialtyName' => $dr->specialty?->name ?? 'Medicina General',
            ];
        }

        $tlmQuery = TelemedicineSession::query()
            ->with([
                'patient:id,name,email',
                'patient.usersProfile:id,user_id,nacionality,dni',
            ])
            ->whereNotNull('lab_orders')
            ->latest('updated_at')
            ->limit(200);

        if (! $isSuperuser) {
            $tlmQuery->where('doctor_user_id', $actor->id);
        }

        $tlmSessions = $tlmQuery->get();
        $recordsByPatient = $this->resolveRecordsByPatientIds(
            $tlmSessions->pluck('patient_user_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all(),
        );

        foreach ($tlmSessions as $session) {
            $orders = is_array($session->lab_orders) ? $session->lab_orders : [];
            if ($orders === []) {
                continue;
            }

            $patient = $session->patient;
            $profile = $patient?->usersProfile?->first();
            $record = $recordsByPatient[(int) $session->patient_user_id] ?? null;

            foreach ($orders as $idx => $order) {
                if (! is_array($order)) {
                    continue;
                }

                $studies = array_values(array_filter(array_map(
                    static fn (mixed $s): string => trim((string) $s),
                    is_array($order['studies'] ?? null) ? $order['studies'] : [],
                )));

                if ($studies === []) {
                    continue;
                }

                if ($session->appointment_booking_id !== null) {
                    $allSeen = true;
                    foreach ($studies as $study) {
                        if (! isset($seenBookingStudies[$session->appointment_booking_id.'::'.mb_strtolower($study)])) {
                            $allSeen = false;
                            break;
                        }
                    }

                    if ($allSeen) {
                        continue;
                    }
                }

                $lowerFirst = mb_strtolower($studies[0]);
                $orderType = (str_contains($lowerFirst, 'rayos') || str_contains($lowerFirst, 'eco') || str_contains($lowerFirst, 'tomograf') || str_contains($lowerFirst, 'resonanc'))
                    ? DiagnosticOrderType::Imaging
                    : DiagnosticOrderType::Laboratory;
                $issuedLocal = $this->parseSessionTimestamp($order['issued_at'] ?? null, $session->updated_at ?? now(), $clinicTimezone);
                $priority = ($order['priority'] ?? 'rutina') === 'urgente' ? 'urgente' : 'rutina';

                $allItems[] = [
                    'id' => 'tlm-lab-'.$session->id.'-'.($order['id'] ?? $idx),
                    'code' => (string) ($order['code'] ?? 'TLM-LAB-'.$session->id.'-'.($idx + 1)),
                    'origin' => 'telemedicine',
                    'originLabel' => 'Telemedicina',
                    'orderType' => $orderType->value,
                    'orderTypeLabel' => $orderType->label(),
                    'testName' => implode(', ', $studies),
                    'studies' => $studies,
                    'priority' => $priority,
                    'orderStatus' => DiagnosticOrderStatus::Ordered->value,
                    'orderStatusLabel' => DiagnosticOrderStatus::Ordered->label(),
                    'resultSummary' => null,
                    'referenceRange' => null,
                    'abnormalFlag' => null,
                    'observations' => trim(strip_tags((string) ($order['observations'] ?? ''))),
                    'occurredAt' => $issuedLocal->format('d/m/Y h:i A'),
                    'occurredDate' => $issuedLocal->toDateString(),
                    'sortTimestamp' => $issuedLocal->getTimestamp(),
                    'patientName' => $patient?->name ?? 'Paciente',
                    'patientDocumentId' => $this->formatDocumentId($profile),
                    'mrn' => $record?->mrn,
                    'medicalRecordId' => $record?->id,
                    'specialtyName' => $session->specialty_name ?: 'Telemedicina',
                ];
            }
        }

        usort($allItems, static fn (array $a, array $b): int => $b['sortTimestamp'] <=> $a['sortTimestamp']);

        $pendingStatuses = [
            DiagnosticOrderStatus::Ordered->value,
            DiagnosticOrderStatus::SampleCollected->value,
            DiagnosticOrderStatus::Preliminary->value,
        ];
        $finalStatuses = [
            DiagnosticOrderStatus::Final->value,
            DiagnosticOrderStatus::Amended->value,
        ];

        $summary = [
            'total' => count($allItems),
            'pendingCount' => count(array_filter($allItems, static fn (array $i): bool => in_array($i['orderStatus'], $pendingStatuses, true))),
            'finalCount' => count(array_filter($allItems, static fn (array $i): bool => in_array($i['orderStatus'], $finalStatuses, true))),
            'telemedicineCount' => count(array_filter($allItems, static fn (array $i): bool => $i['origin'] === 'telemedicine')),
        ];

        $filtered = array_values(array_filter($allItems, function (array $item) use ($search, $originFilter, $statusFilter, $orderTypeFilter, $dateFrom, $dateTo): bool {
            if ($originFilter !== 'all' && $item['origin'] !== $originFilter) {
                return false;
            }

            if ($statusFilter !== 'all' && $item['orderStatus'] !== $statusFilter) {
                return false;
            }

            if ($orderTypeFilter !== 'all' && $item['orderType'] !== $orderTypeFilter) {
                return false;
            }

            if ($dateFrom !== null && $item['occurredDate'] < $dateFrom) {
                return false;
            }

            if ($dateTo !== null && $item['occurredDate'] > $dateTo) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $item['code'],
                    $item['patientName'],
                    $item['patientDocumentId'],
                    $item['mrn'],
                    $item['testName'],
                    $item['orderTypeLabel'],
                    $item['specialtyName'],
                ])));

                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        }));

        return [
            'items' => $filtered,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'origin' => $originFilter,
                'status' => $statusFilter,
                'orderType' => $orderTypeFilter,
                'dateFrom' => $dateFrom ?? '',
                'dateTo' => $dateTo ?? '',
            ],
        ];
    }

    /**
     * @param  list<int>  $patientIds
     * @return array<int, MedicalRecord>
     */
    private function resolveRecordsByPatientIds(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        /** @var array<int, MedicalRecord> $map */
        $map = MedicalRecord::query()
            ->select(['id', 'mrn', 'patient_user_id'])
            ->whereIn('patient_user_id', $patientIds)
            ->get()
            ->keyBy('patient_user_id')
            ->all();

        return $map;
    }

    private function formatDocumentId(?UsersProfile $profile): string
    {
        if ($profile === null || $profile->dni === null || trim($profile->dni) === '') {
            return 'Sin documento';
        }

        $prefix = $profile->nacionality?->value ?? 'V';

        return "{$prefix}-".trim($profile->dni);
    }

    private function normalizeDate(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1 ? $trimmed : null;
    }

    private function parseSessionTimestamp(mixed $rawIssuedAt, mixed $fallback, string $timezone): CarbonImmutable
    {
        if (is_string($rawIssuedAt) && trim($rawIssuedAt) !== '') {
            $parsed = CarbonImmutable::createFromFormat('d/m/Y h:i A', trim($rawIssuedAt), $timezone);
            if ($parsed !== false) {
                return $parsed;
            }
        }

        return CarbonImmutable::instance($fallback)->setTimezone($timezone);
    }
}
