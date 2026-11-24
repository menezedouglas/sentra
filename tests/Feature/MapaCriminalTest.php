<?php

namespace Tests\Feature;

use App\Models\CelularSubtraido;
use App\Models\DadoCriminal;
use App\Models\ImportacaoDadoCriminal;
use App\Models\MorteIntervencaoPolicial;
use App\Models\ObitoIml;
use App\Models\ObjetoSubtraido;
use App\Models\ProdutividadePolicial;
use App\Models\VeiculoSubtraido;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MapaCriminalTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_exibe_origem_dos_dados_e_independencia_da_aplicacao(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSeeText('Aplicação independente')
            ->assertSeeText('Secretaria de Segurança Pública do Estado de São Paulo')
            ->assertSee('https://www.ssp.sp.gov.br/estatistica/consultas', false);
    }

    public function test_disponibiliza_apenas_token_publico_para_o_mapa_no_navegador(): void
    {
        $this->withoutVite();
        config()->set('services.mapbox.public_token', 'pk.publico-de-teste');

        $this->get('/')
            ->assertOk()
            ->assertSee('pk.publico-de-teste', false);
    }

    public function test_nao_envia_token_secreto_do_mapbox_para_o_navegador(): void
    {
        $this->withoutVite();
        config()->set('services.mapbox.public_token', 'sk.segredo-de-teste');

        $this->get('/')
            ->assertOk()
            ->assertDontSee('sk.segredo-de-teste', false);
    }

    public function test_informa_bases_disponiveis_vazias_e_sem_coordenadas_sem_somar_crimes(): void
    {
        $this->createMdip();
        $this->createMdip(['latitude' => null, 'longitude' => null]);
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-01-10 14:00:00']);

        $response = $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial');

        $response->assertOk()
            ->assertJsonPath('dataset', 'mortes-intervencao-policial')
            ->assertJsonPath('default_dataset', 'mortes-intervencao-policial')
            ->assertJsonPath('min_date', '2026-01-10')
            ->assertJsonPath('max_date', '2026-01-10')
            ->assertJsonPath('filter_min_date', '2015-01-01')
            ->assertJsonPath('filter_max_date', '2026-01-10')
            ->assertJsonPath('municipalities', ['S.PAULO'])
            ->assertJsonPath('natures', ['MORTE DECORRENTE DE INTERVENÇÃO POLICIAL']);
        $datasets = collect($response->json('datasets'))->keyBy('id');
        $this->assertSame(7, $datasets->count());
        $this->assertSame(2, $datasets['mortes-intervencao-policial']['total']);
        $this->assertSame(1, $datasets['mortes-intervencao-policial']['geocoded']);
        $this->assertSame(1, $datasets['mortes-intervencao-policial']['without_coordinates']);
        $this->assertSame(true, $datasets['mortes-intervencao-policial']['available']);
        $this->assertSame('available', $datasets['mortes-intervencao-policial']['status']);
        $this->assertSame(false, $datasets['obitos-iml']['available']);
        $this->assertSame('no_coordinates', $datasets['obitos-iml']['status']);
        $this->assertSame(1, $datasets['obitos-iml']['total']);
        $this->assertSame('no_data', $datasets['dados-criminais']['status']);
        $this->assertSame(0, $datasets['dados-criminais']['total']);
    }

    public function test_mapeia_apenas_coordenadas_validas_em_sao_paulo_sem_expor_dados_pessoais(): void
    {
        $this->createMdip([
            'num_bo' => 'BO-RESERVADO', 'idade_pessoa' => 40, 'sexo_pessoa' => 'Masculino',
            'logradouro' => 'ENDEREÇO QUE NÃO DEVE SER ENVIADO', 'valores_originais' => ['dado' => 'reservado'],
        ]);
        $this->createMdip(['latitude' => 0, 'longitude' => 0]);
        $this->createMdip(['latitude' => null, 'longitude' => -46.63]);
        $this->createMdip(['latitude' => -22.90, 'longitude' => -43.20]);
        $this->createMdip(['latitude' => 89, 'longitude' => 170]);

        $response = $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&zoom=15');

        $response->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.geocoded', 1)
            ->assertJsonPath('meta.without_coordinates', 4)
            ->assertJsonPath('meta.in_view', 1)
            ->assertJsonCount(1, 'features')
            ->assertJsonPath('features.0.geometry.type', 'Point')
            ->assertJsonPath('features.0.geometry.coordinates', [-46.63, -23.55])
            ->assertJsonPath('features.0.properties.count', 1)
            ->assertJsonPath('features.0.properties.cluster', false)
            ->assertDontSee('BO-RESERVADO')
            ->assertDontSee('ENDEREÇO QUE NÃO DEVE SER ENVIADO')
            ->assertJsonMissingPaths([
                'features.0.properties.num_bo', 'features.0.properties.idade_pessoa',
                'features.0.properties.sexo_pessoa', 'features.0.properties.logradouro',
                'features.0.properties.valores_originais',
            ]);
    }

    public function test_agrupa_repeticoes_legitimas_e_preserva_contagem_na_area_visivel(): void
    {
        $this->createMdip();
        $this->createMdip();
        $this->createMdip(['municipio_circunscricao' => 'CAMPINAS', 'latitude' => -22.90, 'longitude' => -47.06]);

        $response = $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'mortes-intervencao-policial', 'west' => -46.9, 'south' => -23.9,
            'east' => -46.3, 'north' => -23.4, 'zoom' => 12,
        ]));

        $response->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.geocoded', 3)
            ->assertJsonPath('meta.in_view', 2)
            ->assertJsonPath('meta.groups', 1)
            ->assertJsonCount(1, 'features')
            ->assertJsonPath('features.0.properties.count', 2)
            ->assertJsonPath('features.0.properties.cluster', true);
        $this->assertSame(2, array_sum(array_column(array_column($response->json('features'), 'properties'), 'count')));
    }

    public function test_aplica_os_filtros_de_periodo_municipio_e_natureza_em_conjunto(): void
    {
        $this->createMdip(['natureza_apurada' => 'HOMICÍDIO', 'data_fato' => '2026-01-31']);
        $this->createMdip(['natureza_apurada' => 'OUTRA NATUREZA', 'data_fato' => '2026-01-10']);
        $this->createMdip(['natureza_apurada' => 'HOMICÍDIO', 'data_fato' => '2026-02-01']);
        $this->createMdip(['natureza_apurada' => 'HOMICÍDIO', 'municipio_circunscricao' => 'CAMPINAS']);

        $response = $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'mortes-intervencao-policial', 'start_date' => '2026-01-10',
            'end_date' => '2026-01-31', 'municipality' => 'S.PAULO', 'nature' => 'HOMICÍDIO',
        ]));

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.in_view', 1)
            ->assertJsonPath('features.0.properties.municipality', 'S.PAULO')
            ->assertJsonPath('features.0.properties.nature', 'HOMICÍDIO')
            ->assertJsonPath('monthly', [['month' => '2026-01', 'count' => 1]])
            ->assertJsonPath('top_municipalities', [['name' => 'S.PAULO', 'count' => 1]]);
    }

    public function test_filtros_textuais_sao_valores_literais_e_nao_fragmentos_sql(): void
    {
        $this->createMdip();

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'mortes-intervencao-policial', 'municipality' => "S.PAULO' OR 1=1 --",
        ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'features');
    }

    public function test_graficos_incluem_registros_sem_coordenadas_que_continuam_no_total_do_recorte(): void
    {
        $this->createMdip();
        $this->createMdip([
            'latitude' => null, 'longitude' => null, 'municipio_circunscricao' => 'CAMPINAS',
            'data_fato' => '2026-02-10',
        ]);

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.geocoded', 1)
            ->assertJsonPath('monthly', [
                ['month' => '2026-01', 'count' => 1],
                ['month' => '2026-02', 'count' => 1],
            ])
            ->assertJsonPath('top_municipalities', [
                ['name' => 'CAMPINAS', 'count' => 1],
                ['name' => 'S.PAULO', 'count' => 1],
            ]);
    }

    public function test_graficos_preservam_registro_sem_data_e_municipio_sem_inventar_um_mes(): void
    {
        $this->createMdip();
        $this->createMdip([
            'latitude' => null, 'longitude' => null, 'municipio_circunscricao' => null, 'data_fato' => null,
        ]);

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.geocoded', 1)
            ->assertJsonPath('monthly', [['month' => '2026-01', 'count' => 1]])
            ->assertJsonPath('top_municipalities', [
                ['name' => 'Não informado', 'count' => 1],
                ['name' => 'S.PAULO', 'count' => 1],
            ]);
    }

    public function test_cache_reutiliza_a_agregacao_espacial_e_separa_areas_visiveis_diferentes(): void
    {
        $this->createMdip();
        $spatialQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$spatialQueries): void {
            if (str_contains(strtoupper($query->sql), 'ROUND(LONGITUDE')) {
                $spatialQueries++;
            }
        });
        $url = '/api/v1/mapa/dados?dataset=mortes-intervencao-policial&zoom=12';

        $first = $this->getJson($url);
        $second = $this->getJson($url);

        $first->assertOk()->assertJsonPath('meta.in_view', 1);
        $second->assertOk();
        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, $spatialQueries);

        $this->getJson($url.'&west=-48&south=-23&east=-47&north=-22')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.in_view', 0)
            ->assertJsonCount(0, 'features');
        $this->assertSame(2, $spatialQueries);
    }

    public function test_dados_criminais_utilizam_data_de_registro_quando_data_da_ocorrencia_esta_ausente(): void
    {
        $this->createRecord(DadoCriminal::class, 'DadosCriminais', [
            'nome_municipio' => 'S.PAULO', 'data_ocorrencia_bo' => null, 'data_registro' => '2026-03-15',
            'natureza_apurada' => 'FURTO', 'latitude' => -23.55, 'longitude' => -46.63,
        ]);
        $this->createMdip();

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'dados-criminais', 'start_date' => '2026-03-15', 'end_date' => '2026-03-15',
        ]))
            ->assertOk()
            ->assertJsonPath('meta.dataset', 'dados-criminais')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('features.0.properties.date', '2026-03-15')
            ->assertJsonPath('features.0.properties.municipality', 'S.PAULO')
            ->assertJsonPath('monthly', [['month' => '2026-03', 'count' => 1]]);
    }

    public function test_aplica_rubrica_como_natureza_para_base_de_celulares(): void
    {
        $this->createRecord(CelularSubtraido::class, 'CelularesSubtraidos', [
            'nome_municipio' => 'S.PAULO', 'data_ocorrencia_bo' => '2026-01-10', 'rubrica' => 'FURTO',
            'latitude' => -23.55, 'longitude' => -46.63,
        ]);

        $this->getJson('/api/v1/mapa/dados?dataset=celulares-subtraidos&nature=FURTO')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('features.0.properties.nature', 'FURTO');
    }

    public function test_data_de_registro_nao_substitui_ocorrencia_preenchida_ao_filtrar_o_periodo(): void
    {
        $this->createRecord(DadoCriminal::class, 'DadosCriminais', [
            'nome_municipio' => 'S.PAULO', 'data_ocorrencia_bo' => '2026-04-10', 'data_registro' => '2026-03-15',
            'natureza_apurada' => 'FURTO', 'latitude' => -23.55, 'longitude' => -46.63,
        ]);
        $this->createRecord(DadoCriminal::class, 'DadosCriminais', [
            'nome_municipio' => 'CAMPINAS', 'data_ocorrencia_bo' => null, 'data_registro' => '2026-03-15',
            'natureza_apurada' => 'ROUBO', 'latitude' => -22.90, 'longitude' => -47.06,
        ]);

        $this->getJson('/api/v1/mapa/dados?dataset=dados-criminais&start_date=2026-03-15&end_date=2026-03-15')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.in_view', 1)
            ->assertJsonPath('features.0.properties.municipality', 'CAMPINAS')
            ->assertJsonPath('features.0.properties.date', '2026-03-15');

        $this->getJson('/api/v1/mapa/dados?dataset=dados-criminais&start_date=2026-04-10&end_date=2026-04-10')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.in_view', 1)
            ->assertJsonPath('features.0.properties.municipality', 'S.PAULO')
            ->assertJsonPath('features.0.properties.date', '2026-04-10');
    }

    /** @param class-string<Model> $modelClass */
    #[TestWith(['veiculos-subtraidos', VeiculoSubtraido::class, 'VeiculosSubtraidos', 'rubrica'])]
    #[TestWith(['objetos-subtraidos', ObjetoSubtraido::class, 'ObjetosSubtraidos', 'rubrica'])]
    #[TestWith(['produtividade-policial', ProdutividadePolicial::class, 'Produtividade', 'natureza_apurada'])]
    public function test_bases_consultam_sua_propria_origem_e_natureza(string $dataset, string $modelClass, string $folder, string $natureColumn): void
    {
        $this->createRecord($modelClass, $folder, [
            'nome_municipio' => 'CAMPINAS', 'data_ocorrencia_bo' => '2026-05-20', $natureColumn => 'NATUREZA DE TESTE',
            'latitude' => -22.90, 'longitude' => -47.06,
        ]);

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => $dataset, 'nature' => 'NATUREZA DE TESTE', 'municipality' => 'CAMPINAS',
        ]))
            ->assertOk()
            ->assertJsonPath('meta.dataset', $dataset)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.geocoded', 1)
            ->assertJsonPath('features.0.properties.nature', 'NATUREZA DE TESTE')
            ->assertJsonPath('features.0.properties.date', '2026-05-20')
            ->assertJsonPath('monthly', [['month' => '2026-05', 'count' => 1]]);
    }

    public function test_base_sem_coordenadas_informa_total_e_nao_inventa_pontos(): void
    {
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-01-10 14:00:00']);

        $this->getJson('/api/v1/mapa/dados?dataset=obitos-iml')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.geocoded', 0)
            ->assertJsonPath('meta.without_coordinates', 1)
            ->assertJsonCount(0, 'features');
    }

    public function test_iml_exibe_evolucao_mensal_e_preserva_registros_sem_data_no_total(): void
    {
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-02-20 23:59:59']);
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-01-10 12:00:00']);
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-01-31 23:59:59']);
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => null]);

        $this->getJson('/api/v1/mapa/dados?dataset=obitos-iml')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.geocoded', 0)
            ->assertJsonPath('meta.without_coordinates', 4)
            ->assertJsonPath('meta.min_date', '2026-01-10')
            ->assertJsonPath('meta.max_date', '2026-02-20')
            ->assertJsonPath('monthly', [
                ['month' => '2026-01', 'count' => 2],
                ['month' => '2026-02', 'count' => 1],
            ])
            ->assertJsonPath('top_municipalities', [])
            ->assertJsonCount(0, 'features');
    }

    #[TestWith(['start_date', '2014-12-31'])]
    #[TestWith(['start_date', '2026-02-21'])]
    #[TestWith(['end_date', '2014-12-31'])]
    #[TestWith(['end_date', '2026-02-21'])]
    public function test_retorna_422_para_datas_fora_do_periodo_disponivel(string $field, string $date): void
    {
        $this->createMdip();
        $this->createMdip(['data_fato' => '2026-02-20']);

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'mortes-intervencao-policial', $field => $date,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                $field => 'A data deve estar entre 01/01/2015 e 20/02/2026.',
            ]);
    }

    public function test_aceita_as_datas_limite_e_inclui_o_ultimo_dia_completo(): void
    {
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-01-10 12:00:00']);
        $this->createRecord(ObitoIml::class, 'ObitosIML', ['data_entrada_iml' => '2026-02-20 23:59:59']);

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'obitos-iml', 'start_date' => '2026-01-10', 'end_date' => '2026-02-20',
        ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.min_date', '2026-01-10')
            ->assertJsonPath('meta.max_date', '2026-02-20')
            ->assertJsonPath('monthly', [
                ['month' => '2026-01', 'count' => 1],
                ['month' => '2026-02', 'count' => 1],
            ]);
    }

    public function test_limites_de_data_correspondem_a_base_selecionada(): void
    {
        $this->createMdip();
        $this->createRecord(CelularSubtraido::class, 'CelularesSubtraidos', [
            'nome_municipio' => 'S.PAULO', 'data_ocorrencia_bo' => '2026-04-10', 'rubrica' => 'FURTO',
            'latitude' => -23.55, 'longitude' => -46.63,
        ]);

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&start_date=2026-04-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'start_date' => 'A data deve estar entre 01/01/2015 e 10/01/2026.',
            ]);

        $this->getJson('/api/v1/mapa/dados?dataset=celulares-subtraidos&start_date=2026-04-10')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_limites_de_data_utilizam_registro_somente_na_ausencia_da_data_da_ocorrencia(): void
    {
        $this->createRecord(DadoCriminal::class, 'DadosCriminais', [
            'data_ocorrencia_bo' => null, 'data_registro' => '2026-03-15',
        ]);
        $this->createRecord(DadoCriminal::class, 'DadosCriminais', [
            'data_ocorrencia_bo' => '2026-03-20', 'data_registro' => '2026-01-01',
        ]);

        $this->getJson('/api/v1/mapa/filtros?dataset=dados-criminais')
            ->assertOk()
            ->assertJsonPath('min_date', '2026-03-15')
            ->assertJsonPath('max_date', '2026-03-20');

        $this->getJson('/api/v1/mapa/dados?dataset=dados-criminais&start_date=2026-03-21')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'start_date' => 'A data deve estar entre 01/01/2015 e 20/03/2026.',
            ]);
    }

    public function test_metadados_preservam_datas_reais_e_limitam_o_filtro_a_partir_de_2015(): void
    {
        $this->createMdip(['data_fato' => '2014-12-31']);
        $this->createMdip(['data_fato' => '2015-01-01']);
        $this->createMdip();

        $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('min_date', '2014-12-31')
            ->assertJsonPath('max_date', '2026-01-10')
            ->assertJsonPath('filter_min_date', '2015-01-01')
            ->assertJsonPath('filter_max_date', '2026-01-10');

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&start_date=2015-01-01&end_date=2026-01-10')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.min_date', '2015-01-01')
            ->assertJsonPath('monthly', [
                ['month' => '2015-01', 'count' => 1],
                ['month' => '2026-01', 'count' => 1],
            ]);
    }

    #[TestWith(['2015-01-01'])]
    #[TestWith(['2015-06-15'])]
    #[TestWith(['2015-12-31'])]
    #[TestWith(['2026-01-09'])]
    public function test_aceita_datas_desde_2015_mesmo_antes_da_primeira_ocorrencia_da_base(string $date): void
    {
        $this->createMdip();

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'mortes-intervencao-policial', 'start_date' => $date, 'end_date' => $date,
        ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('monthly', []);
    }

    public function test_base_com_datas_somente_anteriores_a_2015_nao_disponibiliza_periodo_para_filtro(): void
    {
        $this->createMdip(['data_fato' => '2014-12-31']);

        $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('min_date', '2014-12-31')
            ->assertJsonPath('max_date', '2014-12-31')
            ->assertJsonPath('filter_min_date', null)
            ->assertJsonPath('filter_max_date', null);

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&start_date=2015-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'start_date' => 'Esta base não possui datas disponíveis para filtrar.',
            ]);
    }

    public function test_base_vazia_nao_disponibiliza_periodo_para_filtro(): void
    {
        $this->getJson('/api/v1/mapa/filtros?dataset=dados-criminais')
            ->assertOk()
            ->assertJsonPath('min_date', null)
            ->assertJsonPath('max_date', null)
            ->assertJsonPath('filter_min_date', null)
            ->assertJsonPath('filter_max_date', null);
    }

    public function test_retorna_422_para_filtro_de_data_em_base_sem_registros(): void
    {
        $this->getJson('/api/v1/mapa/dados?dataset=dados-criminais&start_date=2026-01-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'start_date' => 'Esta base não possui datas disponíveis para filtrar.',
            ]);
    }

    public function test_retorna_422_para_filtro_de_data_em_base_com_datas_nulas(): void
    {
        $this->createMdip(['data_fato' => null]);

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&end_date=2026-01-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'end_date' => 'Esta base não possui datas disponíveis para filtrar.',
            ]);
    }

    public function test_aceita_datas_vazias_em_base_sem_datas(): void
    {
        $this->createMdip(['data_fato' => null]);

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&start_date=&end_date=')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.min_date', null)
            ->assertJsonPath('meta.max_date', null);
    }

    public function test_base_padrao_e_validacao_de_datas_utilizam_a_mesma_base_disponivel(): void
    {
        $this->createMdip();

        $this->getJson('/api/v1/mapa/dados?start_date=2026-01-10&end_date=2026-01-10')
            ->assertOk()
            ->assertJsonPath('meta.dataset', 'mortes-intervencao-policial')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_movimentar_o_mapa_pode_buscar_apenas_pontos_sem_recalcular_indicadores(): void
    {
        $this->createMdip();
        $dashboardQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$dashboardQueries): void {
            if (str_contains($query->sql, ' AS month')) {
                $dashboardQueries++;
            }
        });

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&include_summary=0')
            ->assertOk()
            ->assertJsonPath('meta.dataset', 'mortes-intervencao-policial')
            ->assertJsonPath('meta.in_view', 1)
            ->assertJsonCount(1, 'features')
            ->assertJsonMissingPaths(['meta.total', 'meta.geocoded', 'monthly', 'top_municipalities']);

        $this->assertSame(0, $dashboardQueries);
    }

    public function test_cache_preserva_indicadores_ao_mudar_area_visivel(): void
    {
        $this->createMdip();
        $dashboardQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$dashboardQueries): void {
            if (str_contains($query->sql, ' AS month')) {
                $dashboardQueries++;
            }
        });

        $first = $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial');
        $second = $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&west=-48&south=-23&east=-47&north=-22');

        $first->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.in_view', 1);
        $second->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.in_view', 0);
        $this->assertSame($first->json('monthly'), $second->json('monthly'));
        $this->assertSame(1, $dashboardQueries);
    }

    /** @param array{nature?: string, municipality?: string, start_date?: string, end_date?: string} $filters */
    #[TestWith([['nature' => 'PRIMEIRA NATUREZA'], 'S.PAULO', '2026-01-10'])]
    #[TestWith([['municipality' => 'CAMPINAS'], 'CAMPINAS', '2026-02-10'])]
    #[TestWith([['start_date' => '2026-02-01'], 'CAMPINAS', '2026-02-10'])]
    #[TestWith([['end_date' => '2026-01-31'], 'S.PAULO', '2026-01-10'])]
    public function test_cache_de_um_recorte_nao_contamina_filtros_diferentes(array $filters, string $municipality, string $date): void
    {
        $this->createMdip(['natureza_apurada' => 'PRIMEIRA NATUREZA']);
        $this->createMdip([
            'natureza_apurada' => 'SEGUNDA NATUREZA', 'municipio_circunscricao' => 'CAMPINAS',
            'data_fato' => '2026-02-10', 'latitude' => -22.90, 'longitude' => -47.06,
        ]);
        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/mapa/dados?'.http_build_query(['dataset' => 'mortes-intervencao-policial', ...$filters]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.geocoded', 1)
            ->assertJsonPath('meta.in_view', 1)
            ->assertJsonCount(1, 'features')
            ->assertJsonPath('features.0.properties.municipality', $municipality)
            ->assertJsonPath('features.0.properties.date', $date);
    }

    public function test_nova_importacao_atualiza_limites_e_resultados_em_cache(): void
    {
        $this->createMdip();
        $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('max_date', '2026-01-10');
        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->createMdip(['data_fato' => '2026-02-20']);

        $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('max_date', '2026-02-20');
        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial&end_date=2026-02-20')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.in_view', 2);
    }

    public function test_importacao_em_outra_base_preserva_as_consultas_em_cache(): void
    {
        $this->createMdip();
        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk();
        $this->createRecord(CelularSubtraido::class, 'CelularesSubtraidos', ['data_ocorrencia_bo' => '2026-02-20']);
        $datasetQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$datasetQueries): void {
            if (str_contains($query->sql, 'mortes_intervencao_policial')) {
                $datasetQueries++;
            }
        });

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.in_view', 1);

        $this->assertSame(0, $datasetQueries);
    }

    public function test_reimportacao_do_mesmo_arquivo_atualiza_cache_sem_alterar_quantidade_de_registros(): void
    {
        $record = $this->createMdip();
        $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('min_date', '2026-01-10');
        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('features.0.properties.municipality', 'S.PAULO');
        $record->update(['data_fato' => '2026-02-20', 'municipio_circunscricao' => 'CAMPINAS']);
        ImportacaoDadoCriminal::query()->whereKey($record->importacao_id)->update(['sha256' => hash('sha256', 'arquivo-atualizado')]);

        $this->getJson('/api/v1/mapa/filtros?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('min_date', '2026-02-20')
            ->assertJsonPath('max_date', '2026-02-20')
            ->assertJsonPath('municipalities', ['CAMPINAS']);
        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('features.0.properties.date', '2026-02-20')
            ->assertJsonPath('features.0.properties.municipality', 'CAMPINAS');
    }

    public function test_area_visivel_fora_do_estado_dispensa_consulta_espacial(): void
    {
        $this->createMdip();
        $spatialQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$spatialQueries): void {
            if (str_contains(strtoupper($query->sql), 'ROUND(LONGITUDE')) {
                $spatialQueries++;
            }
        });

        $this->getJson('/api/v1/mapa/dados?'.http_build_query([
            'dataset' => 'mortes-intervencao-policial', 'include_summary' => 0,
            'west' => -10, 'south' => 10, 'east' => -9, 'north' => 11,
        ]))
            ->assertOk()
            ->assertJsonPath('meta.in_view', 0)
            ->assertJsonPath('meta.groups', 0)
            ->assertJsonCount(0, 'features');

        $this->assertSame(0, $spatialQueries);
    }

    public function test_comando_prepara_o_cache_da_base_para_a_primeira_consulta(): void
    {
        $this->createMdip();

        $this->artisan('mapa:aquecer-cache', ['--dataset' => ['mortes-intervencao-policial']])
            ->assertSuccessful();

        $aggregationQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$aggregationQueries): void {
            if (str_contains($query->sql, ' AS month') || str_contains(strtoupper($query->sql), 'ROUND(LONGITUDE')) {
                $aggregationQueries++;
            }
        });

        $this->getJson('/api/v1/mapa/dados?dataset=mortes-intervencao-policial')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.in_view', 1);

        $this->assertSame(0, $aggregationQueries);
    }

    public function test_comando_rejeita_base_inexistente(): void
    {
        $this->artisan('mapa:aquecer-cache', ['--dataset' => ['base-inexistente']])
            ->assertFailed();
    }

    #[TestWith([['dataset' => 'base-inexistente'], 'dataset'])]
    #[TestWith([['zoom' => 30], 'zoom'])]
    #[TestWith([['start_date' => '31/02/2026'], 'start_date'])]
    #[TestWith([['start_date' => '2026-02-01', 'end_date' => '2026-01-01'], 'end_date'])]
    #[TestWith([['west' => 181], 'west'])]
    #[TestWith([['south' => -91], 'south'])]
    #[TestWith([['west' => -45, 'east' => -50], 'east'])]
    #[TestWith([['south' => -20, 'north' => -24], 'north'])]
    #[TestWith([['include_summary' => 'invalido'], 'include_summary'])]
    public function test_retorna_422_para_filtros_invalidos(array $parameters, string $field): void
    {
        $this->getJson('/api/v1/mapa/dados?'.http_build_query($parameters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    /** @param array<string, mixed> $attributes */
    private function createMdip(array $attributes = []): MorteIntervencaoPolicial
    {
        return $this->createRecord(MorteIntervencaoPolicial::class, 'MorteInterfPolicial', array_replace([
            'municipio_circunscricao' => 'S.PAULO', 'natureza_apurada' => 'MORTE DECORRENTE DE INTERVENÇÃO POLICIAL',
            'data_fato' => '2026-01-10', 'latitude' => -23.55, 'longitude' => -46.63,
        ], $attributes));
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $attributes
     */
    private function createRecord(string $modelClass, string $folder, array $attributes): Model
    {
        $ordinal = ImportacaoDadoCriminal::query()->count() + 1;
        $path = $folder.'/teste-'.$ordinal.'.xlsx';
        $import = ImportacaoDadoCriminal::query()->create([
            'caminho' => $path, 'pasta' => $folder, 'sha256' => hash('sha256', $path), 'tamanho' => 100,
            'registros' => 1, 'importado_em' => '2026-11-18 12:00:00',
        ]);

        return $modelClass::query()->create(array_replace([
            'importacao_id' => $import->getKey(), 'aba' => 'DADOS', 'linha' => 2,
        ], $attributes));
    }
}
