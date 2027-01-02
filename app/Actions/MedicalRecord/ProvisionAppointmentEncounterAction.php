<?php

declare(strict_types=1);

namespace App\Actions\MedicalRecord;

use App\Contracts\ClinicalAuditServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Models\AppointmentBooking;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProvisionAppointmentEncounterAction
{
    public function __construct(
        protected EnsurePatientMedicalRecordAction $ensureMedicalRecord,
        protected ClinicalAuditServiceInterface $auditService,
    ) {}

    /**
     * Atomically ensure the patient holds a unique MRN (`MedicalRecord`) and
     * link the given appointment booking as a longitudinal `ClinicalEpisode` (Encounter).
     *
     * @return array{record: MedicalRecord, episode: ClinicalEpisode}
     */
    public function execute(AppointmentBooking $booking, ?User $actor = null): array
    {
        return DB::transaction(function () use ($booking, $actor): array {
            $record = $this->ensureMedicalRecord->execute(
                patientUserId: (int) $booking->patient_user_id,
                actor: $actor ?? ($booking->booked_by_user_id ? User::query()->find($booking->booked_by_user_id) : null),
            );

            $modality = $booking->appointment_modality instanceof AppointmentModality
                ? $booking->appointment_modality
                : (AppointmentModality::tryFrom((string) $booking->appointment_modality) ?? AppointmentModality::InPerson);

            $episodeType = ClinicalEpisodeType::fromAppointmentModality($modality);
            $encounterStatus = $this->mapEncounterStatus($booking->statusEnum());

            $episode = ClinicalEpisode::query()
                ->where('appointment_booking_id', $booking->id)
                ->lockForUpdate()
                ->first();

            $created = false;

            if ($episode === null) {
                $chiefComplaint = trim((string) ($booking->consultation_reason ?? ''));
                if ($chiefComplaint === '') {
                    $chiefComplaint = 'Cita '.$modality->shortLabel()
                        .($booking->specialty_name ? ' — '.$booking->specialty_name : '');
                }

                try {
                    $episode = ClinicalEpisode::query()->create([
                        'medical_record_id' => $record->id,
                        'appointment_booking_id' => $booking->id,
                        'episode_code' => $this->generateEpisodeCode($episodeType),
                        'episode_type' => $episodeType,
                        'modality' => $modality->value,
                        'status' => $this->mapEpisodeStatus($booking->statusEnum()),
                        'encounter_status' => $encounterStatus,
                        'ambulatory_id' => $booking->ambulatory_id,
                        'medical_specialty_id' => $booking->medical_specialty_id,
                        'attending_doctor_id' => $booking->doctor_id,
                        'chief_complaint' => Str::limit($chiefComplaint, 255, ''),
                        'opened_by_user_id' => $actor?->id ?? $booking->booked_by_user_id,
                        'opened_at' => now(),
                    ]);
                    $created = true;
                } catch (UniqueConstraintViolationException) {
                    $episode = ClinicalEpisode::query()
                        ->where('appointment_booking_id', $booking->id)
                        ->firstOrFail();
                }
            } elseif ($episode->signed_at === null) {
                $updates = [
                    'encounter_status' => $encounterStatus,
                    'modality' => $modality->value,
                ];

                if ($booking->doctor_id !== null) {
                    $updates['attending_doctor_id'] = $booking->doctor_id;
                }
                if ($booking->ambulatory_id !== null) {
                    $updates['ambulatory_id'] = $booking->ambulatory_id;
                }
                if ($booking->medical_specialty_id !== null) {
                    $updates['medical_specialty_id'] = $booking->medical_specialty_id;
                }

                $episode->fill($updates);
                if ($episode->isDirty()) {
                    $episode->save();
                }
            }

            $dirtyBooking = false;
            if ((int) $booking->medical_record_id !== (int) $record->id) {
                $booking->medical_record_id = $record->id;
                $dirtyBooking = true;
            }
            if ((int) $booking->clinical_episode_id !== (int) $episode->id) {
                $booking->clinical_episode_id = $episode->id;
                $dirtyBooking = true;
            }
            if ($dirtyBooking) {
                $booking->saveQuietly();
            }

            if ($created) {
                $this->auditService->record(
                    action: 'encounter_provisioned',
                    record: $record,
                    encounterId: $episode->id,
                    auditable: $episode,
                    actor: $actor,
                    context: [
                        'booking_code' => $booking->code,
                        'modality' => $modality->value,
                        'episode_code' => $episode->episode_code,
                        'encounter_status' => $encounterStatus,
                    ],
                );
            }

            return [
                'record' => $record,
                'episode' => $episode,
            ];
        });
    }

    private function mapEncounterStatus(AppointmentBookingStatus $status): string
    {
        return match ($status) {
            AppointmentBookingStatus::Completed => 'finished',
            AppointmentBookingStatus::InConsultation => 'in_progress',
            AppointmentBookingStatus::Cancelled,
            AppointmentBookingStatus::Expired,
            AppointmentBookingStatus::NoShow => 'cancelled',
            AppointmentBookingStatus::WaitingAttention,
            AppointmentBookingStatus::Preconsultation,
            AppointmentBookingStatus::ReadyForConsultation => 'arrived',
            default => 'planned',
        };
    }

    private function mapEpisodeStatus(AppointmentBookingStatus $status): ClinicalEpisodeStatus
    {
        return match ($status) {
            AppointmentBookingStatus::Completed => ClinicalEpisodeStatus::Resolved,
            default => ClinicalEpisodeStatus::Open,
        };
    }

    private function generateEpisodeCode(ClinicalEpisodeType $type): string
    {
        $year = now()->format('Y');
        $prefix = $type->codePrefix().'-'.$year.'-';
        $count = ClinicalEpisode::withTrashed()->count() + 1;

        do {
            $code = $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $exists = ClinicalEpisode::withTrashed()->where('episode_code', $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }
}
