<?php

namespace App\Http\Controllers\PatientPromotions;

use App\Contracts\PatientPromotionServiceInterface;
use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientPromotion\StorePatientPromotionRequest;
use App\Http\Requests\PatientPromotion\UpdatePatientPromotionRequest;
use App\Http\Resources\PatientPromotion\PatientPromotionResource;
use App\Models\PatientPromotion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientPromotionsController extends Controller
{
    public function __construct(
        protected PatientPromotionServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', PatientPromotion::class);

        $items = $this->service->getList($request->query())
            ->through(fn (PatientPromotion $item): array => (new PatientPromotionResource($item))->resolve());

        return Inertia::render('patient_promotions/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'status', 'modality', 'per_page']),
            'availableIcons' => $this->availableIcons(),
            'availableModalities' => $this->availableModalities(),
            'availableCtaVariants' => $this->availableCtaVariants(),
        ]);
    }

    public function store(StorePatientPromotionRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Promoción creada exitosamente.'),
        ]);

        return to_route('patient-promotions.index');
    }

    public function edit(Request $request, PatientPromotion $item): Response
    {
        Gate::authorize('update', $item);

        $items = $this->service->getList($request->query())
            ->through(fn (PatientPromotion $record): array => (new PatientPromotionResource($record))->resolve());

        return Inertia::render('patient_promotions/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'status', 'modality', 'per_page']),
            'availableIcons' => $this->availableIcons(),
            'availableModalities' => $this->availableModalities(),
            'availableCtaVariants' => $this->availableCtaVariants(),
            'item' => fn () => (new PatientPromotionResource($item))->resolve(),
        ]);
    }

    public function update(UpdatePatientPromotionRequest $request, PatientPromotion $item): RedirectResponse
    {
        $this->service->update($item, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Promoción actualizada exitosamente.'),
        ]);

        return to_route('patient-promotions.index');
    }

    public function toggleActive(PatientPromotion $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Promoción activada exitosamente.')
            : __('Promoción desactivada exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('patient-promotions.index')
            : back(fallback: route('patient-promotions.index'));
    }

    public function destroy(PatientPromotion $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Promoción eliminada exitosamente.'),
        ]);

        return to_route('patient-promotions.index');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableIcons(): array
    {
        return [
            ['value' => 'heart-pulse', 'label' => 'Cardiología / Latido'],
            ['value' => 'flask-conical', 'label' => 'Laboratorio / Análisis'],
            ['value' => 'stethoscope', 'label' => 'Consulta Médica'],
            ['value' => 'video', 'label' => 'Videoconsulta'],
            ['value' => 'calendar-check', 'label' => 'Cita Programada'],
            ['value' => 'shield-check', 'label' => 'Chequeo Preventivo'],
            ['value' => 'sparkles', 'label' => 'Destacado Especial'],
            ['value' => 'tag', 'label' => 'Etiqueta de Oferta'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableModalities(): array
    {
        return array_map(
            static fn (AppointmentModality $modality): array => [
                'value' => $modality->value,
                'label' => $modality->label(),
            ],
            AppointmentModality::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableCtaVariants(): array
    {
        return [
            ['value' => 'primary', 'label' => 'Botón Principal (Esmeralda)'],
            ['value' => 'outline', 'label' => 'Botón Secundario (Contorno)'],
        ];
    }
}
