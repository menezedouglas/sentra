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
    'departamento_circunscricao',
    'seccional_circunscricao',
    'municipio_circunscricao',
    'dp_circunscricao',
    'corporacao',
    'situacao',
    'id_delegacia',
    'mes_estatistica',
    'ano_estatistica',
    'datahora_registro_bo',
    'num_bo',
    'ano_bo',
    'municipio_elaboracao',
    'dp_elaboracao',
    'sec_elaboracao',
    'dep_elaboracao',
    'data_fato',
    'hora_fato',
    'desc_tipolocal',
    'logradouro',
    'numero_logradouro',
    'latitude',
    'longitude',
    'tipo_pessoa',
    'sexo_pessoa',
    'idade_pessoa',
    'data_nascimento_pessoa',
    'cor_pele',
    'profissao',
    'natureza_apurada',
    'label_cia',
    'label_btl',
    'label_cmdo',
])]
class MorteIntervencaoPolicial extends Model
{
    protected $table = 'mortes_intervencao_policial';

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
            'mes_estatistica' => 'integer',
            'ano_estatistica' => 'integer',
            'datahora_registro_bo' => 'datetime',
            'ano_bo' => 'integer',
            'data_fato' => 'date',
            'latitude' => 'decimal:12',
            'longitude' => 'decimal:12',
            'idade_pessoa' => 'integer',
            'data_nascimento_pessoa' => 'date',
        ];
    }

    public function importacao(): BelongsTo
    {
        return $this->belongsTo(ImportacaoDadoCriminal::class, 'importacao_id');
    }
}
