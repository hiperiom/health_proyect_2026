<?php

namespace App\Services\Infrastructure;

use App\Enums\FacilitySpaceType;
use App\Enums\HospitalFloor;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\RoomOccupancyStatus;
use App\Enums\SpaceOperationalStatus;
use App\Models\ConsultingRoom;
use App\Models\FacilitySpace;
use App\Models\HospitalRoom;

/**
 * Synchronizes unified FacilitySpace records to legacy ConsultingRoom / HospitalRoom
 * bridge rows so existing scheduling and census tables remain seamlessly compatible.
 */
class LegacySpaceBridgeService
{
    public function syncToLegacy(FacilitySpace $space): FacilitySpace
    {
        $space->loadMissing('floor');

        if ($space->space_type === FacilitySpaceType::Room) {
            return $this->syncHospitalRoomBridge($space);
        }

        if ($space->is_bookable && $space->space_type->isSchedulableType()) {
            return $this->syncConsultingRoomBridge($space);
        }

        if ($space->legacy_consulting_room_id !== null) {
            ConsultingRoom::query()
                ->whereKey($space->legacy_consulting_room_id)
                ->update([
                    'is_active' => false,
                    'branch_floor_id' => $space->branch_floor_id,
                ]);
        }

        return $space;
    }

    public function ensureConsultingRoomBridge(FacilitySpace $space): ?int
    {
        if (! $space->is_bookable || ! $space->space_type->isSchedulableType()) {
            return null;
        }

        if ($space->legacy_consulting_room_id !== null) {
            $exists = ConsultingRoom::query()->whereKey($space->legacy_consulting_room_id)->exists();
            if ($exists) {
                return $space->legacy_consulting_room_id;
            }
        }

        $synced = $this->syncConsultingRoomBridge($space);

        return $synced->legacy_consulting_room_id;
    }

    public function deleteLegacyMirror(FacilitySpace $space): void
    {
        if ($space->legacy_consulting_room_id !== null) {
            ConsultingRoom::query()->whereKey($space->legacy_consulting_room_id)->delete();
        }

        if ($space->legacy_hospital_room_id !== null) {
            HospitalRoom::query()->whereKey($space->legacy_hospital_room_id)->delete();
        }
    }

    private function syncConsultingRoomBridge(FacilitySpace $space): FacilitySpace
    {
        $floorName = $space->floor->name;
        $existing = $space->legacy_consulting_room_id !== null
            ? ConsultingRoom::withTrashed()->find($space->legacy_consulting_room_id)
            : null;

        if ($existing !== null) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $existing->update([
                'branch_floor_id' => $space->branch_floor_id,
                'code' => $this->resolveUniqueConsultingRoomCode($space, $existing->id),
                'name' => $this->resolveUniqueConsultingRoomName($space, $existing->id),
                'floor' => $floorName,
                'wing' => $space->wing,
                'description' => $space->notes,
                'is_active' => (bool) $space->is_active,
            ]);

            return $space;
        }

        $created = ConsultingRoom::query()->create([
            'branch_floor_id' => $space->branch_floor_id,
            'code' => $this->resolveUniqueConsultingRoomCode($space),
            'name' => $this->resolveUniqueConsultingRoomName($space),
            'floor' => $floorName,
            'wing' => $space->wing,
            'description' => $space->notes,
            'is_active' => (bool) $space->is_active,
        ]);

        $space->updateQuietly([
            'legacy_consulting_room_id' => $created->id,
        ]);

        return $space->refresh();
    }

    private function syncHospitalRoomBridge(FacilitySpace $space): FacilitySpace
    {
        $attrs = is_array($space->attributes) ? $space->attributes : [];
        $floorLabel = $this->resolveHospitalFloorValue($space->floor->name);
        $occupancy = match ($space->operational_status) {
            SpaceOperationalStatus::Occupied => RoomOccupancyStatus::Occupied->value,
            SpaceOperationalStatus::Reserved => RoomOccupancyStatus::Reserved->value,
            SpaceOperationalStatus::Cleaning, SpaceOperationalStatus::Sterilizing => RoomOccupancyStatus::Cleaning->value,
            SpaceOperationalStatus::Maintenance => RoomOccupancyStatus::Maintenance->value,
            default => RoomOccupancyStatus::Available->value,
        };

        $allowedRoomTypes = array_map(static fn (HospitalRoomType $c): string => $c->value, HospitalRoomType::cases());
        $roomType = in_array((string) ($attrs['room_type'] ?? ''), $allowedRoomTypes, true)
            ? (string) $attrs['room_type']
            : HospitalRoomType::Individual->value;

        $allowedGender = array_map(static fn (RoomGenderPolicy $c): string => $c->value, RoomGenderPolicy::cases());
        $gender = in_array((string) ($attrs['gender_policy'] ?? ''), $allowedGender, true)
            ? (string) $attrs['gender_policy']
            : RoomGenderPolicy::Any->value;

        $allowedIsolation = array_map(static fn (RoomIsolationType $c): string => $c->value, RoomIsolationType::cases());
        $isolation = in_array((string) ($attrs['isolation_type'] ?? ''), $allowedIsolation, true)
            ? (string) $attrs['isolation_type']
            : RoomIsolationType::None->value;

        $existing = $space->legacy_hospital_room_id !== null
            ? HospitalRoom::withTrashed()->find($space->legacy_hospital_room_id)
            : null;

        $payload = [
            'branch_floor_id' => $space->branch_floor_id,
            'code' => $this->resolveUniqueHospitalRoomCode($space, $existing?->id),
            'name' => $space->name,
            'floor' => $floorLabel,
            'wing' => $space->wing,
            'room_type' => $roomType,
            'bed_capacity' => max(1, (int) ($attrs['bed_capacity'] ?? $space->capacity)),
            'gender_policy' => $gender,
            'occupancy_status' => $occupancy,
            'isolation_type' => $isolation,
            'has_oxygen' => (bool) ($attrs['has_oxygen'] ?? false),
            'has_suction' => (bool) ($attrs['has_suction'] ?? false),
            'has_monitor' => (bool) ($attrs['has_monitor'] ?? false),
            'has_private_bathroom' => (bool) ($attrs['has_private_bathroom'] ?? false),
            'has_companion_bed' => (bool) ($attrs['has_companion_bed'] ?? false),
            'has_nurse_call' => (bool) ($attrs['has_nurse_call'] ?? false),
            'has_air_conditioning' => (bool) ($attrs['has_air_conditioning'] ?? false),
            'daily_rate' => isset($attrs['daily_rate']) && $attrs['daily_rate'] !== ''
                ? round((float) $attrs['daily_rate'], 2)
                : null,
            'notes' => $space->notes,
            'is_active' => (bool) $space->is_active,
        ];

        if ($existing !== null) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->update($payload);

            return $space;
        }

        $created = HospitalRoom::query()->create($payload);

        $space->updateQuietly([
            'legacy_hospital_room_id' => $created->id,
        ]);

        return $space->refresh();
    }

    private function resolveUniqueConsultingRoomCode(FacilitySpace $space, ?int $ignoreId = null): string
    {
        $base = strtoupper(substr(trim($space->code), 0, 20));
        $candidate = $base;

        $exists = ConsultingRoom::withTrashed()
            ->where('code', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            $candidate = substr("{$base}-{$space->id}", 0, 30);
        }

        return $candidate;
    }

    private function resolveUniqueConsultingRoomName(FacilitySpace $space, ?int $ignoreId = null): string
    {
        $candidate = substr(trim($space->name), 0, 120);

        $exists = ConsultingRoom::withTrashed()
            ->where('name', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            $suffix = " ({$space->code}-{$space->id})";
            $candidate = substr($candidate, 0, max(10, 120 - strlen($suffix))).$suffix;
        }

        return $candidate;
    }

    private function resolveUniqueHospitalRoomCode(FacilitySpace $space, ?int $ignoreId = null): string
    {
        $base = strtoupper(substr(trim($space->code), 0, 20));
        $candidate = $base;

        $exists = HospitalRoom::withTrashed()
            ->where('code', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            $candidate = substr("{$base}-{$space->id}", 0, 30);
        }

        return $candidate;
    }

    private function resolveHospitalFloorValue(?string $floorName): string
    {
        $allowed = array_map(static fn (HospitalFloor $case): string => $case->value, HospitalFloor::cases());
        if ($floorName !== null && in_array($floorName, $allowed, true)) {
            return $floorName;
        }

        return HospitalFloor::Ground->value;
    }
}
