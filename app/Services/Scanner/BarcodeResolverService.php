<?php

declare(strict_types=1);

namespace App\Services\Scanner;

use App\Contracts\BarcodeResolverServiceInterface;
use App\Enums\ClinicalActivityType;
use App\Models\ClinicalActivity;
use App\Models\MedicalRecord;
use App\Models\NursingInventoryItem;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class BarcodeResolverService implements BarcodeResolverServiceInterface
{
    public function __construct(
        private Gs1BarcodeParser $gs1Parser,
    ) {}

    public function resolve(string $rawCode): BarcodeResolutionResult
    {
        $normalized = trim($rawCode, " \t\r\n");

        if ($normalized === '') {
            return new BarcodeResolutionResult(
                httpStatus: 422,
                success: false,
                entityType: 'unknown',
                status: 'invalid',
                code: $normalized,
                message: 'El código escaneado está vacío.',
            );
        }

        if ($this->looksLikePatientCode($normalized)) {
            return $this->resolvePatient($normalized);
        }

        if ($this->looksLikeLabCode($normalized)) {
            return $this->resolveLabOrder($normalized);
        }

        $gs1 = $this->gs1Parser->parse($normalized);
        $commercialGtin = $gs1->isGs1
            ? $gs1->gtin
            : $this->gs1Parser->extractCommercialGtin($normalized);

        if ($gs1->isGs1 || $commercialGtin !== null || preg_match('/^MED-/i', $normalized) === 1) {
            return $this->resolveMedication($normalized, $gs1, $commercialGtin);
        }

        return $this->resolveByExactFallback($normalized);
    }

    private function looksLikePatientCode(string $code): bool
    {
        return preg_match('/^(?:PAC|BRZ)-.+/i', $code) === 1
            || preg_match('/^MRN-\d{4}-\d+$/i', $code) === 1;
    }

    private function looksLikeLabCode(string $code): bool
    {
        return preg_match('/^LAB-.+/i', $code) === 1;
    }

    private function resolvePatient(string $code): BarcodeResolutionResult
    {
        $stripped = preg_replace('/^(?:PAC|BRZ)-/i', '', $code) ?? $code;
        $stripped = trim($stripped);

        $record = MedicalRecord::query()
            ->with(['patient.usersProfile'])
            ->where(function (Builder $query) use ($code, $stripped): void {
                $query->whereRaw('LOWER(mrn) = ?', [strtolower($code)])
                    ->orWhereRaw('LOWER(mrn) = ?', [strtolower($stripped)]);

                if (ctype_digit($stripped)) {
                    $numericId = (int) $stripped;
                    $query->orWhere('patient_user_id', $numericId)
                        ->orWhere('id', $numericId);
                }
            })
            ->first();

        if ($record !== null) {
            return $this->buildPatientResult($code, $record->patient, $record);
        }

        if (ctype_digit($stripped)) {
            $user = User::query()
                ->with('usersProfile')
                ->whereHas('roles', static fn (Builder $q) => $q->where('slug', 'paciente'))
                ->find((int) $stripped);

            if ($user !== null) {
                $userRecord = MedicalRecord::query()
                    ->where('patient_user_id', $user->id)
                    ->first();

                return $this->buildPatientResult($code, $user, $userRecord);
            }
        }

        $dniDigits = preg_replace('/^[VE]-?/i', '', $stripped) ?? $stripped;
        $profile = UsersProfile::query()
            ->with('user')
            ->whereHas('user.roles', static fn (Builder $q) => $q->where('slug', 'paciente'))
            ->where(function (Builder $query) use ($stripped, $dniDigits): void {
                $query->where('dni', $stripped);

                if ($dniDigits !== '' && $dniDigits !== $stripped) {
                    $query->orWhere('dni', $dniDigits);
                }
            })
            ->first();

        if ($profile?->user !== null) {
            $user = $profile->user;
            $user->setRelation('usersProfile', collect([$profile]));
            $userRecord = MedicalRecord::query()
                ->where('patient_user_id', $user->id)
                ->first();

            return $this->buildPatientResult($code, $user, $userRecord);
        }

        return new BarcodeResolutionResult(
            httpStatus: 404,
            success: false,
            entityType: 'patient',
            status: 'not_found',
            code: $code,
            message: "No se encontró ningún paciente o historia clínica asociada al código [{$code}].",
        );
    }

    private function buildPatientResult(string $code, User $user, ?MedicalRecord $record): BarcodeResolutionResult
    {
        /** @var UsersProfile|null $profile */
        $profile = $user->usersProfile->first();

        $fullName = $profile !== null
            ? trim("{$profile->first_name} {$profile->last_name}")
            : $user->name;

        $dniFormatted = $profile !== null && $profile->dni !== null && $profile->dni !== ''
            ? trim(($profile->nacionality !== null ? $profile->nacionality->value.'-' : '').$profile->dni)
            : null;

        return new BarcodeResolutionResult(
            httpStatus: 200,
            success: true,
            entityType: 'patient',
            status: 'resolved',
            code: $code,
            message: "Paciente identificado: {$fullName}.",
            data: [
                'user_id' => $user->id,
                'medical_record_id' => $record?->id,
                'mrn' => $record?->mrn,
                'full_name' => $fullName,
                'dni' => $dniFormatted,
                'email' => $this->maskEmail($user->email),
                'blood_type' => $record?->blood_type,
                'allergies' => $record !== null ? ($record->allergies ?? []) : [],
                'record_status' => $record?->status,
                'birth_date' => $profile?->birth_date?->toDateString(),
                'gender' => $profile?->gender?->value,
                'phone_mobile' => $this->maskPhone($profile?->phone_mobile),
            ],
        );
    }

    private function maskEmail(?string $email): ?string
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        return preg_replace('/(^.).*(@.*$)/', '$1***$2', trim($email));
    }

    private function maskPhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $trimmed = trim($phone);
        $len = strlen($trimmed);

        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', max(4, $len - 4)).substr($trimmed, -4);
    }

    private function resolveLabOrder(string $code): BarcodeResolutionResult
    {
        $stripped = preg_replace('/^LAB-/i', '', $code) ?? $code;
        $stripped = trim($stripped);

        $activity = ClinicalActivity::query()
            ->with(['medicalRecord.patient.usersProfile', 'doctor.user', 'ambulatory'])
            ->where('activity_type', ClinicalActivityType::LabExam->value)
            ->where(function (Builder $query) use ($code, $stripped): void {
                $query->whereRaw('LOWER(activity_code) = ?', [strtolower($code)])
                    ->orWhereRaw('LOWER(activity_code) = ?', [strtolower($stripped)]);

                if (ctype_digit($stripped)) {
                    $query->orWhere('id', (int) $stripped);
                }
            })
            ->first();

        if ($activity === null) {
            return new BarcodeResolutionResult(
                httpStatus: 404,
                success: false,
                entityType: 'lab_order',
                status: 'not_found',
                code: $code,
                message: "No se encontró ninguna orden o muestra de laboratorio para el código [{$code}].",
            );
        }

        $patientUser = $activity->medicalRecord->patient;
        /** @var UsersProfile|null $patientProfile */
        $patientProfile = $patientUser->usersProfile->first();
        $patientName = $patientProfile !== null
            ? trim("{$patientProfile->first_name} {$patientProfile->last_name}")
            : $patientUser->name;

        return new BarcodeResolutionResult(
            httpStatus: 200,
            success: true,
            entityType: 'lab_order',
            status: 'resolved',
            code: $code,
            message: 'Orden de laboratorio identificada: '.($activity->lab_test_name ?? $activity->title).'.',
            data: [
                'id' => $activity->id,
                'activity_code' => $activity->activity_code,
                'title' => $activity->title,
                'lab_test_name' => $activity->lab_test_name,
                'lab_result_summary' => $activity->lab_result_summary,
                'lab_reference_range' => $activity->lab_reference_range,
                'lab_flag' => $activity->lab_flag,
                'occurred_at' => $activity->occurred_at?->toIso8601String(),
                'patient_name' => $patientName,
                'mrn' => $activity->medicalRecord->mrn,
                'doctor_name' => $activity->doctor?->user?->name,
                'ambulatory_name' => $activity->ambulatory?->name,
            ],
        );
    }

    private function resolveMedication(
        string $code,
        Gs1ParseResult $gs1,
        ?string $commercialGtin,
    ): BarcodeResolutionResult {
        $medSuffix = null;

        if (preg_match('/^MED-(.+)$/i', $code, $matches) === 1) {
            $medSuffix = trim($matches[1]);
        }

        $item = NursingInventoryItem::query()
            ->where(function (Builder $query) use ($code, $medSuffix, $commercialGtin, $gs1): void {
                if ($medSuffix !== null) {
                    $query->where('barcode', $code)
                        ->orWhere('barcode', $medSuffix);

                    if (ctype_digit($medSuffix)) {
                        $query->orWhere('id', (int) $medSuffix);
                    }

                    return;
                }

                if ($commercialGtin !== null) {
                    $candidates = array_values(array_unique(array_filter([
                        $commercialGtin,
                        ltrim($commercialGtin, '0'),
                        $code,
                    ], static fn (string $value): bool => $value !== '')));

                    $query->whereIn('gtin', $candidates)
                        ->orWhereIn('barcode', $candidates);

                    return;
                }

                if ($gs1->lot !== null) {
                    $query->where('lot_number', $gs1->lot);

                    return;
                }

                $query->where('barcode', $code);
            })
            ->first();

        $gs1Data = $gs1->isGs1 ? $gs1->toArray() : null;

        if ($item === null) {
            return new BarcodeResolutionResult(
                httpStatus: 404,
                success: false,
                entityType: 'medication',
                status: 'not_found',
                code: $code,
                message: 'Medicamento o insumo no encontrado en el inventario de farmacia/enfermería.',
                gs1: $gs1Data,
            );
        }

        $effectiveLot = $gs1->lot ?? $item->lot_number;
        $dbExpiry = $item->expires_at !== null
            ? CarbonImmutable::instance($item->expires_at)->startOfDay()
            : null;
        $gs1Expiry = $gs1->expiryDate?->startOfDay();

        $effectiveExpiry = $this->earliestDate($gs1Expiry, $dbExpiry);
        $today = CarbonImmutable::today();
        $daysUntilExpiry = $effectiveExpiry !== null
            ? (int) $today->diffInDays($effectiveExpiry, false)
            : null;

        $payload = [
            'id' => $item->id,
            'item_name' => $item->item_name,
            'cart_name' => $item->cart_name,
            'unit' => $item->unit,
            'quantity' => $item->quantity,
            'min_threshold' => $item->min_threshold,
            'restock_status' => $item->restock_status,
            'barcode' => $item->barcode,
            'gtin' => $item->gtin,
            'lot_number' => $effectiveLot,
            'expires_at' => $effectiveExpiry?->toDateString(),
            'is_blocked' => $item->is_blocked,
            'blocked_reason' => $item->blocked_reason,
            'days_until_expiry' => $daysUntilExpiry,
        ];

        if ($item->is_blocked) {
            $reason = $item->blocked_reason ?? 'Bloqueado por control sanitario o cuarentena.';

            return new BarcodeResolutionResult(
                httpStatus: 422,
                success: false,
                entityType: 'medication',
                status: 'blocked',
                code: $code,
                message: "Medicamento bloqueado ({$item->item_name}): {$reason}",
                data: $payload,
                gs1: $gs1Data,
            );
        }

        if ($effectiveExpiry !== null && $effectiveExpiry->lt($today)) {
            $expiredDays = abs($daysUntilExpiry ?? 0);
            $expiryFormatted = $effectiveExpiry->format('d/m/Y');

            return new BarcodeResolutionResult(
                httpStatus: 422,
                success: false,
                entityType: 'medication',
                status: 'expired',
                code: $code,
                message: "Medicamento vencido ({$item->item_name}): expiró el {$expiryFormatted} (hace {$expiredDays} días). Prohibida su administración.",
                data: $payload,
                gs1: $gs1Data,
            );
        }

        $warnings = [];

        if ($effectiveExpiry !== null && $daysUntilExpiry !== null && $daysUntilExpiry <= 30) {
            $warnings[] = "Próximo a vencer en {$daysUntilExpiry} días ({$effectiveExpiry->format('d/m/Y')}).";
        }

        if ($item->quantity <= $item->min_threshold) {
            $warnings[] = "Stock bajo en {$item->cart_name}: {$item->quantity} {$item->unit} (mínimo {$item->min_threshold}).";
        }

        return new BarcodeResolutionResult(
            httpStatus: 200,
            success: true,
            entityType: 'medication',
            status: 'resolved',
            code: $code,
            message: "Insumo verificado: {$item->item_name} ({$item->cart_name}).",
            data: $payload,
            gs1: $gs1Data,
            warnings: $warnings,
        );
    }

    private function resolveByExactFallback(string $code): BarcodeResolutionResult
    {
        $record = MedicalRecord::query()
            ->with(['patient.usersProfile'])
            ->whereRaw('LOWER(mrn) = ?', [strtolower($code)])
            ->first();

        if ($record !== null) {
            return $this->buildPatientResult($code, $record->patient, $record);
        }

        $activity = ClinicalActivity::query()
            ->where('activity_type', ClinicalActivityType::LabExam->value)
            ->whereRaw('LOWER(activity_code) = ?', [strtolower($code)])
            ->first();

        if ($activity !== null) {
            return $this->resolveLabOrder($code);
        }

        $item = NursingInventoryItem::query()
            ->where('barcode', $code)
            ->first();

        if ($item !== null) {
            return $this->resolveMedication(
                $code,
                new Gs1ParseResult(false, null, null, null, null, null, null, []),
                $item->gtin,
            );
        }

        return new BarcodeResolutionResult(
            httpStatus: 404,
            success: false,
            entityType: 'unknown',
            status: 'not_found',
            code: $code,
            message: "No se encontró ninguna coincidencia clínica para el código [{$code}].",
        );
    }

    private function earliestDate(?CarbonImmutable $first, ?CarbonImmutable $second): ?CarbonImmutable
    {
        if ($first === null) {
            return $second;
        }

        if ($second === null) {
            return $first;
        }

        return $first->lt($second) ? $first : $second;
    }
}
