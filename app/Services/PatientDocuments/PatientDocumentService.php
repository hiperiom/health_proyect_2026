<?php

namespace App\Services\PatientDocuments;

use App\Contracts\PatientDocumentServiceInterface;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PatientDocumentService implements PatientDocumentServiceInterface
{
    private const PRIVATE_DISK = 'local';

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
        $totalSizeBytes = (int) ((clone $baseQuery)->sum('size_bytes') ?? 0);
        $fromAppointmentsCount = (clone $baseQuery)->whereNotNull('appointment_booking_id')->count();
        $standaloneCount = max(0, $totalDocuments - $fromAppointmentsCount);

        return [
            'totalDocuments' => $totalDocuments,
            'totalSizeBytes' => $totalSizeBytes,
            'fromAppointmentsCount' => $fromAppointmentsCount,
            'standaloneCount' => $standaloneCount,
        ];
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
        $directory = "patient-documents/{$patient->id}";
        $storedName = Str::uuid()->toString().'.pdf';
        $storedPath = Storage::disk(self::PRIVATE_DISK)->putFileAs($directory, $file, $storedName);

        if ($storedPath === false) {
            throw new \RuntimeException('No se pudo almacenar el archivo PDF en disco.');
        }

        try {
            return PatientDocument::query()->create([
                'patient_user_id' => $patient->id,
                'appointment_booking_id' => $booking?->id,
                'uploaded_by_user_id' => $actor?->id ?? $patient->id,
                'description' => trim((string) $data['description']),
                'document_date' => (string) $data['document_date'],
                'original_name' => $this->sanitizeOriginalFilename($file->getClientOriginalName()),
                'stored_path' => $storedPath,
                'disk' => self::PRIVATE_DISK,
                'mime_type' => 'application/pdf',
                'size_bytes' => (int) ($file->getSize() ?? 0),
            ]);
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

    private function sanitizeOriginalFilename(string $filename): string
    {
        $base = basename(trim($filename));
        $cleaned = preg_replace('/[^\pL\pN._\- ]+/u', '_', $base) ?: 'informe.pdf';

        return Str::limit($cleaned, 255, '');
    }
}
