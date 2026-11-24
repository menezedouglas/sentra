<?php

namespace App\Services;

use App\Models\CelularSubtraido;
use App\Models\DadoCriminal;
use App\Models\MorteIntervencaoPolicial;
use App\Models\ObitoIml;
use App\Models\ObjetoSubtraido;
use App\Models\ProdutividadePolicial;
use App\Models\VeiculoSubtraido;
use InvalidArgumentException;

class CrimeMapDatasetCatalog
{
    /** @return list<string> */
    public static function ids(): array
    {
        $identifiers = [];

        foreach (self::all() as $dataset) {
            $identifiers[] = $dataset->id;
        }

        return $identifiers;
    }

    public static function find(string $identifier): CrimeMapDataset
    {
        foreach (self::all() as $dataset) {
            if ($dataset->id === $identifier) {
                return $dataset;
            }
        }

        throw new InvalidArgumentException('Base de dados desconhecida: '.$identifier);
    }

    /** @return list<CrimeMapDataset> */
    public static function all(): array
    {
        return [
            new CrimeMapDataset(
                id: 'dados-criminais',
                label: 'Dados criminais',
                color: '#ed7046',
                modelClass: DadoCriminal::class,
                importFolder: 'DadosCriminais',
                dateColumn: 'data_ocorrencia_bo',
                municipalityColumn: 'nome_municipio',
                natureColumn: 'natureza_apurada',
                fallbackDateColumn: 'data_registro',
            ),
            new CrimeMapDataset(
                id: 'celulares-subtraidos',
                label: 'Celulares subtraídos',
                color: '#8271ce',
                modelClass: CelularSubtraido::class,
                importFolder: 'CelularesSubtraidos',
                dateColumn: 'data_ocorrencia_bo',
                municipalityColumn: 'nome_municipio',
                natureColumn: 'rubrica',
            ),
            new CrimeMapDataset(
                id: 'veiculos-subtraidos',
                label: 'Veículos subtraídos',
                color: '#497da8',
                modelClass: VeiculoSubtraido::class,
                importFolder: 'VeiculosSubtraidos',
                dateColumn: 'data_ocorrencia_bo',
                municipalityColumn: 'nome_municipio',
                natureColumn: 'rubrica',
            ),
            new CrimeMapDataset(
                id: 'objetos-subtraidos',
                label: 'Objetos subtraídos',
                color: '#d49a45',
                modelClass: ObjetoSubtraido::class,
                importFolder: 'ObjetosSubtraidos',
                dateColumn: 'data_ocorrencia_bo',
                municipalityColumn: 'nome_municipio',
                natureColumn: 'rubrica',
            ),
            new CrimeMapDataset(
                id: 'mortes-intervencao-policial',
                label: 'Intervenção policial',
                color: '#c76269',
                modelClass: MorteIntervencaoPolicial::class,
                importFolder: 'MorteInterfPolicial',
                dateColumn: 'data_fato',
                municipalityColumn: 'municipio_circunscricao',
                natureColumn: 'natureza_apurada',
            ),
            new CrimeMapDataset(
                id: 'produtividade-policial',
                label: 'Produtividade policial',
                color: '#479a8a',
                modelClass: ProdutividadePolicial::class,
                importFolder: 'Produtividade',
                dateColumn: 'data_ocorrencia_bo',
                municipalityColumn: 'nome_municipio',
                natureColumn: 'natureza_apurada',
            ),
            new CrimeMapDataset(
                id: 'obitos-iml',
                label: 'Óbitos — IML',
                color: '#86939d',
                modelClass: ObitoIml::class,
                importFolder: 'ObitosIML',
                dateColumn: 'data_entrada_iml',
                supportsCoordinates: false,
            ),
        ];
    }
}
