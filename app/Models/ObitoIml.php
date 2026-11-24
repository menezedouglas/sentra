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
    'data_entrada_iml',
    'ano_bo',
    'numero_bo',
    'nome_delegacia_origem',
    'numero_laudo',
    'ano_laudo',
    'idade_vitima',
    'tipo_idade',
    'conclusao',
    'declaracao_obito',
    'causa_mortis',
])]
class ObitoIml extends Model
{
    protected $table = 'obitos_iml';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'importacao_id' => 'integer',
            'linha' => 'integer',
            'valores_originais' => 'array',
            'data_entrada_iml' => 'datetime',
            'ano_bo' => 'integer',
            'ano_laudo' => 'integer',
            'idade_vitima' => 'integer',
        ];
    }

    public function importacao(): BelongsTo
    {
        return $this->belongsTo(ImportacaoDadoCriminal::class, 'importacao_id');
    }
}
