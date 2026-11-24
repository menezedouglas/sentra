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
    'id_delegacia',
    'nome_departamento',
    'nome_seccional',
    'nome_delegacia',
    'nome_municipio',
    'ano_bo',
    'num_bo',
    'versao',
    'cidade_bo',
    'nome_departamento_circ',
    'nome_seccional_circ',
    'nome_delegacia_circ',
    'nome_municipio_circ',
    'data_ocorrencia_bo',
    'hora_ocorrencia_bo',
    'descricao_apresentacao',
    'datahora_registro_bo',
    'data_comunicacao_bo',
    'datahora_impressao_bo',
    'descr_periodo',
    'autoria_bo',
    'flag_intolerancia',
    'tipo_intolerancia',
    'flag_flagrante',
    'flag_status',
    'desc_lei',
    'flag_ato_infracional',
    'rubrica',
    'descr_conduta',
    'desdobramento',
    'circunstancia',
    'descr_tipolocal',
    'descr_subtipolocal',
    'cidade',
    'bairro',
    'cep',
    'desc_natureza_local',
    'logradouro_versao',
    'logradouro',
    'numero_logradouro',
    'latitude',
    'longitude',
    'cont_veiculo',
    'descr_ocorrencia_veiculo',
    'descr_tipo_veiculo',
    'descr_especie',
    'descr_subespecie',
    'descr_marca_veiculo',
    'ano_fabricacao',
    'ano_modelo',
    'placa_veiculo',
    'desc_cor_veiculo',
    'mes_registro_bo',
    'ano_registro_bo',
    'cmd',
    'btl',
    'cia',
    'codigo_ibge',
])]
class VeiculoSubtraido extends Model
{
    protected $table = 'veiculos_subtraidos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'importacao_id' => 'integer',
            'linha' => 'integer',
            'valores_originais' => 'array',
            'id_delegacia' => 'integer',
            'ano_bo' => 'integer',
            'versao' => 'integer',
            'data_ocorrencia_bo' => 'date',
            'datahora_registro_bo' => 'datetime',
            'data_comunicacao_bo' => 'date',
            'datahora_impressao_bo' => 'datetime',
            'logradouro_versao' => 'integer',
            'latitude' => 'decimal:12',
            'longitude' => 'decimal:12',
            'cont_veiculo' => 'integer',
            'ano_fabricacao' => 'integer',
            'ano_modelo' => 'integer',
            'mes_registro_bo' => 'integer',
            'ano_registro_bo' => 'integer',
        ];
    }

    public function importacao(): BelongsTo
    {
        return $this->belongsTo(ImportacaoDadoCriminal::class, 'importacao_id');
    }
}
