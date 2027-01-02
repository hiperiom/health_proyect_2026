<?php

declare(strict_types=1);

namespace App\Http\Controllers\ClinicalTimeline;

use App\Contracts\ClinicalAuditServiceInterface;
use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\MedicalRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalTimelineController extends Controller
{
    public function __construct(
        protected ClinicalTimelineQueryServiceInterface $timelineQueryService,
        protected ClinicalAuditServiceInterface $auditService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewClinicalTimeline');

        $actor = $request->user();
        $recordId = $request->filled('record') ? $request->integer('record') : null;
        $filters = [
            'category' => $request->string('category', 'all')->toString(),
            'specialty_id' => $request->filled('specialty_id') ? $request->integer('specialty_id') : null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'search' => $request->string('search')->toString(),
        ];

        $payload = $this->timelineQueryService->getTimelinePayload($actor, $recordId, $filters);

        if (! empty($payload['selectedRecord']['id'])) {
            $selectedModel = MedicalRecord::query()->find((int) $payload['selectedRecord']['id']);
            if ($selectedModel !== null) {
                $this->auditService->record(
                    action: 'viewed_timeline',
                    record: $selectedModel,
                    auditable: $selectedModel,
                    actor: $actor,
                    context: ['role_view' => $payload['roleView'] ?? null],
                );
            }
        }

        return Inertia::render('clinical_timeline/Index', $payload);
    }
}
