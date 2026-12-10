<?php

namespace App\Http\Controllers\StaffShifts;

use App\Contracts\StaffShiftServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\StaffShifts\HandoverStaffShiftRequest;
use App\Http\Requests\StaffShifts\StoreStaffShiftRequest;
use App\Http\Requests\StaffShifts\UpdateStaffShiftRequest;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StaffShiftController extends Controller
{
    public function __construct(
        protected StaffShiftServiceInterface $shiftService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StaffShift::class);

        /** @var User $user */
        $user = $request->user();

        $workspace = $this->shiftService->getShiftWorkspace($user, [
            'date' => $request->query('date'),
            'shift_type' => $request->query('shift_type'),
            'category' => $request->query('category'),
            'service' => $request->query('service'),
            'search' => $request->query('search'),
        ]);

        return Inertia::render('staff_shifts/Index', $workspace);
    }

    public function store(StoreStaffShiftRequest $request): RedirectResponse
    {
        $shift = $this->shiftService->createShift($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Guardia registrada',
            'message' => "La guardia {$shift->code} de {$shift->staff_name} fue creada.",
        ]);

        return to_route('staff-shifts.index');
    }

    public function update(UpdateStaffShiftRequest $request, StaffShift $staffShift): RedirectResponse
    {
        $updated = $this->shiftService->updateShift($staffShift, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Guardia actualizada',
            'message' => "Se actualizaron los datos de la guardia {$updated->code}.",
        ]);

        return to_route('staff-shifts.index');
    }

    public function updateStatus(Request $request, StaffShift $staffShift): RedirectResponse
    {
        Gate::authorize('update', $staffShift);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['scheduled', 'active', 'handover', 'completed', 'absent'])],
        ]);

        $updated = $this->shiftService->updateStatus($staffShift, (string) $validated['status']);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Estado actualizado',
            'message' => "La guardia {$updated->code} cambió de estado correctamente.",
        ]);

        return back();
    }

    public function handover(HandoverStaffShiftRequest $request, StaffShift $staffShift): RedirectResponse
    {
        $updated = $this->shiftService->completeHandover($staffShift, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Relevo SBAR completado',
            'message' => "Entrega de guardia {$updated->code} registrada y sincronizada con Control de Enfermería.",
        ]);

        return back();
    }

    public function destroy(StaffShift $staffShift): RedirectResponse
    {
        Gate::authorize('delete', $staffShift);

        $code = $staffShift->code;
        $this->shiftService->deleteShift($staffShift);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Guardia eliminada',
            'message' => "La guardia {$code} fue eliminada del cuadrante.",
        ]);

        return to_route('staff-shifts.index');
    }
}
