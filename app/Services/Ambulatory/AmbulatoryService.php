<?php

namespace App\Services\Ambulatory;

use App\Contracts\AmbulatoryServiceInterface;
use App\Models\Ambulatory;
use App\Services\Doctor\FacilitySpecialtySyncService;
use App\Support\RichTextSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AmbulatoryService implements AmbulatoryServiceInterface
{
    private const IMAGE_DIRECTORY = 'ambulatories';

    public function __construct(
        protected FacilitySpecialtySyncService $facilitySpecialtySync,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Ambulatory>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = Ambulatory::query()->with('healthCenter:id,name');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('google_maps_url', 'like', "%{$search}%")
                    ->orWhereHas('healthCenter', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $healthCenterFilter = (string) ($filters['health_center_id'] ?? 'all');
        if ($healthCenterFilter === 'none') {
            $query->whereNull('health_center_id');
        } elseif ($healthCenterFilter !== '' && $healthCenterFilter !== 'all' && is_numeric($healthCenterFilter)) {
            $query->where('health_center_id', (int) $healthCenterFilter);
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
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?UploadedFile $image = null): Ambulatory
    {
        return DB::transaction(function () use ($data, $image): Ambulatory {
            return Ambulatory::query()->create([
                'health_center_id' => $data['health_center_id'] ?? null,
                'name' => $data['name'],
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'google_maps_url' => $data['google_maps_url'] ?? null,
                'opening_time' => isset($data['opening_time']) && trim((string) $data['opening_time']) !== ''
                    ? substr(trim((string) $data['opening_time']), 0, 5)
                    : '07:00',
                'closing_time' => isset($data['closing_time']) && trim((string) $data['closing_time']) !== ''
                    ? substr(trim((string) $data['closing_time']), 0, 5)
                    : '18:00',
                'is_active' => (bool) ($data['is_active'] ?? true),
                'image' => $image !== null
                    ? $image->store(self::IMAGE_DIRECTORY, 'public')
                    : null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Ambulatory $item,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): Ambulatory {
        return DB::transaction(function () use ($item, $data, $image, $removeImage): Ambulatory {
            $previousCenterId = $item->health_center_id;
            $previousImage = $item->image;
            $nextImage = $previousImage;

            if ($image !== null) {
                $nextImage = $image->store(self::IMAGE_DIRECTORY, 'public');
            } elseif ($removeImage) {
                $nextImage = null;
            }

            $item->update([
                'health_center_id' => array_key_exists('health_center_id', $data)
                    ? $data['health_center_id']
                    : $item->health_center_id,
                'name' => $data['name'],
                'description' => RichTextSanitizer::sanitize(is_string($data['description'] ?? null) ? $data['description'] : null),
                'google_maps_url' => $data['google_maps_url'] ?? null,
                'opening_time' => array_key_exists('opening_time', $data) && $data['opening_time'] !== null && trim((string) $data['opening_time']) !== ''
                    ? substr(trim((string) $data['opening_time']), 0, 5)
                    : ($item->opening_time ?: '07:00'),
                'closing_time' => array_key_exists('closing_time', $data) && $data['closing_time'] !== null && trim((string) $data['closing_time']) !== ''
                    ? substr(trim((string) $data['closing_time']), 0, 5)
                    : ($item->closing_time ?: '18:00'),
                'is_active' => (bool) ($data['is_active'] ?? $item->is_active),
                'image' => $nextImage,
            ]);

            if ($previousImage !== null && $previousImage !== $nextImage && ! str_starts_with($previousImage, 'http')) {
                Storage::disk('public')->delete($previousImage);
            }

            $this->facilitySpecialtySync->syncForFacilities(
                [$item->id],
                array_filter([$previousCenterId, $item->health_center_id]),
            );

            return $item->refresh();
        });
    }

    public function toggleActive(Ambulatory $item): Ambulatory
    {
        return DB::transaction(function () use ($item): Ambulatory {
            $item->update([
                'is_active' => ! $item->is_active,
            ]);

            $this->facilitySpecialtySync->syncForFacilities(
                [$item->id],
                array_filter([$item->health_center_id]),
            );

            return $item->refresh();
        });
    }

    public function destroy(Ambulatory $item): bool
    {
        return DB::transaction(function () use ($item): bool {
            $centerId = $item->health_center_id;
            $deleted = (bool) $item->delete();

            $this->facilitySpecialtySync->syncForFacilities(
                [$item->id],
                array_filter([$centerId]),
            );

            return $deleted;
        });
    }
}
