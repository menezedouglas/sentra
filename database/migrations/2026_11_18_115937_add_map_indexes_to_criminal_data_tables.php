<?php

use Illuminate\Database\Migrations\Migration;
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
        $timeout = DB::connection()->getDriverName() === 'mysql' ? (int) DB::scalar('SELECT @@SESSION.lock_wait_timeout') : null;

        if ($timeout !== null) {
            DB::statement('SET SESSION lock_wait_timeout = 3');
        }

        try {
            foreach ($this->tables() as $table => $date) {
                foreach ([$table.'_map_coordinates' => ['longitude', 'latitude'], $table.'_map_date' => [$date]] as $name => $columns) {
                    if (! Schema::hasIndex($table, $name)) {
                        Schema::table($table, function (Blueprint $blueprint) use ($name, $columns): void {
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
        foreach (array_keys($this->tables()) as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->dropIndex($table.'_map_coordinates');
                $blueprint->dropIndex($table.'_map_date');
            });
        }
    }

    /** @return array<string, string> */
    private function tables(): array
    {
        return [
            'dados_criminais' => 'data_ocorrencia_bo',
            'celulares_subtraidos' => 'data_ocorrencia_bo',
            'veiculos_subtraidos' => 'data_ocorrencia_bo',
            'objetos_subtraidos' => 'data_ocorrencia_bo',
            'mortes_intervencao_policial' => 'data_fato',
            'produtividades_policiais' => 'data_ocorrencia_bo',
        ];
    }
};
