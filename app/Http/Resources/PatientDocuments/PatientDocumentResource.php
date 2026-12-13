<?php

namespace App\Http\Resources\PatientDocuments;

use App\Enums\AppointmentModality;
use App\Models\PatientDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PatientDocument
 */
class PatientDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $booking = $this->appointmentBooking;
        $modality = $booking?->appointment_modality;
        $modalityValue = $modality instanceof AppointmentModality
            ? $modality->value
            : (is_string($modality) ? $modality : null);
        $modalityLabel = $modality instanceof AppointmentModality
            ? $modality->shortLabel()
            : null;

        return [
            'id' => $this->id,
            'description' => $this->description,
            'document_date' => $this->document_date?->format('Y-m-d'),
            'document_date_formatted' => $this->document_date?->translatedFormat('d M Y'),
            'original_name' => $this->original_name,
            'size_bytes' => $this->size_bytes,
            'size_formatted' => $this->formatBytes((int) $this->size_bytes),
            'mime_type' => $this->mime_type,
            'source' => $booking !== null ? 'appointment' : 'manual',
            'created_at' => $this->created_at?->toISOString(),
            'created_at_formatted' => $this->created_at?->translatedFormat('d M Y, h:i A'),
            'preview_url' => route('patient-dashboard.documents.preview', $this->resource),
            'download_url' => route('patient-dashboard.documents.download', $this->resource),
            'appointment' => $booking !== null ? [
                'id' => $booking->id,
                'code' => $booking->code,
                'appointment_date' => $booking->appointment_date?->format('Y-m-d'),
                'appointment_date_formatted' => $booking->appointment_date?->translatedFormat('d M Y'),
                'specialty_name' => $booking->specialty_name,
                'doctor_name' => $booking->doctor_name,
                'appointment_modality' => $modalityValue,
                'appointment_modality_label' => $modalityLabel,
            ] : null,
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, '.', '').' KB';
        }

        return number_format($bytes / (1024 * 1024), 2, '.', '').' MB';
    }
}
