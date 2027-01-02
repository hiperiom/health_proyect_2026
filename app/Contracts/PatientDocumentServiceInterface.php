<?php

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;

interface PatientDocumentServiceInterface
{
    /**
     * Paginate documents belonging to the given patient with optional search, source filter, and sort order.
     *
     * @param  array{search?: string|null, source?: string|null, sort?: string|null}  $filters
     * @return LengthAwarePaginator<int, PatientDocument>
     */
    public function paginateForPatient(User $patient, array $filters = [], int $perPage = 12): LengthAwarePaginator;

    /**
     * Compute aggregate document statistics for the patient dashboard view.
     *
     * @return array{
     *     totalDocuments: int,
     *     totalSizeBytes: int,
     *     fromAppointmentsCount: int,
     *     standaloneCount: int,
     *     quotaMb: int,
     *     quotaBytes: int,
     *     remainingBytes: int,
     *     usagePercent: float
     * }
     */
    public function statsForPatient(User $patient): array;

    /**
     * Compute private storage usage against the configured per-user quota.
     *
     * @return array{
     *     usedBytes: int,
     *     usedFormatted: string,
     *     quotaMb: int,
     *     quotaBytes: int,
     *     quotaFormatted: string,
     *     remainingBytes: int,
     *     remainingFormatted: string,
     *     usagePercent: float
     * }
     */
    public function storageUsageForPatient(User $patient): array;

    /**
     * List non-deleted PDF documents for the patient ordered oldest-first to suggest cleanup when storage is full.
     *
     * @return list<array{
     *     id: int,
     *     description: string,
     *     documentDate: string|null,
     *     documentDateFormatted: string|null,
     *     originalName: string,
     *     sizeBytes: int,
     *     sizeFormatted: string,
     *     createdAt: string|null,
     *     createdAtFormatted: string|null,
     *     source: 'appointment'|'manual',
     *     previewUrl: string,
     *     appointment: array{id: int, code: string, specialtyName: string}|null
     * }>
     */
    public function listOldestForPatient(User $patient, ?int $limit = null): array;

    /**
     * Delete multiple patient-owned documents in bulk and report freed space.
     *
     * @param  list<int>  $documentIds
     * @return array{
     *     deletedIds: list<int>,
     *     deletedCount: int,
     *     freedBytes: int
     * }
     */
    public function deleteManyForPatient(User $patient, array $documentIds): array;

    /**
     * List all non-deleted PDF documents uploaded by the patient for reuse in new appointments.
     *
     * @return list<array{
     *     id: int,
     *     description: string,
     *     documentDate: string|null,
     *     documentDateFormatted: string|null,
     *     originalName: string,
     *     sizeBytes: int,
     *     sizeFormatted: string,
     *     source: 'appointment'|'manual',
     *     previewUrl: string,
     *     appointment: array{id: int, code: string, specialtyName: string}|null
     * }>
     */
    public function listForPatientHistory(User $patient): array;

    /**
     * List non-deleted documents linked to an appointment booking directly or via the pivot table.
     *
     * @return Collection<int, PatientDocument>
     */
    public function listForBooking(AppointmentBooking $booking): Collection;

    /**
     * Attach previously uploaded patient documents to an appointment booking without duplicating files.
     *
     * @param  list<int>  $documentIds
     * @return list<PatientDocument>
     */
    public function attachExistingToBooking(User $patient, AppointmentBooking $booking, array $documentIds): array;

    /**
     * Store a single PDF document for the given patient on private storage.
     *
     * @param  array{description: string, document_date: string}  $data
     */
    public function storeForPatient(
        User $patient,
        array $data,
        UploadedFile $file,
        ?AppointmentBooking $booking = null,
        ?User $actor = null,
    ): PatientDocument;

    /**
     * Store up to 3 PDF documents attached to an appointment booking, cleaning up written files if an error occurs.
     *
     * @param  array<int, array<string, mixed>>  $documents
     * @param  array<int, UploadedFile|null>  $files
     * @return list<PatientDocument>
     */
    public function storeManyForBooking(
        User $patient,
        AppointmentBooking $booking,
        array $documents,
        array $files,
        ?User $actor = null,
    ): array;

    /**
     * Update editable metadata for a patient document.
     *
     * @param  array{description: string, document_date: string}  $data
     */
    public function updateMetadata(PatientDocument $document, array $data): PatientDocument;

    /**
     * Delete a patient document record and remove its physical file from storage if present.
     */
    public function delete(PatientDocument $document): void;

    /**
     * Format a byte count into a human-readable string.
     */
    public function formatBytes(int $bytes): string;
}
