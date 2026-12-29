<?php

namespace App\Services\Ocr;

use App\Contracts\OcrDocumentServiceInterface;
use App\Enums\OcrPreset;
use App\Services\Ocr\Parsers\MedicalOrderParser;
use App\Services\Ocr\Parsers\VenezuelanIdCardParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Imagick;
use RuntimeException;
use Spatie\PdfToImage\Enums\OutputFormat;
use Spatie\PdfToImage\Pdf;
use thiagoalessio\TesseractOCR\TesseractOCR;
use thiagoalessio\TesseractOCR\UnsuccessfulCommandException;

class TesseractOcrDocumentService implements OcrDocumentServiceInterface
{
    public const MAX_PDF_PAGES = 5;

    public function __construct(
        private readonly VenezuelanIdCardParser $venezuelanIdCardParser,
        private readonly MedicalOrderParser $medicalOrderParser,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function extractText(UploadedFile $file): string
    {
        return $this->scanDocument($file, OcrPreset::General)['texto'];
    }

    /**
     * {@inheritDoc}
     */
    public function scanDocument(UploadedFile $file, OcrPreset $preset = OcrPreset::General): array
    {
        $this->configureImagickLimits();

        $tempDirectory = storage_path('app/temp_ocr');

        if (! is_dir($tempDirectory) && ! mkdir($tempDirectory, 0755, true) && ! is_dir($tempDirectory)) {
            throw new RuntimeException('No se pudo crear el directorio temporal para OCR.');
        }

        $uuid = Str::uuid()->toString();
        $extension = $this->resolveSafeExtension($file);
        $tempFilename = "{$uuid}.{$extension}";
        $tempFilePath = $tempDirectory.DIRECTORY_SEPARATOR.$tempFilename;

        $sourcePath = $file->getRealPath();
        $copied = (is_string($sourcePath) && $sourcePath !== '' && is_file($sourcePath))
            ? copy($sourcePath, $tempFilePath)
            : file_put_contents($tempFilePath, $file->getContent()) !== false;

        if (! $copied) {
            throw new RuntimeException('No se pudo almacenar el archivo temporal para OCR.');
        }

        /** @var list<string> $temporaryFiles */
        $temporaryFiles = [$tempFilePath];

        try {
            $imagePaths = $this->resolveImagePaths($file, $extension, $tempFilePath, $tempDirectory, $uuid, $temporaryFiles);

            if ($preset === OcrPreset::VenezuelanIdCard) {
                return $this->scanVenezuelanIdCard($imagePaths, $tempDirectory, $uuid, $temporaryFiles);
            }

            if ($preset === OcrPreset::MedicalOrder) {
                return $this->scanMedicalOrder($imagePaths, $tempDirectory, $uuid, $temporaryFiles);
            }

            $pageTexts = [];

            foreach ($imagePaths as $imagePath) {
                $cleaned = $this->normalizeExtractedText($this->runTesseract($imagePath));

                if ($cleaned !== '') {
                    $pageTexts[] = $cleaned;
                }
            }

            return [
                'preset' => $preset->value,
                'texto' => implode("\n\n", $pageTexts),
                'datos_estructurados' => null,
            ];
        } finally {
            foreach (array_unique($temporaryFiles) as $temporaryFile) {
                if (is_file($temporaryFile)) {
                    @unlink($temporaryFile);
                }
            }
        }
    }

    /**
     * Resolve one or more raster image paths from an uploaded image or multi-page PDF.
     *
     * @param  list<string>  $temporaryFiles
     * @return list<string>
     */
    private function resolveImagePaths(
        UploadedFile $file,
        string $extension,
        string $tempFilePath,
        string $tempDirectory,
        string $uuid,
        array &$temporaryFiles,
    ): array {
        if ($extension === 'pdf' || $file->getClientMimeType() === 'application/pdf') {
            $pdf = (new Pdf($tempFilePath))
                ->resolution(200)
                ->format(OutputFormat::Png);

            $totalPages = $pdf->pageCount();
            if ($totalPages <= 0) {
                return [];
            }

            $pagesToProcess = min($totalPages, self::MAX_PDF_PAGES);
            $pdf->selectPages(...range(1, $pagesToProcess));
            $pageImagePaths = array_values($pdf->save($tempDirectory, "{$uuid}_page_"));

            foreach ($pageImagePaths as $pageImagePath) {
                $temporaryFiles[] = $pageImagePath;
            }

            return $pageImagePaths;
        }

        return [$tempFilePath];
    }

    /**
     * Run specialized Imagick preprocessing + Tesseract PSM 6 + Regex extraction for Venezuelan ID cards.
     *
     * @param  list<string>  $imagePaths
     * @param  list<string>  $temporaryFiles
     * @return array{preset: string, texto: string, datos_estructurados: array<string, string|null>}
     */
    private function scanVenezuelanIdCard(
        array $imagePaths,
        string $tempDirectory,
        string $uuid,
        array &$temporaryFiles,
    ): array {
        $combinedStructured = [
            'nacionalidad' => null,
            'cedula' => null,
            'cedula_formateada' => null,
            'apellidos' => null,
            'nombres' => null,
            'fecha_nacimiento' => null,
            'estado_civil' => null,
        ];
        $allTexts = [];

        foreach ($imagePaths as $index => $imagePath) {
            // Pass 1: crop right-side portrait/signature noise and isolate red channel to suppress golden crest
            $croppedPath = $tempDirectory.DIRECTORY_SEPARATOR."{$uuid}_ve_crop_{$index}.png";
            $passText = $this->runIdCardPass($imagePath, $croppedPath, true, $temporaryFiles);

            if ($passText !== '') {
                $allTexts[] = $passText;
            }

            $parsed = $this->venezuelanIdCardParser->parse($passText);
            $combinedStructured = $this->mergeMissingFields($combinedStructured, $parsed);

            // Pass 2 fallback: full-width enhanced grayscale if any field was clipped due to framing margins
            if ($this->hasMissingCoreIdField($combinedStructured)) {
                $fullPath = $tempDirectory.DIRECTORY_SEPARATOR."{$uuid}_ve_full_{$index}.png";
                $fullText = $this->runIdCardPass($imagePath, $fullPath, false, $temporaryFiles);

                if ($fullText !== '') {
                    $allTexts[] = $fullText;
                }

                $fullParsed = $this->venezuelanIdCardParser->parse($fullText);
                $combinedStructured = $this->mergeMissingFields($combinedStructured, $fullParsed);
            }
        }

        $formattedSummary = $this->venezuelanIdCardParser->formatSummary($combinedStructured);
        $rawJoined = trim(implode("\n\n", $allTexts));

        return [
            'preset' => OcrPreset::VenezuelanIdCard->value,
            'texto' => $formattedSummary !== '' ? $formattedSummary : $rawJoined,
            'datos_estructurados' => $combinedStructured,
        ];
    }

    /**
     * Run contrast enhancement + PSM 6 + clinical identifier parsing for medical orders/reports.
     *
     * @param  list<string>  $imagePaths
     * @param  list<string>  $temporaryFiles
     * @return array{preset: string, texto: string, datos_estructurados: array<string, list<string>>}
     */
    private function scanMedicalOrder(
        array $imagePaths,
        string $tempDirectory,
        string $uuid,
        array &$temporaryFiles,
    ): array {
        $texts = [];

        foreach ($imagePaths as $index => $imagePath) {
            $enhancedPath = $tempDirectory.DIRECTORY_SEPARATOR."{$uuid}_med_{$index}.png";
            $processedPath = $this->preprocessForMedicalOrder($imagePath, $enhancedPath, $temporaryFiles);
            $cleaned = $this->normalizeExtractedText($this->runTesseract($processedPath, 6));

            if ($cleaned !== '') {
                $texts[] = $cleaned;
            }
        }

        $joinedText = implode("\n\n", $texts);

        return [
            'preset' => OcrPreset::MedicalOrder->value,
            'texto' => $joinedText,
            'datos_estructurados' => $this->medicalOrderParser->parse($joinedText),
        ];
    }

    /**
     * Preprocess a Venezuelan ID card image via Imagick and run Tesseract OCR with PSM 6.
     *
     * @param  list<string>  $temporaryFiles
     */
    private function runIdCardPass(
        string $sourceImagePath,
        string $outputPath,
        bool $cropRightNoise,
        array &$temporaryFiles,
    ): string {
        if (! class_exists(Imagick::class)) {
            return $this->runTesseractSafe($sourceImagePath, 6);
        }

        try {
            $imagick = new Imagick($sourceImagePath);
            $imagick->autoOrient();

            if ($cropRightNoise) {
                $width = $imagick->getImageWidth();
                $height = $imagick->getImageHeight();

                if ($width > 400 && $height > 200) {
                    $imagick->cropImage((int) round($width * 0.68), $height, 0, 0);
                    $imagick->setImagePage(0, 0, 0, 0);
                }
            }

            $currentWidth = $imagick->getImageWidth();

            if ($currentWidth > 0 && $currentWidth < 600) {
                $imagick->resizeImage($currentWidth * 4, 0, Imagick::FILTER_CUBIC, 1.0);
            }

            // Red channel suppresses the yellow/golden Venezuelan coat-of-arms watermark behind DOB & civil status
            $imagick->separateImageChannel(Imagick::CHANNEL_RED);
            $imagick->normalizeImage();
            $imagick->setImageFormat('png');
            $imagick->writeImage($outputPath);
            $imagick->clear();
            $imagick->destroy();

            $temporaryFiles[] = $outputPath;

            return $this->runTesseractSafe($outputPath, 6);
        } catch (\Throwable) {
            return $this->runTesseractSafe($sourceImagePath, 6);
        }
    }

    /**
     * Preprocess a scanned medical order/report to boost legibility on low-contrast paper.
     *
     * @param  list<string>  $temporaryFiles
     */
    private function preprocessForMedicalOrder(
        string $sourceImagePath,
        string $outputPath,
        array &$temporaryFiles,
    ): string {
        if (! class_exists(Imagick::class)) {
            return $sourceImagePath;
        }

        try {
            $imagick = new Imagick($sourceImagePath);
            $imagick->autoOrient();
            $imagick->transformImageColorspace(Imagick::COLORSPACE_GRAY);
            $imagick->normalizeImage();
            $imagick->contrastImage(true);
            $imagick->setImageFormat('png');
            $imagick->writeImage($outputPath);
            $imagick->clear();
            $imagick->destroy();

            $temporaryFiles[] = $outputPath;

            return $outputPath;
        } catch (\Throwable) {
            return $sourceImagePath;
        }
    }

    /**
     * @param  array<string, string|null>  $base
     * @param  array<string, string|null>  $candidate
     * @return array<string, string|null>
     */
    private function mergeMissingFields(array $base, array $candidate): array
    {
        foreach ($base as $key => $value) {
            if ($value === null && isset($candidate[$key]) && $candidate[$key] !== null) {
                $base[$key] = $candidate[$key];
            }
        }

        return $base;
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    private function hasMissingCoreIdField(array $fields): bool
    {
        foreach (['cedula', 'apellidos', 'nombres', 'fecha_nacimiento', 'estado_civil'] as $requiredKey) {
            if (($fields[$requiredKey] ?? null) === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Execute Tesseract OCR configured for Spanish language recognition.
     */
    protected function runTesseract(string $imagePath, ?int $psm = null): string
    {
        $ocr = new TesseractOCR($imagePath);
        $ocr->lang('spa');

        if ($psm !== null) {
            $ocr->psm($psm);
        }

        return (string) $ocr->run();
    }

    /**
     * Run Tesseract for multi-pass ID extraction without failing the full pipeline when a pass yields empty output.
     */
    private function runTesseractSafe(string $imagePath, ?int $psm = null): string
    {
        try {
            return $this->normalizeExtractedText($this->runTesseract($imagePath, $psm));
        } catch (UnsuccessfulCommandException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'did not produce any output')) {
                return '';
            }

            throw $exception;
        }
    }

    /**
     * Normalize line endings, remove redundant spaces and collapse unnecessary line breaks.
     */
    private function normalizeExtractedText(string $rawText): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawText);
        $lines = explode("\n", $normalized);
        $cleanedLines = [];

        foreach ($lines as $line) {
            $compactLine = preg_replace('/[ \t]+/u', ' ', trim($line)) ?? '';
            $cleanedLines[] = $compactLine;
        }

        $joined = implode("\n", $cleanedLines);
        $collapsedParagraphs = preg_replace("/\n{3,}/", "\n\n", $joined) ?? $joined;

        return trim($collapsedParagraphs);
    }

    private function resolveSafeExtension(UploadedFile $file): string
    {
        return match (strtolower((string) $file->getMimeType())) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/jpeg', 'image/jpg' => 'jpg',
            default => 'bin',
        };
    }

    private function configureImagickLimits(): void
    {
        if (! class_exists(Imagick::class)) {
            return;
        }

        @Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 128 * 1024 * 1024);
        @Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 256 * 1024 * 1024);
        @Imagick::setResourceLimit(Imagick::RESOURCETYPE_TIME, 15);
    }
}
