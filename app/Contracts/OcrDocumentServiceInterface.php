<?php

namespace App\Contracts;

use App\Enums\OcrPreset;
use Illuminate\Http\UploadedFile;

interface OcrDocumentServiceInterface
{
    /**
     * Extract clean Spanish text from an uploaded image or PDF document.
     */
    public function extractText(UploadedFile $file): string;

    /**
     * Process an uploaded image or PDF document using a predefined OCR preset
     * and return both the cleaned raw text and optional structured fields.
     *
     * @return array{
     *     preset: string,
     *     texto: string,
     *     datos_estructurados: array<string, mixed>|null
     * }
     */
    public function scanDocument(UploadedFile $file, OcrPreset $preset = OcrPreset::General): array;
}
