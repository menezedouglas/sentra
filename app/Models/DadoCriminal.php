<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'importacao_id',
    'aba',
    'linha',
    'valores_originais',
    'nome_departamento',
    'nome_seccional',
    'nome_delegacia',
    'nome_municipio',
    'num_bo',
    'ano_bo',
    'data_registro',
    'data_ocorrencia_bo',
    'hora_ocorrencia_bo',
    'desc_periodo',
    'descr_tipolocal',
    'descr_subtipolocal',
    'bairro',
    'logradouro',
    'numero_logradouro',
    'latitude',
    'longitude',
    'nome_delegacia_circunscricao',
    'nome_departamento_circunscricao',
    'nome_seccional_circunscricao',
    'nome_municipio_circunscricao',
    'rubrica',
    'descr_conduta',
    'natureza_apurada',
    'mes_estatistica',
    'ano_estatistica',
    'cmd',
    'btl',
    'cia',
    'codigo_ibge',
])]
class DadoCriminal extends Model
{
    protected $table = 'dados_criminais';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'importacao_id' => 'integer',
            'linha' => 'integer',
            'valores_originais' => 'array',
            'ano_bo' => 'integer',
            'data_registro' => 'date',
            'data_ocorrencia_bo' => 'date',
            'latitude' => 'decimal:12',
            'longitude' => 'decimal:12',
            'mes_estatistica' => 'integer',
            'ano_estatistica' => 'integer',
        ];
    }

    public function importacao(): BelongsTo
    {
        return $this->belongsTo(ImportacaoDadoCriminal::class, 'importacao_id');
    }
}
