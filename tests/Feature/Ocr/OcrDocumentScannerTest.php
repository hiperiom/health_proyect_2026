<?php

use App\Contracts\OcrDocumentServiceInterface;
use App\Enums\ModuleType;
use App\Enums\OcrPreset;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ocr\Parsers\VenezuelanIdCardParser;
use App\Services\Ocr\TesseractOcrDocumentService;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

it('registers document-scanner module under query type and enforces role permission access with presets', function (): void {
    $this->get('/document-scanner')->assertRedirect('/login');

    $module = Module::query()->where('name', 'document-scanner')->firstOrFail();
    expect($module->display_name)->toBe('Escáner OCR')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'document-scanner.read')->exists())->toBeTrue();

    // Role without document-scanner access is forbidden
    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-ocr'], ['name' => 'Sin Acceso OCR']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/document-scanner')
        ->assertForbidden();

    // Superuser can access Escáner OCR page and receives predefined presets
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/document-scanner')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('document_scanner/Index')
            ->has('presets', 3)
            ->where('presets.0.value', 'general')
            ->where('presets.1.value', 'cedula_ve')
            ->where('presets.2.value', 'orden_medica')
        );
});

it('enforces auth, file type, 10MB and preset validation on POST /api/ocr/escanear', function (): void {
    $this->postJson('/api/ocr/escanear')->assertUnauthorized();

    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    // Missing file
    $this->actingAs($superuser)
        ->postJson('/api/ocr/escanear', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['documento']);

    // Unsupported extension
    $invalidFile = UploadedFile::fake()->create('notas.txt', 10, 'text/plain');
    $this->actingAs($superuser)
        ->postJson('/api/ocr/escanear', ['documento' => $invalidFile])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['documento']);

    // Exceeds 10MB (10240 KB)
    $oversizedFile = UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf');
    $this->actingAs($superuser)
        ->postJson('/api/ocr/escanear', ['documento' => $oversizedFile])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['documento']);

    // Invalid preset
    $validImage = UploadedFile::fake()->image('doc.png', 200, 100);
    $this->actingAs($superuser)
        ->postJson('/api/ocr/escanear', [
            'documento' => $validImage,
            'preset' => 'inexistente',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['preset']);
});

it('returns clean JSON payload on success including structured data for presets', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->mock(OcrDocumentServiceInterface::class, function ($mock): void {
        $mock->shouldReceive('scanDocument')
            ->once()
            ->withArgs(fn ($file, OcrPreset $preset): bool => $preset === OcrPreset::VenezuelanIdCard)
            ->andReturn([
                'preset' => 'cedula_ve',
                'texto' => "Cédula: V-22014778\nApellidos: JIMENEZ DOMINGUEZ",
                'datos_estructurados' => [
                    'nacionalidad' => 'V',
                    'cedula' => '22014778',
                    'cedula_formateada' => 'V-22014778',
                    'apellidos' => 'JIMENEZ DOMINGUEZ',
                    'nombres' => 'RANSES',
                    'fecha_nacimiento' => '06/10/1984',
                    'estado_civil' => 'SOLTERO',
                ],
            ]);
    });

    $image = UploadedFile::fake()->image('cedula.png', 400, 200);

    $this->actingAs($superuser)
        ->postJson('/api/ocr/escanear', [
            'documento' => $image,
            'preset' => 'cedula_ve',
        ])
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'preset' => 'cedula_ve',
            'texto' => "Cédula: V-22014778\nApellidos: JIMENEZ DOMINGUEZ",
            'datos_estructurados' => [
                'nacionalidad' => 'V',
                'cedula' => '22014778',
                'cedula_formateada' => 'V-22014778',
                'apellidos' => 'JIMENEZ DOMINGUEZ',
                'nombres' => 'RANSES',
                'fecha_nacimiento' => '06/10/1984',
                'estado_civil' => 'SOLTERO',
            ],
        ]);
});

it('handles OCR exceptions gracefully with 500 JSON error response', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->mock(OcrDocumentServiceInterface::class, function ($mock): void {
        $mock->shouldReceive('scanDocument')
            ->once()
            ->andThrow(new RuntimeException('Tesseract runtime failure'));
    });

    $failingImage = UploadedFile::fake()->image('danada.jpg', 200, 200);

    $this->actingAs($superuser)
        ->postJson('/api/ocr/escanear', ['documento' => $failingImage])
        ->assertStatus(500)
        ->assertJson([
            'success' => false,
            'preset' => 'general',
            'texto' => '',
            'datos_estructurados' => null,
        ]);
});

it('parses noisy Venezuelan ID card OCR output capturing only V/E ID up to 8 digits, uppercase names, birth date and civil status', function (): void {
    $parser = app(VenezuelanIdCardParser::class);

    $noisyText = <<<'TEXT'
REPUBLICA BOLIVARIANA DE VENEZUELA
CEDULA DE IDENTIDAD
V 22.014.778 204
apetuiDos JIMENEZ DOMINGUEZ Gustavo Vizcaino
nomeres RANSES Director
FIRMA TITULAR
06/10/1984 SOLTERO
F. NACIMIENTO EDO CIVIL
27/01/2023 01/2033
F. EXPEDICION F. VENCIMIENTO
VENEZOLANO
TEXT;

    $parsed = $parser->parse($noisyText);

    expect($parsed)->toBe([
        'nacionalidad' => 'V',
        'cedula' => '22014778',
        'cedula_formateada' => 'V-22014778',
        'apellidos' => 'JIMENEZ DOMINGUEZ',
        'nombres' => 'RANSES',
        'fecha_nacimiento' => '06/10/1984',
        'estado_civil' => 'SOLTERO',
    ]);

    // Supports E prefix and ignores >8 digit numbers
    $foreignerText = <<<'TEXT'
V 123456789
E 81.234.567
APELLIDOS PEREZ GOMEZ
NOMBRES MARIA ELENA
14/05/1990 CASADA
TEXT;

    $parsedForeigner = $parser->parse($foreignerText);

    expect($parsedForeigner)->toBe([
        'nacionalidad' => 'E',
        'cedula' => '81234567',
        'cedula_formateada' => 'E-81234567',
        'apellidos' => 'PEREZ GOMEZ',
        'nombres' => 'MARIA ELENA',
        'fecha_nacimiento' => '14/05/1990',
        'estado_civil' => 'CASADA',
    ]);

    // Supports older 2-digit year format (DD-MM-YY) anchored right above F. NACIMIENTO
    $twoDigitYearText = <<<'TEXT'
REPUBLICA DE VENEZUELA
CEDULA DE IDENTIDAD
V 4.567.890
APELLIDOS RODRIGUEZ PEREZ
NOMBRES CARLOS ALBERTO
20-07-60 CASADO
F. NACIMIENTO EDO CIVIL
15-01-22
F. EXPEDICION
TEXT;

    $parsedTwoDigit = $parser->parse($twoDigitYearText);

    expect($parsedTwoDigit)->toBe([
        'nacionalidad' => 'V',
        'cedula' => '4567890',
        'cedula_formateada' => 'V-4567890',
        'apellidos' => 'RODRIGUEZ PEREZ',
        'nombres' => 'CARLOS ALBERTO',
        'fecha_nacimiento' => '20/07/1960',
        'estado_civil' => 'CASADO',
    ]);

    // Prioritizes date above F. NACIMIENTO even for 2000s 2-digit year (e.g. 05/03/04 -> 2004)
    $youngTwoDigitText = <<<'TEXT'
V 30.111.222
APELLIDOS SILVA TORRES
NOMBRES ANA PAULA
05/03/04 SOLTERA
F. NACIMIENTO EDO. CIVIL
10/06/2023
F. EXPEDICION
TEXT;

    $parsedYoungTwoDigit = $parser->parse($youngTwoDigitText);

    expect($parsedYoungTwoDigit['fecha_nacimiento'])->toBe('05/03/2004')
        ->and($parsedYoungTwoDigit['estado_civil'])->toBe('SOLTERA');
});

it('runs real Tesseract OCR in Spanish and deletes temporary files from storage/app/temp_ocr', function (): void {
    $tempDirectory = storage_path('app/temp_ocr');
    $existingFiles = is_dir($tempDirectory) ? glob($tempDirectory.'/*') ?: [] : [];
    foreach ($existingFiles as $existingFile) {
        if (is_file($existingFile)) {
            @unlink($existingFile);
        }
    }

    $sourcePath = tempnam(sys_get_temp_dir(), 'ocr_test_').'.png';
    $image = imagecreatetruecolor(560, 140);
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    imagefilledrectangle($image, 0, 0, 560, 140, $white);
    imagestring($image, 5, 40, 55, 'CONSULTA MEDICA 2026', $black);
    imagepng($image, $sourcePath);
    imagedestroy($image);

    $uploadedFile = new UploadedFile($sourcePath, 'orden-medica.png', 'image/png', null, true);

    /** @var TesseractOcrDocumentService $service */
    $service = app(TesseractOcrDocumentService::class);
    $extractedText = $service->extractText($uploadedFile);

    expect($extractedText)->toBeString()
        ->and(strtoupper($extractedText))->toContain('CONSULTA');

    $remainingFiles = is_dir($tempDirectory) ? glob($tempDirectory.'/*') ?: [] : [];
    expect($remainingFiles)->toBe([]);
});

it('processes POST /api/ocr/escanear end-to-end through full middleware without mocking and cleans temp_ocr', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $sourcePath = tempnam(sys_get_temp_dir(), 'ocr_http_').'.png';
    $image = imagecreatetruecolor(560, 140);
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    imagefilledrectangle($image, 0, 0, 560, 140, $white);
    imagestring($image, 5, 40, 55, 'CONSULTA MEDICA 2026', $black);
    imagepng($image, $sourcePath);
    imagedestroy($image);

    $uploadedFile = new UploadedFile($sourcePath, 'cedula.png', 'image/png', null, true);

    $response = $this->actingAs($superuser)
        ->post('/api/ocr/escanear', [
            'documento' => $uploadedFile,
            'preset' => 'orden_medica',
        ], ['Accept' => 'application/json']);

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJson([
            'success' => true,
            'preset' => 'orden_medica',
        ]);

    expect(strtoupper((string) $response->json('texto')))->toContain('CONSULTA');

    $tempDirectory = storage_path('app/temp_ocr');
    $remainingFiles = is_dir($tempDirectory) ? glob($tempDirectory.'/*') ?: [] : [];
    expect($remainingFiles)->toBe([]);
});
