<?php

namespace App\Http\Requests;

use App\Services\CrimeMapService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CrimeMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'dataset' => ['sometimes', 'string', Rule::in(CrimeMapService::datasetIds())],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'municipality' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nature' => ['sometimes', 'nullable', 'string', 'max:500'],
            'west' => ['sometimes', 'numeric', 'between:-180,180'],
            'east' => ['sometimes', 'numeric', 'between:-180,180'],
            'south' => ['sometimes', 'numeric', 'between:-85,85'],
            'north' => ['sometimes', 'numeric', 'between:-85,85'],
            'zoom' => ['sometimes', 'numeric', 'between:0,22'],
            'include_summary' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(CrimeMapService $crimeMapService): array
    {
        return [function (Validator $validator) use ($crimeMapService): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateDateOrder($validator);
            $this->validateViewportBounds($validator);

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateAvailableDates($validator, $crimeMapService);
        }];
    }

    private function validateDateOrder(Validator $validator): void
    {
        if (! $this->filled('start_date') || ! $this->filled('end_date')) {
            return;
        }

        if ($this->input('start_date') <= $this->input('end_date')) {
            return;
        }

        $validator->errors()->add('end_date', 'A data final deve ser igual ou posterior à inicial.');
    }

    private function validateViewportBounds(Validator $validator): void
    {
        $west = (float) $this->input('west', CrimeMapService::BOUNDS[0]);
        $south = (float) $this->input('south', CrimeMapService::BOUNDS[1]);
        $east = (float) $this->input('east', CrimeMapService::BOUNDS[2]);
        $north = (float) $this->input('north', CrimeMapService::BOUNDS[3]);

        if ($west >= $east) {
            $validator->errors()->add('east', 'Os limites da área visível são inválidos.');
        }

        if ($south >= $north) {
            $validator->errors()->add('north', 'Os limites da área visível são inválidos.');
        }
    }

    private function validateAvailableDates(Validator $validator, CrimeMapService $crimeMapService): void
    {
        if (! $this->anyFilled(['start_date', 'end_date'])) {
            return;
        }

        $dateRange = $crimeMapService->filterDateRange($this->input('dataset'));

        foreach (['start_date', 'end_date'] as $field) {
            $this->validateDateWithinRange($validator, $field, $dateRange);
        }
    }

    /** @param array{min_date: ?string, max_date: ?string} $dateRange */
    private function validateDateWithinRange(Validator $validator, string $field, array $dateRange): void
    {
        if (! $this->filled($field)) {
            return;
        }

        if ($dateRange['min_date'] === null || $dateRange['max_date'] === null) {
            $validator->errors()->add($field, 'Esta base não possui datas disponíveis para filtrar.');

            return;
        }

        $date = $this->input($field);

        if ($date >= $dateRange['min_date'] && $date <= $dateRange['max_date']) {
            return;
        }

        $minimumDate = CarbonImmutable::parse($dateRange['min_date'])->format('d/m/Y');
        $maximumDate = CarbonImmutable::parse($dateRange['max_date'])->format('d/m/Y');
        $validator->errors()->add($field, "A data deve estar entre {$minimumDate} e {$maximumDate}.");
    }
}
