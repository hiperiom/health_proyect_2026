<?php

namespace App\Http\Requests\Doctor\Concerns;

use App\Models\Ambulatory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesDoctorFacilities
{
    /**
     * @return array<string, mixed>
     */
    protected function prepareFacilityInputs(): array
    {
        $merge = [];

        foreach (['health_center_ids', 'ambulatory_ids', 'branch_specialties'] as $jsonField) {
            if ($this->has($jsonField) && is_string($this->input($jsonField))) {
                $decoded = json_decode($this->input($jsonField), true);
                $merge[$jsonField] = is_array($decoded) ? $decoded : [];
            }
        }

        return $merge;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function facilityRules(): array
    {
        return [
            'health_center_ids' => ['required', 'array', 'min:1'],
            'health_center_ids.*' => [
                'integer',
                Rule::exists('health_centers', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'ambulatory_ids' => ['required', 'array', 'min:1'],
            'ambulatory_ids.*' => [
                'integer',
                Rule::exists('ambulatories', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'branch_specialties' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function facilityMessages(): array
    {
        return [
            'health_center_ids.required' => 'Debes seleccionar al menos un centro de salud.',
            'health_center_ids.min' => 'Debes seleccionar al menos un centro de salud.',
            'health_center_ids.*.exists' => 'Uno de los centros de salud seleccionados no existe o está inactivo.',
            'ambulatory_ids.required' => 'Debes seleccionar al menos una sucursal.',
            'ambulatory_ids.min' => 'Debes seleccionar al menos una sucursal.',
            'ambulatory_ids.*.exists' => 'Una de las sucursales seleccionadas no existe o está inactiva.',
        ];
    }

    protected function validateFacilityAssignments(Validator $validator): void
    {
        if (
            $validator->errors()->has('health_center_ids')
            || $validator->errors()->has('ambulatory_ids')
            || $validator->errors()->has('specialty_ids')
        ) {
            return;
        }

        $centerIds = $this->normalizePositiveIntList($this->input('health_center_ids', []));
        $branchIds = $this->normalizePositiveIntList($this->input('ambulatory_ids', []));
        $specialtyIds = $this->normalizePositiveIntList($this->input('specialty_ids', []));

        if ($centerIds === [] || $branchIds === []) {
            return;
        }

        $branches = Ambulatory::query()
            ->whereIn('id', $branchIds)
            ->where('is_active', true)
            ->get(['id', 'name', 'health_center_id']);

        $centerLookup = array_fill_keys($centerIds, true);
        $coveredCenterIds = [];

        foreach ($branches as $branch) {
            if ($branch->health_center_id === null || ! isset($centerLookup[(int) $branch->health_center_id])) {
                $validator->errors()->add(
                    'ambulatory_ids',
                    "La sucursal «{$branch->name}» no pertenece a ninguno de los centros de salud seleccionados.",
                );

                return;
            }

            $coveredCenterIds[(int) $branch->health_center_id] = true;
        }

        foreach ($centerIds as $centerId) {
            if (! isset($coveredCenterIds[$centerId])) {
                $validator->errors()->add(
                    'ambulatory_ids',
                    'Cada centro de salud seleccionado debe tener al menos una sucursal asignada.',
                );

                return;
            }
        }

        if ($specialtyIds === []) {
            return;
        }

        $specialtyLookup = array_fill_keys($specialtyIds, true);
        $branchSpecialtiesRaw = is_array($this->input('branch_specialties')) ? $this->input('branch_specialties') : [];
        $hasMultipleSpecialties = count($specialtyIds) > 1;

        foreach ($branches as $branch) {
            $branchKey = (string) $branch->id;
            $rawBranchSpecs = $branchSpecialtiesRaw[$branch->id] ?? $branchSpecialtiesRaw[$branchKey] ?? null;

            if ($rawBranchSpecs === null && ! $hasMultipleSpecialties) {
                continue;
            }

            if (! is_array($rawBranchSpecs) || $rawBranchSpecs === []) {
                $validator->errors()->add(
                    'branch_specialties',
                    "Selecciona al menos una especialidad para la sucursal «{$branch->name}».",
                );

                return;
            }

            $assignedSpecs = $this->normalizePositiveIntList($rawBranchSpecs);

            if ($assignedSpecs === []) {
                $validator->errors()->add(
                    'branch_specialties',
                    "Selecciona al menos una especialidad válida para la sucursal «{$branch->name}».",
                );

                return;
            }

            foreach ($assignedSpecs as $specId) {
                if (! isset($specialtyLookup[$specId])) {
                    $validator->errors()->add(
                        'branch_specialties',
                        "Las especialidades asignadas a «{$branch->name}» deben formar parte de las especialidades del médico.",
                    );

                    return;
                }
            }
        }
    }

    /**
     * @return list<int>
     */
    private function normalizePositiveIntList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn ($id): int => is_numeric($id) ? (int) $id : 0, $raw),
            static fn (int $id): bool => $id > 0,
        )));
    }
}
