<?php

namespace App\Http\Controllers\ClinicalTimeline;

use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalTimelineController extends Controller
{
    public function __construct(
        protected ClinicalTimelineQueryServiceInterface $timelineQueryService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewClinicalTimeline');

        $recordId = $request->filled('record') ? $request->integer('record') : null;

        return Inertia::render(
            'clinical_timeline/Index',
            $this->timelineQueryService->getTimelinePayload($recordId)
        );
    }
}
