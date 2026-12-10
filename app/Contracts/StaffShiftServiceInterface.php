<?php

namespace App\Contracts;

use App\Models\StaffShift;
use App\Models\User;

interface StaffShiftServiceInterface
{
    /**
     * Build dashboard payload, filters, metrics, and linked nursing summaries for Guardias Asistenciales.
     *
     * @param  array{date?: string|null, shift_type?: string|null, category?: string|null, service?: string|null, search?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function getShiftWorkspace(User $user, array $filters = []): array;

    /**
     * Create a new medical, nursing, or assistance staff shift.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createShift(array $payload): StaffShift;

    /**
     * Update an existing staff shift.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateShift(StaffShift $shift, array $payload): StaffShift;

    /**
     * Transition a shift's operational status.
     */
    public function updateStatus(StaffShift $shift, string $status): StaffShift;

    /**
     * Record an SBAR shift handover and optionally transfer open nursing care rounds and alerts to the incoming shift.
     *
     * @param  array{handed_over_to_shift_id?: int|null, handover_notes: string, transfer_open_rounds?: bool}  $payload
     */
    public function completeHandover(StaffShift $shift, array $payload): StaffShift;

    public function deleteShift(StaffShift $shift): void;
}
