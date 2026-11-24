<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

readonly class CrimeMapDataset
{
    /** @param class-string<Model> $modelClass */
    public function __construct(
        public string $id,
        public string $label,
        public string $color,
        public string $modelClass,
        public string $importFolder,
        public string $dateColumn,
        public ?string $municipalityColumn = null,
        public ?string $natureColumn = null,
        public ?string $fallbackDateColumn = null,
        public bool $supportsCoordinates = true,
    ) {}

    public function query(): Builder
    {
        return $this->modelClass::query()->toBase();
    }

    public function dateExpression(?string $tableAlias = null): string
    {
        $columnPrefix = $tableAlias === null ? '' : $tableAlias.'.';
        $dateColumn = $columnPrefix.$this->dateColumn;

        if ($this->fallbackDateColumn === null) {
            return $dateColumn;
        }

        $fallbackDateColumn = $columnPrefix.$this->fallbackDateColumn;

        return "COALESCE({$dateColumn}, {$fallbackDateColumn})";
    }
}
