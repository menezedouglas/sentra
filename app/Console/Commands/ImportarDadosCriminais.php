<?php

namespace App\Console\Commands;

use App\Models\CelularSubtraido;
use App\Models\DadoCriminal;
use App\Models\ImportacaoDadoCriminal;
use App\Models\MorteIntervencaoPolicial;
use App\Models\ObitoIml;
use App\Models\ObjetoSubtraido;
use App\Models\ProdutividadePolicial;
use App\Models\VeiculoSubtraido;
use App\Services\CriminalDataNormalizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\SheetInterface;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Throwable;

#[Signature('dados-criminais:importar
    {--caminho= : Diretório base (padrão: database/DadosCriminais_SP)}
    {--pasta=* : Importar somente estas pastas}
    {--arquivo=* : Importar somente estes nomes de arquivo}
    {--lote=500 : Registros por inserção (1 a 1000)}')]
#[Description('Importa as planilhas criminais de SP via Eloquent, sem repetir arquivos já concluídos')]
class ImportarDadosCriminais extends Command
{
    /** @var array<string, class-string<Model>> */
    private const array MODELS = [
        'DadosCriminais' => DadoCriminal::class,
        'CelularesSubtraidos' => CelularSubtraido::class,
        'VeiculosSubtraidos' => VeiculoSubtraido::class,
        'ObjetosSubtraidos' => ObjetoSubtraido::class,
        'MorteInterfPolicial' => MorteIntervencaoPolicial::class,
        'ObitosIML' => ObitoIml::class,
        'Produtividade' => ProdutividadePolicial::class,
    ];

    public function __construct(private CriminalDataNormalizer $normalizer)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! app()->runningInConsole() || ! in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
            $this->error('Este comando deve ser executado exclusivamente pelo terminal.');

            return self::FAILURE;
        }

        $options = $this->validatedOptions();

        if ($options === null) {
            return self::FAILURE;
        }

        $lock = fopen(storage_path('framework/dados-criminais-import.lock'), 'c');

        if ($lock === false) {
            $this->error('Não foi possível abrir o bloqueio da importação.');

            return self::FAILURE;
        }

        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $this->error('Já existe uma importação em execução.');

            return self::FAILURE;
        }

        try {
            return $this->importFolders($options['root'], $options['folders'], $options['batch_size']);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{root: string, folders: list<string>, batch_size: int}|null */
    private function validatedOptions(): ?array
    {
        $rootDirectory = realpath($this->option('caminho') ?: database_path('DadosCriminais_SP'));
        $batchSize = filter_var($this->option('lote'), FILTER_VALIDATE_INT);
        $folders = $this->option('pasta') ?: array_keys(self::MODELS);

        if ($rootDirectory === false || ! is_dir($rootDirectory)) {
            $this->error('Diretório de dados não encontrado.');

            return null;
        }

        if ($batchSize === false || $batchSize < 1 || $batchSize > 1000) {
            $this->error('--lote deve ser um inteiro entre 1 e 1000.');

            return null;
        }

        $unknownFolders = array_diff($folders, array_keys(self::MODELS));

        if ($unknownFolders !== []) {
            $this->error('Pastas desconhecidas: '.implode(', ', $unknownFolders));

            return null;
        }

        return [
            'root' => $rootDirectory,
            'folders' => array_values(array_unique($folders)),
            'batch_size' => $batchSize,
        ];
    }

    /** @param list<string> $folders */
    private function importFolders(string $rootDirectory, array $folders, int $batchSize): int
    {
        $hasFailures = false;
        $filesFound = 0;
        $filesImported = 0;
        $filesSkipped = 0;

        foreach ($this->importableFiles($rootDirectory, $folders) as [$folder, $file]) {
            $filesFound++;
            $relativePath = $folder.'/'.$file->getFilename();

            try {
                if ($this->importIfChanged($file->getPathname(), $relativePath, $folder, $batchSize)) {
                    $filesImported++;
                } else {
                    $filesSkipped++;
                }
            } catch (Throwable $exception) {
                $hasFailures = true;
                $message = $exception instanceof QueryException ? $exception->getPrevious()->getMessage() : $exception->getMessage();
                $this->error("Falha em {$relativePath}: {$message}");
            }
        }

        if ($filesFound === 0) {
            $this->error('Nenhum arquivo XLSX/XLS encontrado para os filtros informados.');

            return self::FAILURE;
        }

        $this->info("Arquivos concluídos: {$filesImported}; já importados: {$filesSkipped}.");

        return $hasFailures ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<string>  $folders
     * @return iterable<array{string, SplFileInfo}>
     */
    private function importableFiles(string $rootDirectory, array $folders): iterable
    {
        $selectedFilenames = $this->option('arquivo');

        foreach ($folders as $folder) {
            $directory = $rootDirectory.DIRECTORY_SEPARATOR.$folder;

            if (! is_dir($directory)) {
                $this->warn("Pasta ausente: {$folder}");

                continue;
            }

            $files = Finder::create()->files()->in($directory)->depth('== 0')->sortByName();

            foreach ($files as $file) {
                if (str_starts_with($file->getFilename(), '~$') || ! in_array(strtolower($file->getExtension()), ['xlsx', 'xls'], true)) {
                    continue;
                }

                if ($selectedFilenames && ! in_array($file->getFilename(), $selectedFilenames, true)) {
                    continue;
                }

                yield [$folder, $file];
            }
        }
    }

    private function importIfChanged(string $path, string $relativePath, string $folder, int $batchSize): bool
    {
        $checksum = hash_file('sha256', $path);

        if ($checksum === false) {
            throw new RuntimeException('Não foi possível calcular o SHA-256.');
        }

        $previousImport = ImportacaoDadoCriminal::query()->where('caminho', $relativePath)->first();

        if ($previousImport?->sha256 === $checksum) {
            $this->line("Já importado: {$relativePath}");

            return false;
        }

        $this->info("Importando: {$relativePath}");
        $recordCount = $this->importFile($path, $relativePath, $folder, $checksum, $batchSize, $previousImport);
        $this->info("Concluído: {$relativePath} ({$recordCount} registros)");

        return true;
    }

    private function importFile(
        string $path,
        string $relativePath,
        string $folder,
        string $checksum,
        int $batchSize,
        ?ImportacaoDadoCriminal $previousImport,
    ): int {
        $isTsv = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xls';

        if ($isTsv && $folder !== 'ObitosIML') {
            throw new RuntimeException('Formato XLS não reconhecido: apenas o TSV UTF-16 do IML é aceito.');
        }

        $reader = $isTsv
            ? new CsvReader(new CsvOptions(SHOULD_PRESERVE_EMPTY_ROWS: true, FIELD_DELIMITER: "\t"))
            : new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($isTsv ? 'php://filter/read=convert.iconv.UTF-16LE.UTF-8/resource='.$path : $path);

            return DB::transaction(function () use ($reader, $path, $relativePath, $folder, $checksum, $batchSize, $previousImport, $isTsv): int {
                $import = $this->saveCheckpoint($path, $relativePath, $folder, $checksum, $previousImport);
                $modelClass = self::MODELS[$folder];
                $model = new $modelClass;
                $model->newQuery()->where('importacao_id', $import->getKey())->delete();
                $recordCount = $this->importSheets($reader, $model, $import, $batchSize, $isTsv);

                if (hash_file('sha256', $path) !== $checksum) {
                    throw new RuntimeException('O arquivo foi alterado durante a leitura; execute novamente.');
                }

                $import->fill([
                    'registros' => $recordCount,
                    'importado_em' => now(),
                ])->save();

                return $recordCount;
            });
        } finally {
            $reader->close();
        }
    }

    private function saveCheckpoint(
        string $path,
        string $relativePath,
        string $folder,
        string $checksum,
        ?ImportacaoDadoCriminal $previousImport,
    ): ImportacaoDadoCriminal {
        $import = $previousImport ?? new ImportacaoDadoCriminal;
        $import->fill([
            'caminho' => $relativePath,
            'pasta' => $folder,
            'sha256' => $checksum,
            'tamanho' => filesize($path),
            'registros' => 0,
            'importado_em' => now(),
        ])->save();

        return $import;
    }

    private function importSheets(
        ReaderInterface $reader,
        Model $model,
        ImportacaoDadoCriminal $import,
        int $batchSize,
        bool $isTsv,
    ): int {
        $recordCount = 0;
        $recognizedSheets = 0;

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheetName = $isTsv ? 'IML' : $sheet->getName();

            if ($this->isDocumentationSheet($sheetName)) {
                continue;
            }

            $sheetRecordCount = $this->importSheet($sheet, $sheetName, $model, $import, $batchSize, $isTsv);

            if ($sheetRecordCount === null) {
                continue;
            }

            $recognizedSheets++;
            $recordCount += $sheetRecordCount;
            $this->line("  {$sheetName}: {$recordCount} registros acumulados");
        }

        if ($recognizedSheets === 0) {
            throw new RuntimeException('Nenhuma aba de dados reconhecida.');
        }

        return $recordCount;
    }

    private function importSheet(
        SheetInterface $sheet,
        string $sheetName,
        Model $model,
        ImportacaoDadoCriminal $import,
        int $batchSize,
        bool $isTsv,
    ): ?int {
        $headers = null;
        $batch = [];
        $recordCount = 0;
        $timestamp = now()->format('Y-m-d H:i:s');
        $casts = $model->getCasts();

        foreach ($sheet->getRowIterator() as $lineNumber => $row) {
            $values = $this->rowValues($row, $sheetName, $lineNumber, $isTsv);

            if ($this->isEmptyRow($values)) {
                continue;
            }

            if ($headers === null) {
                $headers = $this->normalizer->mapHeaders($values, $model, $sheetName);

                continue;
            }

            $record = [
                'importacao_id' => $import->getKey(),
                'aba' => $sheetName,
                'linha' => $lineNumber,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
                ...$this->normalizer->normalizeRecord($values, $headers, $casts, $sheetName, $lineNumber),
            ];

            if ($import->pasta === 'Produtividade') {
                $record['categoria'] = trim(preg_replace('/[_\s]+\d{4}$/u', '', $sheetName));
            }

            $batch[] = $record;
            $recordCount++;

            if (count($batch) >= $batchSize) {
                $model->newQuery()->insert($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $model->newQuery()->insert($batch);
        }

        return $headers === null ? null : $recordCount;
    }

    /** @return array<int, mixed> */
    private function rowValues(Row $row, string $sheetName, int $lineNumber, bool $isTsv): array
    {
        $values = [];

        foreach ($row->cells as $index => $cell) {
            if ($isTsv || ! $cell instanceof FormulaCell) {
                $values[$index] = $cell->getValue();

                continue;
            }

            $computedValue = $cell->getComputedValue();

            if ($computedValue === null) {
                throw new RuntimeException("{$sheetName}, linha {$lineNumber}: fórmula sem resultado calculado. Salve a planilha com os resultados antes de importar.");
            }

            $values[$index] = $computedValue;
        }

        return $values;
    }

    private function isDocumentationSheet(string $sheetName): bool
    {
        $normalizedName = preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($sheetName)));

        return preg_match('/METODOLOGIA|DICIONARIO|CAMPOS DA TABELA/', $normalizedName) === 1;
    }

    /** @param array<int, mixed> $values */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '') {
                return false;
            }
        }

        return true;
    }
}
