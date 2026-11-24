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
    'categoria',
    'id_delegacia',
    'nome_departamento',
    'nome_seccional',
    'nome_delegacia',
    'nome_municipio',
    'ano_bo',
    'num_bo',
    'nome_departamento_circ',
    'nome_seccional_circ',
    'nome_delegacia_circ',
    'nome_municipio_circ',
    'data_ocorrencia_bo',
    'hora_ocorrencia_bo',
    'descricao_apresentacao',
    'datahora_registro_bo',
    'data_comunicacao_bo',
    'descr_periodo',
    'flag_flagrante',
    'flag_status',
    'descr_tipolocal',
    'descr_subtipolocal',
    'bairro',
    'cep',
    'logradouro',
    'numero_logradouro',
    'latitude',
    'longitude',
    'cont_pessoa',
    'descr_tipo_pessoa',
    'sexo_pessoa',
    'idade_pessoa',
    'cor_cutis',
    'descr_profissao',
    'descr_grau_instrucao',
    'nacionalidade_pessoa',
    'natureza_apurada',
    'mes_estatistica',
    'ano_estatistica',
    'cmd',
    'btl',
    'cia',
    'codigo_ibge',
    'cont_veiculo',
    'descr_ocorrencia_veiculo',
    'descr_tipo_veiculo',
    'descr_marca_veiculo',
    'ano_fabricacao',
    'ano_modelo',
    'placa_veiculo',
    'desc_cor_veiculo',
    'cont_arma',
    'desc_objeto_modo',
    'desc_arma_fogo',
    'arma_nome_marca',
    'calibre',
    'cont_entorpecente',
    'descr_toxico',
    'qtde_gramas',
    'qtde_gramas_arred',
])]
class ProdutividadePolicial extends Model
{
    protected $table = 'produtividades_policiais';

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
            'data_ocorrencia_bo' => 'date',
            'datahora_registro_bo' => 'datetime',
            'data_comunicacao_bo' => 'date',
            'latitude' => 'decimal:12',
            'longitude' => 'decimal:12',
            'cont_pessoa' => 'integer',
            'idade_pessoa' => 'integer',
            'mes_estatistica' => 'integer',
            'ano_estatistica' => 'integer',
            'cont_veiculo' => 'integer',
            'ano_fabricacao' => 'integer',
            'ano_modelo' => 'integer',
            'cont_arma' => 'integer',
            'cont_entorpecente' => 'integer',
            'qtde_gramas' => 'decimal:8',
            'qtde_gramas_arred' => 'decimal:8',
        ];
    }

    public function importacao(): BelongsTo
    {
        return $this->belongsTo(ImportacaoDadoCriminal::class, 'importacao_id');
    }
}
