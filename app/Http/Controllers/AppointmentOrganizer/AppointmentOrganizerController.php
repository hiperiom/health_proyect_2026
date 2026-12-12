<?php

namespace App\Http\Controllers\AppointmentOrganizer;

use App\Contracts\AppointmentOrganizerServiceInterface;
use App\Enums\AppointmentModality;
use App\Enums\NonWorkingDayType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\AppointmentOrganizer\StoreNonWorkingDayRequest;
use App\Http\Requests\AppointmentOrganizer\StoreScheduleRequest;
use App\Http\Requests\AppointmentOrganizer\StoreSlotRequest;
use App\Http\Requests\AppointmentOrganizer\UpdateSlotRequest;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\NonWorkingDay;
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
        $filters = [
            'view' => $view,
            'date' => $date,
            'medical_specialty_id' => $request->query('medical_specialty_id', ''),
            'doctor_id' => $request->query('doctor_id', ''),
            'visibility' => $request->query('visibility', ''),
        ];

        $calendar = $this->service->getCalendarData($filters);

        return Inertia::render('appointment_organizer/Index', [
            'calendar' => fn (): array => $calendar,
            'filters' => $filters,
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
            'slot_date' => $request->query('slot_date'),
            'start_date' => $request->query('start_date'),
            'period_type' => $request->query('period_type'),
            'start_time' => $request->query('start_time'),
            'end_time' => $request->query('end_time'),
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

    public function storeNonWorkingDay(StoreNonWorkingDayRequest $request): RedirectResponse
    {
        $result = $this->service->createNonWorkingDay($request->validated());
        $removedNote = $result['removedSlots'] > 0
            ? " Se liberaron {$result['removedSlots']} cupo(s) disponible(s) en esa fecha."
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __("Día no laborable registrado exitosamente.{$removedNote}"),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }

    public function destroyNonWorkingDay(NonWorkingDay $nonWorkingDay): RedirectResponse
    {
        Gate::authorize('delete', AppointmentSchedule::class);

        $this->service->deleteNonWorkingDay($nonWorkingDay);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Día no laborable eliminado exitosamente.'),
        ]);

        return back(fallback: route('appointment-organizer.index'));
    }
}
