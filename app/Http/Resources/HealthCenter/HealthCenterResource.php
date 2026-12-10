<?php

namespace App\Http\Resources\HealthCenter;

use App\Models\Ambulatory;
use App\Models\HealthCenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HealthCenter
 */
class HealthCenterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $branches = $this->relationLoaded('branches')
            ? $this->branches->map(static fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'is_active' => (bool) $branch->is_active,
                'google_maps_url' => $branch->google_maps_url,
            ])->values()->all()
            : [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'center_type' => $this->center_type,
            'centerTypeLabel' => $this->center_type_label,
            'tax_id' => $this->tax_id,
            'phone' => $this->phone,
            'email' => $this->email,
            'description' => $this->description,
            'google_maps_url' => $this->google_maps_url,
            'image' => $this->image,
            'imageUrl' => $this->image_url,
            'is_active' => (bool) $this->is_active,
            'branchesCount' => (int) ($this->branches_count ?? count($branches)),
            'branchIds' => array_map(static fn (array $b): int => $b['id'], $branches),
            'branches' => $branches,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
