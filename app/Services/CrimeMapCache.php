<?php

namespace App\Services;

use App\Models\ImportacaoDadoCriminal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;

class CrimeMapCache
{
    private const string CACHE_PREFIX = 'crime-map:v4:';

    private const string IMPORTS_REQUEST_ATTRIBUTE = 'crime-map.imports';

    private const int SUMMARY_CACHE_SECONDS = 86400;

    private const int VIEWPORT_CACHE_SECONDS = 300;

    /** @param list<CrimeMapDataset> $datasets */
    public function prefetchOverviews(array $datasets): void
    {
        $overviewKeys = [];

        foreach ($datasets as $dataset) {
            $overviewKeys[] = self::CACHE_PREFIX.'overview:'.$dataset->id;
        }

        Cache::memo()->many($overviewKeys);
    }

    /**
     * @param  Closure(): array<string, mixed>  $load
     * @return array<string, mixed>
     */
    public function rememberDataset(CrimeMapDataset $dataset, string $section, Closure $load): array
    {
        $cacheKey = self::CACHE_PREFIX.$section.':'.$dataset->id;
        $revision = $this->revision($dataset);
        $cached = Cache::memo()->get($cacheKey);

        if (is_array($cached) && ($cached['revision'] ?? null) === $revision) {
            return $cached['value'];
        }

        $value = $load();
        Cache::memo()->forever($cacheKey, ['revision' => $revision, 'value' => $value]);

        return $value;
    }

    /**
     * @param  array<string, mixed>  $summaryFilters
     * @param  Closure(): array<string, mixed>  $load
     * @return array<string, mixed>
     */
    public function rememberSummary(CrimeMapDataset $dataset, array $summaryFilters, Closure $load): array
    {
        $cacheVersion = $dataset->supportsCoordinates ? 'v4' : 'v5';
        $filterHash = hash('sha256', json_encode($summaryFilters));
        $cacheKey = 'crime-map:'.$cacheVersion.':summary:'.$this->revision($dataset).':'.$dataset->id.':'.$filterHash;

        return Cache::remember($cacheKey, self::SUMMARY_CACHE_SECONDS, $load);
    }

    /**
     * @param  array<string, mixed>  $summaryFilters
     * @param  array{bounds: list<float>, visible_bounds: list<float>, cell_width: float, cell_height: float}  $viewport
     * @param  Closure(): list<array<string, mixed>>  $load
     * @return list<array<string, mixed>>
     */
    public function rememberViewport(CrimeMapDataset $dataset, array $summaryFilters, array $viewport, Closure $load): array
    {
        $viewportHash = hash('sha256', json_encode([
            $summaryFilters,
            $viewport['bounds'],
            $viewport['cell_width'],
            $viewport['cell_height'],
        ]));
        $cacheKey = self::CACHE_PREFIX.'features:'.$this->revision($dataset).':'.$dataset->id.':'.$viewportHash;

        return Cache::remember($cacheKey, self::VIEWPORT_CACHE_SECONDS, $load);
    }

    public function updatedAt(): ?string
    {
        $importDates = array_column($this->importedFiles(), 'importado_em');

        if ($importDates === []) {
            return null;
        }

        return CarbonImmutable::parse(max($importDates))->toIso8601String();
    }

    private function revision(CrimeMapDataset $dataset): string
    {
        $datasetImports = [];

        foreach ($this->importedFiles() as $importedFile) {
            if ($importedFile->pasta === $dataset->importFolder) {
                $datasetImports[] = $importedFile;
            }
        }

        return hash('sha256', json_encode($datasetImports));
    }

    /**
     * Shares the import snapshot between validation and rendering without retaining it across requests.
     *
     * @return list<object{
     *     id: int,
     *     pasta: string,
     *     sha256: string,
     *     registros: int,
     *     updated_at: ?string,
     *     importado_em: string
     * }>
     */
    private function importedFiles(): array
    {
        $requestAttributes = request()->attributes;

        if ($requestAttributes->has(self::IMPORTS_REQUEST_ATTRIBUTE)) {
            return $requestAttributes->get(self::IMPORTS_REQUEST_ATTRIBUTE);
        }

        $importedFiles = ImportacaoDadoCriminal::query()
            ->toBase()
            ->orderBy('id')
            ->get(['id', 'pasta', 'sha256', 'registros', 'updated_at', 'importado_em'])
            ->all();
        $requestAttributes->set(self::IMPORTS_REQUEST_ATTRIBUTE, $importedFiles);

        return $importedFiles;
    }
}
