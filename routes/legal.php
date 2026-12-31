<?php

declare(strict_types=1);

use App\Http\Controllers\Legal\ControladorAceitacaoTermos;
use Illuminate\Support\Facades\Route;

/**
 * Páginas informativas disponíveis sem autenticação.
 */
Route::name('legal.')->group(static function (): void {
    Route::view('/termos-e-condicoes', 'legal.termos-e-condicoes')
        ->name('termos-e-condicoes');

    Route::view('/politica-de-privacidade', 'legal.politica-de-privacidade')
        ->name('politica-de-privacidade');

    Route::view('/politica-de-cookies', 'legal.politica-de-cookies')
        ->name('politica-de-cookies');

    Route::view('/normas-da-comunidade', 'legal.normas-da-comunidade')
        ->name('normas-da-comunidade');
});

// A confirmação pertence exclusivamente ao membro autenticado.
Route::middleware(['auth:sessao', 'auth.session', 'verified'])
    ->name('legal.aceitacao.')
    ->group(static function (): void {
        Route::get('/condicoes-de-participacao', [ControladorAceitacaoTermos::class, 'apresentar'])
            ->name('apresentar');

        Route::post('/condicoes-de-participacao', [ControladorAceitacaoTermos::class, 'aceitar'])
            ->middleware('throttle:6,1')
            ->name('aceitar');
    });
