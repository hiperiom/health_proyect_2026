<?php

namespace App\Http\Controllers\Ocr;

use App\Contracts\OcrDocumentServiceInterface;
use App\Enums\OcrPreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ocr\ScanDocumentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class OcrController extends Controller
{
    public function __construct(
        private readonly OcrDocumentServiceInterface $ocrService,
    ) {}

    /**
     * Render the experimental OCR document scanner page with predefined presets.
     */
    public function index(): Response
    {
        Gate::authorize('viewDocumentScanner');

        return Inertia::render('document_scanner/Index', [
            'presets' => OcrPreset::options(),
        ]);
    }

    /**
     * Process an uploaded image or PDF using Tesseract OCR in Spanish and the selected preset.
     */
    public function escanear(ScanDocumentRequest $request): JsonResponse
    {
        Gate::authorize('viewDocumentScanner');

        /** @var UploadedFile $file */
        $file = $request->file('documento');
        $preset = OcrPreset::tryFrom((string) $request->input('preset', OcrPreset::General->value)) ?? OcrPreset::General;

        try {
            $result = $this->ocrService->scanDocument($file, $preset);

            return response()->json([
                'success' => true,
                'preset' => $result['preset'],
                'texto' => $result['texto'],
                'datos_estructurados' => $result['datos_estructurados'],
            ]);
        } catch (\Throwable $exception) {
            Log::error('Error procesando documento con Tesseract OCR.', [
                'message' => $exception->getMessage(),
                'file_name' => $file->getClientOriginalName(),
                'preset' => $preset->value,
            ]);

            return response()->json([
                'success' => false,
                'preset' => $preset->value,
                'texto' => '',
                'datos_estructurados' => null,
                'message' => 'No se pudo procesar el documento con OCR. Verifica que el archivo sea legible e inténtalo nuevamente.',
            ], 500);
        }
    }
}
