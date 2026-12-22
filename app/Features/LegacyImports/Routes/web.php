<?php

use App\Features\LegacyImports\Http\Controllers\LegacyImportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])
    ->prefix('{current_team}/importacao-legado')
    ->name('legacy-imports.')
    ->group(function (): void {
        Route::get('/', [LegacyImportController::class, 'index'])->name('index');
        Route::get('/empresas', [LegacyImportController::class, 'legacyUnits'])->name('legacy-units');
        Route::post('/mapeamento', [LegacyImportController::class, 'loadMapping'])->name('mapping.load');
        Route::post('/mapeamento/salvar', [LegacyImportController::class, 'saveMapping'])->name('mapping.save');
        Route::post('/lote', [LegacyImportController::class, 'importChunk'])->name('chunk');
        Route::post('/recalcular', [LegacyImportController::class, 'recalculate'])->name('recalculate');
    });
