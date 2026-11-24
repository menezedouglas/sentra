<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['caminho', 'pasta', 'sha256', 'tamanho', 'registros', 'importado_em'])]
class ImportacaoDadoCriminal extends Model
{
    protected $table = 'importacoes_dados_criminais';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tamanho' => 'integer',
            'registros' => 'integer',
            'importado_em' => 'datetime',
        ];
    }

    public function dadosCriminais(): HasMany
    {
        return $this->hasMany(DadoCriminal::class, 'importacao_id');
    }

    public function celularesSubtraidos(): HasMany
    {
        return $this->hasMany(CelularSubtraido::class, 'importacao_id');
    }

    public function veiculosSubtraidos(): HasMany
    {
        return $this->hasMany(VeiculoSubtraido::class, 'importacao_id');
    }

    public function objetosSubtraidos(): HasMany
    {
        return $this->hasMany(ObjetoSubtraido::class, 'importacao_id');
    }

    public function mortesIntervencaoPolicial(): HasMany
    {
        return $this->hasMany(MorteIntervencaoPolicial::class, 'importacao_id');
    }

    public function obitosIml(): HasMany
    {
        return $this->hasMany(ObitoIml::class, 'importacao_id');
    }

    public function produtividadesPoliciais(): HasMany
    {
        return $this->hasMany(ProdutividadePolicial::class, 'importacao_id');
    }
}
