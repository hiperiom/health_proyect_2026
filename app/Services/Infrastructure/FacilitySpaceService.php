<?php

namespace App\Services\Infrastructure;

use App\Actions\Infrastructure\ToggleInfrastructureActiveAction;
use App\Contracts\FacilitySpaceServiceInterface;
use App\Contracts\InfrastructureAvailabilityServiceInterface;
use App\Enums\FacilitySpaceType;
use App\Enums\SpaceOperationalStatus;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use Illuminate\Support\Facades\DB;

class FacilitySpaceService implements FacilitySpaceServiceInterface
{
    public function __construct(
        protected ToggleInfrastructureActiveAction $toggleActiveAction,
        protected LegacySpaceBridgeService $legacyBridge,
        protected InfrastructureAvailabilityServiceInterface $availability,
        protected InfrastructureAuditService $auditService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeForFloor(BranchFloor $floor, array $data): FacilitySpace
    {
        return DB::transaction(function () use ($floor, $data): FacilitySpace {
            $spaceType = FacilitySpaceType::from((string) $data['space_type']);
            $attributes = $this->normalizeAttributes($spaceType, is_array($data['attributes'] ?? null) ? $data['attributes'] : []);
            $isBookable = $spaceType->isSchedulableType()
                ? (bool) ($data['is_bookable'] ?? $spaceType->defaultBookable())
                : false;

            $space = FacilitySpace::query()->create([
                'branch_floor_id' => $floor->id,
                'space_type' => $spaceType->value,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'wing' => isset($data['wing']) && trim((string) $data['wing']) !== '' ? trim((string) $data['wing']) : null,
                'operational_status' => (string) ($data['operational_status'] ?? SpaceOperationalStatus::Available->value),
                'capacity' => max(1, (int) ($data['capacity'] ?? ($attributes['bed_capacity'] ?? $spaceType->defaultCapacity()))),
                'is_bookable' => $isBookable,
                'attributes' => $attributes,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $this->legacyBridge->syncToLegacy($space);

            return $space->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(FacilitySpace $space, array $data): FacilitySpace
    {
        return DB::transaction(function () use ($space, $data): FacilitySpace {
            $spaceType = isset($data['space_type'])
                ? FacilitySpaceType::from((string) $data['space_type'])
                : $space->space_type;

            $rawAttributes = array_key_exists('attributes', $data) && is_array($data['attributes'])
                ? $data['attributes']
                : (is_array($space->attributes) ? $space->attributes : []);

            $attributes = $this->normalizeAttributes($spaceType, $rawAttributes);
            $isBookable = $spaceType->isSchedulableType()
                ? (array_key_exists('is_bookable', $data) ? (bool) $data['is_bookable'] : (bool) $space->is_bookable)
                : false;

            $nextStatus = isset($data['operational_status'])
                ? SpaceOperationalStatus::from((string) $data['operational_status'])
                : $space->operational_status;

            if (in_array($nextStatus, [SpaceOperationalStatus::Occupied, SpaceOperationalStatus::Reserved], true)) {
                $willBeActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $space->is_active;
                if (! $willBeActive) {
                    $this->availability->assertSpaceCanBeAssigned($space->id, field: 'operational_status');
                }
            }

            $space->update([
                'space_type' => $spaceType->value,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'wing' => array_key_exists('wing', $data)
                    ? (isset($data['wing']) && trim((string) $data['wing']) !== '' ? trim((string) $data['wing']) : null)
                    : $space->wing,
                'operational_status' => $nextStatus->value,
                'capacity' => max(1, (int) ($data['capacity'] ?? ($attributes['bed_capacity'] ?? $space->capacity))),
                'is_bookable' => $isBookable,
                'attributes' => $attributes,
                'notes' => array_key_exists('notes', $data)
                    ? (isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null)
                    : $space->notes,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $space->is_active,
            ]);

            $this->legacyBridge->syncToLegacy($space->refresh());

            return $space->refresh();
        });
    }

    public function toggleActive(FacilitySpace $space): FacilitySpace
    {
        /** @var FacilitySpace */
        return $this->toggleActiveAction->execute($space);
    }

    public function updateOperationalStatus(FacilitySpace $space, SpaceOperationalStatus $status): FacilitySpace
    {
        return DB::transaction(function () use ($space, $status): FacilitySpace {
            if (in_array($status, [SpaceOperationalStatus::Occupied, SpaceOperationalStatus::Reserved], true)) {
                $this->availability->assertSpaceCanBeAssigned($space->id, field: 'operational_status');
            }

            $previous = $space->operational_status->value;
            $space->update(['operational_status' => $status->value]);

            $this->legacyBridge->syncToLegacy($space->refresh());
            $this->auditService->recordOperationalStatusChange($space, $previous, $status->value);

            return $space->refresh();
        });
    }

    public function destroy(FacilitySpace $space): bool
    {
        return DB::transaction(function () use ($space): bool {
            $this->legacyBridge->deleteLegacyMirror($space);

            return (bool) $space->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeAttributes(FacilitySpaceType $type, array $raw): array
    {
        return match ($type) {
            FacilitySpaceType::Room => [
                'room_type' => (string) ($raw['room_type'] ?? 'individual'),
                'bed_capacity' => max(1, (int) ($raw['bed_capacity'] ?? 1)),
                'gender_policy' => (string) ($raw['gender_policy'] ?? 'any'),
                'isolation_type' => (string) ($raw['isolation_type'] ?? 'none'),
                'has_oxygen' => (bool) ($raw['has_oxygen'] ?? false),
                'has_suction' => (bool) ($raw['has_suction'] ?? false),
                'has_monitor' => (bool) ($raw['has_monitor'] ?? false),
                'has_private_bathroom' => (bool) ($raw['has_private_bathroom'] ?? false),
                'has_companion_bed' => (bool) ($raw['has_companion_bed'] ?? false),
                'has_nurse_call' => (bool) ($raw['has_nurse_call'] ?? false),
                'has_air_conditioning' => (bool) ($raw['has_air_conditioning'] ?? false),
                'daily_rate' => isset($raw['daily_rate']) && $raw['daily_rate'] !== ''
                    ? round((float) $raw['daily_rate'], 2)
                    : null,
            ],
            FacilitySpaceType::Office => [
                'specialty_focus' => isset($raw['specialty_focus']) && trim((string) $raw['specialty_focus']) !== ''
                    ? trim((string) $raw['specialty_focus'])
                    : null,
                'workstation_count' => max(1, (int) ($raw['workstation_count'] ?? 1)),
                'has_exam_table' => (bool) ($raw['has_exam_table'] ?? true),
                'has_sink' => (bool) ($raw['has_sink'] ?? true),
                'has_computer' => (bool) ($raw['has_computer'] ?? true),
                'has_printer' => (bool) ($raw['has_printer'] ?? false),
                'has_telemedicine_kit' => (bool) ($raw['has_telemedicine_kit'] ?? false),
            ],
            FacilitySpaceType::OperatingRoom => [
                'surgery_complexity' => (string) ($raw['surgery_complexity'] ?? 'general'),
                'sterilization_status' => (string) ($raw['sterilization_status'] ?? 'sterile'),
                'last_sterilized_at' => isset($raw['last_sterilized_at']) && trim((string) $raw['last_sterilized_at']) !== ''
                    ? trim((string) $raw['last_sterilized_at'])
                    : null,
                'has_anesthesia_machine' => (bool) ($raw['has_anesthesia_machine'] ?? true),
                'has_laminar_flow' => (bool) ($raw['has_laminar_flow'] ?? false),
                'has_c_arm' => (bool) ($raw['has_c_arm'] ?? false),
                'has_defibrillator' => (bool) ($raw['has_defibrillator'] ?? true),
                'has_laparoscopy_tower' => (bool) ($raw['has_laparoscopy_tower'] ?? false),
                'has_oxygen' => (bool) ($raw['has_oxygen'] ?? true),
                'has_suction' => (bool) ($raw['has_suction'] ?? true),
            ],
            FacilitySpaceType::Cubicle => [
                'cubicle_purpose' => (string) ($raw['cubicle_purpose'] ?? 'observation'),
                'cleaning_status' => (string) ($raw['cleaning_status'] ?? 'clean'),
                'has_curtain_or_partition' => (bool) ($raw['has_curtain_or_partition'] ?? true),
                'has_oxygen' => (bool) ($raw['has_oxygen'] ?? false),
                'has_monitor' => (bool) ($raw['has_monitor'] ?? false),
                'has_stretcher_or_chair' => (bool) ($raw['has_stretcher_or_chair'] ?? true),
            ],
            FacilitySpaceType::Laboratory => [
                'lab_category' => (string) ($raw['lab_category'] ?? 'clinical'),
                'biosafety_level' => (string) ($raw['biosafety_level'] ?? 'bsl2'),
                'sterilization_status' => (string) ($raw['sterilization_status'] ?? 'sterile'),
                'workstation_count' => max(1, (int) ($raw['workstation_count'] ?? 1)),
                'has_centrifuge' => (bool) ($raw['has_centrifuge'] ?? false),
                'has_biosafety_cabinet' => (bool) ($raw['has_biosafety_cabinet'] ?? false),
                'has_cold_storage' => (bool) ($raw['has_cold_storage'] ?? false),
                'has_sample_reception' => (bool) ($raw['has_sample_reception'] ?? true),
                'has_sink' => (bool) ($raw['has_sink'] ?? true),
            ],
        };
    }
}
