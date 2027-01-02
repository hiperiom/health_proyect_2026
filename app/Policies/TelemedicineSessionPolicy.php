<?php

namespace App\Policies;

use App\Contracts\PatientRelativeServiceInterface;
use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;

class TelemedicineSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveSuperuser($user)
            || in_array('telemedicine.read', $user->permissionSlugs(), true);
    }

    /**
     * Only the assigned doctor, the assigned patient, or an active superuser may
     * view or request an OpenVidu token for a specific consultation.
     */
    public function join(User $user, TelemedicineSession $session): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($this->isActiveSuperuser($user)) {
            return true;
        }

        return $session->isParticipant($user);
    }

    /**
     * Only the assigned doctor (with create permission) or an active superuser may
     * mutate clinical notes, recipes, lab orders, certificates, or close the call.
     */
    public function manageClinicalData(User $user, TelemedicineSession $session): bool
    {
        if ($this->isActiveSuperuser($user)) {
            return true;
        }

        if (! in_array('telemedicine.create', $user->permissionSlugs(), true)) {
            return false;
        }

        return $session->isAssignedDoctor($user);
    }

    /**
     * Only the patient owning the video appointment, an authorized relative/delegate,
     * or an active superuser may enter the embedded patient video room modal.
     */
    public function accessPatientVideoRoom(User $user, AppointmentBooking $booking): bool
    {
        if ($booking->appointment_modality !== AppointmentModality::Video) {
            return false;
        }

        if ($this->isActiveSuperuser($user)) {
            return true;
        }

        if (! in_array('patient-dashboard.read', $user->permissionSlugs(), true)) {
            return false;
        }

        return app(PatientRelativeServiceInterface::class)
            ->canManageBeneficiary($user, (int) $booking->patient_user_id);
    }

    /**
     * Verify the viewer may preview or download a study attached to a telemedicine consultation.
     */
    public function viewAttachment(User $user, TelemedicineSession $session, PatientDocument $document): bool
    {
        if ((int) $document->patient_user_id !== (int) $session->patient_user_id) {
            return false;
        }

        if ($session->appointment_booking_id === null) {
            return false;
        }

        $bookingId = (int) $session->appointment_booking_id;
        $isLinked = (int) $document->appointment_booking_id === $bookingId
            || $document->attachedBookings()->where('appointment_bookings.id', $bookingId)->exists();

        if (! $isLinked) {
            return false;
        }

        if ($this->isActiveSuperuser($user)) {
            return true;
        }

        if ($session->isAssignedDoctor($user) && in_array('telemedicine.read', $user->permissionSlugs(), true)) {
            return true;
        }

        if (in_array('patient-dashboard.read', $user->permissionSlugs(), true)) {
            return app(PatientRelativeServiceInterface::class)
                ->canManageBeneficiary($user, (int) $session->patient_user_id);
        }

        return false;
    }

    protected function isActiveSuperuser(User $user): bool
    {
        return $user->activeRole?->slug === Role::SUPERUSER_SLUG;
    }
}
