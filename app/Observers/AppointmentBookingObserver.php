<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Events\DigitalQueueUpdated;
use App\Models\AppointmentBooking;
use Illuminate\Support\Facades\DB;

class AppointmentBookingObserver
{
    /**
     * @var list<string>
     */
    private const IGNORED_ATTRIBUTES = [
        'updated_at',
        'created_at',
        'arrival_order_slot_hour',
    ];

    /**
     * @var list<string>
     */
    private const QUEUE_RELEVANT_ATTRIBUTES = [
        'arrival_order',
        'called_at',
        'call_count',
        'deferred_at',
        'deferred_count',
        'status',
        'appointment_date',
        'appointment_time',
        'ambulatory_id',
        'health_center_id',
        'appointment_slot_id',
        'deleted_at',
    ];

    /**
     * @var list<string>
     */
    private const TELEMEDICINE_RELEVANT_ATTRIBUTES = [
        'appointment_modality',
        'status',
        'doctor_id',
        'patient_user_id',
        'appointment_date',
        'appointment_time',
        'specialty_name',
        'consultation_reason',
        'deleted_at',
    ];

    public function __construct(
        protected AppointmentBookingAuditServiceInterface $auditService,
        protected TelemedicineServiceInterface $telemedicineService,
        protected ProvisionAppointmentEncounterAction $provisionAppointmentEncounter,
    ) {}

    public function created(AppointmentBooking $booking): void
    {
        if (
            $booking->patient_user_id
            && ($booking->medical_record_id === null || $booking->clinical_episode_id === null)
        ) {
            $this->provisionAppointmentEncounter->execute($booking);
        }

        $this->dispatchDigitalQueueEventIfRelevant($booking, 'created');
        $this->syncTelemedicineSessionIfRelevant($booking, 'created');

        if (
            $this->auditService->isCreationObserverSuppressed()
            || $this->auditService->isObserverSuppressed($booking->id)
        ) {
            return;
        }

        $snapshot = array_filter([
            'status' => (string) $booking->status,
            'appointment_date' => $booking->appointment_date?->toDateString(),
            'appointment_time' => $booking->appointment_time,
            'doctor_name' => $booking->doctor_name,
            'outpatient_location' => $booking->outpatient_location,
        ], static fn ($value): bool => $value !== null && $value !== '');

        $this->auditService->recordModelEvent(
            booking: $booking,
            eventType: 'created',
            oldValues: [],
            newValues: $snapshot,
            notes: 'Solicitud de cita creada.',
        );
    }

    public function updated(AppointmentBooking $booking): void
    {
        $dirty = $booking->getChanges();
        if (array_key_exists('status', $dirty) && $booking->patient_user_id) {
            $this->provisionAppointmentEncounter->execute($booking);
        }
        $this->dispatchDigitalQueueEventIfRelevant($booking, 'updated', array_keys($dirty));
        $this->syncTelemedicineSessionIfRelevant($booking, 'updated', array_keys($dirty));

        if ($this->auditService->isObserverSuppressed($booking->id)) {
            return;
        }

        $oldValues = [];
        $newValues = [];

        foreach ($dirty as $attribute => $newValue) {
            if (in_array($attribute, self::IGNORED_ATTRIBUTES, true)) {
                continue;
            }

            $oldRaw = $booking->getOriginal($attribute);
            if ($oldRaw === $newValue) {
                continue;
            }

            $oldValues[$attribute] = $oldRaw;
            $newValues[$attribute] = $newValue;
        }

        if ($newValues === []) {
            return;
        }

        $this->auditService->recordModelEvent(
            booking: $booking,
            eventType: 'updated',
            oldValues: $oldValues,
            newValues: $newValues,
        );
    }

    public function deleted(AppointmentBooking $booking): void
    {
        $this->dispatchDigitalQueueEventIfRelevant($booking, 'deleted');
        $this->syncTelemedicineSessionIfRelevant($booking, 'deleted');

        if ($this->auditService->isObserverSuppressed($booking->id)) {
            return;
        }

        $this->auditService->recordModelEvent(
            booking: $booking,
            eventType: 'soft_deleted',
            oldValues: ['status' => (string) $booking->status],
            newValues: ['deleted_at' => now()->toIso8601String()],
            notes: 'Solicitud eliminada (soft delete).',
        );
    }

    public function restored(AppointmentBooking $booking): void
    {
        $this->dispatchDigitalQueueEventIfRelevant($booking, 'restored');
        $this->syncTelemedicineSessionIfRelevant($booking, 'restored');

        if ($this->auditService->isObserverSuppressed($booking->id)) {
            return;
        }

        $this->auditService->recordModelEvent(
            booking: $booking,
            eventType: 'restored',
            oldValues: ['deleted_at' => 'eliminada'],
            newValues: ['deleted_at' => null],
            notes: 'Solicitud restaurada.',
        );
    }

    /**
     * Dispatch a committed domain event whenever a queue-relevant attribute changes,
     * independent of audit suppression so the Digital Queue always updates in real time.
     *
     * @param  list<string>  $changedAttributes
     */
    private function dispatchDigitalQueueEventIfRelevant(
        AppointmentBooking $booking,
        string $trigger,
        array $changedAttributes = [],
    ): void {
        $hasOrder = $booking->arrival_order !== null || $booking->getOriginal('arrival_order') !== null;
        $involvesCompletedStatus = (string) $booking->status === AppointmentBookingStatus::Completed->value
            || (string) $booking->getOriginal('status') === AppointmentBookingStatus::Completed->value;

        if (! $hasOrder && ! $involvesCompletedStatus) {
            return;
        }

        if ($trigger === 'updated' && array_intersect($changedAttributes, self::QUEUE_RELEVANT_ATTRIBUTES) === []) {
            return;
        }

        $eventType = match (true) {
            in_array('called_at', $changedAttributes, true) || in_array('call_count', $changedAttributes, true) => 'patient_called',
            in_array('deferred_at', $changedAttributes, true) || in_array('deferred_count', $changedAttributes, true) => 'patient_deferred',
            in_array('arrival_order', $changedAttributes, true) => 'turno_assigned',
            (string) $booking->status === AppointmentBookingStatus::Completed->value
                && ($trigger === 'created' || in_array('status', $changedAttributes, true)) => 'consultation_completed',
            default => "queue_{$trigger}",
        };

        $healthCenterId = $booking->health_center_id !== null ? (int) $booking->health_center_id : null;
        $ambulatoryId = $booking->ambulatory_id !== null ? (int) $booking->ambulatory_id : null;
        $appointmentDate = $booking->appointment_date?->toDateString();
        $bookingId = (int) $booking->id;
        $occurredAt = now()->toIso8601String();

        DB::afterCommit(static function () use (
            $healthCenterId,
            $ambulatoryId,
            $appointmentDate,
            $bookingId,
            $eventType,
            $occurredAt,
        ): void {
            DigitalQueueUpdated::dispatch(
                $healthCenterId,
                $ambulatoryId,
                $appointmentDate,
                $bookingId,
                $eventType,
                $occurredAt,
            );
        });
    }

    /**
     * Keep the linked TelemedicineSession synchronized whenever a video booking
     * is created, updated, deleted, or restored.
     *
     * @param  list<string>  $changedAttributes
     */
    private function syncTelemedicineSessionIfRelevant(
        AppointmentBooking $booking,
        string $trigger,
        array $changedAttributes = [],
    ): void {
        $isVideo = $booking->appointment_modality === AppointmentModality::Video;
        $rawOriginalModality = $booking->getOriginal('appointment_modality');
        $originalModalityValue = $rawOriginalModality instanceof AppointmentModality
            ? $rawOriginalModality->value
            : (string) $rawOriginalModality;
        $wasVideo = $originalModalityValue === AppointmentModality::Video->value;

        if (! $isVideo && ! $wasVideo) {
            return;
        }

        if ($trigger === 'updated' && array_intersect($changedAttributes, self::TELEMEDICINE_RELEVANT_ATTRIBUTES) === []) {
            return;
        }

        $this->telemedicineService->syncForBooking($booking);
    }
}
