<?php

declare(strict_types=1);

use App\Http\Controllers\Chat\ControladorAlteracaoMensagens;
use App\Http\Controllers\Chat\ControladorConsultaChat;
use App\Http\Controllers\Chat\ControladorConversaPrivada;
use App\Http\Controllers\Chat\ControladorEnvioMensagem;
use App\Http\Controllers\Chat\ControladorEstadoConversa;
use App\Http\Controllers\Chat\ControladorIndicadoresChat;
use App\Http\Controllers\Chat\ControladorMencoesChat;
use App\Http\Controllers\Chat\ControladorModeracaoChat;
use App\Http\Controllers\Chat\ControladorPaginaChat;
use App\Http\Controllers\Chat\ControladorPesquisaMembrosChat;
use App\Http\Controllers\Chat\ControladorPrivacidadeChat;
use App\Http\Controllers\Chat\ControladorResumoConversaChat;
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
        Route::get('/', ControladorPaginaChat::class)
            ->name('indice');

        Route::get('indicadores', ControladorIndicadoresChat::class)
            ->middleware('throttle:chat-leitura')
            ->name('indicadores');

        Route::get('conversas/{conversa}/resumo', ControladorResumoConversaChat::class)
            ->whereNumber('conversa')
            ->middleware('throttle:chat-leitura')
            ->name('conversas.resumo');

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

        Route::get('conversas/{conversa}/mencoes', ControladorMencoesChat::class)
            ->whereNumber('conversa')
            ->middleware('throttle:chat-leitura')
            ->name('conversas.mencoes');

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

        Route::middleware('throttle:chat-escrita')
            ->controller(ControladorAlteracaoMensagens::class)
            ->group(static function (): void {
                Route::patch('conversas/{conversa}/mensagens/{mensagem}', 'editar')
                    ->whereNumber('conversa')
                    ->whereNumber('mensagem')
                    ->name('mensagens.editar');

                Route::delete('conversas/{conversa}/mensagens/{mensagem}', 'eliminar')
                    ->whereNumber('conversa')
                    ->whereNumber('mensagem')
                    ->name('mensagens.eliminar');
            });

        Route::post('conversas/{conversa}/mensagens/{mensagem}/denuncias', [ControladorModeracaoChat::class, 'denunciar'])
            ->whereNumber('conversa')
            ->whereNumber('mensagem')
            ->middleware('throttle:chat-escrita')
            ->name('mensagens.denunciar');

        Route::get('moderacao', [ControladorModeracaoChat::class, 'listar'])
            ->middleware('throttle:chat-leitura')
            ->name('moderacao.indice');

        Route::patch('moderacao/{denuncia}', [ControladorModeracaoChat::class, 'decidir'])
            ->whereNumber('denuncia')
            ->middleware('throttle:chat-escrita')
            ->name('moderacao.decidir');

        Route::get('privacidade', [ControladorPrivacidadeChat::class, 'consultar'])
            ->middleware('throttle:chat-leitura')
            ->name('privacidade.consultar');

        Route::patch('privacidade', [ControladorPrivacidadeChat::class, 'definirPreferencia'])
            ->middleware('throttle:chat-estado')
            ->name('privacidade.definir');

        Route::patch('bloqueios/{membro}', [ControladorPrivacidadeChat::class, 'definirBloqueio'])
            ->whereNumber('membro')
            ->middleware('throttle:chat-estado')
            ->name('bloqueios.definir');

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
