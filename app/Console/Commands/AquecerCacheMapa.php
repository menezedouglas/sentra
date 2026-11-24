<?php

namespace App\Console\Commands;

use App\Services\CrimeMapService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mapa:aquecer-cache {--dataset=* : Identificadores das bases a preparar (todas por padrão)}')]
#[Description('Prepara os filtros, indicadores e pontos iniciais do mapa sem aguardar uma visita')]
class AquecerCacheMapa extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CrimeMapService $crimeMapService): int
    {
        $requestedDatasets = $this->option('dataset') ?: CrimeMapService::datasetIds();
        $datasetIds = array_values(array_unique($requestedDatasets));
        $unknownDatasets = array_diff($datasetIds, CrimeMapService::datasetIds());

        if ($unknownDatasets !== []) {
            $this->error('Bases desconhecidas: '.implode(', ', $unknownDatasets));

            return self::FAILURE;
        }

        foreach ($datasetIds as $datasetId) {
            $metadata = $crimeMapService->metadata($datasetId);
            $crimeMapService->features(['dataset' => $datasetId]);
            $crimeMapService->features($this->defaultPeriodFilters($datasetId, $metadata));
            $this->info('Cache preparado: '.$datasetId);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{filter_min_date: ?string, filter_max_date: ?string}  $metadata
     * @return array{dataset: string, start_date?: string, end_date?: string}
     */
    private function defaultPeriodFilters(string $datasetId, array $metadata): array
    {
        $filters = ['dataset' => $datasetId];

        if ($metadata['filter_min_date'] !== null) {
            $filters['start_date'] = $metadata['filter_min_date'];
        }

        if ($metadata['filter_max_date'] !== null) {
            $filters['end_date'] = $metadata['filter_max_date'];
        }

        return $filters;
    }
}
