<?php

declare(strict_types=1);

use App\Http\Controllers\Utilizadores\ControladorDiretorioMembros;
use App\Http\Controllers\Utilizadores\ControladorMencaoUtilizador;
use App\Http\Controllers\Utilizadores\ControladorPerfilMembro;
use App\Http\Controllers\Utilizadores\ControladorUtilizador;
use Illuminate\Support\Facades\Route;

/**
 * Define as rotas de gestão, pesquisa e consulta de perfis de membros.
 *
 * Todas as rotas exigem autenticação, uma sessão válida e um endereço de
 * e-mail verificado. As operações administrativas exigem a autorização
 * específica prevista na política dos utilizadores.
 *
 * @since 2.0.0
 */
Route::middleware([
    'auth:sessao',
    'auth.session',
    'verified',
])
    ->prefix(
        'utilizadores',
    )
    ->name(
        'utilizadores.',
    )
    ->group(
        static function (): void {
            Route::get(
                'mencoes',
                ControladorMencaoUtilizador::class,
            )
                ->middleware('throttle:mencoes-utilizadores')
                ->name('mencoes');

            Route::get(
                '/',
                [
                    ControladorUtilizador::class,
                    'indice',
                ],
            )->name(
                'indice',
            );

            Route::get(
                '{utilizador}/perfil',
                ControladorPerfilMembro::class,
            )
                ->whereNumber('utilizador')
                ->name('perfil');

            Route::get(
                '{utilizador}',
                [
                    ControladorUtilizador::class,
                    'detalhes',
                ],
            )
                ->whereNumber(
                    'utilizador',
                )
                ->name(
                    'detalhes',
                );

            Route::patch(
                '{utilizador}/papel',
                [
                    ControladorUtilizador::class,
                    'alterarPapel',
                ],
            )
                ->whereNumber(
                    'utilizador',
                )
                ->name(
                    'alterar-papel',
                );

            Route::patch(
                '{utilizador}/suspender',
                [
                    ControladorUtilizador::class,
                    'suspender',
                ],
            )
                ->whereNumber(
                    'utilizador',
                )
                ->name(
                    'suspender',
                );

            Route::patch(
                '{utilizador}/reativar',
                [
                    ControladorUtilizador::class,
                    'reativar',
                ],
            )
                ->whereNumber(
                    'utilizador',
                )
                ->name(
                    'reativar',
                );

            Route::delete(
                '{utilizador}/sessoes',
                [
                    ControladorUtilizador::class,
                    'encerrarSessoes',
                ],
            )
                ->whereNumber(
                    'utilizador',
                )
                ->name(
                    'encerrar-sessoes',
                );
        },
    );

Route::get(
    'membros',
    ControladorDiretorioMembros::class,
)
    ->middleware([
        'auth:sessao',
        'auth.session',
        'verified',
    ])
    ->name('membros.indice');
