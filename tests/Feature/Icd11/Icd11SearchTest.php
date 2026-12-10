<?php

use App\Enums\ModuleType;
use App\Models\Icd11Code;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function createIcd11TestUserWithRole(string $roleSlug): User
{
    $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $role->id,
    ]);

    $user->roles()->sync([$role->id]);

    return $user->fresh();
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Cache::flush();

    if (Icd11Code::query()->count() === 0) {
        /** @var list<array<string, mixed>> $entries */
        $entries = require database_path('seeders/data/icd11_es.php');
        foreach ($entries as $entry) {
            Icd11Code::query()->updateOrCreate(
                ['code' => $entry['code']],
                [
                    'title' => $entry['title'],
                    'chapter_code' => $entry['chapter_code'],
                    'chapter_title' => Icd11Code::CHAPTERS[$entry['chapter_code']] ?? 'Capítulo '.$entry['chapter_code'],
                    'definition' => $entry['definition'] ?? null,
                    'inclusions' => $entry['inclusions'] ?? [],
                    'exclusions' => $entry['exclusions'] ?? [],
                    'is_leaf' => true,
                    'is_frequent' => (bool) ($entry['is_frequent'] ?? false),
                    'source' => 'curated',
                ]
            );
        }
    }
});

it('registers the icd11 module as busqueda and enforces role-based access', function () {
    $module = Module::query()->where('name', 'icd11')->first();

    expect($module)->not->toBeNull()
        ->and($module->type)->toBe(ModuleType::Search)
        ->and($module->display_name)->toBe('Catálogo CIE-11');

    // Guest redirected to login
    $this->get('/icd11')->assertRedirect('/login');

    // Patient denied (403)
    $patient = createIcd11TestUserWithRole('paciente');
    $this->actingAs($patient)
        ->get('/icd11')
        ->assertForbidden();

    // Doctor granted (200)
    $doctor = createIcd11TestUserWithRole('doctor');
    $this->actingAs($doctor)
        ->get('/icd11')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('icd11/Index')
            ->where('status.active_source', 'local')
            ->where('canImport', false)
            ->has('chapters', 26)
            ->has('results.items')
        );

    // Superuser granted with import capability
    $superuser = createIcd11TestUserWithRole('superusuario');
    $this->actingAs($superuser)
        ->get('/icd11')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('icd11/Index')
            ->where('canImport', true)
        );
});

it('searches local icd11 catalog by code, spanish term, chapter, frequent flag, and suggest endpoint', function () {
    config()->set('services.icd11.driver', 'local');

    $doctor = createIcd11TestUserWithRole('doctor');

    // Exact code search
    $this->actingAs($doctor)
        ->get('/icd11?search=BA00')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('results.source', 'local')
            ->where('results.items.0.code', 'BA00')
        );

    // Chapter filter (Chapter 11 circulatory)
    $this->actingAs($doctor)
        ->get('/icd11?chapter=11&frequent=1')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('results.items.0.chapter_code', '11')
            ->where('results.items.0.is_frequent', true)
        );

    // Suggest JSON endpoint used by HCE Icd11Combobox
    $this->actingAs($doctor)
        ->getJson('/icd11/suggest?q=hipertensi')
        ->assertSuccessful()
        ->assertJsonPath('source', 'local')
        ->assertJsonPath('items.0.code', 'BA00');

    // Code detail endpoint
    $this->actingAs($doctor)
        ->getJson('/icd11/BA00')
        ->assertSuccessful()
        ->assertJsonPath('data.code', 'BA00');
});

it('queries WHO Docker container when driver is docker', function () {
    $doctor = createIcd11TestUserWithRole('doctor');

    config()->set('services.icd11.driver', 'docker');
    config()->set('services.icd11.docker_url', 'http://icd11-api');
    config()->set('services.icd11.release', '2025-01');

    Http::fake([
        'http://icd11-api/icd/release/11/2025-01/mms/search*' => Http::response([
            'destinationEntities' => [
                [
                    'theCode' => 'BA00',
                    'title' => "<em class='found'>Hipertensión</em> esencial",
                    'chapter' => '11',
                    'id' => 'http://id.who.int/icd/release/11/2025-01/mms/761944693',
                    'isLeaf' => true,
                ],
            ],
        ], 200),
        'http://icd11-api/icd/release/11/2025-01/mms' => Http::response(['title' => 'ICD-11 MMS'], 200),
    ]);

    $this->actingAs($doctor)
        ->getJson('/icd11/suggest?q=hipertension')
        ->assertSuccessful()
        ->assertJsonPath('source', 'docker')
        ->assertJsonPath('items.0.code', 'BA00')
        ->assertJsonPath('items.0.title', 'Hipertensión esencial');
});

it('queries WHO Cloud OAuth2 API when driver is cloud', function () {
    $doctor = createIcd11TestUserWithRole('doctor');

    config()->set('services.icd11.driver', 'cloud');
    config()->set('services.icd11.cloud_url', 'https://id.who.int');
    config()->set('services.icd11.token_url', 'https://icdaccessmanagement.who.int/connect/token');
    config()->set('services.icd11.client_id', 'demo-client');
    config()->set('services.icd11.client_secret', 'demo-secret');

    Http::fake([
        'https://icdaccessmanagement.who.int/connect/token' => Http::response([
            'access_token' => 'who-test-token-123',
            'expires_in' => 3600,
        ], 200),
        'https://id.who.int/icd/release/11/2025-01/mms/search*' => Http::response([
            'destinationEntities' => [
                [
                    'theCode' => '5A11',
                    'title' => 'Diabetes mellitus tipo 2',
                    'chapter' => '05',
                    'isLeaf' => true,
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($doctor)
        ->getJson('/icd11/suggest?q=diabetes')
        ->assertSuccessful()
        ->assertJsonPath('source', 'cloud')
        ->assertJsonPath('items.0.code', '5A11');
});

it('falls back gracefully to local PostgreSQL when remote WHO API fails', function () {
    $doctor = createIcd11TestUserWithRole('doctor');

    config()->set('services.icd11.driver', 'docker');
    config()->set('services.icd11.docker_url', 'http://icd11-api');
    config()->set('services.icd11.client_id', '');
    config()->set('services.icd11.client_secret', '');

    Http::fake([
        'http://icd11-api/*' => Http::response([], 503),
    ]);

    $this->actingAs($doctor)
        ->get('/icd11?search=BA00')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('results.source', 'local')
            ->where('results.fallback_used', true)
            ->where('results.items.0.code', 'BA00')
        );
});

it('imports official WHO MMS TSV files via web endpoint and Artisan command', function () {
    $tsvContent = implode("\n", [
        "Foundation URI\tLinearization (release) URI\tCode\tBlockId\tTitle\tClassKind\tDepthInKind\tIsResidual\tChapterNo\tBrowserLink\tiNo\tisLeaf",
        "\thttp://id.who.int/icd/release/11/2025-01/mms/1\t\tBlockL1-1A0\tEnfermedades infecciosas\tblock\t1\tfalse\t01\t\t1\tfalse",
        "http://id.who.int/icd/entity/901\thttp://id.who.int/icd/release/11/2025-01/mms/901\tZZ91\t\t- - - Diagnóstico de prueba OMS importado\tcategory\t2\tfalse\t25\t\t2\ttrue",
        "http://id.who.int/icd/entity/902\thttp://id.who.int/icd/release/11/2025-01/mms/902\tZZ92.1\t\t- - Diagnóstico secundario OMS\tcategory\t3\tfalse\t5\t\t3\ttrue",
    ]);

    // Doctor cannot import official catalog
    $doctor = createIcd11TestUserWithRole('doctor');
    $doctorFile = UploadedFile::fake()->createWithContent('SimpleTabulation-ICD-11-MMS-es.txt', $tsvContent);

    $this->actingAs($doctor)
        ->post('/icd11/import', ['catalog_file' => $doctorFile])
        ->assertForbidden();

    // Superuser imports official WHO TSV via HTTP endpoint
    $superuser = createIcd11TestUserWithRole('superusuario');
    $adminFile = UploadedFile::fake()->createWithContent('SimpleTabulation-ICD-11-MMS-es.txt', $tsvContent);

    $this->actingAs($superuser)
        ->post('/icd11/import', ['catalog_file' => $adminFile])
        ->assertRedirect(route('icd11.index'))
        ->assertSessionHas('success');

    $imported = Icd11Code::query()->where('code', 'ZZ91')->first();
    expect($imported)->not->toBeNull()
        ->and($imported->title)->toBe('Diagnóstico de prueba OMS importado')
        ->and($imported->chapter_code)->toBe('25')
        ->and($imported->source)->toBe('who_tsv');

    $imported2 = Icd11Code::query()->where('code', 'ZZ92.1')->first();
    expect($imported2)->not->toBeNull()
        ->and($imported2->chapter_code)->toBe('05');

    // Artisan CLI command import
    $tempFile = tempnam(sys_get_temp_dir(), 'icd11_');
    file_put_contents($tempFile, "Code\tTitle\tChapterNo\nZZ99\t- Diagnóstico CLI OMS\t11\n");

    try {
        $this->artisan('icd11:import', ['file' => $tempFile])
            ->assertSuccessful();

        expect(Icd11Code::query()->where('code', 'ZZ99')->value('title'))
            ->toBe('Diagnóstico CLI OMS');
    } finally {
        @unlink($tempFile);
    }
});
