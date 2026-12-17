<?php

namespace App\Http\Resources\PatientPromotion;

use App\Enums\AppointmentModality;
use App\Models\PatientPromotion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PatientPromotion
 */
class PatientPromotionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $modalityEnum = $this->appointment_modality !== null
            ? AppointmentModality::tryFrom($this->appointment_modality)
            : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'badge_label' => $this->badge_label,
            'badgeLabel' => $this->badge_label,
            'icon' => $this->icon,
            'cta_label' => $this->cta_label,
            'ctaLabel' => $this->cta_label,
            'cta_variant' => $this->cta_variant,
            'ctaVariant' => $this->cta_variant,
            'appointment_modality' => $this->appointment_modality,
            'appointmentModality' => $this->appointment_modality,
            'modalityLabel' => $modalityEnum?->shortLabel(),
            'terms' => $this->terms,
            'starts_at' => $this->starts_at?->toDateString(),
            'startsAt' => $this->starts_at?->toDateString(),
            'ends_at' => $this->ends_at?->toDateString(),
            'endsAt' => $this->ends_at?->toDateString(),
            'validityLabel' => $this->formatValidityLabel(),
            'display_order' => (int) $this->display_order,
            'displayOrder' => (int) $this->display_order,
            'is_featured' => (bool) $this->is_featured,
            'isFeatured' => (bool) $this->is_featured,
            'is_active' => (bool) $this->is_active,
            'isActive' => (bool) $this->is_active,
            'isCurrentlyVisible' => $this->resource->isCurrentlyVisible(),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }

    private function formatValidityLabel(): string
    {
        if ($this->starts_at === null && $this->ends_at === null) {
            return 'Permanente';
        }

        if ($this->starts_at !== null && $this->ends_at !== null) {
            return $this->starts_at->format('d/m/Y').' — '.$this->ends_at->format('d/m/Y');
        }

        if ($this->starts_at !== null) {
            return 'Desde '.$this->starts_at->format('d/m/Y');
        }

        return 'Hasta '.$this->ends_at->format('d/m/Y');
    }
}
