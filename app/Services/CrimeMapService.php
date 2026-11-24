<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class CrimeMapService
{
    public const array BOUNDS = [-53.2, -25.5, -44.0, -19.5];

    public const string MINIMUM_FILTER_DATE = '2015-01-01';

    private const string VALID_COORDINATES = 'latitude BETWEEN -25.5 AND -19.5 AND longitude BETWEEN -53.2 AND -44.0';

    private const int MAXIMUM_GRID_COLUMNS = 40;

    private const int MAXIMUM_GRID_ROWS = 30;

    private const int GRID_ZOOM_OFFSET = 4;

    public function __construct(
        private CrimeMapStatistics $statistics,
        private CrimeMapCache $cache,
    ) {}

    /** @return list<string> */
    public static function datasetIds(): array
    {
        return CrimeMapDatasetCatalog::ids();
    }

    /** @return array<string, mixed> */
    public function metadata(?string $selected = null): array
    {
        $overview = $this->datasetOverview();
        $defaultDataset = $this->findDefaultDataset($overview);
        $dataset = CrimeMapDatasetCatalog::find($selected ?? $defaultDataset);
        $options = $this->filterOptions($dataset);
        $selectedOverview = collect($overview)->firstWhere('id', $dataset->id);
        $filterRange = $this->filterDateRange($dataset->id);

        return [
            'datasets' => $overview,
            'default_dataset' => $defaultDataset,
            'dataset' => $dataset->id,
            'municipalities' => $options['municipalities'],
            'natures' => $options['natures'],
            'min_date' => $selectedOverview['min_date'],
            'max_date' => $selectedOverview['max_date'],
            'updated_at' => $this->cache->updatedAt(),
            'filter_min_date' => $filterRange['min_date'],
            'filter_max_date' => $filterRange['max_date'],
        ];
    }

    /** @return array{min_date: ?string, max_date: ?string} */
    public function filterDateRange(?string $dataset = null): array
    {
        $availableRange = $this->dateRange($dataset);
        $maximumDate = $availableRange['max_date'];

        if ($maximumDate === null || $maximumDate < self::MINIMUM_FILTER_DATE) {
            return ['min_date' => null, 'max_date' => null];
        }

        return [
            'min_date' => self::MINIMUM_FILTER_DATE,
            'max_date' => $maximumDate,
        ];
    }

    /** @return array{min_date: ?string, max_date: ?string} */
    public function dateRange(?string $dataset = null): array
    {
        $definition = CrimeMapDatasetCatalog::find($dataset ?? $this->defaultDataset());

        return $this->cache->rememberDataset($definition, 'dates', function () use ($definition): array {
            $primaryRange = $this->columnDateRange($definition->query(), $definition->dateColumn);

            if ($definition->fallbackDateColumn === null) {
                return $primaryRange;
            }

            $fallbackQuery = $definition->query()->whereNull($definition->dateColumn);
            $fallbackRange = $this->columnDateRange($fallbackQuery, $definition->fallbackDateColumn);

            if ($fallbackRange['min_date'] === null) {
                return $primaryRange;
            }

            if ($primaryRange['min_date'] === null) {
                return $fallbackRange;
            }

            return [
                'min_date' => min($primaryRange['min_date'], $fallbackRange['min_date']),
                'max_date' => max($primaryRange['max_date'], $fallbackRange['max_date']),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function features(array $filters): array
    {
        $dataset = CrimeMapDatasetCatalog::find($filters['dataset'] ?? $this->defaultDataset());
        $query = $this->filteredQuery($dataset, $filters);
        $summaryFilters = $this->summaryFilters($filters);
        $viewport = $this->viewport($filters);
        $summary = null;

        if ((bool) ($filters['include_summary'] ?? true)) {
            $summary = $this->cache->rememberSummary(
                $dataset,
                $summaryFilters,
                fn (): array => $this->statistics->summarize(clone $query, $dataset, self::VALID_COORDINATES),
            );
        }

        $features = $this->cachedViewportFeatures(clone $query, $dataset, $summaryFilters, $viewport);
        $visibleRecords = 0;

        foreach ($features as $feature) {
            $visibleRecords += $feature['properties']['count'];
        }

        $result = [
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'dataset' => $dataset->id,
                ...($summary['stats'] ?? []),
                'in_view' => $visibleRecords,
                'groups' => count($features),
                'updated_at' => $this->cache->updatedAt(),
                'cell_size' => [$viewport['cell_width'], $viewport['cell_height']],
            ],
        ];

        if ($summary === null) {
            return $result;
        }

        $result['monthly'] = $summary['monthly'];
        $result['top_municipalities'] = $summary['top_municipalities'];

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function datasetOverview(): array
    {
        $datasets = CrimeMapDatasetCatalog::all();
        $this->cache->prefetchOverviews($datasets);
        $overview = [];

        foreach ($datasets as $dataset) {
            $statistics = $this->cache->rememberDataset($dataset, 'overview', function () use ($dataset): array {
                $totalRecords = $dataset->query()->count();
                $geocodedRecords = 0;

                if ($totalRecords > 0 && $dataset->supportsCoordinates) {
                    $geocodedRecords = $dataset->query()->whereRaw(self::VALID_COORDINATES)->count();
                }

                return [
                    'total' => $totalRecords,
                    'geocoded' => $geocodedRecords,
                    'without_coordinates' => $totalRecords - $geocodedRecords,
                    ...$this->dateRange($dataset->id),
                ];
            });

            $overview[] = [
                'id' => $dataset->id,
                'label' => $dataset->label,
                'color' => $dataset->color,
                ...$statistics,
                'available' => $statistics['geocoded'] > 0,
                'status' => $this->datasetStatus($statistics),
            ];
        }

        return $overview;
    }

    /** @param array{total: int, geocoded: int} $statistics */
    private function datasetStatus(array $statistics): string
    {
        if ($statistics['total'] === 0) {
            return 'no_data';
        }

        if ($statistics['geocoded'] === 0) {
            return 'no_coordinates';
        }

        return 'available';
    }

    private function defaultDataset(): string
    {
        return $this->findDefaultDataset($this->datasetOverview());
    }

    /** @param list<array<string, mixed>> $overview */
    private function findDefaultDataset(array $overview): string
    {
        foreach ($overview as $dataset) {
            if ($dataset['available']) {
                return $dataset['id'];
            }
        }

        return 'dados-criminais';
    }

    /** @return array{municipalities: list<string>, natures: list<string>} */
    private function filterOptions(CrimeMapDataset $dataset): array
    {
        return $this->cache->rememberDataset($dataset, 'options', fn (): array => [
            'municipalities' => $this->distinctValues($dataset, $dataset->municipalityColumn),
            'natures' => $this->distinctValues($dataset, $dataset->natureColumn),
        ]);
    }

    /** @return list<string> */
    private function distinctValues(CrimeMapDataset $dataset, ?string $column): array
    {
        if ($column === null) {
            return [];
        }

        return $dataset->query()
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }

    /** @return array{min_date: ?string, max_date: ?string} */
    private function columnDateRange(Builder $query, string $column): array
    {
        $range = $query->selectRaw("MIN({$column}) AS min_date, MAX({$column}) AS max_date")->first();

        return [
            'min_date' => $range->min_date === null ? null : substr($range->min_date, 0, 10),
            'max_date' => $range->max_date === null ? null : substr($range->max_date, 0, 10),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function summaryFilters(array $filters): array
    {
        $summaryFilters = [];

        foreach (['start_date', 'end_date', 'municipality', 'nature'] as $filterName) {
            $value = $filters[$filterName] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $summaryFilters[$filterName] = $value;
        }

        ksort($summaryFilters);

        return $summaryFilters;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{bounds: list<float>, visible_bounds: list<float>, cell_width: float, cell_height: float}
     */
    private function viewport(array $filters): array
    {
        [$stateWest, $stateSouth, $stateEast, $stateNorth] = self::BOUNDS;
        $west = (float) ($filters['west'] ?? $stateWest);
        $south = (float) ($filters['south'] ?? $stateSouth);
        $east = (float) ($filters['east'] ?? $stateEast);
        $north = (float) ($filters['north'] ?? $stateNorth);
        $zoom = (float) ($filters['zoom'] ?? 7);
        $baseCellSize = 360 / (2 ** ($zoom + self::GRID_ZOOM_OFFSET));

        return [
            'bounds' => [$west, $south, $east, $north],
            'visible_bounds' => [
                max($west, $stateWest),
                max($south, $stateSouth),
                min($east, $stateEast),
                min($north, $stateNorth),
            ],
            'cell_width' => max($baseCellSize, ($east - $west) / self::MAXIMUM_GRID_COLUMNS),
            'cell_height' => max($baseCellSize, ($north - $south) / self::MAXIMUM_GRID_ROWS),
        ];
    }

    /**
     * @param  array<string, mixed>  $summaryFilters
     * @param  array{bounds: list<float>, visible_bounds: list<float>, cell_width: float, cell_height: float}  $viewport
     * @return list<array<string, mixed>>
     */
    private function cachedViewportFeatures(Builder $query, CrimeMapDataset $dataset, array $summaryFilters, array $viewport): array
    {
        if (! $dataset->supportsCoordinates) {
            return [];
        }

        [$west, $south, $east, $north] = $viewport['visible_bounds'];

        if ($west > $east || $south > $north) {
            return [];
        }

        return $this->cache->rememberViewport(
            $dataset,
            $summaryFilters,
            $viewport,
            fn (): array => $this->viewportFeatures($query, $dataset, $viewport),
        );
    }

    /**
     * Aggregate numeric columns first, fetching descriptive fields only for single-record groups.
     *
     * @param  array{visible_bounds: list<float>, cell_width: float, cell_height: float}  $viewport
     * @return list<array<string, mixed>>
     */
    private function viewportFeatures(Builder $query, CrimeMapDataset $dataset, array $viewport): array
    {
        [$west, $south, $east, $north] = $viewport['visible_bounds'];
        $table = $query->from;
        $coordinateGroups = $query
            ->whereBetween('longitude', [$west, $east])
            ->whereBetween('latitude', [$south, $north])
            ->selectRaw('ROUND(longitude / ?, 0) AS grid_x, ROUND(latitude / ?, 0) AS grid_y', [
                $viewport['cell_width'],
                $viewport['cell_height'],
            ])
            ->selectRaw('COUNT(*) AS record_count, AVG(longitude) AS longitude, AVG(latitude) AS latitude')
            ->selectRaw('MIN(id) AS record_id')
            ->groupBy('grid_x', 'grid_y');

        $groupsWithDetails = DB::query()
            ->fromSub($coordinateGroups, 'cells')
            ->leftJoin($table.' AS record', function (JoinClause $join): void {
                $join->on('record.id', '=', 'cells.record_id')->where('cells.record_count', 1);
            })
            ->select(
                'cells.*',
                'record.'.$dataset->municipalityColumn.' AS municipality',
                'record.'.$dataset->natureColumn.' AS nature',
            )
            ->selectRaw($dataset->dateExpression('record').' AS record_date')
            ->orderBy('grid_x')
            ->orderBy('grid_y')
            ->get();
        $features = [];

        foreach ($groupsWithDetails as $group) {
            $features[] = $this->groupFeature($group, $dataset);
        }

        return $features;
    }

    /**
     * @param  object{
     *     record_count: int|string,
     *     grid_x: int|float|string,
     *     grid_y: int|float|string,
     *     longitude: int|float|string,
     *     latitude: int|float|string,
     *     municipality: ?string,
     *     nature: ?string,
     *     record_date: ?string
     * }  $group
     * @return array<string, mixed>
     */
    private function groupFeature(object $group, CrimeMapDataset $dataset): array
    {
        $recordCount = (int) $group->record_count;
        $isSingleRecord = $recordCount === 1;
        $recordDate = null;

        if ($isSingleRecord && $group->record_date !== null) {
            $recordDate = substr($group->record_date, 0, 10);
        }

        return [
            'type' => 'Feature',
            'id' => $dataset->id.':'.$group->grid_x.':'.$group->grid_y,
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [(float) $group->longitude, (float) $group->latitude],
            ],
            'properties' => [
                'count' => $recordCount,
                'cluster' => $recordCount > 1,
                'dataset' => $dataset->id,
                'color' => $dataset->color,
                'municipality' => $isSingleRecord ? $group->municipality : null,
                'nature' => $isSingleRecord ? $group->nature : null,
                'date' => $recordDate,
            ],
        ];
    }

    /** @param array<string, mixed> $filters */
    private function filteredQuery(CrimeMapDataset $dataset, array $filters): Builder
    {
        $query = $dataset->query();

        if (isset($filters['municipality']) && $dataset->municipalityColumn !== null) {
            $query->where($dataset->municipalityColumn, $filters['municipality']);
        }

        if (isset($filters['nature']) && $dataset->natureColumn !== null) {
            $query->where($dataset->natureColumn, $filters['nature']);
        }

        if (! isset($filters['start_date']) && ! isset($filters['end_date'])) {
            return $query;
        }

        $query->where(function (Builder $datedQuery) use ($dataset, $filters): void {
            $datedQuery->where(function (Builder $primaryDateQuery) use ($dataset, $filters): void {
                $this->applyDateConditions($primaryDateQuery, $dataset->dateColumn, $filters);
            });

            if ($dataset->fallbackDateColumn === null) {
                return;
            }

            $datedQuery->orWhere(function (Builder $fallbackDateQuery) use ($dataset, $filters): void {
                $fallbackDateQuery->whereNull($dataset->dateColumn);
                $this->applyDateConditions($fallbackDateQuery, $dataset->fallbackDateColumn, $filters);
            });
        });

        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function applyDateConditions(Builder $query, string $column, array $filters): void
    {
        if (isset($filters['start_date'])) {
            $query->where($column, '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $exclusiveEndDate = CarbonImmutable::parse($filters['end_date'])->addDay()->format('Y-m-d');
            $query->where($column, '<', $exclusiveEndDate);
        }
    }
}
