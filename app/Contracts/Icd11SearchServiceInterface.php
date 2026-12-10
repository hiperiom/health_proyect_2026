<?php

namespace App\Contracts;

interface Icd11SearchServiceInterface
{
    /**
     * Return active engine diagnostics, driver mode, and local catalog metrics.
     *
     * @return array{
     *     driver: string,
     *     active_source: string,
     *     active_source_label: string,
     *     release: string,
     *     language: string,
     *     local_count: int,
     *     frequent_count: int,
     *     docker_configured: bool,
     *     docker_reachable: bool,
     *     cloud_configured: bool
     * }
     */
    public function getStatus(): array;

    /**
     * Search ICD-11 codes via active remote engine (Docker/Cloud) or local PostgreSQL catalog.
     *
     * @param  array{chapter?: string|null, frequent?: bool, limit?: int}  $filters
     * @return array{
     *     source: string,
     *     source_label: string,
     *     fallback_used: bool,
     *     total: int,
     *     items: list<array<string, mixed>>
     * }
     */
    public function search(string $query = '', array $filters = []): array;

    /**
     * Lightweight autocomplete suggestions for clinical forms (e.g. HCE combobox).
     *
     * @return array{
     *     source: string,
     *     source_label: string,
     *     items: list<array<string, mixed>>
     * }
     */
    public function suggest(string $query = '', int $limit = 12): array;

    /**
     * Return all 26 official WHO ICD-11 chapters with their local record counts.
     *
     * @return list<array{code: string, title: string, local_count: int}>
     */
    public function getChapters(): array;

    /**
     * Retrieve full clinical detail for a specific ICD-11 code.
     *
     * @return array<string, mixed>|null
     */
    public function getDetail(string $code): ?array;

    /**
     * Import an official WHO ICD-11 MMS TSV/CSV linearization file into local storage.
     *
     * @return array{imported: int, skipped: int, total: int}
     */
    public function importFromFile(string $filePath): array;
}
