<?php

namespace App\Services\PatientDocuments;

use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PatientDocumentService implements PatientDocumentServiceInterface
{
    private const PRIVATE_DISK = 'local';

    public function __construct(
        protected SystemParameterServiceInterface $systemParameters,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function paginateForPatient(User $patient, array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $source = (string) ($filters['source'] ?? 'all');
        $sort = (string) ($filters['sort'] ?? 'newest');

        $query = PatientDocument::query()
            ->where('patient_user_id', $patient->id)
            ->with('appointmentBooking:id,code,appointment_date,specialty_name,doctor_name,appointment_modality');

        if ($search !== '') {
            $query->where(function ($subQuery) use ($search): void {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

                $subQuery
                    ->where('description', 'like', $like)
                    ->orWhere('original_name', 'like', $like)
                    ->orWhereHas('appointmentBooking', function ($bookingQuery) use ($like): void {
                        $bookingQuery
                            ->where('code', 'like', $like)
                            ->orWhere('specialty_name', 'like', $like)
                            ->orWhere('doctor_name', 'like', $like);
                    });
            });
        }

        if ($source === 'appointment') {
            $query->whereNotNull('appointment_booking_id');
        } elseif ($source === 'manual') {
            $query->whereNull('appointment_booking_id');
        }

        match ($sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'date_desc' => $query->orderByDesc('document_date')->orderByDesc('id'),
            'date_asc' => $query->orderBy('document_date')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * {@inheritDoc}
     */
    public function statsForPatient(User $patient): array
    {
        $baseQuery = PatientDocument::query()->where('patient_user_id', $patient->id);

        $totalDocuments = (clone $baseQuery)->count();
        $totalSizeBytes = (int) (clone $baseQuery)->sum('size_bytes');
        $fromAppointmentsCount = (clone $baseQuery)->whereNotNull('appointment_booking_id')->count();
        $standaloneCount = max(0, $totalDocuments - $fromAppointmentsCount);
        $usage = $this->buildUsageMetrics($totalSizeBytes);

        return [
            'totalDocuments' => $totalDocuments,
            'totalSizeBytes' => $totalSizeBytes,
            'fromAppointmentsCount' => $fromAppointmentsCount,
            'standaloneCount' => $standaloneCount,
            'quotaMb' => $usage['quotaMb'],
            'quotaBytes' => $usage['quotaBytes'],
            'remainingBytes' => $usage['remainingBytes'],
            'usagePercent' => $usage['usagePercent'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function storageUsageForPatient(User $patient): array
    {
        $usedBytes = (int) PatientDocument::query()
            ->where('patient_user_id', $patient->id)
            ->sum('size_bytes');

        return $this->buildUsageMetrics($usedBytes);
    }

    /**
     * {@inheritDoc}
     */
    public function listOldestForPatient(User $patient, ?int $limit = null): array
    {
        $query = PatientDocument::query()
            ->where('patient_user_id', $patient->id)
            ->with('appointmentBooking:id,code,specialty_name,appointment_date')
            ->orderBy('created_at')
            ->orderBy('id');

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $documents = $query->get();
        $oldest = [];

        foreach ($documents as $document) {
            $booking = $document->appointmentBooking;
            $sizeBytes = (int) $document->size_bytes;

            $oldest[] = [
                'id' => (int) $document->id,
                'description' => (string) $document->description,
                'documentDate' => $document->document_date?->format('Y-m-d'),
                'documentDateFormatted' => $document->document_date?->translatedFormat('d M Y'),
                'originalName' => (string) $document->original_name,
                'sizeBytes' => $sizeBytes,
                'sizeFormatted' => $this->formatBytes($sizeBytes),
                'createdAt' => $document->created_at?->toIso8601String(),
                'createdAtFormatted' => $document->created_at?->translatedFormat('d M Y · h:i A'),
                'source' => $booking !== null ? 'appointment' : 'manual',
                'previewUrl' => route('new-appointment.documents.preview', $document),
                'appointment' => $booking !== null ? [
                    'id' => (int) $booking->id,
                    'code' => (string) $booking->code,
                    'specialtyName' => (string) $booking->specialty_name,
                ] : null,
            ];
        }

        return $oldest;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteManyForPatient(User $patient, array $documentIds): array
    {
        $normalizedIds = array_values(array_unique(array_filter(
            array_map('intval', $documentIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($normalizedIds === []) {
            return [
                'deletedIds' => [],
                'deletedCount' => 0,
                'freedBytes' => 0,
            ];
        }

        $documents = PatientDocument::query()
            ->where('patient_user_id', $patient->id)
            ->whereIn('id', $normalizedIds)
            ->get();

        $deletedIds = [];
        $freedBytes = 0;

        foreach ($documents as $document) {
            $deletedIds[] = (int) $document->id;
            $freedBytes += max(0, (int) $document->size_bytes);
            $this->delete($document);
        }

        return [
            'deletedIds' => $deletedIds,
            'deletedCount' => count($deletedIds),
            'freedBytes' => $freedBytes,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function listForPatientHistory(User $patient): array
    {
        $documents = PatientDocument::query()
            ->where('patient_user_id', $patient->id)
            ->with('appointmentBooking:id,code,specialty_name,appointment_date')
            ->orderByDesc('document_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $history = [];

        foreach ($documents as $document) {
            $booking = $document->appointmentBooking;
            $sizeBytes = (int) $document->size_bytes;

            $history[] = [
                'id' => (int) $document->id,
                'description' => (string) $document->description,
                'documentDate' => $document->document_date?->format('Y-m-d'),
                'documentDateFormatted' => $document->document_date?->translatedFormat('d M Y'),
                'originalName' => (string) $document->original_name,
                'sizeBytes' => $sizeBytes,
                'sizeFormatted' => $this->formatBytes($sizeBytes),
                'source' => $booking !== null ? 'appointment' : 'manual',
                'previewUrl' => route('new-appointment.documents.preview', $document),
                'appointment' => $booking !== null ? [
                    'id' => (int) $booking->id,
                    'code' => (string) $booking->code,
                    'specialtyName' => (string) $booking->specialty_name,
                ] : null,
            ];
        }

        return $history;
    }

    /**
     * {@inheritDoc}
     */
    public function listForBooking(AppointmentBooking $booking): Collection
    {
        return PatientDocument::query()
            ->where('patient_user_id', $booking->patient_user_id)
            ->where(function ($query) use ($booking): void {
                $query
                    ->where('appointment_booking_id', $booking->id)
                    ->orWhereHas('attachedBookings', function ($pivotQuery) use ($booking): void {
                        $pivotQuery->where('appointment_bookings.id', $booking->id);
                    });
            })
            ->distinct()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function attachExistingToBooking(User $patient, AppointmentBooking $booking, array $documentIds): array
    {
        $normalizedIds = array_values(array_unique(array_filter(
            array_map('intval', $documentIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($normalizedIds === []) {
            return [];
        }

        $documents = PatientDocument::query()
            ->where('patient_user_id', $patient->id)
            ->whereIn('id', $normalizedIds)
            ->get();

        if ($documents->isEmpty()) {
            return [];
        }

        $booking->attachedDocuments()->syncWithoutDetaching(
            $documents->pluck('id')->all(),
        );

        return array_values($documents->all());
    }

    /**
     * {@inheritDoc}
     */
    public function storeForPatient(
        User $patient,
        array $data,
        UploadedFile $file,
        ?AppointmentBooking $booking = null,
        ?User $actor = null,
    ): PatientDocument {
        $resolvedMime = $this->resolveAllowedMimeType($file);
        $extension = $this->extensionForMimeType($resolvedMime);
        $directory = "patient-documents/{$patient->id}";
        $storedName = Str::uuid()->toString().'.'.$extension;
        $storedPath = Storage::disk(self::PRIVATE_DISK)->putFileAs($directory, $file, $storedName);

        if ($storedPath === false) {
            throw new \RuntimeException('No se pudo almacenar el archivo en disco.');
        }

        try {
            $document = PatientDocument::query()->create([
                'patient_user_id' => $patient->id,
                'appointment_booking_id' => $booking?->id,
                'uploaded_by_user_id' => $actor?->id ?? $patient->id,
                'description' => trim((string) $data['description']),
                'document_date' => (string) $data['document_date'],
                'original_name' => $this->sanitizeOriginalFilename($file->getClientOriginalName(), $extension),
                'stored_path' => $storedPath,
                'disk' => self::PRIVATE_DISK,
                'mime_type' => $resolvedMime,
                'size_bytes' => (int) ($file->getSize() ?? 0),
            ]);

            if ($booking !== null) {
                $booking->attachedDocuments()->syncWithoutDetaching([$document->id]);
            }

            return $document;
        } catch (Throwable $exception) {
            Storage::disk(self::PRIVATE_DISK)->delete($storedPath);

            throw $exception;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function storeManyForBooking(
        User $patient,
        AppointmentBooking $booking,
        array $documents,
        array $files,
        ?User $actor = null,
    ): array {
        if ($documents === []) {
            return [];
        }

        $created = [];
        $writtenPaths = [];

        try {
            foreach (array_slice($documents, 0, 3, true) as $index => $doc) {
                $file = $files[$index] ?? null;

                if (! is_array($doc) || ! $file instanceof UploadedFile) {
                    continue;
                }

                $stored = $this->storeForPatient(
                    patient: $patient,
                    data: [
                        'description' => (string) ($doc['description'] ?? ''),
                        'document_date' => (string) ($doc['document_date'] ?? ''),
                    ],
                    file: $file,
                    booking: $booking,
                    actor: $actor ?? $patient,
                );

                $created[] = $stored;
                $writtenPaths[] = $stored->stored_path;
            }
        } catch (Throwable $exception) {
            foreach ($writtenPaths as $path) {
                Storage::disk(self::PRIVATE_DISK)->delete($path);
            }

            throw $exception;
        }

        return $created;
    }

    /**
     * {@inheritDoc}
     */
    public function updateMetadata(PatientDocument $document, array $data): PatientDocument
    {
        $document->update([
            'description' => trim((string) $data['description']),
            'document_date' => (string) $data['document_date'],
        ]);

        return $document->refresh();
    }

    /**
     * {@inheritDoc}
     */
    public function delete(PatientDocument $document): void
    {
        $disk = $document->disk ?: self::PRIVATE_DISK;

        if ($document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path)) {
            Storage::disk($disk)->delete($document->stored_path);
        }

        $document->delete();
    }

    private function resolveAllowedMimeType(UploadedFile $file): string
    {
        $detected = strtolower(trim((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/pdf')));

        return match ($detected) {
            'image/jpeg', 'image/jpg' => 'image/jpeg',
            'image/png' => 'image/png',
            default => 'application/pdf',
        };
    }

    private function extensionForMimeType(string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'pdf',
        };
    }

    private function sanitizeOriginalFilename(string $filename, string $defaultExtension = 'pdf'): string
    {
        $base = basename(trim($filename));
        $cleaned = preg_replace('/[^\pL\pN._\- ]+/u', '_', $base) ?: "informe.{$defaultExtension}";

        return Str::limit($cleaned, 255, '');
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, '.', '').' KB';
        }

        return number_format($bytes / (1024 * 1024), 2, '.', '').' MB';
    }

    /**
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
    private function buildUsageMetrics(int $usedBytes): array
    {
        $safeUsedBytes = max(0, $usedBytes);
        $quotaMb = $this->systemParameters->getUserPrivateStorageQuotaMb();
        $quotaBytes = max(1, $this->systemParameters->getUserPrivateStorageQuotaBytes());
        $remainingBytes = max(0, $quotaBytes - $safeUsedBytes);
        $usagePercent = min(100.0, round(($safeUsedBytes / $quotaBytes) * 100, 1));

        return [
            'usedBytes' => $safeUsedBytes,
            'usedFormatted' => $this->formatBytes($safeUsedBytes),
            'quotaMb' => $quotaMb,
            'quotaBytes' => $quotaBytes,
            'quotaFormatted' => "{$quotaMb} MB",
            'remainingBytes' => $remainingBytes,
            'remainingFormatted' => $this->formatBytes($remainingBytes),
            'usagePercent' => $usagePercent,
        ];
    }
}
