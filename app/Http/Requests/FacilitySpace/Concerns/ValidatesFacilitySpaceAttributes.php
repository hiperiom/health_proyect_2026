<?php

namespace App\Http\Requests\FacilitySpace\Concerns;

use App\Enums\FacilitySpaceType;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\SpaceOperationalStatus;
use Illuminate\Validation\Rule;

trait ValidatesFacilitySpaceAttributes
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function spaceAttributeRules(?FacilitySpaceType $spaceType): array
    {
        $base = [
            'attributes' => ['nullable', 'array'],
        ];

        if ($spaceType === null) {
            return $base;
        }

        return array_merge($base, match ($spaceType) {
            FacilitySpaceType::Room => [
                'attributes.room_type' => ['nullable', 'string', Rule::in(array_map(static fn (HospitalRoomType $c): string => $c->value, HospitalRoomType::cases()))],
                'attributes.bed_capacity' => ['nullable', 'integer', 'between:1,20'],
                'attributes.gender_policy' => ['nullable', 'string', Rule::in(array_map(static fn (RoomGenderPolicy $c): string => $c->value, RoomGenderPolicy::cases()))],
                'attributes.isolation_type' => ['nullable', 'string', Rule::in(array_map(static fn (RoomIsolationType $c): string => $c->value, RoomIsolationType::cases()))],
                'attributes.has_oxygen' => ['nullable', 'boolean'],
                'attributes.has_suction' => ['nullable', 'boolean'],
                'attributes.has_monitor' => ['nullable', 'boolean'],
                'attributes.has_private_bathroom' => ['nullable', 'boolean'],
                'attributes.has_companion_bed' => ['nullable', 'boolean'],
                'attributes.has_nurse_call' => ['nullable', 'boolean'],
                'attributes.has_air_conditioning' => ['nullable', 'boolean'],
                'attributes.daily_rate' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            ],
            FacilitySpaceType::Office => [
                'attributes.specialty_focus' => ['nullable', 'string', 'max:120'],
                'attributes.workstation_count' => ['nullable', 'integer', 'between:1,20'],
                'attributes.has_exam_table' => ['nullable', 'boolean'],
                'attributes.has_sink' => ['nullable', 'boolean'],
                'attributes.has_computer' => ['nullable', 'boolean'],
                'attributes.has_printer' => ['nullable', 'boolean'],
                'attributes.has_telemedicine_kit' => ['nullable', 'boolean'],
            ],
            FacilitySpaceType::OperatingRoom => [
                'attributes.surgery_complexity' => ['nullable', 'string', Rule::in(['ambulatory', 'general', 'high_complexity', 'hybrid'])],
                'attributes.sterilization_status' => ['nullable', 'string', Rule::in(['sterile', 'in_sterilization', 'pending_sterilization', 'contaminated'])],
                'attributes.last_sterilized_at' => ['nullable', 'date'],
                'attributes.has_anesthesia_machine' => ['nullable', 'boolean'],
                'attributes.has_laminar_flow' => ['nullable', 'boolean'],
                'attributes.has_c_arm' => ['nullable', 'boolean'],
                'attributes.has_defibrillator' => ['nullable', 'boolean'],
                'attributes.has_laparoscopy_tower' => ['nullable', 'boolean'],
                'attributes.has_oxygen' => ['nullable', 'boolean'],
                'attributes.has_suction' => ['nullable', 'boolean'],
            ],
            FacilitySpaceType::Cubicle => [
                'attributes.cubicle_purpose' => ['nullable', 'string', Rule::in(['triage', 'sampling', 'observation', 'infusion', 'vaccination', 'emergency', 'recovery'])],
                'attributes.cleaning_status' => ['nullable', 'string', Rule::in(['clean', 'in_cleaning', 'pending_cleaning'])],
                'attributes.has_curtain_or_partition' => ['nullable', 'boolean'],
                'attributes.has_oxygen' => ['nullable', 'boolean'],
                'attributes.has_monitor' => ['nullable', 'boolean'],
                'attributes.has_stretcher_or_chair' => ['nullable', 'boolean'],
            ],
            FacilitySpaceType::Laboratory => [
                'attributes.lab_category' => ['nullable', 'string', Rule::in(['clinical', 'microbiology', 'hematology', 'imaging', 'pathology', 'molecular', 'sampling'])],
                'attributes.biosafety_level' => ['nullable', 'string', Rule::in(['bsl1', 'bsl2', 'bsl3'])],
                'attributes.sterilization_status' => ['nullable', 'string', Rule::in(['sterile', 'in_sterilization', 'pending_sterilization', 'contaminated'])],
                'attributes.workstation_count' => ['nullable', 'integer', 'between:1,50'],
                'attributes.has_centrifuge' => ['nullable', 'boolean'],
                'attributes.has_biosafety_cabinet' => ['nullable', 'boolean'],
                'attributes.has_cold_storage' => ['nullable', 'boolean'],
                'attributes.has_sample_reception' => ['nullable', 'boolean'],
                'attributes.has_sink' => ['nullable', 'boolean'],
            ],
        });
    }

    /**
     * @return array<int, mixed>
     */
    protected function operationalStatusRules(?FacilitySpaceType $spaceType): array
    {
        $allowed = $spaceType !== null
            ? SpaceOperationalStatus::allowedValuesForSpaceType($spaceType)
            : SpaceOperationalStatus::values();

        return ['nullable', 'string', Rule::in($allowed)];
    }
}
