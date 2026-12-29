<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\BarcodeResolverServiceInterface;
use App\Enums\ClinicalActivityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ResolveBarcodeRequest;
use App\Models\ClinicalActivity;
use App\Models\MedicalRecord;
use App\Models\NursingInventoryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class ScannerController extends Controller
{
    public function __construct(
        private readonly BarcodeResolverServiceInterface $resolver,
    ) {}

    /**
     * Render the hybrid barcode/QR/GS1 scanner experimental workspace.
     */
    public function index(): Response
    {
        Gate::authorize('viewHealthScanner');

        return Inertia::render('health_scanner/Index', [
            'sampleCodes' => $this->buildSampleCodes(),
        ]);
    }

    /**
     * Resolve a scanned barcode, QR code, or GS1 DataMatrix string.
     */
    public function resolve(ResolveBarcodeRequest $request): JsonResponse
    {
        Gate::authorize('viewHealthScanner');

        $codigo = (string) $request->validated('codigo');
        $result = $this->resolver->resolve($codigo);

        if ($result->success && in_array($result->entityType, ['patient', 'lab_order'], true)) {
            Log::channel('security')->info('phi.scanner_lookup', [
                'actor_id' => $request->user()?->id,
                'entity_type' => $result->entityType,
                'target_id' => $result->data['user_id'] ?? $result->data['id'] ?? null,
                'ip' => $request->ip(),
            ]);
        }

        return response()->json($result->toArray(), $result->httpStatus);
    }

    /**
     * @return list<array{label: string, code: string, category: string, note: string}>
     */
    private function buildSampleCodes(): array
    {
        $samples = [];

        if (app()->isLocal() || app()->runningUnitTests()) {
            $record = MedicalRecord::query()->first(['id', 'mrn', 'patient_user_id']);
            if ($record !== null) {
                $samples[] = [
                    'label' => 'Paciente (Brazalete)',
                    'code' => 'PAC-'.$record->patient_user_id,
                    'category' => 'patient',
                    'note' => "Resuelve expediente {$record->mrn}",
                ];
            }

            $labOrder = ClinicalActivity::query()
                ->where('activity_type', ClinicalActivityType::LabExam->value)
                ->first(['id', 'activity_code', 'lab_test_name']);
            if ($labOrder !== null) {
                $samples[] = [
                    'label' => 'Muestra Lab',
                    'code' => str_starts_with(strtoupper($labOrder->activity_code), 'LAB-')
                        ? $labOrder->activity_code
                        : 'LAB-'.$labOrder->activity_code,
                    'category' => 'lab_order',
                    'note' => $labOrder->lab_test_name ?? 'Orden de laboratorio clínico',
                ];
            }
        }

        $items = NursingInventoryItem::query()
            ->whereNotNull('gtin')
            ->orderBy('id')
            ->get(['item_name', 'barcode', 'gtin', 'lot_number', 'expires_at', 'is_blocked']);

        foreach ($items as $item) {
            if ($item->is_blocked && $item->gtin !== null) {
                $samples[] = [
                    'label' => 'Insumo Bloqueado (422)',
                    'code' => $item->barcode ?? $item->gtin,
                    'category' => 'blocked',
                    'note' => $item->item_name,
                ];

                continue;
            }

            if ($item->expires_at !== null && $item->expires_at->isPast() && $item->gtin !== null) {
                $samples[] = [
                    'label' => 'Insumo Vencido (422)',
                    'code' => '(01)'.$item->gtin.'(17)'.$item->expires_at->format('ymd').'(10)'.($item->lot_number ?? 'LOT-EXP'),
                    'category' => 'expired',
                    'note' => $item->item_name,
                ];

                continue;
            }

            if ($item->gtin !== null && count($samples) < 5) {
                $expiry = $item->expires_at?->format('ymd') ?? now()->addYear()->format('ymd');
                $samples[] = [
                    'label' => 'GS1 Válido (200)',
                    'code' => '(01)'.$item->gtin.'(17)'.$expiry.'(10)'.($item->lot_number ?? 'LOT-OK'),
                    'category' => 'medication',
                    'note' => $item->item_name,
                ];
            }
        }

        return $samples;
    }
}
