<?php

namespace App\Http\Controllers\AppointmentOrganizer;

use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Enums\NonWorkingDayType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\AppointmentOrganizer\RenewScheduleRequest;
use App\Http\Requests\AppointmentOrganizer\StoreScheduleRequest;
use App\Http\Requests\AppointmentOrganizer\StoreSlotRequest;
use App\Http\Requests\AppointmentOrganizer\UpdateSlotRequest;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentOrganizerController extends Controller
{
    public function __construct(
        protected AppointmentOrganizerServiceInterface $service,
        protected SystemParameterServiceInterface $systemParameters,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AppointmentSchedule::class);

        $view = (string) $request->query('view', 'weekly');
        $allowedViews = ['daily', 'weekly', 'biweekly', 'monthly', 'bimonthly', 'quarterly', 'semiannual', 'annual'];
        if (! in_array($view, $allowedViews, true)) {
            $view = 'weekly';
        }

        $date = (string) $request->query('date', now()->toDateString());
        $doctorIdRaw = (string) $request->query('doctor_id', '');
        $personal = $request->boolean('personal');
        $focusedDoctor = ($personal && $doctorIdRaw !== '' && is_numeric($doctorIdRaw))
            ? $this->service->getFocusedDoctor((int) $doctorIdRaw)
            : null;

        if ($focusedDoctor === null) {
            $personal = false;
        }

        $filters = [
            'view' => $view,
            'date' => $date,
            'medical_specialty_id' => $request->query('medical_specialty_id', ''),
            'doctor_id' => $doctorIdRaw,
            'visibility' => $request->query('visibility', ''),
            'personal' => $personal,
        ];

        $calendar = $this->service->getCalendarData($filters);
        $user = $request->user();
        $activeRoleSlug = ($user?->activeRole ?? $user?->primaryRole())?->slug;

        return Inertia::render('appointment_organizer/Index', [
            'calendar' => fn (): array => $calendar,
            'filters' => $filters,
            'can' => [
                'createSchedule' => $user?->can('createSchedule', AppointmentSchedule::class) ?? false,
                'renewSchedule' => $user?->can('renewSchedule', AppointmentSchedule::class) ?? false,
                'doctorScheduleManagementRestricted' => $activeRoleSlug === 'doctor'
                    && ! $this->systemParameters->isDoctorAllowedToManageSchedules(),
            ],
            'focusedDoctor' => fn (): ?array => $focusedDoctor,
            'availableHealthCenters' => fn (): array => $this->service->getHealthCenterOptions(),
            'availableBranches' => fn (): array => $this->service->getBranchOptions(),
            'availableSpecialties' => fn (): array => $this->service->getSpecialtyOptions(),
            'availableDoctors' => fn (): array => $this->service->getDoctorOptions(),
            'availablePeriods' => fn (): array => SchedulePeriod::options(),
            'availableShiftPresets' => fn (): array => ScheduleShiftPreset::options(),
            'availableVisibilities' => fn (): array => SlotVisibility::options(),
            'availableModalities' => fn (): array => AppointmentModality::options(),
            'availableStatuses' => fn (): array => SlotStatus::options(),
            'availableNonWorkingTypes' => fn (): array => NonWorkingDayType::options(),
        ]);
    }

    public function availableConsultingRooms(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AppointmentSchedule::class);

        $workDays = $request->query('work_days');
        if (is_string($workDays)) {
            $workDays = array_filter(explode(',', $workDays), fn (string $v): bool => $v !== '');
        }

        $result = $this->service->getAvailableConsultingRooms([
            'health_center_id' => $request->query('health_center_id'),
            'ambulatory_id' => $request->query('ambulatory_id'),
            'space_type' => $request->query('space_type'),
            'slot_date' => $request->query('slot_date'),
            'start_date' => $request->query('start_date'),
            'period_type' => $request->query('period_type'),
            'start_time' => $request->query('start_time'),
            'end_time' => $request->query('end_time'),
            'break_start_time' => $request->query('break_start_time'),
            'break_end_time' => $request->query('break_end_time'),
            'work_days' => is_array($workDays) ? $workDays : null,
            'medical_specialty_id' => $request->query('medical_specialty_id'),
            'doctor_id' => $request->query('doctor_id'),
            'ignore_slot_id' => $request->query('ignore_slot_id'),
        ]);

        return response()->json($result);
    }

    public function storeSchedule(StoreScheduleRequest $request): RedirectResponse
    {
        $result = $this->service->createSchedule($request->validated());

        $skippedNote = $result['skippedNonWorkingDays'] > 0
            ? " ({$result['skippedNonWorkingDays']} día(s) no laborable(s) omitido(s))"
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __("Agenda creada con {$result['createdSlots']} bloques generados{$skippedNote}."),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }

    public function renewableSchedules(Request $request): JsonResponse
    {
        Gate::authorize('renewSchedule', AppointmentSchedule::class);

        $doctorId = $request->query('doctor_id');
        $specialtyId = $request->query('medical_specialty_id');

        $schedules = $this->service->getRenewableSchedules(
            doctorId: is_numeric($doctorId) ? (int) $doctorId : null,
            specialtyId: is_numeric($specialtyId) ? (int) $specialtyId : null,
        );

        return response()->json([
            'schedules' => $schedules,
        ]);
    }

    public function renewSchedule(RenewScheduleRequest $request, AppointmentSchedule $schedule): RedirectResponse
    {
        $result = $this->service->renewSchedule($schedule, $request->validated());

        $startFormatted = CarbonImmutable::parse($result['nextStartDate'])->format('d/m/Y');
        $endFormatted = CarbonImmutable::parse($result['nextEndDate'])->format('d/m/Y');
        $skippedNote = $result['skippedNonWorkingDays'] > 0
            ? " ({$result['skippedNonWorkingDays']} día(s) no laborable(s) omitido(s))"
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __("Agenda renovada del {$startFormatted} al {$endFormatted} con {$result['createdSlots']} bloques generados{$skippedNote}."),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }

    public function destroySchedule(AppointmentSchedule $schedule): RedirectResponse
    {
        Gate::authorize('delete', $schedule);

        $this->service->deleteSchedule($schedule);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Agenda y sus bloques eliminados exitosamente.'),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }

    public function storeSlot(StoreSlotRequest $request): RedirectResponse
    {
        $this->service->createSlot($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Bloque horario registrado exitosamente.'),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }

    public function updateSlot(UpdateSlotRequest $request, AppointmentSlot $slot): RedirectResponse
    {
        $this->service->updateSlot($slot, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Bloque horario actualizado exitosamente.'),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }

    public function destroySlot(AppointmentSlot $slot): RedirectResponse
    {
        Gate::authorize('delete', AppointmentSchedule::class);

        $this->service->deleteSlot($slot);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Bloque horario eliminado exitosamente.'),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }
}
