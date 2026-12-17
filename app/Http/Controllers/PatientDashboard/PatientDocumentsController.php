<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\PatientDocumentServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDocuments\StorePatientDocumentRequest;
use App\Http\Requests\PatientDocuments\UpdatePatientDocumentRequest;
use App\Http\Resources\PatientDocuments\PatientDocumentResource;
use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentsController extends Controller
{
    public function __construct(
        protected PatientDocumentServiceInterface $documentsService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', PatientDocument::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'string', Rule::in(['all', 'appointment', 'manual'])],
            'sort' => ['nullable', 'string', Rule::in(['newest', 'oldest', 'date_desc', 'date_asc'])],
        ]);

        /** @var User $user */
        $user = $request->user();

        $normalizedFilters = [
            'search' => trim((string) ($filters['search'] ?? '')),
            'source' => (string) ($filters['source'] ?? 'all'),
            'sort' => (string) ($filters['sort'] ?? 'newest'),
        ];

        $paginator = $this->documentsService->paginateForPatient($user, $normalizedFilters);

        return Inertia::render('patient_documents/Index', [
            'documents' => [
                'data' => PatientDocumentResource::collection($paginator->items())->resolve(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
                'links' => [
                    'prev' => $paginator->previousPageUrl(),
                    'next' => $paginator->nextPageUrl(),
                ],
            ],
            'stats' => $this->documentsService->statsForPatient($user),
            'storageQuota' => $this->documentsService->storageUsageForPatient($user),
            'filters' => $normalizedFilters,
            'today' => now()->toDateString(),
            'maxFileSizeMb' => 5,
        ]);
    }

    public function store(StorePatientDocumentRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->documentsService->storeForPatient(
            patient: $user,
            data: $request->validated(),
            file: $request->file('file'),
            actor: $user,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Informe guardado',
            'message' => 'Tu documento PDF se almacenó de forma segura en Mis Documentos.',
        ]);

        return redirect()->route('patient-dashboard.documents.index');
    }

    public function update(UpdatePatientDocumentRequest $request, PatientDocument $document): RedirectResponse
    {
        $this->documentsService->updateMetadata($document, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Informe actualizado',
            'message' => 'Se guardaron los cambios en la descripción y fecha del informe.',
        ]);

        return back();
    }

    public function destroy(PatientDocument $document): RedirectResponse
    {
        Gate::authorize('delete', $document);

        $this->documentsService->delete($document);

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Informe eliminado',
            'message' => 'El documento PDF fue eliminado de tu historial de archivos.',
        ]);

        return redirect()->route('patient-dashboard.documents.index');
    }

    public function preview(PatientDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo PDF no se encuentra disponible.',
        );

        $safeName = $this->resolveSafePdfFilename($document->original_name);

        return Storage::disk($disk)->response($document->stored_path, $safeName, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(PatientDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo PDF no se encuentra disponible.',
        );

        $safeName = $this->resolveSafePdfFilename($document->original_name);

        return Storage::disk($disk)->download($document->stored_path, $safeName, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function resolveSafePdfFilename(string $filename): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename(trim($filename))) ?: 'informe-medico.pdf';

        if (! str_ends_with(strtolower($sanitized), '.pdf')) {
            $sanitized .= '.pdf';
        }

        return $sanitized;
    }
}
