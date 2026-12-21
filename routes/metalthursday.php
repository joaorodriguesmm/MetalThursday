<?php

declare(strict_types=1);

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Http\Controllers\Interacoes\ControladorAudicao;
use App\Http\Controllers\Interacoes\ControladorAvaliacao;
use App\Http\Controllers\Interacoes\ControladorComentario;
use App\Http\Controllers\Interacoes\ControladorDenunciaComentario;
use App\Http\Controllers\Interacoes\ControladorFavoritosMusicas;
use App\Http\Controllers\Interacoes\ControladorGosto;
use App\Http\Controllers\Interacoes\ControladorListagemFavoritosMusicas;
use App\Http\Controllers\Interacoes\ControladorListagemOuvirMaisTarde;
use App\Http\Controllers\Interacoes\ControladorModeracaoDenuncias;
use App\Http\Controllers\Interacoes\ControladorOuvirMaisTarde;
use App\Http\Controllers\Interacoes\ControladorReacaoConteudo;
use App\Http\Controllers\MetalThursday\ControladorEdicao;
use App\Http\Controllers\MetalThursday\ControladorMetalThursday;
use App\Http\Controllers\Musica\ControladorArtista;
use App\Http\Controllers\Musica\ControladorGenero;
use App\Http\Controllers\Musica\ControladorImportacaoArtista;
use App\Http\Controllers\Musica\ControladorImportacaoLancamento;
use App\Http\Controllers\Musica\ControladorPesquisaMusica;
use App\Http\Controllers\Utilizadores\ControladorNotificacao;
use Illuminate\Support\Facades\Route;

/**
 * Define as rotas principais da aplicação MetalThursday.
 *
 * Todas as rotas deste ficheiro exigem autenticação através do guard
 * `sessao`, uma sessão autenticada válida e um endereço de e-mail verificado.
 *
 * @since 1.0.0
 */
Route::middleware([
    'auth:sessao',
    'auth.session',
    'verified',
])->group(
    static function (): void {
        /*
        |--------------------------------------------------------------------------
        | Página inicial
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/',
            [
                ControladorMetalThursday::class,
                'indice',
            ],
        )->name(
            'inicio',
        );

        /*
        |--------------------------------------------------------------------------
        | MetalThursday
        |--------------------------------------------------------------------------
        */

        Route::controller(
            ControladorMetalThursday::class,
        )
            ->prefix(
                'metal-thursday',
            )
            ->name(
                'metal-thursday.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        'criar',
                        'criar',
                    )->name(
                        'criar',
                    );

                    Route::post(
                        '/',
                        'guardar',
                    )->name(
                        'guardar',
                    );

                    Route::get(
                        '{metalThursday}',
                        'detalhes',
                    )
                        ->whereNumber(
                            'metalThursday',
                        )
                        ->name(
                            'detalhes',
                        );

                    Route::get(
                        '{metalThursday}/editar',
                        'editar',
                    )
                        ->whereNumber(
                            'metalThursday',
                        )
                        ->name(
                            'editar',
                        );

                    Route::patch(
                        '{metalThursday}',
                        'atualizar',
                    )
                        ->whereNumber(
                            'metalThursday',
                        )
                        ->name(
                            'atualizar',
                        );

                    Route::delete(
                        '{metalThursday}',
                        'eliminar',
                    )
                        ->whereNumber(
                            'metalThursday',
                        )
                        ->name(
                            'eliminar',
                        );
                },
            );

        Route::get(
            'utilizadores/ha-mais-tempo-sem-nomeacao',
            [
                ControladorMetalThursday::class,
                'obterUtilizadorHaMaisTempoSemNomeacao',
            ],
        )->name(
            'utilizadores.ha-mais-tempo-sem-nomeacao',
        );

        /*
        |--------------------------------------------------------------------------
        | Lançamentos
        |--------------------------------------------------------------------------
        */

        Route::get(
            'musicas/pesquisar',
            [ControladorPesquisaMusica::class, 'pesquisar'],
        )
            ->middleware('throttle:60,1')
            ->name('musicas.pesquisar');

        Route::controller(
            ControladorImportacaoLancamento::class,
        )
            ->middleware(
                'throttle:integracao-discogs',
            )
            ->prefix(
                'lancamentos/importacao',
            )
            ->name(
                'lancamentos.importacao.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        'pesquisar',
                        'pesquisar',
                    )->name(
                        'pesquisar',
                    );

                    Route::post(
                        '{identificadorDiscogs}',
                        'importar',
                    )
                        ->where(
                            'identificadorDiscogs',
                            '[1-9][0-9]*',
                        )
                        ->name(
                            'importar',
                        );
                },
            );

        /*
        |--------------------------------------------------------------------------
        | Artistas
        |--------------------------------------------------------------------------
        */

        Route::controller(
            ControladorImportacaoArtista::class,
        )
            ->middleware(
                'throttle:integracao-artistas',
            )
            ->prefix(
                'artistas/importacao',
            )
            ->name(
                'artistas.importacao.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        'pesquisar',
                        'pesquisar',
                    )->name(
                        'pesquisar',
                    );

                    Route::get(
                        'musicbrainz/{mbid}',
                        'obter',
                    )
                        ->whereUuid(
                            'mbid',
                        )
                        ->name(
                            'obter',
                        );
                },
            );

        Route::controller(
            ControladorArtista::class,
        )
            ->prefix(
                'artistas',
            )
            ->name(
                'artistas.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        '/',
                        'indice',
                    )->name(
                        'indice',
                    );

                    Route::get(
                        'criar',
                        'criar',
                    )->name(
                        'criar',
                    );

                    Route::post(
                        '/',
                        'guardar',
                    )->name(
                        'guardar',
                    );

                    Route::get(
                        '{identificadorArtista}/aparicoes-metal-thursday',
                        'listarAparicoesMetalThursday',
                    )
                        ->whereNumber(
                            'identificadorArtista',
                        )
                        ->name(
                            'aparicoes-metal-thursday',
                        );

                    Route::get(
                        '{artista}',
                        'detalhes',
                    )
                        ->whereNumber(
                            'artista',
                        )
                        ->name(
                            'detalhes',
                        );

                    Route::get(
                        '{artista}/editar',
                        'editar',
                    )
                        ->whereNumber(
                            'artista',
                        )
                        ->name(
                            'editar',
                        );

                    Route::patch(
                        '{artista}',
                        'atualizar',
                    )
                        ->whereNumber(
                            'artista',
                        )
                        ->name(
                            'atualizar',
                        );

                    Route::delete(
                        '{artista}',
                        'eliminar',
                    )
                        ->whereNumber(
                            'artista',
                        )
                        ->name(
                            'eliminar',
                        );
                },
            );

        /*
        |--------------------------------------------------------------------------
        | Edições
        |--------------------------------------------------------------------------
        */

        Route::controller(
            ControladorEdicao::class,
        )
            ->prefix(
                'edicoes',
            )
            ->name(
                'edicoes.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        '/',
                        'indice',
                    )->name(
                        'indice',
                    );

                    Route::get(
                        'criar',
                        'criar',
                    )->name(
                        'criar',
                    );

                    Route::post(
                        '/',
                        'guardar',
                    )->name(
                        'guardar',
                    );

                    Route::post(
                        '{edicao}/musicas-favoritas',
                        'guardarMusicasFavoritas',
                    )
                        ->whereNumber(
                            'edicao',
                        )
                        ->name(
                            'musicas-favoritas.guardar',
                        );

                    Route::patch(
                        '{edicao}/ligacao-compilacao',
                        'atualizarLigacaoCompilacao',
                    )
                        ->whereNumber(
                            'edicao',
                        )
                        ->name(
                            'ligacao-compilacao.atualizar',
                        );

                    Route::get(
                        '{edicao}',
                        'detalhes',
                    )
                        ->whereNumber(
                            'edicao',
                        )
                        ->name(
                            'detalhes',
                        );

                    Route::get(
                        '{edicao}/editar',
                        'editar',
                    )
                        ->whereNumber(
                            'edicao',
                        )
                        ->name(
                            'editar',
                        );

                    Route::patch(
                        '{edicao}',
                        'atualizar',
                    )
                        ->whereNumber(
                            'edicao',
                        )
                        ->name(
                            'atualizar',
                        );

                    Route::delete(
                        '{edicao}',
                        'eliminar',
                    )
                        ->whereNumber(
                            'edicao',
                        )
                        ->name(
                            'eliminar',
                        );
                },
            );

        /*
        |--------------------------------------------------------------------------
        | Géneros musicais
        |--------------------------------------------------------------------------
        */

        Route::controller(
            ControladorGenero::class,
        )
            ->prefix(
                'generos',
            )
            ->name(
                'generos.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        '/',
                        'indice',
                    )->name(
                        'indice',
                    );

                    Route::get(
                        'criar',
                        'criar',
                    )->name(
                        'criar',
                    );

                    Route::post(
                        '/',
                        'guardar',
                    )->name(
                        'guardar',
                    );

                    Route::get(
                        '{genero}',
                        'detalhes',
                    )
                        ->whereNumber(
                            'genero',
                        )
                        ->name(
                            'detalhes',
                        );

                    Route::get(
                        '{genero}/editar',
                        'editar',
                    )
                        ->whereNumber(
                            'genero',
                        )
                        ->name(
                            'editar',
                        );

                    Route::patch(
                        '{genero}',
                        'atualizar',
                    )
                        ->whereNumber(
                            'genero',
                        )
                        ->name(
                            'atualizar',
                        );

                    Route::delete(
                        '{genero}',
                        'eliminar',
                    )
                        ->whereNumber(
                            'genero',
                        )
                        ->name(
                            'eliminar',
                        );
                },
            );

        /*
        |--------------------------------------------------------------------------
        | Comentários
        |--------------------------------------------------------------------------
        */

        Route::get(
            '{tipoComentavel}/{identificadorComentavel}/comentarios',
            [
                ControladorComentario::class,
                'listarPrincipais',
            ],
        )
            ->whereIn(
                'tipoComentavel',
                TipoEntidadeInteracao::obterSlugs(),
            )
            ->whereNumber(
                'identificadorComentavel',
            )
            ->name(
                'comentarios.indice',
            );

        Route::post(
            '{tipoComentavel}/{identificadorComentavel}/comentarios',
            [
                ControladorComentario::class,
                'guardar',
            ],
        )
            ->whereIn(
                'tipoComentavel',
                TipoEntidadeInteracao::obterSlugs(),
            )
            ->whereNumber(
                'identificadorComentavel',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'comentarios.guardar',
            );

        Route::get(
            'comentarios/localizacao',
            [
                ControladorComentario::class,
                'localizar',
            ],
        )->name('comentarios.localizacao');

        Route::get(
            'comentarios/{comentario}/respostas',
            [
                ControladorComentario::class,
                'listarRespostas',
            ],
        )
            ->whereNumber(
                'comentario',
            )
            ->name(
                'comentarios.respostas.indice',
            );

        Route::post(
            'comentarios/{comentario}/respostas',
            [
                ControladorComentario::class,
                'responder',
            ],
        )
            ->whereNumber(
                'comentario',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'comentarios.respostas.guardar',
            );

        Route::patch(
            'comentarios/{comentario}',
            [
                ControladorComentario::class,
                'atualizar',
            ],
        )
            ->whereNumber(
                'comentario',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'comentarios.atualizar',
            );

        Route::delete(
            'comentarios/{comentario}',
            [
                ControladorComentario::class,
                'eliminar',
            ],
        )
            ->whereNumber(
                'comentario',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'comentarios.eliminar',
            );

        /*
        |--------------------------------------------------------------------------
        | Denúncias e moderação dos comentários
        |--------------------------------------------------------------------------
        */

        Route::post(
            'comentarios/{comentario}/denuncias',
            [ControladorDenunciaComentario::class, 'guardar'],
        )
            ->whereNumber('comentario')
            ->middleware('throttle:interacoes-escrita')
            ->name('comentarios.denuncias.guardar');

        Route::get(
            'moderacao/denuncias-comentarios',
            [ControladorModeracaoDenuncias::class, 'indice'],
        )->name('moderacao.denuncias-comentarios.indice');

        Route::get(
            'moderacao/denuncias-comentarios/painel',
            [ControladorModeracaoDenuncias::class, 'painel'],
        )->name('moderacao.denuncias-comentarios.painel');

        Route::patch(
            'moderacao/denuncias-comentarios/{denuncia}',
            [ControladorModeracaoDenuncias::class, 'decidir'],
        )
            ->whereNumber('denuncia')
            ->middleware('throttle:interacoes-escrita')
            ->name('moderacao.denuncias-comentarios.decidir');

        /*
        |--------------------------------------------------------------------------
        | Gostos dos comentários
        |--------------------------------------------------------------------------
        */

        Route::post(
            'comentarios/{comentario}/gosto',
            [
                ControladorGosto::class,
                'alternar',
            ],
        )
            ->whereNumber(
                'comentario',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'gostos.alternar',
            );

        Route::get(
            'comentarios/{comentario}/utilizadores-gosto',
            [
                ControladorGosto::class,
                'listarUtilizadores',
            ],
        )
            ->whereNumber(
                'comentario',
            )
            ->name(
                'comentarios.utilizadores-gosto',
            );

        Route::post(
            'reacoes-conteudos/{tipoReagivel}/{identificadorReagivel}',
            [
                ControladorReacaoConteudo::class,
                'definir',
            ],
        )
            ->whereIn('tipoReagivel', TipoEntidadeInteracao::obterSlugs())
            ->whereNumber('identificadorReagivel')
            ->middleware('throttle:interacoes-escrita')
            ->name('reacoes-conteudos.definir');

        Route::get(
            'reacoes-conteudos/{tipoReagivel}/{identificadorReagivel}/utilizadores',
            [
                ControladorReacaoConteudo::class,
                'listarUtilizadores',
            ],
        )
            ->whereIn('tipoReagivel', TipoEntidadeInteracao::obterSlugs())
            ->whereNumber('identificadorReagivel')
            ->name('reacoes-conteudos.utilizadores');

        /*
        |--------------------------------------------------------------------------
        | Avaliações
        |--------------------------------------------------------------------------
        */

        Route::post(
            'avaliacoes/{tipoAvaliavel}/{identificadorAvaliavel}',
            [
                ControladorAvaliacao::class,
                'guardar',
            ],
        )
            ->whereIn(
                'tipoAvaliavel',
                TipoEntidadeInteracao::obterSlugs(),
            )
            ->whereNumber(
                'identificadorAvaliavel',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'avaliacoes.guardar',
            );

        Route::delete(
            'avaliacoes/{tipoAvaliavel}/{identificadorAvaliavel}',
            [
                ControladorAvaliacao::class,
                'eliminar',
            ],
        )
            ->whereIn(
                'tipoAvaliavel',
                TipoEntidadeInteracao::obterSlugs(),
            )
            ->whereNumber(
                'identificadorAvaliavel',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'avaliacoes.eliminar',
            );

        /*
        |--------------------------------------------------------------------------
        | Audições
        |--------------------------------------------------------------------------
        */

        Route::post(
            'audicoes/{tipoAudivel}/{identificadorAudivel}',
            [
                ControladorAudicao::class,
                'alternar',
            ],
        )
            ->whereIn(
                'tipoAudivel',
                TipoEntidadeInteracao::obterSlugs(),
            )
            ->whereNumber(
                'identificadorAudivel',
            )
            ->middleware(
                'throttle:interacoes-escrita',
            )
            ->name(
                'audicoes.alternar',
            );

        /*
        |--------------------------------------------------------------------------
        | Ouvir mais tarde
        |--------------------------------------------------------------------------
        */

        Route::get(
            'ouvir-mais-tarde',
            [ControladorListagemOuvirMaisTarde::class, 'indice'],
        )->name('ouvir-mais-tarde.indice');

        Route::get(
            'ouvir-mais-tarde/lista/{identificadorRegisto}/ocorrencias',
            [ControladorListagemOuvirMaisTarde::class, 'ocorrencias'],
        )
            ->whereNumber('identificadorRegisto')
            ->name('ouvir-mais-tarde.lista.ocorrencias');

        Route::post(
            'ouvir-mais-tarde/lista/{identificadorRegisto}/ouvir/{tipoAudivel}/{identificadorAudivel}',
            [ControladorAudicao::class, 'marcarGuardado'],
        )
            ->whereNumber('identificadorRegisto')
            ->whereIn('tipoAudivel', TipoEntidadeInteracao::obterSlugs())
            ->whereNumber('identificadorAudivel')
            ->middleware('throttle:interacoes-escrita')
            ->name('ouvir-mais-tarde.lista.ouvir');

        Route::delete(
            'ouvir-mais-tarde/lista/{identificadorRegisto}',
            [ControladorListagemOuvirMaisTarde::class, 'remover'],
        )
            ->whereNumber('identificadorRegisto')
            ->middleware('throttle:interacoes-escrita')
            ->name('ouvir-mais-tarde.lista.remover');

        Route::post(
            'ouvir-mais-tarde/{tipoOrigem}/{identificadorOrigem}',
            [ControladorOuvirMaisTarde::class, 'definirEstado'],
        )
            ->whereIn('tipoOrigem', TipoEntidadeInteracao::obterSlugs())
            ->whereNumber('identificadorOrigem')
            ->middleware('throttle:interacoes-escrita')
            ->name('ouvir-mais-tarde.definir-estado');

        Route::delete(
            'ouvir-mais-tarde/{identificadorRegisto}',
            [ControladorOuvirMaisTarde::class, 'removerRegisto'],
        )
            ->whereNumber('identificadorRegisto')
            ->middleware('throttle:interacoes-escrita')
            ->name('ouvir-mais-tarde.remover');

        /*
        |--------------------------------------------------------------------------
        | Favoritos pessoais de músicas
        |--------------------------------------------------------------------------
        */

        Route::get(
            'musicas-favoritas',
            [ControladorListagemFavoritosMusicas::class, 'indice'],
        )->name('musicas-favoritas.indice');

        Route::delete(
            'musicas-favoritas/lista/{identificadorRegisto}',
            [ControladorListagemFavoritosMusicas::class, 'remover'],
        )
            ->whereNumber('identificadorRegisto')
            ->middleware('throttle:interacoes-escrita')
            ->name('musicas-favoritas.lista.remover');

        Route::post(
            'musicas-favoritas/seccoes/{identificadorSeccao}',
            [ControladorFavoritosMusicas::class, 'definirEstado'],
        )
            ->whereNumber('identificadorSeccao')
            ->middleware('throttle:interacoes-escrita')
            ->name('musicas-favoritas.definir-estado');

        Route::delete(
            'musicas-favoritas/{identificadorRegisto}',
            [ControladorFavoritosMusicas::class, 'removerRegisto'],
        )
            ->whereNumber('identificadorRegisto')
            ->middleware('throttle:interacoes-escrita')
            ->name('musicas-favoritas.remover');

        /*
        |--------------------------------------------------------------------------
        | Notificações
        |--------------------------------------------------------------------------
        */

        Route::controller(
            ControladorNotificacao::class,
        )
            ->prefix(
                'notificacoes',
            )
            ->name(
                'notificacoes.',
            )
            ->group(
                static function (): void {
                    Route::get(
                        '/',
                        'indice',
                    )->name(
                        'indice',
                    );

                    Route::post(
                        'marcar-todas-como-lidas',
                        'marcarTodasComoLidas',
                    )->name(
                        'marcar-todas-como-lidas',
                    );

                    Route::post(
                        '{identificadorNotificacao}/marcar-como-lida',
                        'marcarComoLida',
                    )
                        ->whereUuid(
                            'identificadorNotificacao',
                        )
                        ->name(
                            'marcar-como-lida',
                        );
                },
            );
    },
);
