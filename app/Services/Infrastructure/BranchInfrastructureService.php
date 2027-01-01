<?php

namespace App\Services\Infrastructure;

use App\Actions\Infrastructure\CreateBranchWithGroundFloorAction;
use App\Actions\Infrastructure\ToggleInfrastructureActiveAction;
use App\Contracts\BranchInfrastructureServiceInterface;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Services\Doctor\FacilitySpecialtySyncService;
use App\Support\RichTextSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BranchInfrastructureService implements BranchInfrastructureServiceInterface
{
    private const IMAGE_DIRECTORY = 'ambulatories';

    public function __construct(
        protected CreateBranchWithGroundFloorAction $createBranchAction,
        protected ToggleInfrastructureActiveAction $toggleActiveAction,
        protected FacilitySpecialtySyncService $facilitySpecialtySync,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeForCenter(HealthCenter $healthCenter, array $data, ?UploadedFile $image = null): Ambulatory
    {
        return $this->createBranchAction->execute($healthCenter, $data, $image);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Ambulatory $branch,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): Ambulatory {
        return DB::transaction(function () use ($branch, $data, $image, $removeImage): Ambulatory {
            $previousImage = $branch->image;
            $nextImage = $previousImage;

            if ($image !== null) {
                $nextImage = $image->store(self::IMAGE_DIRECTORY, 'public');
            } elseif ($removeImage) {
                $nextImage = null;
            }

            $branch->update([
                'name' => trim((string) $data['name']),
                'code' => array_key_exists('code', $data)
                    ? (isset($data['code']) && trim((string) $data['code']) !== '' ? strtoupper(trim((string) $data['code'])) : null)
                    : $branch->code,
                'description' => RichTextSanitizer::sanitize(
                    is_string($data['description'] ?? null) ? $data['description'] : null,
                ),
                'google_maps_url' => $data['google_maps_url'] ?? null,
                'opening_time' => array_key_exists('opening_time', $data) && $data['opening_time'] !== null && trim((string) $data['opening_time']) !== ''
                    ? substr(trim((string) $data['opening_time']), 0, 5)
                    : ($branch->opening_time ?: '07:00'),
                'closing_time' => array_key_exists('closing_time', $data) && $data['closing_time'] !== null && trim((string) $data['closing_time']) !== ''
                    ? substr(trim((string) $data['closing_time']), 0, 5)
                    : ($branch->closing_time ?: '18:00'),
                'is_active' => array_key_exists('is_active', $data)
                    ? (bool) $data['is_active']
                    : $branch->is_active,
                'image' => $nextImage,
            ]);

            if ($previousImage !== null && $previousImage !== $nextImage && ! str_starts_with($previousImage, 'http')) {
                Storage::disk('public')->delete($previousImage);
            }

            $this->facilitySpecialtySync->syncForFacilities(
                [$branch->id],
                array_filter([$branch->health_center_id]),
            );

            return $branch->refresh()->load('floors');
        });
    }

    public function toggleActive(Ambulatory $branch): Ambulatory
    {
        /** @var Ambulatory */
        return $this->toggleActiveAction->execute($branch);
    }

    public function destroy(Ambulatory $branch): bool
    {
        return DB::transaction(function () use ($branch): bool {
            $centerId = $branch->health_center_id;
            $deleted = (bool) $branch->delete();

            $this->facilitySpecialtySync->syncForFacilities(
                [$branch->id],
                array_filter([$centerId]),
            );

            return $deleted;
        });
    }
}
