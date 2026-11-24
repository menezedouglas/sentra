<?php

namespace App\Services;

use App\Models\DadoCriminal;
use App\Models\VeiculoSubtraido;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

class CriminalDataNormalizer
{
    private const int SECONDS_PER_DAY = 86_400;

    private const string EXCEL_DATE_EPOCH = '1899-12-30 00:00:00';

    private const int INTEGER_MINIMUM = -2_147_483_648;

    private const int INTEGER_MAXIMUM = 2_147_483_647;

    private const int COORDINATE_DECIMAL_LIMIT = 100_000_000;

    private const int OTHER_DECIMAL_LIMIT = 10_000_000_000_000_000;

    private const int POSTAL_CODE_LENGTH = 8;

    private const int POSTAL_CODE_PREFIX_LENGTH = 5;

    private const string DECIMAL_CAST_PREFIX = 'decimal:';

    /** @var list<string> */
    private const array DATE_FORMATS = [
        '!d/m/Y H:i:s',
        '!d/m/Y H:i',
        '!d/m/Y',
        '!Y-m-d H:i:s',
        '!Y-m-d',
        '!m/d/Y',
    ];

    /** @var list<string> */
    private const array TIME_FORMATS = [
        '!H:i:s',
        '!H:i',
    ];

    /** @var array<string, string> */
    private const array HEADER_ALIASES = [
        'cod_ibge' => 'codigo_ibge',
        'cd_ibge' => 'codigo_ibge',
        'hora_ocorrencia' => 'hora_ocorrencia_bo',
        'coorporacao' => 'corporacao',
        'mes' => 'mes_registro_bo',
        'ano' => 'ano_registro_bo',
        'descr_cor_veiculo' => 'desc_cor_veiculo',
        'dataentradaiml' => 'data_entrada_iml',
        'anobo' => 'ano_bo',
        'numerobo' => 'numero_bo',
        'nomedelegaciaorigem' => 'nome_delegacia_origem',
        'numerolaudo' => 'numero_laudo',
        'anolaudo' => 'ano_laudo',
        'idadevitima' => 'idade_vitima',
        'tipoidade' => 'tipo_idade',
        'declaracaoobito' => 'declaracao_obito',
        'causamortis' => 'causa_mortis',
    ];

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string|null>
     */
    public function mapHeaders(array $values, Model $model, string $sheetName): array
    {
        $headers = [];
        $allowedColumns = array_diff($model->getFillable(), [
            'importacao_id',
            'aba',
            'linha',
            'categoria',
            'valores_originais',
        ]);
        $hasTwoCityColumns = $this->hasTwoCityColumns($values, $model);

        foreach ($values as $index => $value) {
            $header = trim(str_replace("\xEF\xBB\xBF", '', (string) $value));

            if ($header === '') {
                $headers[$index] = null;

                continue;
            }

            $column = $this->normalizeHeader($header, $model);

            if ($hasTwoCityColumns && $column === 'cidade' && ! in_array('cidade_bo', $headers, true)) {
                $column = 'cidade_bo';
            }

            if (! in_array($column, $allowedColumns, true)) {
                throw new RuntimeException("{$sheetName}: cabeçalho desconhecido '{$header}'. Atualize a migration/model antes de importar este layout.");
            }

            if (in_array($column, $headers, true)) {
                throw new RuntimeException("{$sheetName}: cabeçalho duplicado '{$header}'.");
            }

            $headers[$index] = $column;
        }

        if (! $this->hasOccurrenceIdentifier($headers)) {
            throw new RuntimeException("{$sheetName}: cabeçalho não contém número e ano do BO.");
        }

        return $headers;
    }

    /** @param array<int, mixed> $values */
    private function hasTwoCityColumns(array $values, Model $model): bool
    {
        if (! $model instanceof VeiculoSubtraido) {
            return false;
        }

        $cityHeaders = array_filter($values, function (mixed $header): bool {
            $headerName = strtoupper(trim((string) $header));

            return $headerName === 'CIDADE';
        });

        return count($cityHeaders) > 1;
    }

    /** @param array<int, string|null> $headers */
    private function hasOccurrenceIdentifier(array $headers): bool
    {
        $hasYear = in_array('ano_bo', $headers, true);
        $hasNumber = in_array('num_bo', $headers, true) || in_array('numero_bo', $headers, true);

        return $hasYear && $hasNumber;
    }

    /**
     * @param  array<int, mixed>  $values
     * @param  array<int, string|null>  $headers
     * @param  array<string, string>  $casts
     * @return array<string, string|int|null>
     */
    public function normalizeRecord(
        array $values,
        array $headers,
        array $casts,
        string $sheetName,
        int $lineNumber,
    ): array {
        $attributes = [];
        $originalValues = [];

        foreach ($values as $index => $value) {
            $column = $headers[$index] ?? null;

            if ($column === null) {
                if ($value !== null && $value !== '') {
                    throw new RuntimeException("{$sheetName}, linha {$lineNumber}: valor em coluna sem cabeçalho.");
                }

                continue;
            }

            $cast = $casts[$column] ?? null;

            try {
                $attributes[$column] = $this->normalizeValue($value, $column, $cast);
            } catch (RuntimeException) {
                $attributes[$column] = null;
                $originalValues[$column] = $value;
            }

            if ($this->preservesOriginalDate($value, $attributes[$column], $column, $cast)) {
                $originalValues[$column] = $value;
            }
        }

        $attributes['valores_originais'] = $originalValues === []
            ? null
            : json_encode($originalValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach ($headers as $column) {
            if ($column !== null && ! array_key_exists($column, $attributes)) {
                $attributes[$column] = null;
            }
        }

        return $attributes;
    }

    private function normalizeHeader(string $header, Model $model): string
    {
        $column = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($header))), '_');
        $column = str_replace('_circuncricao', '_circunscricao', $column);
        $column = self::HEADER_ALIASES[$column] ?? $column;

        if (! $model instanceof DadoCriminal) {
            return $column;
        }

        $criminalDataAliases = [
            'cidade' => 'nome_municipio',
            'data_comunicacao_bo' => 'data_registro',
            'descr_periodo' => 'desc_periodo',
        ];

        return $criminalDataAliases[$column] ?? $column;
    }

    private function preservesOriginalDate(mixed $value, string|int|null $normalizedValue, string $column, ?string $cast): bool
    {
        if (! is_string($value) || $normalizedValue === null) {
            return false;
        }

        return $this->isDateCast($cast) || str_starts_with($column, 'hora_');
    }

    private function normalizeValue(mixed $value, string $column, ?string $cast): string|int|null
    {
        if ($this->isMissingValue($value)) {
            return null;
        }

        if (str_starts_with($column, 'hora_')) {
            return $this->normalizeTime($value);
        }

        if ($this->isDateCast($cast)) {
            return $this->normalizeDate($value)->format($cast === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s');
        }

        if ($cast === 'integer') {
            return $this->normalizeInteger($value, $column);
        }

        if ($cast !== null && str_starts_with($cast, self::DECIMAL_CAST_PREFIX)) {
            $precision = (int) substr($cast, strlen(self::DECIMAL_CAST_PREFIX));

            return $this->normalizeDecimal($value, $column, $precision);
        }

        $text = trim((string) $value);

        return $column === 'cep' ? $this->normalizePostalCode($text) : $text;
    }

    private function isMissingValue(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (! is_string($value)) {
            return false;
        }

        $trimmedValue = trim($value);

        return $trimmedValue === '' || strcasecmp($trimmedValue, 'NULL') === 0;
    }

    private function isDateCast(?string $cast): bool
    {
        return in_array($cast, ['date', 'datetime'], true);
    }

    private function normalizeInteger(mixed $value, string $column): int
    {
        if (! is_numeric($value) || (float) $value !== (float) (int) $value) {
            throw new RuntimeException('Inteiro inválido.');
        }

        $integerValue = (int) $value;

        if (str_starts_with($column, 'cont_')) {
            return $integerValue;
        }

        if ($integerValue < self::INTEGER_MINIMUM || $integerValue > self::INTEGER_MAXIMUM) {
            throw new RuntimeException('Inteiro fora do intervalo.');
        }

        return $integerValue;
    }

    private function normalizeDecimal(mixed $value, string $column, int $precision): string
    {
        $number = is_string($value) ? str_replace(',', '.', trim($value)) : $value;

        if (! is_numeric($number)) {
            throw new RuntimeException('Número decimal inválido.');
        }

        $absoluteLimit = in_array($column, ['latitude', 'longitude'], true)
            ? self::COORDINATE_DECIMAL_LIMIT
            : self::OTHER_DECIMAL_LIMIT;
        $numericValue = (float) $number;

        if (! is_finite($numericValue) || abs($numericValue) >= $absoluteLimit) {
            throw new RuntimeException('Decimal fora do intervalo.');
        }

        return number_format($numericValue, $precision, '.', '');
    }

    private function normalizePostalCode(string $value): string
    {
        $digits = str_replace('-', '', $value);

        if (! ctype_digit($digits) || strlen($digits) > self::POSTAL_CODE_LENGTH) {
            return $value;
        }

        $digits = str_pad($digits, self::POSTAL_CODE_LENGTH, '0', STR_PAD_LEFT);

        return substr($digits, 0, self::POSTAL_CODE_PREFIX_LENGTH).'-'.substr($digits, self::POSTAL_CODE_PREFIX_LENGTH);
    }

    private function normalizeDate(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (is_int($value) || is_float($value)) {
            $secondsSinceEpoch = (int) round($value * self::SECONDS_PER_DAY);

            return (new DateTimeImmutable(self::EXCEL_DATE_EPOCH))->modify('+'.$secondsSinceEpoch.' seconds');
        }

        $date = $this->parseDateTime(trim((string) $value), self::DATE_FORMATS);

        if ($date !== null) {
            return $date;
        }

        throw new RuntimeException('Data inválida.');
    }

    private function normalizeTime(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s');
        }

        if ($value instanceof DateInterval) {
            return $value->format('%H:%I:%S');
        }

        if (is_numeric($value)) {
            $secondsSinceMidnight = (int) round((float) $value * self::SECONDS_PER_DAY) % self::SECONDS_PER_DAY;

            return gmdate('H:i:s', $secondsSinceMidnight);
        }

        $time = $this->parseDateTime(trim((string) $value), self::TIME_FORMATS);

        if ($time !== null) {
            return $time->format('H:i:s');
        }

        throw new RuntimeException('Hora inválida.');
    }

    /** @param list<string> $formats */
    private function parseDateTime(string $value, array $formats): ?DateTimeImmutable
    {
        foreach ($formats as $format) {
            $dateTime = DateTimeImmutable::createFromFormat($format, $value);

            if ($dateTime === false) {
                continue;
            }

            $errors = DateTimeImmutable::getLastErrors();

            if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                return $dateTime;
            }
        }

        return null;
    }
}
