<?php

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\ClinicalActivity;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface MedicalRecordServiceInterface
{
    /**
     * @param  array{search?: string|null, status?: string|null, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, MedicalRecord>
     */
    public function paginateRecords(array $filters): LengthAwarePaginator;

    /**
     * Summary KPIs for the Medical Records registry header.
     *
     * @return array{totalRecords: int, activeRecords: int, openEpisodes: int, activeEmergencies: int, specialistReferrals: int}
     */
    public function getRegistryMetrics(): array;

    /**
     * Look up an existing patient by email or DNI and indicate whether they already hold an MRN.
     *
     * @return array{found: bool, patient: array<string, mixed>|null, existingRecord: array{id: int, mrn: string}|null}
     */
    public function lookupPatient(string $query): array;

    /**
     * Create a new Electronic Health Record (linking an existing patient or registering a quick patient account).
     *
     * @param  array<string, mixed>  $payload
     */
    public function createRecord(User $actor, array $payload): MedicalRecord;

    /**
     * Update IPS clinical summary fields and status for an existing Electronic Health Record.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateRecord(MedicalRecord $record, array $payload): MedicalRecord;

    /**
     * Soft-delete a Medical Record.
     */
    public function deleteRecord(MedicalRecord $record): void;

    /**
     * Build the full longitudinal EHR payload for the Show page (IPS, episodes, timeline, labs, referrals, catalogs).
     *
     * @return array<string, mixed>
     */
    public function getRecordDetailPayload(MedicalRecord $record): array;

    /**
     * Open a new clinical episode (Emergency or Outpatient Consultation) and log its opening clinical activity.
     *
     * @param  array<string, mixed>  $payload
     */
    public function storeEpisode(MedicalRecord $record, User $actor, array $payload): ClinicalEpisode;

    /**
     * Update the lifecycle status of a clinical episode (open, in_followup, resolved, referred) with optional epicrisis.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateEpisodeStatus(ClinicalEpisode $episode, array $payload): ClinicalEpisode;

    /**
     * Record a clinical activity (planned consultation, episode follow-up, emergency evolution, or lab exam).
     *
     * @param  array<string, mixed>  $payload
     */
    public function storeActivity(MedicalRecord $record, User $actor, array $payload): ClinicalActivity;

    /**
     * Create a real specialist AppointmentBooking originated from an emergency or consultation episode,
     * and record the corresponding specialist_referral ClinicalActivity.
     *
     * @param  array<string, mixed>  $payload
     * @return array{booking: AppointmentBooking, activity: ClinicalActivity}
     */
    public function createSpecialistReferralFromEpisode(
        MedicalRecord $record,
        ClinicalEpisode $episode,
        User $actor,
        array $payload,
    ): array;
}
