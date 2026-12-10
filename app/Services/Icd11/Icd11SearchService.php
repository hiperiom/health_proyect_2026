<?php

namespace App\Services\Icd11;

use App\Contracts\Icd11SearchServiceInterface;
use App\Models\Icd11Code;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class Icd11SearchService implements Icd11SearchServiceInterface
{
    private const SOURCE_LABELS = [
        'docker' => 'OMS Docker Local',
        'cloud' => 'OMS API Cloud',
        'local' => 'Catálogo Local',
    ];

    /**
     * {@inheritDoc}
     */
    public function getStatus(): array
    {
        $driver = $this->configuredDriver();
        $dockerConfigured = $this->dockerUrl() !== '';
        $cloudConfigured = $this->cloudClientId() !== '' && $this->cloudClientSecret() !== '';
        $dockerReachable = in_array($driver, ['auto', 'docker'], true) && $dockerConfigured
            ? $this->isDockerReachable()
            : false;

        $activeSource = $this->resolveActiveSource($driver, $dockerReachable, $cloudConfigured);

        return [
            'driver' => $driver,
            'active_source' => $activeSource,
            'active_source_label' => self::SOURCE_LABELS[$activeSource] ?? 'Catálogo Local',
            'release' => $this->release(),
            'language' => $this->language(),
            'local_count' => Icd11Code::query()->count(),
            'frequent_count' => Icd11Code::query()->where('is_frequent', true)->count(),
            'docker_configured' => $dockerConfigured,
            'docker_reachable' => $dockerReachable,
            'cloud_configured' => $cloudConfigured,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function search(string $query = '', array $filters = []): array
    {
        $trimmed = trim($query);
        $chapter = isset($filters['chapter']) && is_string($filters['chapter']) && $filters['chapter'] !== ''
            ? str_pad(trim($filters['chapter']), 2, '0', STR_PAD_LEFT)
            : null;
        $frequentOnly = (bool) ($filters['frequent'] ?? false);
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 40)));

        $driver = $this->configuredDriver();

        // Browse mode (no query) or frequent-only view always uses local PostgreSQL catalog.
        if ($trimmed === '' || $frequentOnly || $driver === 'local') {
            return $this->searchLocal($trimmed, $chapter, $frequentOnly, $limit, false);
        }

        $attemptedRemote = false;

        // Try Docker WHO ICD-API first when driver is 'docker' or 'auto'.
        if (in_array($driver, ['docker', 'auto'], true) && $this->dockerUrl() !== '') {
            if ($driver === 'docker' || $this->isDockerReachable()) {
                $attemptedRemote = true;
                $remote = $this->searchRemote('docker', $trimmed, $chapter, $limit);

                if ($remote !== null) {
                    return $remote;
                }
            }
        }

        // Try Cloud WHO ICD-API when driver is 'cloud' or 'auto' with OAuth2 credentials.
        if (in_array($driver, ['cloud', 'auto'], true) && $this->cloudClientId() !== '' && $this->cloudClientSecret() !== '') {
            $attemptedRemote = true;
            $remote = $this->searchRemote('cloud', $trimmed, $chapter, $limit);

            if ($remote !== null) {
                return $remote;
            }
        }

        // Transparent fallback to local PostgreSQL catalog.
        return $this->searchLocal($trimmed, $chapter, $frequentOnly, $limit, $attemptedRemote);
    }

    /**
     * {@inheritDoc}
     */
    public function suggest(string $query = '', int $limit = 12): array
    {
        $limit = max(1, min(30, $limit));
        $trimmed = trim($query);

        if ($trimmed === '') {
            $result = $this->searchLocal('', null, true, $limit, false);

            return [
                'source' => $result['source'],
                'source_label' => $result['source_label'],
                'items' => $result['items'],
            ];
        }

        $result = $this->search($trimmed, ['limit' => $limit]);

        return [
            'source' => $result['source'],
            'source_label' => $result['source_label'],
            'items' => $result['items'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getChapters(): array
    {
        /** @var array<string, int> $counts */
        $counts = Icd11Code::query()
            ->select('chapter_code', DB::raw('COUNT(*) as total'))
            ->groupBy('chapter_code')
            ->pluck('total', 'chapter_code')
            ->map(fn (mixed $value): int => (int) $value)
            ->all();

        $chapters = [];
        foreach (Icd11Code::CHAPTERS as $code => $title) {
            $chapters[] = [
                'code' => $code,
                'title' => $title,
                'local_count' => $counts[$code] ?? 0,
            ];
        }

        return $chapters;
    }

    /**
     * {@inheritDoc}
     */
    public function getDetail(string $code): ?array
    {
        $normalized = strtoupper(trim($code));

        if ($normalized === '') {
            return null;
        }

        $local = Icd11Code::query()
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->first();

        if ($local !== null) {
            return $this->serializeModel($local);
        }

        // Attempt lookup via remote engine if configured.
        $driver = $this->configuredDriver();

        if ($driver !== 'local') {
            $search = $this->search($normalized, ['limit' => 5]);

            foreach ($search['items'] as $item) {
                if (strtoupper((string) ($item['code'] ?? '')) === $normalized) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function importFromFile(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new RuntimeException('El archivo CIE-11 especificado no existe o no se puede leer.');
        }

        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir el archivo CIE-11 para lectura.');
        }

        try {
            $firstLine = fgets($handle);

            if ($firstLine === false) {
                throw new RuntimeException('El archivo CIE-11 está vacío.');
            }

            // Strip UTF-8 BOM if present.
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
            $delimiter = $this->detectDelimiter($firstLine);

            $headers = str_getcsv($firstLine, $delimiter, '"', '\\');
            $headerMap = $this->mapImportHeaders($headers);

            if ($headerMap['code'] === null || $headerMap['title'] === null) {
                throw new RuntimeException(
                    'El archivo no contiene las columnas obligatorias "Code" y "Title" del formato oficial OMS CIE-11 MMS (TSV/CSV).'
                );
            }

            $imported = 0;
            $skipped = 0;
            $batch = [];
            $now = now();

            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $rawCode = trim((string) ($row[$headerMap['code']] ?? ''));
                $rawTitle = trim((string) ($row[$headerMap['title']] ?? ''));

                if ($rawCode === '' || $rawTitle === '') {
                    $skipped++;

                    continue;
                }

                // Strip WHO hierarchy leading dashes (e.g. "- - - Hipertensión esencial").
                $cleanTitle = trim((string) preg_replace('/^(?:-\s*)+/', '', $rawTitle));

                if ($cleanTitle === '') {
                    $skipped++;

                    continue;
                }

                $rawChapter = $headerMap['chapter'] !== null
                    ? trim((string) ($row[$headerMap['chapter']] ?? ''))
                    : '';
                $chapterCode = $this->normalizeChapterCode($rawChapter);
                $chapterTitle = Icd11Code::CHAPTERS[$chapterCode] ?? 'Capítulo '.$chapterCode;

                $isLeafRaw = $headerMap['is_leaf'] !== null
                    ? strtolower(trim((string) ($row[$headerMap['is_leaf']] ?? 'true')))
                    : 'true';
                $isLeaf = ! in_array($isLeafRaw, ['false', '0', 'no'], true);

                $linearizationUri = $headerMap['linearization_uri'] !== null
                    ? trim((string) ($row[$headerMap['linearization_uri']] ?? ''))
                    : null;
                $foundationUri = $headerMap['foundation_uri'] !== null
                    ? trim((string) ($row[$headerMap['foundation_uri']] ?? ''))
                    : null;
                $definition = $headerMap['definition'] !== null
                    ? trim((string) ($row[$headerMap['definition']] ?? ''))
                    : null;

                $batch[$rawCode] = [
                    'code' => substr($rawCode, 0, 32),
                    'title' => substr($cleanTitle, 0, 255),
                    'chapter_code' => $chapterCode,
                    'chapter_title' => substr($chapterTitle, 0, 191),
                    'linearization_uri' => $linearizationUri !== '' ? substr((string) $linearizationUri, 0, 255) : null,
                    'foundation_uri' => $foundationUri !== '' ? substr((string) $foundationUri, 0, 255) : null,
                    'definition' => $definition !== '' ? $definition : null,
                    'is_leaf' => $isLeaf,
                    'is_frequent' => false,
                    'source' => 'who_tsv',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($batch) >= 500) {
                    $this->upsertBatch(array_values($batch));
                    $imported += count($batch);
                    $batch = [];
                }
            }

            if ($batch !== []) {
                $this->upsertBatch(array_values($batch));
                $imported += count($batch);
            }

            return [
                'imported' => $imported,
                'skipped' => $skipped,
                'total' => Icd11Code::query()->count(),
            ];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Execute search against local PostgreSQL / SQLite `icd11_codes` table.
     *
     * @return array{
     *     source: string,
     *     source_label: string,
     *     fallback_used: bool,
     *     total: int,
     *     items: list<array<string, mixed>>
     * }
     */
    private function searchLocal(
        string $query,
        ?string $chapter,
        bool $frequentOnly,
        int $limit,
        bool $fallbackUsed,
    ): array {
        $builder = Icd11Code::query();

        if ($chapter !== null) {
            $builder->where('chapter_code', $chapter);
        }

        if ($frequentOnly) {
            $builder->where('is_frequent', true);
        }

        if ($query !== '') {
            $normalized = mb_strtolower($query);
            $like = '%'.$normalized.'%';
            $prefix = $normalized.'%';

            $builder->where(function (Builder $q) use ($like): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(chapter_title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(definition, \'\')) LIKE ?', [$like]);
            });

            $builder->orderByRaw(
                'CASE WHEN LOWER(code) = ? THEN 0 WHEN LOWER(code) LIKE ? THEN 1 WHEN LOWER(title) LIKE ? THEN 2 ELSE 3 END',
                [$normalized, $prefix, $prefix]
            );
        }

        $total = (clone $builder)->count();

        $models = $builder
            ->orderByDesc('is_frequent')
            ->orderBy('code')
            ->limit($limit)
            ->get();

        return [
            'source' => 'local',
            'source_label' => self::SOURCE_LABELS['local'],
            'fallback_used' => $fallbackUsed,
            'total' => $total,
            'items' => $models->map(fn (Icd11Code $item): array => $this->serializeModel($item))->values()->all(),
        ];
    }

    /**
     * Query WHO ICD-11 REST API (local Docker container or Cloud OAuth2) with Redis cache.
     *
     * @return array{
     *     source: string,
     *     source_label: string,
     *     fallback_used: bool,
     *     total: int,
     *     items: list<array<string, mixed>>
     * }|null
     */
    private function searchRemote(string $source, string $query, ?string $chapter, int $limit): ?array
    {
        $cacheKey = sprintf(
            'icd11:search:%s:%s:%s:%s:%d',
            $source,
            $this->release(),
            $this->language(),
            sha1(mb_strtolower($query).'|'.($chapter ?? '')),
            $limit
        );

        /** @var array{source: string, source_label: string, fallback_used: bool, total: int, items: list<array<string, mixed>>}|null $cached */
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $baseUrl = $source === 'docker' ? $this->dockerUrl() : $this->cloudUrl();
        $endpoint = sprintf('%s/icd/release/11/%s/mms/search', $baseUrl, $this->release());

        $headers = [
            'Accept' => 'application/json',
            'API-Version' => 'v2',
            'Accept-Language' => $this->language(),
        ];

        if ($source === 'cloud') {
            $token = $this->fetchCloudToken();

            if ($token === null) {
                return null;
            }

            $headers['Authorization'] = 'Bearer '.$token;
        }

        $params = [
            'q' => $query,
            'flatResults' => 'true',
            'highlightingEnabled' => 'false',
            'useFlexisearch' => 'true',
        ];

        if ($chapter !== null) {
            $params['chapterFilter'] = $chapter;
        }

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($headers)
                ->get($endpoint, $params);

            if (! $response->successful()) {
                return null;
            }

            /** @var array<string, mixed> $payload */
            $payload = $response->json() ?? [];
            $entities = $payload['destinationEntities'] ?? [];

            if (! is_array($entities)) {
                return null;
            }

            $items = $this->normalizeRemoteEntities($entities, $source, $limit);

            $result = [
                'source' => $source,
                'source_label' => self::SOURCE_LABELS[$source] ?? $source,
                'fallback_used' => false,
                'total' => count($items),
                'items' => $items,
            ];

            Cache::put($cacheKey, $result, now()->addHours(12));

            return $result;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Normalize WHO ICD-API `destinationEntities` into MedicalApp's canonical shape
     * and enrich with local definitions/inclusions when available.
     *
     * @param  array<int, mixed>  $entities
     * @return list<array<string, mixed>>
     */
    private function normalizeRemoteEntities(array $entities, string $source, int $limit): array
    {
        $parsed = [];
        $codes = [];

        foreach ($entities as $entity) {
            if (! is_array($entity)) {
                continue;
            }

            $code = trim((string) ($entity['theCode'] ?? ''));
            $title = trim(strip_tags((string) ($entity['title'] ?? '')));

            if ($code === '' || $title === '') {
                continue;
            }

            $chapterCode = $this->normalizeChapterCode((string) ($entity['chapter'] ?? ''));

            $parsed[] = [
                'code' => $code,
                'title' => $title,
                'chapter_code' => $chapterCode,
                'chapter_title' => Icd11Code::CHAPTERS[$chapterCode] ?? 'Capítulo '.$chapterCode,
                'parent_code' => null,
                'linearization_uri' => isset($entity['id']) ? (string) $entity['id'] : null,
                'foundation_uri' => isset($entity['stemId']) ? (string) $entity['stemId'] : null,
                'definition' => null,
                'inclusions' => [],
                'exclusions' => [],
                'is_leaf' => (bool) ($entity['isLeaf'] ?? true),
                'is_frequent' => false,
                'source' => $source,
            ];
            $codes[] = $code;

            if (count($parsed) >= $limit) {
                break;
            }
        }

        if ($codes === []) {
            return [];
        }

        /** @var array<string, Icd11Code> $localMap */
        $localMap = Icd11Code::query()
            ->whereIn('code', $codes)
            ->get()
            ->keyBy('code')
            ->all();

        foreach ($parsed as &$item) {
            $local = $localMap[$item['code']] ?? null;

            if ($local !== null) {
                $item['definition'] = $local->definition;
                $item['inclusions'] = $local->inclusions ?? [];
                $item['exclusions'] = $local->exclusions ?? [];
                $item['is_frequent'] = $local->is_frequent;
            }
        }
        unset($item);

        return $parsed;
    }

    /**
     * Fetch and cache WHO OAuth2 client_credentials bearer token (50 min TTL).
     */
    private function fetchCloudToken(): ?string
    {
        $cacheKey = 'icd11:cloud_token:'.sha1($this->cloudClientId());

        /** @var string|null $cached */
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::timeout($this->timeout())
                ->asForm()
                ->post($this->tokenUrl(), [
                    'client_id' => $this->cloudClientId(),
                    'client_secret' => $this->cloudClientSecret(),
                    'scope' => 'icdapi_access',
                    'grant_type' => 'client_credentials',
                ]);

            if (! $response->successful()) {
                return null;
            }

            $token = $response->json('access_token');
            $expiresIn = max(60, ((int) $response->json('expires_in', 3600)) - 300);

            if (! is_string($token) || $token === '') {
                return null;
            }

            Cache::put($cacheKey, $token, now()->addSeconds($expiresIn));

            return $token;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Check reachability of local WHO Docker container (cached 60 seconds).
     */
    private function isDockerReachable(): bool
    {
        $url = $this->dockerUrl();

        if ($url === '') {
            return false;
        }

        $cacheKey = 'icd11:docker_health:'.sha1($url.'|'.$this->release());

        return (bool) Cache::remember($cacheKey, now()->addSeconds(60), function () use ($url): bool {
            try {
                $response = Http::timeout(min(2, $this->timeout()))
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'API-Version' => 'v2',
                        'Accept-Language' => $this->language(),
                    ])
                    ->get(sprintf('%s/icd/release/11/%s/mms', $url, $this->release()));

                return $response->successful();
            } catch (Throwable) {
                return false;
            }
        });
    }

    /**
     * Upsert imported rows preserving curated definitions/frequent flags if omitted in TSV.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function upsertBatch(array $rows): void
    {
        Icd11Code::query()->upsert(
            $rows,
            ['code'],
            ['title', 'chapter_code', 'chapter_title', 'linearization_uri', 'foundation_uri', 'is_leaf', 'source', 'updated_at']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeModel(Icd11Code $model): array
    {
        return [
            'id' => $model->id,
            'code' => $model->code,
            'title' => $model->title,
            'chapter_code' => $model->chapter_code,
            'chapter_title' => $model->chapter_title,
            'parent_code' => $model->parent_code,
            'linearization_uri' => $model->linearization_uri,
            'foundation_uri' => $model->foundation_uri,
            'definition' => $model->definition,
            'inclusions' => $model->inclusions ?? [],
            'exclusions' => $model->exclusions ?? [],
            'is_leaf' => $model->is_leaf,
            'is_frequent' => $model->is_frequent,
            'source' => $model->source,
        ];
    }

    private function resolveActiveSource(string $driver, bool $dockerReachable, bool $cloudConfigured): string
    {
        if ($driver === 'local') {
            return 'local';
        }

        if ($driver === 'docker') {
            return $dockerReachable ? 'docker' : 'local';
        }

        if ($driver === 'cloud') {
            return $cloudConfigured ? 'cloud' : 'local';
        }

        if ($dockerReachable) {
            return 'docker';
        }

        if ($cloudConfigured) {
            return 'cloud';
        }

        return 'local';
    }

    private function detectDelimiter(string $line): string
    {
        $counts = [
            "\t" => substr_count($line, "\t"),
            ',' => substr_count($line, ','),
            ';' => substr_count($line, ';'),
        ];

        arsort($counts);
        $top = (string) array_key_first($counts);

        return $counts[$top] > 0 ? $top : "\t";
    }

    /**
     * Map WHO MMS TSV/CSV header names case-insensitively.
     *
     * @param  array<int, string|null>  $headers
     * @return array{
     *     code: int|null,
     *     title: int|null,
     *     chapter: int|null,
     *     linearization_uri: int|null,
     *     foundation_uri: int|null,
     *     is_leaf: int|null,
     *     definition: int|null
     * }
     */
    private function mapImportHeaders(array $headers): array
    {
        $map = [
            'code' => null,
            'title' => null,
            'chapter' => null,
            'linearization_uri' => null,
            'foundation_uri' => null,
            'is_leaf' => null,
            'definition' => null,
        ];

        foreach ($headers as $index => $header) {
            $normalized = strtolower(trim((string) $header));

            if (in_array($normalized, ['code', 'codigo', 'código', 'thecode'], true)) {
                $map['code'] = $index;
            } elseif (in_array($normalized, ['title', 'titulo', 'título', 'name', 'nombre'], true)) {
                $map['title'] = $index;
            } elseif (in_array($normalized, ['chapterno', 'chapter', 'chapter_code', 'capitulo', 'capítulo'], true)) {
                $map['chapter'] = $index;
            } elseif (str_contains($normalized, 'linearization')) {
                $map['linearization_uri'] = $index;
            } elseif (str_contains($normalized, 'foundation')) {
                $map['foundation_uri'] = $index;
            } elseif (in_array($normalized, ['isleaf', 'is_leaf'], true)) {
                $map['is_leaf'] = $index;
            } elseif (in_array($normalized, ['definition', 'definicion', 'definición'], true)) {
                $map['definition'] = $index;
            }
        }

        return $map;
    }

    private function normalizeChapterCode(string $raw): string
    {
        $clean = strtoupper(trim($raw));

        if ($clean === '') {
            return '21';
        }

        if (ctype_digit($clean)) {
            $padded = str_pad($clean, 2, '0', STR_PAD_LEFT);

            if (isset(Icd11Code::CHAPTERS[$padded])) {
                return $padded;
            }
        }

        return isset(Icd11Code::CHAPTERS[$clean]) ? $clean : '21';
    }

    private function configuredDriver(): string
    {
        $driver = strtolower((string) config('services.icd11.driver', 'auto'));

        return in_array($driver, ['auto', 'docker', 'cloud', 'local'], true) ? $driver : 'auto';
    }

    private function dockerUrl(): string
    {
        return rtrim((string) config('services.icd11.docker_url', ''), '/');
    }

    private function cloudUrl(): string
    {
        return rtrim((string) config('services.icd11.cloud_url', 'https://id.who.int'), '/');
    }

    private function tokenUrl(): string
    {
        return (string) config('services.icd11.token_url', 'https://icdaccessmanagement.who.int/connect/token');
    }

    private function cloudClientId(): string
    {
        return trim((string) config('services.icd11.client_id', ''));
    }

    private function cloudClientSecret(): string
    {
        return trim((string) config('services.icd11.client_secret', ''));
    }

    private function release(): string
    {
        return trim((string) config('services.icd11.release', '2025-01')) ?: '2025-01';
    }

    private function language(): string
    {
        return trim((string) config('services.icd11.language', 'es')) ?: 'es';
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.icd11.timeout', 3));
    }
}
