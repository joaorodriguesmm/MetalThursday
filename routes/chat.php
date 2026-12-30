<?php

declare(strict_types=1);

use App\Http\Controllers\Chat\ControladorConsultaChat;
use App\Http\Controllers\Chat\ControladorConversaPrivada;
use App\Http\Controllers\Chat\ControladorEnvioMensagem;
use App\Http\Controllers\Chat\ControladorEstadoConversa;
use App\Http\Controllers\Chat\ControladorPesquisaMembrosChat;
use Illuminate\Support\Facades\Route;

/**
 * Define as rotas do chat para membros com sessão válida e e-mail verificado.
 *
 * @since 2.0.0
 */
Route::middleware([
    'auth:sessao',
    'auth.session',
    'verified',
])
    ->prefix('chat')
    ->name('chat.')
    ->group(static function (): void {
        Route::middleware('throttle:chat-leitura')
            ->controller(ControladorConsultaChat::class)
            ->group(static function (): void {
                Route::get('conversas', 'listar')
                    ->name('conversas.indice');

                Route::get('conversas/geral', 'geral')
                    ->name('conversas.geral');

                Route::get('conversas/{conversa}/mensagens', 'historico')
                    ->whereNumber('conversa')
                    ->name('mensagens.historico');

                Route::get('conversas/{conversa}/mensagens/sincronizar', 'sincronizar')
                    ->whereNumber('conversa')
                    ->name('mensagens.sincronizar');
            });

        Route::get('membros', ControladorPesquisaMembrosChat::class)
            ->middleware('throttle:chat-leitura')
            ->name('membros.pesquisar');

        Route::post('conversas/privada', ControladorConversaPrivada::class)
            ->middleware('throttle:chat-escrita')
            ->name('conversas.privada');

        Route::post('conversas/{conversa}/mensagens', ControladorEnvioMensagem::class)
            ->whereNumber('conversa')
            ->middleware('throttle:chat-escrita')
            ->name('mensagens.enviar');

        Route::middleware('throttle:chat-estado')
            ->controller(ControladorEstadoConversa::class)
            ->group(static function (): void {
                Route::patch('conversas/{conversa}/leitura', 'registarLeitura')
                    ->whereNumber('conversa')
                    ->name('conversas.leitura');

                Route::patch('conversas/{conversa}/silencio', 'definirSilencio')
                    ->whereNumber('conversa')
                    ->name('conversas.silencio');

                Route::patch('conversas/{conversa}/arquivo', 'definirArquivo')
                    ->whereNumber('conversa')
                    ->name('conversas.arquivo');
            });
    });
