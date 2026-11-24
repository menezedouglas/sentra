<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CrimeMapStatistics
{
    private const int MAXIMUM_RANKED_MUNICIPALITIES = 6;

    /**
     * @return array{
     *     stats: array{total: int, geocoded: int, without_coordinates: int, min_date: ?string, max_date: ?string},
     *     monthly: list<array{month: string, count: int}>,
     *     top_municipalities: list<array{name: string, count: int}>
     * }
     */
    public function summarize(Builder $query, CrimeMapDataset $dataset, string $validCoordinates): array
    {
        if (! $dataset->supportsCoordinates) {
            return $this->summarizeWithoutCoordinates($query, $dataset);
        }

        $dateExpression = $dataset->dateExpression();
        $monthExpression = $this->monthExpression($dateExpression);
        $groupedRecords = $query
            ->select($dataset->municipalityColumn.' AS municipality')
            ->selectRaw("{$monthExpression} AS month, COUNT(*) AS record_count")
            ->selectRaw("SUM(CASE WHEN {$validCoordinates} THEN 1 ELSE 0 END) AS geocoded")
            ->selectRaw("MIN({$dateExpression}) AS min_date, MAX({$dateExpression}) AS max_date")
            ->groupBy($dataset->municipalityColumn, 'month')
            ->cursor();

        return $this->summarizeGroups($groupedRecords);
    }

    /** @return array<string, mixed> */
    private function summarizeWithoutCoordinates(Builder $query, CrimeMapDataset $dataset): array
    {
        $dateExpression = $dataset->dateExpression();
        $totals = (clone $query)
            ->selectRaw("COUNT(*) AS total, MIN({$dateExpression}) AS min_date, MAX({$dateExpression}) AS max_date")
            ->first();
        $monthExpression = $this->monthExpression($dateExpression);
        $monthlyRecords = $query
            ->whereNotNull($dataset->dateColumn)
            ->selectRaw("{$monthExpression} AS month, COUNT(*) AS record_count")
            ->groupBy('month')
            ->orderBy('month')
            ->get();
        $monthly = [];

        foreach ($monthlyRecords as $record) {
            $monthly[] = ['month' => $record->month, 'count' => (int) $record->record_count];
        }

        return [
            'stats' => [
                'total' => (int) $totals->total,
                'geocoded' => 0,
                'without_coordinates' => (int) $totals->total,
                'min_date' => $this->dateOnly($totals->min_date),
                'max_date' => $this->dateOnly($totals->max_date),
            ],
            'monthly' => $monthly,
            'top_municipalities' => [],
        ];
    }

    /**
     * @param  iterable<object{
     *     municipality: ?string,
     *     month: ?string,
     *     record_count: int|string,
     *     geocoded: int|string,
     *     min_date: ?string,
     *     max_date: ?string
     * }>  $groups
     * @return array<string, mixed>
     */
    private function summarizeGroups(iterable $groups): array
    {
        $totalRecords = 0;
        $geocodedRecords = 0;
        $minimumDate = null;
        $maximumDate = null;
        $monthlyCounts = [];
        $municipalityCounts = [];

        foreach ($groups as $group) {
            $recordCount = (int) $group->record_count;
            $totalRecords += $recordCount;
            $geocodedRecords += (int) $group->geocoded;

            if ($group->min_date !== null) {
                $groupMinimumDate = $this->dateOnly($group->min_date);
                $groupMaximumDate = $this->dateOnly($group->max_date);
                $minimumDate = $minimumDate === null ? $groupMinimumDate : min($minimumDate, $groupMinimumDate);
                $maximumDate = $maximumDate === null ? $groupMaximumDate : max($maximumDate, $groupMaximumDate);
            }

            if ($group->month !== null) {
                $monthlyCounts[$group->month] = ($monthlyCounts[$group->month] ?? 0) + $recordCount;
            }

            $municipalityName = $group->municipality ?: 'Não informado';
            $municipalityCounts[$municipalityName] = ($municipalityCounts[$municipalityName] ?? 0) + $recordCount;
        }

        return [
            'stats' => [
                'total' => $totalRecords,
                'geocoded' => $geocodedRecords,
                'without_coordinates' => $totalRecords - $geocodedRecords,
                'min_date' => $minimumDate,
                'max_date' => $maximumDate,
            ],
            'monthly' => $this->monthlySeries($monthlyCounts),
            'top_municipalities' => $this->topMunicipalities($municipalityCounts),
        ];
    }

    /**
     * @param  array<string, int>  $monthlyCounts
     * @return list<array{month: string, count: int}>
     */
    private function monthlySeries(array $monthlyCounts): array
    {
        ksort($monthlyCounts);
        $monthly = [];

        foreach ($monthlyCounts as $month => $recordCount) {
            $monthly[] = ['month' => $month, 'count' => $recordCount];
        }

        return $monthly;
    }

    /**
     * @param  array<string, int>  $municipalityCounts
     * @return list<array{name: string, count: int}>
     */
    private function topMunicipalities(array $municipalityCounts): array
    {
        $municipalities = [];

        foreach ($municipalityCounts as $name => $recordCount) {
            $municipalities[] = ['name' => $name, 'count' => $recordCount];
        }

        usort($municipalities, function (array $first, array $second): int {
            $countOrder = $second['count'] <=> $first['count'];

            if ($countOrder !== 0) {
                return $countOrder;
            }

            return strcmp($first['name'], $second['name']);
        });

        return array_slice($municipalities, 0, self::MAXIMUM_RANKED_MUNICIPALITIES);
    }

    private function monthExpression(string $dateExpression): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "strftime('%Y-%m', {$dateExpression})";
        }

        return "DATE_FORMAT({$dateExpression}, '%Y-%m')";
    }

    private function dateOnly(?string $date): ?string
    {
        return $date === null ? null : substr($date, 0, 10);
    }
}
