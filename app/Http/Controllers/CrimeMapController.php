<?php

namespace App\Http\Controllers;

use App\Http\Requests\CrimeMapRequest;
use App\Services\CrimeMapService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class CrimeMapController extends Controller
{
    public function __construct(private CrimeMapService $crimeMapService) {}

    public function index(): View
    {
        return view('mapa', [
            'mapConfig' => [
                'accessToken' => $this->publicMapboxToken(),
                'style' => config('services.mapbox.style', 'mapbox://styles/mapbox/light-v11'),
                'filtersUrl' => route('mapa.filters', absolute: false),
                'dataUrl' => route('mapa.data', absolute: false),
                'source' => [
                    'name' => 'Secretaria de Segurança Pública do Estado de São Paulo',
                    'url' => 'https://www.ssp.sp.gov.br/estatistica/consultas',
                ],
            ],
        ]);
    }

    public function filters(CrimeMapRequest $request): JsonResponse
    {
        return response()->json($this->crimeMapService->metadata($request->validated('dataset')));
    }

    public function data(CrimeMapRequest $request): JsonResponse
    {
        return response()->json($this->crimeMapService->features($request->validated()));
    }

    private function publicMapboxToken(): ?string
    {
        $token = config('services.mapbox.public_token');

        if (! is_string($token) || ! str_starts_with($token, 'pk.')) {
            return null;
        }

        return $token;
    }
}
