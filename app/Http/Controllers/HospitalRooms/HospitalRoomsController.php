<?php

namespace App\Http\Controllers\HospitalRooms;

use App\Contracts\HospitalRoomServiceInterface;
use App\Enums\HospitalFloor;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\RoomOccupancyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\HospitalRoom\StoreHospitalRoomRequest;
use App\Http\Requests\HospitalRoom\UpdateHospitalRoomRequest;
use App\Http\Resources\HospitalRoom\HospitalRoomResource;
use App\Models\HospitalRoom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HospitalRoomsController extends Controller
{
    public function __construct(
        protected HospitalRoomServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', HospitalRoom::class);

        $paginator = $this->service->getList($request->query());

        return Inertia::render('hospital_rooms/Index', [
            'items' => fn () => HospitalRoomResource::collection($paginator)->response()->getData(true),
            'stats' => fn (): array => $this->service->getSummaryStats(),
            'filters' => $request->only(['search', 'floor', 'room_type', 'occupancy_status', 'status', 'per_page']),
            'availableFloors' => fn (): array => HospitalFloor::options(),
            'availableRoomTypes' => fn (): array => HospitalRoomType::options(),
            'availableGenderPolicies' => fn (): array => RoomGenderPolicy::options(),
            'availableOccupancyStatuses' => fn (): array => RoomOccupancyStatus::options(),
            'availableIsolationTypes' => fn (): array => RoomIsolationType::options(),
        ]);
    }

    public function store(StoreHospitalRoomRequest $request): RedirectResponse
    {
        $this->service->store($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Habitación registrada exitosamente.'),
        ]);

        return to_route('hospital-rooms.index');
    }

    public function edit(Request $request, HospitalRoom $item): Response
    {
        Gate::authorize('update', $item);

        $paginator = $this->service->getList($request->query());

        return Inertia::render('hospital_rooms/Index', [
            'items' => fn () => HospitalRoomResource::collection($paginator)->response()->getData(true),
            'stats' => fn (): array => $this->service->getSummaryStats(),
            'filters' => $request->only(['search', 'floor', 'room_type', 'occupancy_status', 'status', 'per_page']),
            'item' => fn () => (new HospitalRoomResource($item))->resolve(),
            'availableFloors' => fn (): array => HospitalFloor::options(),
            'availableRoomTypes' => fn (): array => HospitalRoomType::options(),
            'availableGenderPolicies' => fn (): array => RoomGenderPolicy::options(),
            'availableOccupancyStatuses' => fn (): array => RoomOccupancyStatus::options(),
            'availableIsolationTypes' => fn (): array => RoomIsolationType::options(),
        ]);
    }

    public function update(UpdateHospitalRoomRequest $request, HospitalRoom $item): RedirectResponse
    {
        $this->service->update($item, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Habitación actualizada exitosamente.'),
        ]);

        return to_route('hospital-rooms.index');
    }

    public function toggleActive(HospitalRoom $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Habitación activada exitosamente.')
            : __('Habitación desactivada exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('hospital-rooms.index')
            : back(fallback: route('hospital-rooms.index'));
    }

    public function updateOccupancy(Request $request, HospitalRoom $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $validated = $request->validate([
            'occupancy_status' => [
                'required',
                'string',
                Rule::in(array_map(static fn (RoomOccupancyStatus $s): string => $s->value, RoomOccupancyStatus::cases())),
            ],
        ]);

        $status = RoomOccupancyStatus::from((string) $validated['occupancy_status']);
        $this->service->updateOccupancyStatus($item, $status);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __("Estado operativo cambiado a {$status->label()}."),
        ]);

        return back(fallback: route('hospital-rooms.index'));
    }

    public function destroy(HospitalRoom $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Habitación eliminada exitosamente.'),
        ]);

        return to_route('hospital-rooms.index');
    }
}
