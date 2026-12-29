<?php

namespace App\Services\Telemedicine;

use App\Contracts\OpenViduServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TelemedicineService implements TelemedicineServiceInterface
{
    public function __construct(
        protected OpenViduServiceInterface $openVidu,
    ) {}

    public function listAccessibleSessions(User $user): Collection
    {
        $query = TelemedicineSession::query()
            ->with(['doctor:id,name,email', 'patient:id,name,email'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'scheduled' THEN 1 ELSE 2 END")
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id');

        if ($user->activeRole?->slug !== Role::SUPERUSER_SLUG) {
            $query->where(function ($builder) use ($user): void {
                $builder
                    ->where('doctor_user_id', $user->id)
                    ->orWhere('patient_user_id', $user->id);
            });
        }

        return $query->get();
    }

    public function saveClinicalNotes(TelemedicineSession $session, string $notes): TelemedicineSession
    {
        $session->clinical_notes = RichTextSanitizer::sanitize($notes) ?? '';

        if ($session->status === 'scheduled') {
            $session->status = 'active';
            $session->started_at = $session->started_at ?? now();
        }

        $session->save();

        return $session->refresh();
    }

    public function addPrescription(TelemedicineSession $session, User $doctor, array $payload): array
    {
        $existing = is_array($session->prescriptions) ? $session->prescriptions : [];
        $sequence = str_pad((string) (count($existing) + 1), 3, '0', STR_PAD_LEFT);

        $record = [
            'id' => 'rx-'.Str::uuid()->toString(),
            'code' => 'RX-'.$session->code.'-'.$sequence,
            'issued_at' => now()->format('d/m/Y h:i A'),
            'doctor_name' => $doctor->name,
            'notes' => trim((string) ($payload['notes'] ?? '')),
            'items' => array_values(array_map(
                static fn (array $item): array => [
                    'drug' => trim($item['drug']),
                    'presentation' => trim($item['presentation']),
                    'dosage' => trim($item['dosage']),
                    'frequency' => trim($item['frequency']),
                    'duration' => trim($item['duration']),
                    'instructions' => trim((string) ($item['instructions'] ?? '')),
                ],
                $payload['items'],
            )),
        ];

        array_unshift($existing, $record);
        $session->prescriptions = $existing;
        $session->save();

        return $record;
    }

    public function removePrescription(TelemedicineSession $session, string $prescriptionId): TelemedicineSession
    {
        $existing = is_array($session->prescriptions) ? $session->prescriptions : [];
        $session->prescriptions = array_values(array_filter(
            $existing,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $prescriptionId,
        ));
        $session->save();

        return $session->refresh();
    }

    public function addLabOrder(TelemedicineSession $session, User $doctor, array $payload): array
    {
        $existing = is_array($session->lab_orders) ? $session->lab_orders : [];
        $sequence = str_pad((string) (count($existing) + 1), 3, '0', STR_PAD_LEFT);

        $record = [
            'id' => 'lab-'.Str::uuid()->toString(),
            'code' => 'LAB-'.$session->code.'-'.$sequence,
            'issued_at' => now()->format('d/m/Y h:i A'),
            'doctor_name' => $doctor->name,
            'priority' => $payload['priority'],
            'studies' => array_values(array_unique(array_map('trim', $payload['studies']))),
            'observations' => RichTextSanitizer::sanitize((string) ($payload['observations'] ?? '')) ?? '',
        ];

        array_unshift($existing, $record);
        $session->lab_orders = $existing;
        $session->save();

        return $record;
    }

    public function removeLabOrder(TelemedicineSession $session, string $orderId): TelemedicineSession
    {
        $existing = is_array($session->lab_orders) ? $session->lab_orders : [];
        $session->lab_orders = array_values(array_filter(
            $existing,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $orderId,
        ));
        $session->save();

        return $session->refresh();
    }

    public function addCertificate(TelemedicineSession $session, User $doctor, array $payload): array
    {
        $existing = is_array($session->certificates) ? $session->certificates : [];
        $sequence = str_pad((string) (count($existing) + 1), 3, '0', STR_PAD_LEFT);

        $type = $payload['type'];
        $restDays = $type === 'rest' ? max(1, (int) $payload['rest_days']) : 0;
        $startDate = CarbonImmutable::parse($payload['start_date']);
        $endDate = $restDays > 0 ? $startDate->addDays($restDays - 1) : $startDate;

        $record = [
            'id' => 'cert-'.Str::uuid()->toString(),
            'code' => 'CON-'.$session->code.'-'.$sequence,
            'issued_at' => now()->format('d/m/Y h:i A'),
            'doctor_name' => $doctor->name,
            'type' => $type,
            'type_label' => $type === 'rest' ? 'Reposo Médico' : 'Constancia de Asistencia',
            'rest_days' => $restDays,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
            'cie10_code' => strtoupper(trim((string) ($payload['cie10_code'] ?? ''))),
            'diagnosis' => trim((string) ($payload['diagnosis'] ?? '')),
            'observations' => RichTextSanitizer::sanitize((string) ($payload['observations'] ?? '')) ?? '',
        ];

        array_unshift($existing, $record);
        $session->certificates = $existing;
        $session->save();

        return $record;
    }

    public function removeCertificate(TelemedicineSession $session, string $certificateId): TelemedicineSession
    {
        $existing = is_array($session->certificates) ? $session->certificates : [];
        $session->certificates = array_values(array_filter(
            $existing,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $certificateId,
        ));
        $session->save();

        return $session->refresh();
    }

    public function endConsultation(TelemedicineSession $session): TelemedicineSession
    {
        $this->openVidu->closeSession($session);

        $session->status = 'completed';
        $session->ended_at = now();
        $session->save();

        return $session->refresh();
    }

    public function reopenConsultation(TelemedicineSession $session): TelemedicineSession
    {
        $session->status = 'active';
        $session->started_at = $session->started_at ?? now();
        $session->ended_at = null;
        $session->refreshInviteTokenExpiry();
        $session->save();

        return $session->refresh();
    }
}
