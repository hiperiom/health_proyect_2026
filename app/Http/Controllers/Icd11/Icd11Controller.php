<?php

namespace App\Http\Controllers\Icd11;

use App\Contracts\Icd11SearchServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Icd11\ImportIcd11Request;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class Icd11Controller extends Controller
{
    public function __construct(
        private readonly Icd11SearchServiceInterface $icd11Service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewIcd11');

        $search = trim((string) $request->string('search'));
        $chapter = trim((string) $request->string('chapter'));
        $frequent = $request->boolean('frequent');
        $selectedCode = trim((string) $request->string('code'));

        $results = $this->icd11Service->search($search, [
            'chapter' => $chapter !== '' ? $chapter : null,
            'frequent' => $frequent,
            'limit' => 50,
        ]);

        $selected = $selectedCode !== ''
            ? $this->icd11Service->getDetail($selectedCode)
            : ($results['items'][0] ?? null);

        $user = $request->user();
        $activeRoleSlug = $user ? ($user->activeRole ?? $user->primaryRole())?->slug : null;

        return Inertia::render('icd11/Index', [
            'status' => $this->icd11Service->getStatus(),
            'chapters' => $this->icd11Service->getChapters(),
            'results' => $results,
            'selected' => $selected,
            'filters' => [
                'search' => $search,
                'chapter' => $chapter,
                'frequent' => $frequent,
                'code' => $selectedCode,
            ],
            'canImport' => in_array($activeRoleSlug, [Role::SUPERUSER_SLUG, 'administrador'], true),
        ]);
    }

    public function suggest(Request $request): JsonResponse
    {
        Gate::authorize('useIcd11Suggest');

        $query = trim((string) $request->string('q'));
        $limit = max(1, min(25, $request->integer('limit', 12)));

        return response()->json(
            $this->icd11Service->suggest($query, $limit)
        );
    }

    public function show(string $code): JsonResponse
    {
        Gate::authorize('viewIcd11');

        $detail = $this->icd11Service->getDetail($code);

        if ($detail === null) {
            return response()->json([
                'message' => 'Código CIE-11 no encontrado en el catálogo.',
            ], 404);
        }

        return response()->json(['data' => $detail]);
    }

    public function import(ImportIcd11Request $request): RedirectResponse
    {
        $uploaded = $request->file('catalog_file');

        if ($uploaded === null || ! $uploaded->getRealPath()) {
            return back()->with('error', 'No se pudo procesar el archivo seleccionado.');
        }

        try {
            $summary = $this->icd11Service->importFromFile($uploaded->getRealPath());
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return to_route('icd11.index')->with(
            'success',
            sprintf(
                'Importación completada: %d códigos CIE-11 procesados (%d omitidos). Catálogo local: %d códigos.',
                $summary['imported'],
                $summary['skipped'],
                $summary['total'],
            )
        );
    }
}
