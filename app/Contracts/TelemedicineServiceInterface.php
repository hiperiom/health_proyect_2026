<?php

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Support\Collection;

interface TelemedicineServiceInterface
{
    /**
     * Return consultations accessible to the given user based on active role.
     *
     * @return Collection<int, TelemedicineSession>
     */
    public function listAccessibleSessions(User $user): Collection;

    /**
     * Persist clinical evolution notes in real time.
     */
    public function saveClinicalNotes(TelemedicineSession $session, string $notes): TelemedicineSession;

    /**
     * Append a structured prescription to the consultation.
     *
     * @param  array{notes?: string|null, items: list<array{drug: string, presentation: string, dosage: string, frequency: string, duration: string, instructions?: string|null}>}  $payload
     * @return array<string, mixed>
     */
    public function addPrescription(TelemedicineSession $session, User $doctor, array $payload): array;

    public function removePrescription(TelemedicineSession $session, string $prescriptionId): TelemedicineSession;

    /**
     * Append a laboratory / imaging order to the consultation.
     *
     * @param  array{priority: string, studies: list<string>, observations?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function addLabOrder(TelemedicineSession $session, User $doctor, array $payload): array;

    public function removeLabOrder(TelemedicineSession $session, string $orderId): TelemedicineSession;

    /**
     * Append a medical attendance or rest certificate to the consultation.
     *
     * @param  array{type: string, rest_days: int, start_date: string, cie10_code?: string|null, diagnosis?: string|null, observations?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function addCertificate(TelemedicineSession $session, User $doctor, array $payload): array;

    public function removeCertificate(TelemedicineSession $session, string $certificateId): TelemedicineSession;

    /**
     * End the telemedicine consultation and close the OpenVidu session.
     */
    public function endConsultation(TelemedicineSession $session): TelemedicineSession;

    /**
     * Reopen a finished consultation so the doctor can call the patient again.
     */
    public function reopenConsultation(TelemedicineSession $session): TelemedicineSession;

    /**
     * Create, update, or cancel the telemedicine session linked to an appointment booking.
     */
    public function syncForBooking(AppointmentBooking $booking): ?TelemedicineSession;

    /**
     * Ensure an active, non-expired telemedicine session exists for a joinable video booking.
     */
    public function ensureJoinableSessionForBooking(AppointmentBooking $booking): TelemedicineSession;
}
