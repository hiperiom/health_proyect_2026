<?php

namespace App\Services\PatientPromotions;

use App\Contracts\PatientPromotionServiceInterface;
use App\Enums\AppointmentModality;
use App\Models\PatientPromotion;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PatientPromotionService implements PatientPromotionServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, PatientPromotion>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = PatientPromotion::query();

        if (! empty($filters['search'])) {
            $search = mb_strtolower(trim((string) $filters['search']));
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(badge_label) LIKE ?', ["%{$search}%"]);
            });
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $modality = (string) ($filters['modality'] ?? 'all');
        if ($modality === 'none') {
            $query->whereNull('appointment_modality');
        } elseif (in_array($modality, AppointmentModality::values(), true)) {
            $query->where('appointment_modality', $modality);
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        return $query
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * {@inheritDoc}
     */
    public function getActiveForPatientDashboard(): array
    {
        $promotions = PatientPromotion::query()
            ->currentlyVisible()
            ->get()
            ->map(function (PatientPromotion $promotion): array {
                $ctaVariant = $promotion->cta_variant === 'outline' ? 'outline' : 'primary';

                return [
                    'id' => $promotion->id,
                    'title' => $promotion->title,
                    'description' => $promotion->description,
                    'badgeLabel' => $promotion->badge_label,
                    'icon' => $promotion->icon,
                    'ctaLabel' => $promotion->cta_label,
                    'ctaVariant' => $ctaVariant,
                    'appointmentModality' => $promotion->appointment_modality,
                    'terms' => $promotion->terms,
                    'startsAt' => $promotion->starts_at?->toDateString(),
                    'endsAt' => $promotion->ends_at?->toDateString(),
                    'isFeatured' => (bool) $promotion->is_featured,
                ];
            })
            ->all();

        return array_values($promotions);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $actor = null): PatientPromotion
    {
        return DB::transaction(function () use ($data, $actor): PatientPromotion {
            return PatientPromotion::query()->create([
                'title' => trim((string) $data['title']),
                'description' => trim((string) $data['description']),
                'badge_label' => trim((string) $data['badge_label']),
                'icon' => (string) $data['icon'],
                'cta_label' => trim((string) $data['cta_label']),
                'cta_variant' => (string) $data['cta_variant'],
                'appointment_modality' => $data['appointment_modality'] ?? null,
                'terms' => isset($data['terms'])
                    ? RichTextSanitizer::sanitize((string) $data['terms'])
                    : null,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'display_order' => (int) ($data['display_order'] ?? 0),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by_user_id' => $actor?->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PatientPromotion $promotion, array $data): PatientPromotion
    {
        return DB::transaction(function () use ($promotion, $data): PatientPromotion {
            $promotion->update([
                'title' => trim((string) $data['title']),
                'description' => trim((string) $data['description']),
                'badge_label' => trim((string) $data['badge_label']),
                'icon' => (string) $data['icon'],
                'cta_label' => trim((string) $data['cta_label']),
                'cta_variant' => (string) $data['cta_variant'],
                'appointment_modality' => $data['appointment_modality'] ?? null,
                'terms' => isset($data['terms'])
                    ? RichTextSanitizer::sanitize((string) $data['terms'])
                    : null,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'display_order' => (int) ($data['display_order'] ?? 0),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            return $promotion->refresh();
        });
    }

    public function toggleActive(PatientPromotion $promotion): PatientPromotion
    {
        return DB::transaction(function () use ($promotion): PatientPromotion {
            $promotion->update([
                'is_active' => ! (bool) $promotion->is_active,
            ]);

            return $promotion->refresh();
        });
    }

    public function destroy(PatientPromotion $promotion): void
    {
        DB::transaction(function () use ($promotion): void {
            $promotion->delete();
        });
    }
}
