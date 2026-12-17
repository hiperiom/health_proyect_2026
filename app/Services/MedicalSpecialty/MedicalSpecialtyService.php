<?php

namespace App\Services\MedicalSpecialty;

use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Support\RichTextSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MedicalSpecialtyService implements MedicalSpecialtyServiceInterface
{
    private const IMAGE_DIRECTORY = 'medical-specialties';

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, MedicalSpecialty>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = MedicalSpecialty::query()
            ->with(['parent:id,name'])
            ->withCount('children');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('parent', function ($parentQuery) use ($search): void {
                        $parentQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (isset($filters['parent_id']) && $filters['parent_id'] !== '' && $filters['parent_id'] !== 'all') {
            if ($filters['parent_id'] === 'root') {
                $query->whereNull('parent_id');
            } elseif (ctype_digit((string) $filters['parent_id'])) {
                $query->where('parent_id', (int) $filters['parent_id']);
            }
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        return $query
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getParentOptions(): array
    {
        return MedicalSpecialty::query()
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'parent_id' => $specialty->parent_id,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function getDescendantIds(int $specialtyId): array
    {
        $rows = MedicalSpecialty::query()->get(['id', 'parent_id']);

        $childrenByParent = [];
        foreach ($rows as $row) {
            if ($row->parent_id !== null) {
                $childrenByParent[$row->parent_id][] = $row->id;
            }
        }

        $descendants = [];
        $queue = $childrenByParent[$specialtyId] ?? [];

        while ($queue !== []) {
            $currentId = array_shift($queue);

            if (in_array($currentId, $descendants, true)) {
                continue;
            }

            $descendants[] = $currentId;

            foreach ($childrenByParent[$currentId] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return $descendants;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?UploadedFile $image = null): MedicalSpecialty
    {
        return DB::transaction(function () use ($data, $image): MedicalSpecialty {
            $payload = [
                'name' => $data['name'],
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'parent_id' => $data['parent_id'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'image' => $image !== null
                    ? $image->store(self::IMAGE_DIRECTORY, 'public')
                    : null,
            ];

            $specialty = MedicalSpecialty::query()->create($payload);

            $activeBranchIds = Ambulatory::query()
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            if ($activeBranchIds !== []) {
                $specialty->ambulatories()->syncWithoutDetaching($activeBranchIds);
            }

            $activeCenterIds = HealthCenter::query()
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            if ($activeCenterIds !== []) {
                $specialty->healthCenters()->syncWithoutDetaching($activeCenterIds);
            }

            return $specialty;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        MedicalSpecialty $item,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): MedicalSpecialty {
        return DB::transaction(function () use ($item, $data, $image, $removeImage): MedicalSpecialty {
            $previousImage = $item->image;
            $nextImage = $previousImage;

            if ($image !== null) {
                $nextImage = $image->store(self::IMAGE_DIRECTORY, 'public');
            } elseif ($removeImage) {
                $nextImage = null;
            }

            $item->update([
                'name' => $data['name'],
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'parent_id' => $data['parent_id'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? $item->is_active),
                'image' => $nextImage,
            ]);

            if ($previousImage !== null && $previousImage !== $nextImage && ! str_starts_with($previousImage, 'http')) {
                Storage::disk('public')->delete($previousImage);
            }

            return $item->refresh();
        });
    }

    public function toggleActive(MedicalSpecialty $item): MedicalSpecialty
    {
        return DB::transaction(function () use ($item): MedicalSpecialty {
            $item->update([
                'is_active' => ! (bool) $item->is_active,
            ]);

            return $item->refresh();
        });
    }

    public function destroy(MedicalSpecialty $item): bool
    {
        return DB::transaction(function () use ($item): bool {
            // Detach active child specialties so none reference a soft-deleted parent.
            $item->children()->update(['parent_id' => null]);

            return (bool) $item->delete();
        });
    }
}
