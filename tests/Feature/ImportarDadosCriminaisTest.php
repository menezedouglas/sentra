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
use DateTimeImmutable;
use DOMDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;
use ZipArchive;

class ImportarDadosCriminaisTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_importa_as_sete_pastas_e_todas_as_abas_de_dados(): void
    {
        $root = $this->prepareDirectory();
        foreach ($this->headers() as $folder => $sheets) {
            if ($folder === 'ObitosIML') {
                $this->writeIml($root, [$this->imlRecord()]);

                continue;
            }
            $records = [];
            foreach ($sheets as $sheet => $headers) {
                $records[$sheet] = [$this->occurrenceRecord() + [
                    'QTDE (GRAMAS)' => 12.345,
                    'QTDE (GRAMAS) ARRED' => 12.35,
                    'COORPORAÇÃO' => 'PM',
                    'SITUAÇÃO' => 'EM SERVIÇO',
                    'MÊS ESTATISTICA' => new FormulaCell('=MONTH(Q2)', 1),
                    'ANO ESTATISTICA' => new FormulaCell('=YEAR(Q2)', 2013),
                    'DATA_FATO' => new DateTimeImmutable('2013-01-02'),
                ]];
            }
            $this->writeWorkbook($root, $folder, 'dados_2026.xlsx', $records);
        }

        $output = new BufferedOutput;
        $exitCode = Artisan::call('dados-criminais:importar', ['--caminho' => $root, '--lote' => 1], $output);
        $this->assertSame(0, $exitCode, $output->fetch());

        $this->assertDatabaseCount(DadoCriminal::class, 2);
        $this->assertDatabaseCount(CelularSubtraido::class, 1);
        $this->assertDatabaseCount(VeiculoSubtraido::class, 1);
        $this->assertDatabaseCount(ObjetoSubtraido::class, 3);
        $this->assertDatabaseCount(MorteIntervencaoPolicial::class, 1);
        $this->assertDatabaseCount(ObitoIml::class, 1);
        $this->assertDatabaseCount(ProdutividadePolicial::class, 8);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 7);
        $this->assertDatabaseHas(ProdutividadePolicial::class, ['qtde_gramas' => 12.345, 'codigo_ibge' => '3550308']);
        $this->assertDatabaseHas(MorteIntervencaoPolicial::class, [
            'corporacao' => 'PM', 'situacao' => 'EM SERVIÇO', 'mes_estatistica' => 1,
            'ano_estatistica' => 2013, 'data_fato' => '2013-01-02',
        ]);
    }

    public function test_preserva_linhas_iguais_e_normaliza_datas_horas_cep_codigos_e_nulos(): void
    {
        $root = $this->prepareDirectory();
        $record = $this->occurrenceRecord() + [
            'DATA_OCORRENCIA_BO' => 46023, 'HORA_OCORRENCIA' => 0.625,
            'DATAHORA_REGISTRO_BO' => 46023.75, 'CEP' => 1234567,
            'CONT_OBJETO' => 3011359091, 'QUANTIDADE_OBJETO' => 2,
            'BAIRRO' => 'NULL', 'DESCR_CONDUTA' => '',
        ];
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'celulares.xlsx', ['CELULAR_2026' => [$record, $record]]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();

        $this->assertDatabaseCount(CelularSubtraido::class, 2);
        $this->assertDatabaseHas(CelularSubtraido::class, [
            'num_bo' => '000001-TESTE', 'data_ocorrencia_bo' => '2026-01-01',
            'datahora_registro_bo' => '2026-01-01 18:00:00', 'hora_ocorrencia_bo' => '15:00:00',
            'cep' => '01234-567', 'cont_objeto' => 3011359091, 'codigo_ibge' => '3550308',
            'bairro' => null, 'descr_conduta' => null,
        ]);
        $this->assertSame([2, 3], CelularSubtraido::query()->orderBy('linha')->pluck('linha')->all());
        $this->assertSame(2, ImportacaoDadoCriminal::query()->sole()->registros);
    }

    public function test_le_xls_textual_utf16_sem_bom_e_preserva_identificadores(): void
    {
        $root = $this->prepareDirectory();
        $this->writeIml($root, [
            $this->imlRecord(),
            array_replace($this->imlRecord(), ['NumeroBO' => '000043-TESTE', 'CausaMortis' => '=Texto literal de teste']),
        ]);

        $output = new BufferedOutput;
        $exitCode = Artisan::call('dados-criminais:importar', ['--caminho' => $root], $output);
        $this->assertSame(0, $exitCode, $output->fetch());

        $this->assertDatabaseHas(ObitoIml::class, [
            'data_entrada_iml' => '2026-01-05 17:35:00', 'ano_bo' => 2025,
            'numero_bo' => '000042-TESTE', 'numero_laudo' => '00017', 'idade_vitima' => 3,
            'tipo_idade' => 'MESES', 'declaracao_obito' => '001234567', 'conclusao' => null,
            'causa_mortis' => 'Texto com acentuação; informação de teste.',
        ]);
        $this->assertDatabaseCount(ObitoIml::class, 2);
        $this->assertDatabaseHas(ObitoIml::class, ['numero_bo' => '000043-TESTE', 'causa_mortis' => '=Texto literal de teste']);
    }

    public function test_pula_arquivo_inalterado_e_importa_arquivo_adicional(): void
    {
        $root = $this->prepareDirectory();
        $this->travelTo('2026-11-18 10:00:00');
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'a.xlsx', ['CELULAR_2026' => [$this->occurrenceRecord()]]);
        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();
        $original = CelularSubtraido::query()->sole();
        $checkpoint = ImportacaoDadoCriminal::query()->sole();
        $this->travelTo('2026-11-18 11:00:00');
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'b.xlsx', [
            'CELULAR_2026' => [array_replace($this->occurrenceRecord(), ['NUM_BO' => 'NOVO-0002'])],
        ]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();

        $this->assertDatabaseCount(CelularSubtraido::class, 2);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 2);
        $this->assertModelExists($original);
        $this->assertSame($checkpoint->getRawOriginal('importado_em'), $checkpoint->fresh()->getRawOriginal('importado_em'));
        $this->assertDatabaseHas(CelularSubtraido::class, ['num_bo' => 'NOVO-0002']);
    }

    public function test_preserva_textos_qualitativos_em_campos_tipados_sem_perder_a_linha(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'MorteInterfPolicial', 'mdip.xlsx', [
            'MDIP_2013_A_2026' => [array_replace($this->occurrenceRecord(), [
                'ID_DELEGACIA' => 'REGISTRADO NA PF',
                'DATA_FATO' => 'NÃO INFORMADO',
                'HORA_FATO' => 'A NOITE',
                'LATITUDE' => 'CRIME MILITAR',
                'LONGITUDE' => 999999999999,
            ])],
        ]);
        $this->writeWorkbook($root, 'DadosCriminais', 'dados.xlsx', [
            'JAN-JUN_2026' => [$this->occurrenceRecord() + ['LATITUDE' => '-']],
        ]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();

        $mdip = MorteIntervencaoPolicial::query()->sole();
        $this->assertNull($mdip->id_delegacia);
        $this->assertNull($mdip->data_fato);
        $this->assertNull($mdip->hora_fato);
        $this->assertNull($mdip->latitude);
        $this->assertNull($mdip->longitude);
        $this->assertSame('REGISTRADO NA PF', $mdip->valores_originais['id_delegacia']);
        $this->assertSame('NÃO INFORMADO', $mdip->valores_originais['data_fato']);
        $this->assertSame('A NOITE', $mdip->valores_originais['hora_fato']);
        $this->assertSame('CRIME MILITAR', $mdip->valores_originais['latitude']);
        $this->assertSame(999999999999, $mdip->valores_originais['longitude']);
        $dado = DadoCriminal::query()->sole();
        $this->assertNull($dado->latitude);
        $this->assertSame('-', $dado->valores_originais['latitude']);
    }

    public function test_preserva_textos_temporais_originais_e_normaliza_decimais_com_virgula(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'dados.xlsx', [
            'CELULAR_2026' => [array_replace($this->occurrenceRecord(), [
                'DATA_OCORRENCIA_BO' => '15/03/2026', 'HORA_OCORRENCIA' => '09:35',
                'DATAHORA_REGISTRO_BO' => '15/03/2026 09:35:40',
                'LATITUDE' => '-23,5501', 'LONGITUDE' => '-46,6302',
            ])],
        ]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();

        $this->assertDatabaseHas(CelularSubtraido::class, [
            'data_ocorrencia_bo' => '2026-03-15', 'hora_ocorrencia_bo' => '09:35:00',
            'datahora_registro_bo' => '2026-03-15 09:35:40',
        ]);
        $record = CelularSubtraido::query()->sole();
        $this->assertSame('-23.550100000000', $record->latitude);
        $this->assertSame('-46.630200000000', $record->longitude);
        $this->assertSame([
            'data_ocorrencia_bo' => '15/03/2026', 'hora_ocorrencia_bo' => '09:35',
            'datahora_registro_bo' => '15/03/2026 09:35:40',
        ], $record->valores_originais);
    }

    public function test_reverte_lotes_anteriores_quando_formula_nao_tem_resultado_calculado(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'formula.xlsx', [
            'CELULAR_2026' => [
                $this->occurrenceRecord(),
                array_replace($this->occurrenceRecord(), ['ID_DELEGACIA' => new FormulaCell('=1+1')]),
            ],
        ]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root, '--lote' => 1])
            ->expectsOutputToContain('fórmula sem resultado calculado')
            ->assertFailed();

        $this->assertDatabaseCount(CelularSubtraido::class, 0);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 0);
    }

    /** @param list<string> $headers */
    #[TestWith([['ANO_BO', 'NUM_BO', 'NUM_BO'], 'cabeçalho duplicado'])]
    #[TestWith([['NUM_BO'], 'cabeçalho não contém número e ano do BO'])]
    #[TestWith([['ANO_BO'], 'cabeçalho não contém número e ano do BO'])]
    public function test_recusa_layout_sem_identificacao_univoca_do_bo(array $headers, string $message): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'invalido.xlsx', [
            'ABA_INVALIDA' => [$this->occurrenceRecord()],
        ], ['ABA_INVALIDA' => $headers]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertDatabaseCount(CelularSubtraido::class, 0);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 0);
    }

    public function test_nao_registra_importacao_quando_planilha_contem_apenas_documentacao(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'documentacao.xlsx', []);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])
            ->expectsOutputToContain('Nenhuma aba de dados reconhecida.')
            ->assertFailed();

        $this->assertDatabaseCount(CelularSubtraido::class, 0);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 0);
    }

    public function test_substitui_arquivo_alterado_e_remove_linhas_que_deixaram_de_existir(): void
    {
        $root = $this->prepareDirectory();
        $path = $this->writeWorkbook($root, 'CelularesSubtraidos', 'dados.xlsx', [
            'CELULAR_2026' => [$this->occurrenceRecord(), $this->occurrenceRecord(), $this->occurrenceRecord()],
        ]);
        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'dados.xlsx', [
            'CELULAR_2026' => [array_replace($this->occurrenceRecord(), ['NUM_BO' => 'CORRIGIDO-0001'])],
        ]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();

        $this->assertDatabaseCount(CelularSubtraido::class, 1);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 1);
        $this->assertDatabaseHas(CelularSubtraido::class, ['num_bo' => 'CORRIGIDO-0001']);
        $this->assertDatabaseMissing(CelularSubtraido::class, ['num_bo' => '000001-TESTE']);
        $this->assertSame(hash_file('sha256', $path), ImportacaoDadoCriminal::query()->sole()->sha256);
        $this->assertSame(1, ImportacaoDadoCriminal::query()->sole()->registros);
    }

    public function test_reverte_arquivo_alterado_com_erro_e_continua_os_arquivos_seguintes(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'a.xlsx', ['CELULAR_2026' => [$this->occurrenceRecord(), $this->occurrenceRecord()]]);
        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();
        $original = CelularSubtraido::query()->orderBy('id')->get()->toArray();
        $checkpoint = ImportacaoDadoCriminal::query()->sole()->toArray();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'a.xlsx', [
            'CELULAR_2026' => [array_replace($this->occurrenceRecord(), ['NUM_BO' => 'NAO-DEVE-FICAR'])],
            'ABA_COM_ERRO' => [['COLUNA_DESCONHECIDA' => 'valor']],
        ], ['ABA_COM_ERRO' => ['COLUNA_DESCONHECIDA']]);
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'z.xlsx', [
            'CELULAR_2026' => [array_replace($this->occurrenceRecord(), ['NUM_BO' => 'PROXIMO-ARQUIVO'])],
        ]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root, '--lote' => 1])->assertFailed();

        $this->assertSame($original, CelularSubtraido::query()->where('importacao_id', $checkpoint['id'])->orderBy('id')->get()->toArray());
        $this->assertSame($checkpoint, ImportacaoDadoCriminal::query()->findOrFail($checkpoint['id'])->toArray());
        $this->assertDatabaseMissing(CelularSubtraido::class, ['num_bo' => 'NAO-DEVE-FICAR']);
        $this->assertDatabaseHas(CelularSubtraido::class, ['num_bo' => 'PROXIMO-ARQUIVO']);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 2);
    }

    public function test_nao_conclui_checkpoint_de_arquivo_novo_com_layout_desconhecido(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'invalido.xlsx', [
            'ABA_COM_ERRO' => [['COLUNA_DESCONHECIDA' => 'valor']],
        ], ['ABA_COM_ERRO' => ['COLUNA_DESCONHECIDA']]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertFailed();

        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 0);
        $this->assertDatabaseCount(CelularSubtraido::class, 0);
    }

    public function test_filtra_as_pastas_e_os_arquivos_solicitados_no_terminal(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'selecionado.xlsx', ['CELULAR_2026' => [$this->occurrenceRecord()]]);
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'ignorado.xlsx', ['CELULAR_2026' => [$this->occurrenceRecord()]]);
        $this->writeWorkbook($root, 'VeiculosSubtraidos', 'selecionado.xlsx', ['VEICULOS_2026' => [$this->occurrenceRecord()]]);

        $this->artisan('dados-criminais:importar', [
            '--caminho' => $root, '--pasta' => ['CelularesSubtraidos'], '--arquivo' => ['selecionado.xlsx'],
        ])->assertSuccessful();

        $this->assertDatabaseCount(CelularSubtraido::class, 1);
        $this->assertDatabaseCount(VeiculoSubtraido::class, 0);
        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 1);
    }

    public function test_impede_duas_importacoes_simultaneas(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'CelularesSubtraidos', 'dados.xlsx', ['CELULAR_2026' => [$this->occurrenceRecord()]]);
        $lock = fopen(storage_path('framework/dados-criminais-import.lock'), 'c');
        flock($lock, LOCK_EX | LOCK_NB);

        try {
            $this->artisan('dados-criminais:importar', ['--caminho' => $root])
                ->expectsOutputToContain('Já existe uma importação em execução.')
                ->assertFailed();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        $this->assertDatabaseCount(ImportacaoDadoCriminal::class, 0);
        $this->assertDatabaseCount(CelularSubtraido::class, 0);
    }

    public function test_importa_aliases_historicos_e_duas_colunas_cidade_dos_veiculos(): void
    {
        $root = $this->prepareDirectory();
        $this->writeWorkbook($root, 'DadosCriminais', 'dados_2022.xlsx', [
            'DADOS_2022' => [$this->occurrenceRecord() + [
                'CIDADE' => 'CIDADE DOS FATOS',
                'DATA_COMUNICACAO_BO' => '26/08/2022',
                'DESCR_PERIODO' => 'À noite',
                'NOME_DELEGACIA_CIRCUNCRIÇÃO' => 'DELEGACIA CIRCUNSCRIÇÃO',
            ]],
        ], ['DADOS_2022' => ['ANO_BO', 'NUM_BO', 'CIDADE', 'DATA_COMUNICACAO_BO', 'DESCR_PERIODO', 'NOME_DELEGACIA_CIRCUNCRIÇÃO']]);
        $this->writeWorkbook($root, 'VeiculosSubtraidos', 'veiculos_2024.xlsx', [
            'VEICULOS_2024' => [$this->occurrenceRecord() + [
                2 => 'CIDADE DO BO', 3 => 'CIDADE DO VEÍCULO',
                'DESCR_ESPECIE' => 'PASSAGEIRO', 'DESCR_SUBESPECIE' => 'AUTOMÓVEL',
                'MES' => 8, 'ANO' => 2024, 'DESCR_COR_VEICULO' => 'AZUL',
            ]],
        ], ['VEICULOS_2024' => ['ANO_BO', 'NUM_BO', 'CIDADE', 'CIDADE', 'DESCR_ESPECIE', 'DESCR_SUBESPECIE', 'MES', 'ANO', 'DESCR_COR_VEICULO']]);

        $this->artisan('dados-criminais:importar', ['--caminho' => $root])->assertSuccessful();

        $this->assertDatabaseHas(DadoCriminal::class, [
            'nome_municipio' => 'CIDADE DOS FATOS', 'data_registro' => '2022-08-26',
            'desc_periodo' => 'À noite', 'nome_delegacia_circunscricao' => 'DELEGACIA CIRCUNSCRIÇÃO',
        ]);
        $this->assertDatabaseHas(VeiculoSubtraido::class, [
            'cidade_bo' => 'CIDADE DO BO', 'cidade' => 'CIDADE DO VEÍCULO',
            'descr_especie' => 'PASSAGEIRO', 'descr_subespecie' => 'AUTOMÓVEL',
            'mes_registro_bo' => 8, 'ano_registro_bo' => 2024, 'desc_cor_veiculo' => 'AZUL',
        ]);
    }

    private function prepareDirectory(): string
    {
        Storage::fake('local');
        $root = Storage::disk('local')->path('DadosCriminais_SP');
        $this->app->useStoragePath($root.'/runtime');
        File::ensureDirectoryExists(storage_path('framework'));
        foreach (array_keys($this->headers()) as $folder) {
            File::ensureDirectoryExists($root.'/'.$folder);
        }

        return $root;
    }

    /** @return array<string, array<string, list<string>>> */
    private function headers(): array
    {
        return json_decode(File::get(base_path('tests/Fixtures/dados-criminais-headers.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, int|string> */
    private function occurrenceRecord(): array
    {
        return ['ID_DELEGACIA' => 1, 'ANO_BO' => 2026, 'NUM_BO' => '000001-TESTE', 'COD IBGE' => 3550308, 'CD_IBGE' => 3550308];
    }

    /** @return array<string, int|string> */
    private function imlRecord(): array
    {
        return [
            'DataEntradaIML' => '05/01/2026 17:35:00', 'AnoBO' => 2025, 'NumeroBO' => '000042-TESTE',
            'NomeDelegaciaOrigem' => 'DELEGACIA DE TESTE', 'NumeroLaudo' => '00017', 'AnoLaudo' => 2026,
            'IdadeVitima' => 3, 'TipoIdade' => 'MESES', 'Conclusao' => '', 'DeclaracaoObito' => '001234567',
            'CausaMortis' => 'Texto com acentuação; informação de teste.',
        ];
    }

    /**
     * @param  array<string, list<array<int|string, mixed>>>  $recordsBySheet
     * @param  array<string, list<string>>  $customHeaders
     */
    private function writeWorkbook(string $root, string $folder, string $filename, array $recordsBySheet, array $customHeaders = []): string
    {
        $path = $root.'/'.$folder.'/'.$filename;
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('METODOLOGIA');
        $writer->addRow(Row::fromValues(['Texto auxiliar sem dados a importar.']));
        $writer->addNewSheetAndMakeItCurrent()->setName('DICIONARIO DE DADOS');
        $writer->addRow(Row::fromValues(['CAMPO', 'SIGNIFICADO']));
        $writer->addNewSheetAndMakeItCurrent()->setName('Campos da Tabela');
        $writer->addRow(Row::fromValues(['Documentação dos campos.']));
        $writer->addNewSheetAndMakeItCurrent()->setName('CAMPOS_DA_TABELA_SPDADOS');
        $writer->addRow(Row::fromValues(['Descrição dos campos do layout histórico.']));
        $formulaResults = [];
        foreach ($recordsBySheet as $sheet => $records) {
            $headers = $customHeaders[$sheet] ?? $this->headers()[$folder][$sheet];
            $writer->addNewSheetAndMakeItCurrent()->setName($sheet);
            $writer->addRow(Row::fromValues($headers));
            foreach ($records as $record) {
                $cells = [];
                foreach ($headers as $index => $header) {
                    $value = $record[$index] ?? $record[$header] ?? null;
                    $style = $header === 'CEP' ? new Style(format: '00000\\-000') : null;
                    $cells[] = $value instanceof Cell ? $value : Cell::fromValue($value, $style);
                    if ($value instanceof FormulaCell && $value->getComputedValue() !== null) {
                        $formulaResults[substr($value->getValue(), 1)] = $value->getComputedValue();
                    }
                }
                $writer->addRow(new Row($cells));
            }
        }
        $writer->close();

        if ($formulaResults !== []) {
            $this->writeCachedFormulaResults($path, $formulaResults);
        }

        return $path;
    }

    /** @param array<string, mixed> $results */
    private function writeCachedFormulaResults(string $path, array $results): void
    {
        $zip = new ZipArchive;
        $zip->open($path);
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if (! preg_match('#^xl/worksheets/sheet[0-9]+\\.xml$#', $name)) {
                continue;
            }
            $document = new DOMDocument;
            $document->loadXML($zip->getFromName($name));
            foreach ($document->getElementsByTagName('f') as $formula) {
                if (array_key_exists($formula->textContent, $results)) {
                    $formula->parentNode->appendChild($document->createElementNS($formula->namespaceURI, 'v', (string) $results[$formula->textContent]));
                }
            }
            $zip->addFromString($name, $document->saveXML());
        }
        $zip->close();
    }

    /** @param list<array<string, int|string>> $records */
    private function writeIml(string $root, array $records): void
    {
        $stream = fopen('php://temp', 'r+');
        $headers = $this->headers()['ObitosIML']['DadosIML'];
        fputcsv($stream, $headers, "\t", escape: '');
        foreach ($records as $record) {
            fputcsv($stream, array_map(fn (string $header): int|string => $record[$header] ?? '', $headers), "\t", escape: '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        File::put($root.'/ObitosIML/DadosIML_20261.xls', mb_convert_encoding($content, 'UTF-16LE', 'UTF-8'));
    }
}
