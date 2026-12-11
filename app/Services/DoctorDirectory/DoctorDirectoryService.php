<?php

namespace App\Services\DoctorDirectory;

use App\Contracts\DoctorDirectoryServiceInterface;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Models\HealthCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;

class DoctorDirectoryService implements DoctorDirectoryServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $healthCenterId = ! empty($filters['health_center_id']) && is_numeric($filters['health_center_id'])
            ? (int) $filters['health_center_id']
            : null;
        $ambulatoryId = ! empty($filters['ambulatory_id']) && is_numeric($filters['ambulatory_id'])
            ? (int) $filters['ambulatory_id']
            : null;
        $doctorId = ! empty($filters['doctor_id']) && is_numeric($filters['doctor_id'])
            ? (int) $filters['doctor_id']
            : null;
        $today = now()->toDateString();
        $currentTime = now()->format('H:i');
        $lastBookableDate = now()->addMonths(6)->endOfMonth()->toDateString();

        $locationFilter = static function (Builder $query) use ($healthCenterId, $ambulatoryId): void {
            $query
                ->where('is_active', true)
                ->whereHas('healthCenter', fn (Builder $centerQuery) => $centerQuery->where('is_active', true));

            if ($healthCenterId === null || $ambulatoryId === null) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query
                ->where('health_center_id', $healthCenterId)
                ->whereKey($ambulatoryId);
        };

        $availableSlotFilter = static function (Builder $query) use ($today, $currentTime, $lastBookableDate): void {
            $query
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->where('status', SlotStatus::Available->value)
                ->where('capacity', '>', 0)
                ->whereDate('slot_date', '<=', $lastBookableDate)
                ->where(function (Builder $dateQuery) use ($today, $currentTime): void {
                    $dateQuery
                        ->whereDate('slot_date', '>', $today)
                        ->orWhere(function (Builder $todayQuery) use ($today, $currentTime): void {
                            $todayQuery
                                ->whereDate('slot_date', $today)
                                ->where('start_time', '>', $currentTime);
                        });
                });
        };

        $scheduleFilter = static function (Builder $query) use ($availableSlotFilter, $ambulatoryId, $today, $lastBookableDate): void {
            $query
                ->where('is_active', true)
                ->whereDate('end_date', '>=', $today)
                ->whereDate('start_date', '<=', $lastBookableDate)
                ->whereHas('slots', $availableSlotFilter);

            if ($ambulatoryId !== null) {
                $query->whereHas(
                    'medicalSpecialty.ambulatories',
                    fn (Builder $branchQuery) => $branchQuery
                        ->whereKey($ambulatoryId)
                        ->where('is_active', true)
                );
            }
        };

        $attentionScheduleFilter = static function (HasMany $query) use ($today, $lastBookableDate): void {
            $query
                ->select('id', 'doctor_id', 'work_days')
                ->where('is_active', true)
                ->whereDate('end_date', '>=', $today)
                ->whereDate('start_date', '<=', $lastBookableDate);
        };

        $doctorTable = (new Doctor)->getTable();
        $scheduleTable = (new AppointmentSchedule)->getTable();
        $bookableSpecialtyQuery = AppointmentSchedule::query()
            ->select('medical_specialty_id')
            ->whereColumn("{$scheduleTable}.doctor_id", "{$doctorTable}.id")
            ->where($scheduleFilter)
            ->orderBy('start_date')
            ->orderBy('id')
            ->limit(1);

        $query = Doctor::query()
            ->addSelect(['bookable_specialty_id' => $bookableSpecialtyQuery])
            ->where('is_active', true)
            ->whereHas('ambulatories', $locationFilter)
            ->withExists(['appointmentSchedules as has_bookable_agenda' => $scheduleFilter])
            ->with([
                'user.usersProfile.state:id,name',
                'user.usersProfile.municipality:id,name',
                'user.usersProfile.parish:id,name',
                'specialties' => function (BelongsToMany $specialtiesQuery): void {
                    $specialtiesQuery
                        ->select('medical_specialties.id', 'name', 'parent_id')
                        ->orderBy('name');
                },
                'titles',
                'ambulatories' => function (BelongsToMany $branchQuery) use ($locationFilter): void {
                    $branchQuery
                        ->select('ambulatories.id', 'ambulatories.name', 'ambulatories.health_center_id')
                        ->where($locationFilter)
                        ->with('healthCenter:id,name')
                        ->orderBy('ambulatories.name');
                },
                'appointmentSchedules' => $attentionScheduleFilter,
            ]);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $like = "%{$search}%";

            $query->where(function ($builder) use ($like): void {
                $builder
                    ->where('license_number', 'like', $like)
                    ->orWhere('bio', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhereHas('usersProfile', function ($profileQuery) use ($like): void {
                                $profileQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhereHas('state', fn ($sq) => $sq->where('name', 'like', $like))
                                    ->orWhereHas('municipality', fn ($mq) => $mq->where('name', 'like', $like));
                            });
                    })
                    ->orWhereHas('specialties', fn ($specQuery) => $specQuery->where('name', 'like', $like));
            });
        }

        if ($doctorId !== null) {
            $query->whereKey($doctorId);
        }

        $perPage = (int) ($filters['per_page'] ?? 9);
        if (! in_array($perPage, [9, 12, 24, 48], true)) {
            $perPage = 9;
        }

        return $query
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return list<array{id: int, name: string, description: string|null, image: string|null, branches_count: int}>
     */
    public function getHealthCenterOptions(): array
    {
        return HealthCenter::query()
            ->where('is_active', true)
            ->withCount(['branches as branches_count' => fn (Builder $branchQuery) => $branchQuery->where('is_active', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'image'])
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'description' => $center->description,
                'image' => $center->image_url,
                'branches_count' => (int) $center->branches_count,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, health_center_id: int, health_center_name: string, name: string, description: string|null, image: string|null, doctors_count: int}>
     */
    public function getBranchOptions(int $healthCenterId): array
    {
        return Ambulatory::query()
            ->where('health_center_id', $healthCenterId)
            ->where('is_active', true)
            ->whereHas('healthCenter', fn (Builder $centerQuery) => $centerQuery->where('is_active', true))
            ->withCount(['doctors as doctors_count' => fn (Builder $doctorQuery) => $doctorQuery->where('is_active', true)])
            ->with([
                'healthCenter:id,name',
            ])
            ->orderBy('name')
            ->get(['id', 'health_center_id', 'name', 'description', 'image'])
            ->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'health_center_id' => $branch->health_center_id,
                'health_center_name' => (string) $branch->healthCenter?->name,
                'name' => $branch->name,
                'description' => $branch->description,
                'image' => $branch->image_url,
                'doctors_count' => (int) $branch->doctors_count,
            ])
            ->all();
    }
}
