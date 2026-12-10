<?php

namespace App\Contracts;

use App\Models\NursingAlert;
use App\Models\NursingCareRecord;
use App\Models\NursingInventoryItem;
use App\Models\User;

interface NursingCareServiceInterface
{
    /**
     * Build the full Control de Enfermería dashboard state bound to a nursing StaffShift.
     *
     * @return array<string, mixed>
     */
    public function getCareWorkspace(User $user, ?int $shiftId = null, ?string $search = null): array;

    /**
     * Create a new patient care round assigned to a shift.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createCareRecord(array $payload): NursingCareRecord;

    /**
     * Toggle a checklist task on a patient care round.
     */
    public function toggleTask(NursingCareRecord $record, string $taskId): NursingCareRecord;

    /**
     * Record new vital signs and automatically evaluate critical monitoring status/alerts.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateVitals(NursingCareRecord $record, User $actor, array $payload): NursingCareRecord;

    /**
     * Record medication administration on the patient's round log and adjust cart stock when applicable.
     *
     * @param  array<string, mixed>  $payload
     */
    public function administerMedication(NursingCareRecord $record, User $actor, array $payload): NursingCareRecord;

    /**
     * Append a nursing evolution note to the patient's record.
     */
    public function addEvolutionNote(NursingCareRecord $record, User $actor, string $note): NursingCareRecord;

    /**
     * Resolve or execute a nursing alert/pending item.
     */
    public function resolveAlert(NursingAlert $alert, User $actor, ?string $resolutionNote = null): NursingAlert;

    /**
     * Create or request a pharmacy/warehouse restock item for medication carts.
     *
     * @param  array<string, mixed>  $payload
     */
    public function requestInventoryRestock(User $actor, array $payload): NursingInventoryItem;

    public function deleteCareRecord(NursingCareRecord $record): void;
}
