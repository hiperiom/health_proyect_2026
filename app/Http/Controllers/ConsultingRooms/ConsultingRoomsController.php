<?php

namespace App\Http\Controllers\ConsultingRooms;

use App\Contracts\ConsultingRoomServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConsultingRoom\StoreConsultingRoomRequest;
use App\Http\Requests\ConsultingRoom\UpdateConsultingRoomRequest;
use App\Http\Resources\ConsultingRoom\ConsultingRoomResource;
use App\Models\ConsultingRoom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ConsultingRoomsController extends Controller
{
    public function __construct(
        protected ConsultingRoomServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ConsultingRoom::class);

        $paginator = $this->service->getList($request->query());

        return Inertia::render('consulting_rooms/Index', [
            'items' => fn () => ConsultingRoomResource::collection($paginator)->response()->getData(true),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function store(StoreConsultingRoomRequest $request): RedirectResponse
    {
        $this->service->store($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Consultorio creado exitosamente.'),
        ]);

        return to_route('consulting-rooms.index');
    }

    public function edit(Request $request, ConsultingRoom $item): Response
    {
        Gate::authorize('update', $item);

        $paginator = $this->service->getList($request->query());

        return Inertia::render('consulting_rooms/Index', [
            'items' => fn () => ConsultingRoomResource::collection($paginator)->response()->getData(true),
            'filters' => $request->only(['search', 'status', 'per_page']),
            'item' => fn () => (new ConsultingRoomResource($item))->resolve(),
        ]);
    }

    public function update(UpdateConsultingRoomRequest $request, ConsultingRoom $item): RedirectResponse
    {
        $this->service->update($item, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Consultorio actualizado exitosamente.'),
        ]);

        return to_route('consulting-rooms.index');
    }

    public function toggleActive(ConsultingRoom $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Consultorio activado exitosamente.')
            : __('Consultorio desactivado exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('consulting-rooms.index')
            : back(fallback: route('consulting-rooms.index'));
    }

    public function destroy(ConsultingRoom $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Consultorio eliminado exitosamente.'),
        ]);

        return to_route('consulting-rooms.index');
    }
}
