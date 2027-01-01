<?php

namespace App\Actions\Infrastructure;

use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\HealthCenter;
use App\Services\Doctor\FacilitySpecialtySyncService;
use App\Services\Infrastructure\InfrastructureAuditService;
use App\Support\RichTextSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CreateBranchWithGroundFloorAction
{
    private const IMAGE_DIRECTORY = 'ambulatories';

    public function __construct(
        protected InfrastructureAuditService $auditService,
        protected FacilitySpecialtySyncService $facilitySpecialtySync,
    ) {}

    /**
     * Atomically creates a Branch inside a Health Center, generates its default
     * Planta Baja (PB / order 0) floor, and writes the audit log entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(
        HealthCenter $healthCenter,
        array $data,
        ?UploadedFile $image = null,
    ): Ambulatory {
        $storedImagePath = null;

        try {
            return DB::transaction(function () use ($healthCenter, $data, $image, &$storedImagePath): Ambulatory {
                if ($image !== null) {
                    $path = $image->store(self::IMAGE_DIRECTORY, 'public');
                    $storedImagePath = is_string($path) ? $path : null;
                }

                $branch = Ambulatory::query()->create([
                    'health_center_id' => $healthCenter->id,
                    'name' => trim((string) $data['name']),
                    'code' => isset($data['code']) && trim((string) $data['code']) !== ''
                        ? strtoupper(trim((string) $data['code']))
                        : null,
                    'description' => RichTextSanitizer::sanitize(
                        is_string($data['description'] ?? null) ? $data['description'] : null,
                    ),
                    'google_maps_url' => $data['google_maps_url'] ?? null,
                    'opening_time' => isset($data['opening_time']) && trim((string) $data['opening_time']) !== ''
                        ? substr(trim((string) $data['opening_time']), 0, 5)
                        : '07:00',
                    'closing_time' => isset($data['closing_time']) && trim((string) $data['closing_time']) !== ''
                        ? substr(trim((string) $data['closing_time']), 0, 5)
                        : '18:00',
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'image' => $storedImagePath,
                ]);

                $groundFloor = $this->createGroundFloor($branch);

                $this->auditService->recordBranchCreatedWithGroundFloor($branch, $groundFloor);

                $this->facilitySpecialtySync->syncForFacilities([$branch->id], [$healthCenter->id]);

                return $branch->load(['healthCenter:id,uuid,name,is_active', 'floors']);
            });
        } catch (Throwable $exception) {
            if ($storedImagePath !== null) {
                Storage::disk('public')->delete($storedImagePath);
            }

            throw $exception;
        }
    }

    protected function createGroundFloor(Ambulatory $branch): BranchFloor
    {
        return BranchFloor::query()->create([
            'ambulatory_id' => $branch->id,
            'code' => 'PB',
            'name' => 'Planta Baja',
            'floor_order' => 0,
            'is_ground_floor' => true,
            'description' => 'Nivel principal generado automáticamente al crear la sucursal.',
            'is_active' => true,
        ]);
    }
}
