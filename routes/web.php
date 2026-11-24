<?php

use App\Http\Controllers\CrimeMapController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CrimeMapController::class, 'index'])->name('mapa.index');

Route::prefix('api/v1/mapa')->name('mapa.')->group(function (): void {
    Route::get('/filtros', [CrimeMapController::class, 'filters'])->name('filters');
    Route::get('/dados', [CrimeMapController::class, 'data'])->name('data');
});
