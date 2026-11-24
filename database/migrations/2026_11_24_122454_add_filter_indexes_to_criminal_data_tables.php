<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $timeout = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? (int) DB::scalar('SELECT @@SESSION.lock_wait_timeout') : null;

        if ($timeout !== null) {
            DB::statement('SET SESSION lock_wait_timeout = 3');
        }

        try {
            foreach ($this->indexes() as $table => $indexes) {
                foreach ($indexes as $name => $columns) {
                    if (! Schema::hasIndex($table, $name)) {
                        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
                            $blueprint->index($columns, $name);
                        });
                    }
                }
            }
        } finally {
            if ($timeout !== null) {
                DB::statement('SET SESSION lock_wait_timeout = '.$timeout);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->indexes() as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($name): void {
                        $blueprint->dropIndex($name);
                    });
                }
            }
        }
    }

    /** @return array<string, array<string, list<string|Expression>>> */
    private function indexes(): array
    {
        $indexes = [];

        foreach ([
            'dados_criminais' => ['data_ocorrencia_bo', 'nome_municipio', 'natureza_apurada'],
            'celulares_subtraidos' => ['data_ocorrencia_bo', 'nome_municipio', 'rubrica'],
            'veiculos_subtraidos' => ['data_ocorrencia_bo', 'nome_municipio', 'rubrica'],
            'objetos_subtraidos' => ['data_ocorrencia_bo', 'nome_municipio', 'rubrica'],
            'mortes_intervencao_policial' => ['data_fato', 'municipio_circunscricao', 'natureza_apurada'],
            'produtividades_policiais' => ['data_ocorrencia_bo', 'nome_municipio', 'natureza_apurada'],
        ] as $table => [$date, $city, $nature]) {
            $indexes[$table] = [
                $table.'_map_viewport' => ['longitude', 'latitude', $date],
                $table.'_map_city_date' => [$this->textIndex($city), $date],
                $table.'_map_nature_date' => [$this->textIndex($nature), $date],
            ];
        }

        $indexes['dados_criminais']['dados_criminais_map_viewport'][] = 'data_registro';
        $indexes['dados_criminais']['dados_criminais_map_fallback_date'] = ['data_ocorrencia_bo', 'data_registro'];
        $indexes['obitos_iml']['obitos_iml_map_date'] = ['data_entrada_iml'];

        return $indexes;
    }

    private function textIndex(string $column): string|Expression
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? DB::raw(DB::connection()->getQueryGrammar()->wrap($column).'(128)') : $column;
    }
};
