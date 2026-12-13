<?php

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
     *     standaloneCount: int
     * }
     */
    public function statsForPatient(User $patient): array;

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
}
