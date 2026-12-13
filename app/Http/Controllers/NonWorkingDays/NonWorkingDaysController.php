<?php

namespace App\Http\Controllers\NonWorkingDays;

use App\Contracts\NonWorkingDayServiceInterface;
use App\Enums\NonWorkingDayType;
use App\Http\Controllers\Controller;
use App\Http\Requests\NonWorkingDays\StoreNonWorkingDayRequest;
use App\Http\Requests\NonWorkingDays\UpdateNonWorkingDayRequest;
use App\Models\NonWorkingDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NonWorkingDaysController extends Controller
{
    public function __construct(
        protected NonWorkingDayServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', NonWorkingDay::class);

        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'type' => trim((string) $request->query('type', '')),
            'scope' => trim((string) $request->query('scope', '')),
            'recurring' => trim((string) $request->query('recurring', '')),
            'per_page' => $perPage,
        ];

        $paginator = $this->service->paginate($filters, $perPage);
        $paginator->through(fn (NonWorkingDay $day): array => $this->service->serialize($day));

        $user = $request->user();

        return Inertia::render('non_working_days/Index', [
            'items' => $paginator,
            'stats' => fn (): array => $this->service->getSummaryStats(),
            'filters' => $filters,
            'availableTypes' => fn (): array => NonWorkingDayType::options(),
            'availableSpecialties' => fn (): array => $this->service->getSpecialtyOptions(),
            'availableDoctors' => fn (): array => $this->service->getDoctorOptions(),
            'can' => [
                'create' => $user?->can('create', NonWorkingDay::class) ?? false,
                'update' => $user?->can('update', NonWorkingDay::class) ?? false,
                'delete' => $user?->can('delete', NonWorkingDay::class) ?? false,
            ],
        ]);
    }

    public function store(StoreNonWorkingDayRequest $request): RedirectResponse
    {
        $result = $this->service->create($request->validated());
        $removedNote = $result['removedSlots'] > 0
            ? " Se liberaron {$result['removedSlots']} cupo(s) disponible(s) en esa fecha."
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __("Día no laborable registrado exitosamente.{$removedNote}"),
        ]);

        return back(fallback: route('non-working-days.index'));
    }

    public function update(UpdateNonWorkingDayRequest $request, NonWorkingDay $nonWorkingDay): RedirectResponse
    {
        $result = $this->service->update($nonWorkingDay, $request->validated());
        $removedNote = $result['removedSlots'] > 0
            ? " Se liberaron {$result['removedSlots']} cupo(s) disponible(s) en esa fecha."
            : '';

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __("Día no laborable actualizado exitosamente.{$removedNote}"),
        ]);

        return back(fallback: route('non-working-days.index'));
    }

    public function destroy(NonWorkingDay $nonWorkingDay): RedirectResponse
    {
        Gate::authorize('delete', $nonWorkingDay);

        $this->service->delete($nonWorkingDay);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Día no laborable eliminado exitosamente.'),
        ]);

        return back(fallback: route('non-working-days.index'));
    }
}
