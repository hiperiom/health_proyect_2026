<?php

namespace App\Services\NonWorkingDays;

use App\Contracts\NonWorkingDayServiceInterface;
use App\Enums\NonWorkingDayType;
use App\Enums\SlotStatus;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use App\Models\NonWorkingDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NonWorkingDayService implements NonWorkingDayServiceInterface
{
    /**
     * {@inheritDoc}
     */
    public function paginate(array $filters, int $perPage = 10): LengthAwarePaginator
    {
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $type = is_string($filters['type'] ?? null) ? trim($filters['type']) : '';
        $scope = is_string($filters['scope'] ?? null) ? trim($filters['scope']) : '';
        $recurring = is_string($filters['recurring'] ?? null) ? trim($filters['recurring']) : '';

        return NonWorkingDay::query()
            ->with(['medicalSpecialty:id,name', 'doctor.user:id,name', 'createdBy:id,name'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.mb_strtolower($search, 'UTF-8').'%';

                $query->where(function (Builder $inner) use ($pattern): void {
                    $inner->whereRaw('LOWER(title) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(notes, '')) LIKE ?", [$pattern])
                        ->orWhereHas('medicalSpecialty', function (Builder $specQuery) use ($pattern): void {
                            $specQuery->whereRaw('LOWER(name) LIKE ?', [$pattern]);
                        })
                        ->orWhereHas('doctor.user', function (Builder $userQuery) use ($pattern): void {
                            $userQuery->whereRaw('LOWER(name) LIKE ?', [$pattern]);
                        });
                });
            })
            ->when($type !== '' && in_array($type, array_map(fn (NonWorkingDayType $t): string => $t->value, NonWorkingDayType::cases()), true), function (Builder $query) use ($type): void {
                $query->where('type', $type);
            })
            ->when($scope === 'global', function (Builder $query): void {
                $query->whereNull('medical_specialty_id')->whereNull('doctor_id');
            })
            ->when($scope === 'specialty', function (Builder $query): void {
                $query->whereNotNull('medical_specialty_id')->whereNull('doctor_id');
            })
            ->when($scope === 'doctor', function (Builder $query): void {
                $query->whereNotNull('doctor_id');
            })
            ->when($recurring === 'recurring', function (Builder $query): void {
                $query->where('is_recurring', true);
            })
            ->when($recurring === 'single', function (Builder $query): void {
                $query->where('is_recurring', false);
            })
            ->orderBy('date')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * {@inheritDoc}
     */
    public function getAllOrdered(): Collection
    {
        return NonWorkingDay::query()
            ->with(['medicalSpecialty:id,name', 'doctor.user:id,name', 'createdBy:id,name'])
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getSummaryStats(): array
    {
        $today = now()->toDateString();

        return [
            'total' => NonWorkingDay::query()->count(),
            'holidays' => NonWorkingDay::query()->where('type', NonWorkingDayType::Holiday->value)->count(),
            'medicalVacations' => NonWorkingDay::query()->where('type', NonWorkingDayType::MedicalVacation->value)->count(),
            'administrativeBlocks' => NonWorkingDay::query()->where('type', NonWorkingDayType::AdministrativeBlock->value)->count(),
            'recurringCount' => NonWorkingDay::query()->where('is_recurring', true)->count(),
            'upcomingCount' => NonWorkingDay::query()
                ->where(function (Builder $query) use ($today): void {
                    $query->whereDate('date', '>=', $today)
                        ->orWhere('is_recurring', true);
                })
                ->count(),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getSpecialtyOptions(): array
    {
        return MedicalSpecialty::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (MedicalSpecialty $specialty): array => [
                'id' => (int) $specialty->id,
                'name' => (string) $specialty->name,
            ])
            ->values()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getDoctorOptions(): array
    {
        return Doctor::query()
            ->where('is_active', true)
            ->with([
                'user:id,name',
                'specialties:id',
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (Doctor $doctor): array => [
                'id' => (int) $doctor->id,
                'name' => (string) ($doctor->user?->name ?? "Doctor #{$doctor->id}"),
                'specialtyIds' => $doctor->specialties
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
                'licenseNumber' => $doctor->license_number,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $nonWorkingDay = NonWorkingDay::query()->create([
                'date' => $data['date'],
                'title' => $data['title'],
                'type' => $data['type'],
                'medical_specialty_id' => $data['medical_specialty_id'] ?? null,
                'doctor_id' => $data['doctor_id'] ?? null,
                'is_recurring' => (bool) ($data['is_recurring'] ?? false),
                'notes' => $data['notes'] ?? null,
                'created_by_user_id' => auth()->id(),
            ]);

            $removedSlots = 0;

            if (! empty($data['clear_existing_slots'])) {
                $removedSlots = $this->clearAvailableSlotsFor($nonWorkingDay);
            }

            $nonWorkingDay->refresh()->load(['medicalSpecialty:id,name', 'doctor.user:id,name', 'createdBy:id,name']);

            return [
                'nonWorkingDay' => $nonWorkingDay,
                'removedSlots' => $removedSlots,
            ];
        });
    }

    /**
     * {@inheritDoc}
     */
    public function update(NonWorkingDay $nonWorkingDay, array $data): array
    {
        return DB::transaction(function () use ($nonWorkingDay, $data): array {
            $nonWorkingDay->update([
                'date' => $data['date'],
                'title' => $data['title'],
                'type' => $data['type'],
                'medical_specialty_id' => $data['medical_specialty_id'] ?? null,
                'doctor_id' => $data['doctor_id'] ?? null,
                'is_recurring' => (bool) ($data['is_recurring'] ?? false),
                'notes' => $data['notes'] ?? null,
            ]);

            $removedSlots = 0;

            if (! empty($data['clear_existing_slots'])) {
                $removedSlots = $this->clearAvailableSlotsFor($nonWorkingDay);
            }

            $nonWorkingDay->refresh()->load(['medicalSpecialty:id,name', 'doctor.user:id,name', 'createdBy:id,name']);

            return [
                'nonWorkingDay' => $nonWorkingDay,
                'removedSlots' => $removedSlots,
            ];
        });
    }

    public function delete(NonWorkingDay $nonWorkingDay): bool
    {
        return (bool) $nonWorkingDay->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function serialize(NonWorkingDay $day): array
    {
        return [
            'id' => $day->id,
            'date' => $day->date->toDateString(),
            'title' => $day->title,
            'type' => $day->type->value,
            'typeLabel' => $day->type->label(),
            'medicalSpecialtyId' => $day->medical_specialty_id,
            'medicalSpecialtyName' => $day->medicalSpecialty?->name,
            'doctorId' => $day->doctor_id,
            'doctorName' => $day->doctor?->user?->name,
            'isRecurring' => (bool) $day->is_recurring,
            'notes' => $day->notes,
            'createdByName' => $day->createdBy?->name,
            'createdAt' => $day->created_at?->toIso8601String(),
        ];
    }

    protected function clearAvailableSlotsFor(NonWorkingDay $nonWorkingDay): int
    {
        return AppointmentSlot::query()
            ->whereDate('slot_date', $nonWorkingDay->date->toDateString())
            ->where('status', '!=', SlotStatus::Booked->value)
            ->when($nonWorkingDay->medical_specialty_id !== null, fn ($q) => $q->where('medical_specialty_id', $nonWorkingDay->medical_specialty_id))
            ->when($nonWorkingDay->doctor_id !== null, fn ($q) => $q->where('doctor_id', $nonWorkingDay->doctor_id))
            ->delete();
    }
}
