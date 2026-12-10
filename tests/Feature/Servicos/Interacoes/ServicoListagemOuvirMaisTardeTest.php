<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoListagemOuvirMaisTarde;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ServicoListagemOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private Utilizador $outro;

    private ServicoListagemOuvirMaisTarde $servico;

    private ConteudoOuvirMaisTarde $publicacaoGuardada;

    private ConteudoOuvirMaisTarde $lancamentoGuardado;

    private ConteudoOuvirMaisTarde $musicaGuardada;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->utilizador = Utilizador::factory()->create();
        $this->outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $lancamento = Lancamento::factory()->create();
        $musica = Musica::factory()->create();

        $this->publicacaoGuardada = $this->criarGuardado(
            $this->utilizador,
            'metal_thursday_id',
            $publicacao->id,
            '2026-01-10 10:00:00',
        );

        $this->lancamentoGuardado = $this->criarGuardado(
            $this->utilizador,
            'lancamento_id',
            $lancamento->id,
            '2026-01-11 10:00:00',
        );

        $this->musicaGuardada = $this->criarGuardado(
            $this->utilizador,
            'musica_id',
            $musica->id,
            '2026-01-11 10:00:00',
        );

        $this->criarGuardado(
            $this->outro,
            'musica_id',
            $musica->id,
            '2026-01-12 10:00:00',
        );

        $this->servico = app(
            ServicoListagemOuvirMaisTarde::class,
        );
    }

    private function criarGuardado(
        Utilizador $utilizador,
        string $campo,
        int $identificador,
        string $data,
    ): ConteudoOuvirMaisTarde {
        $registo = new ConteudoOuvirMaisTarde;

        $registo->forceFill([
            'utilizador_id' => $utilizador->id,
            $campo => $identificador,
            'created_at' => CarbonImmutable::parse($data),
            'updated_at' => CarbonImmutable::parse($data),
        ]);

        $registo->saveOrFail();

        return $registo;
    }

    public function test_conta_apenas_guardados_do_proprietario(): void
    {
        self::assertSame([
            'todos' => 3,
            'metal_thursday' => 1,
            'lancamento' => 1,
            'musica' => 1,
        ], $this->servico->contarPorTipo(
            $this->utilizador->id,
        ));

        self::assertSame([
            'todos' => 1,
            'metal_thursday' => 0,
            'lancamento' => 0,
            'musica' => 1,
        ], $this->servico->contarPorTipo(
            $this->outro->id,
        ));
    }

    public function test_lista_vazia_apresenta_totais_zero(): void
    {
        $utilizador = Utilizador::factory()->create();

        self::assertSame([
            'todos' => 0,
            'metal_thursday' => 0,
            'lancamento' => 0,
            'musica' => 0,
        ], $this->servico->contarPorTipo($utilizador->id));

        self::assertSame(
            0,
            $this->servico->paginar($utilizador->id)->total(),
        );
    }

    public function test_filtra_guardados_por_tipo(): void
    {
        foreach ([
            'metal_thursday' => $this->publicacaoGuardada->id,
            'lancamento' => $this->lancamentoGuardado->id,
            'musica' => $this->musicaGuardada->id,
        ] as $tipo => $identificador) {
            $pagina = $this->servico->paginar(
                $this->utilizador->id,
                $tipo,
            );

            self::assertSame(1, $pagina->total());

            self::assertSame(
                [$identificador],
                $pagina->getCollection()->pluck('id')->all(),
            );
        }
    }

    public function test_ordena_e_pagina_de_forma_deterministica(): void
    {
        foreach ([
            true,
            false,
        ] as $maisRecentes) {
            $esperados = [
                $this->publicacaoGuardada->id,
                $this->lancamentoGuardado->id,
                $this->musicaGuardada->id,
            ];

            if ($maisRecentes) {
                $esperados = array_reverse($esperados);
            }

            foreach ([1, 2, 3] as $numero) {
                $pagina = $this->servico->paginar(
                    $this->utilizador->id,
                    pagina: $numero,
                    porPagina: 2,
                    ordenacao: $maisRecentes ? 'recentes' : 'antigos',
                );

                self::assertSame(3, $pagina->total());

                self::assertSame(
                    array_slice($esperados, ($numero - 1) * 2, 2),
                    $pagina->getCollection()->pluck('id')->all(),
                );
            }
        }
    }

    public function test_preserva_guardados_indisponiveis(): void
    {
        DB::table('musicas')
            ->where('id', $this->musicaGuardada->musica_id)
            ->update(['deleted_at' => now()]);

        $pagina = $this->servico->paginar(
            $this->utilizador->id,
            'musica',
        );

        self::assertSame(1, $pagina->total());

        self::assertSame(
            [$this->musicaGuardada->id],
            $pagina->getCollection()->pluck('id')->all(),
        );
    }

    public function test_resolve_origens_disponiveis_sem_duplicar_guardados(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-01-20 12:00:00'),
        );

        $publicacao = $this->publicacaoGuardada->metalThursday;

        self::assertNotNull($publicacao);

        $tipoMusica = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $tipoLancamento = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'lancamento']);

        $primeira = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoMusica)
            ->paraMetalThursday($publicacao)
            ->naOrdem(1)
            ->create([
                'musica_id' => $this->musicaGuardada->musica_id,
            ]);

        $lancamento = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoLancamento)
            ->paraMetalThursday($publicacao)
            ->naOrdem(2)
            ->create([
                'lancamento_id' => $this->lancamentoGuardado->lancamento_id,
            ]);

        $segundaPublicacao = MetalThursday::factory()
            ->comEdicao($publicacao->edicao)
            ->comData(CarbonImmutable::parse('2026-01-15'))
            ->create();

        $segunda = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoMusica)
            ->paraMetalThursday($segundaPublicacao)
            ->create([
                'musica_id' => $this->musicaGuardada->musica_id,
            ]);

        $futura = MetalThursday::factory()
            ->comEdicao($publicacao->edicao)
            ->comData(CarbonImmutable::parse('2026-01-22'))
            ->create();

        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoMusica)
            ->paraMetalThursday($futura)
            ->create([
                'musica_id' => $this->musicaGuardada->musica_id,
            ]);

        $identificadores = [
            $this->publicacaoGuardada->id,
            $this->lancamentoGuardado->id,
            $this->musicaGuardada->id,
        ];

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $origens = $this->servico->obterOrigensDisponiveis(
                $this->utilizador->id,
                $identificadores,
            );

            self::assertCount(4, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertCount(3, $origens);

        self::assertSame([
            'tipo_origem' => 'metal-thursday',
            'identificador_origem' => $publicacao->id,
            'total_origens' => 1,
        ], $origens[$this->publicacaoGuardada->id]);

        self::assertSame([
            'tipo_origem' => 'seccao-metal-thursday',
            'identificador_origem' => $lancamento->id,
            'total_origens' => 1,
        ], $origens[$this->lancamentoGuardado->id]);

        self::assertSame([
            'tipo_origem' => 'seccao-metal-thursday',
            'identificador_origem' => $primeira->id,
            'total_origens' => 2,
        ], $origens[$this->musicaGuardada->id]);

        DB::table('seccoes_metal_thursday')
            ->where('id', $primeira->id)
            ->update(['deleted_at' => now()]);

        $origens = $this->servico->obterOrigensDisponiveis(
            $this->utilizador->id,
            $identificadores,
        );

        self::assertSame(
            $segunda->id,
            $origens[$this->musicaGuardada->id]['identificador_origem'],
        );

        self::assertSame(
            1,
            $origens[$this->musicaGuardada->id]['total_origens'],
        );

        DB::table('metal_thursdays')
            ->where('id', $segundaPublicacao->id)
            ->update(['deleted_at' => now()]);

        DB::table('lancamentos')
            ->where('id', $this->lancamentoGuardado->lancamento_id)
            ->update(['deleted_at' => now()]);

        $origens = $this->servico->obterOrigensDisponiveis(
            $this->utilizador->id,
            $identificadores,
        );

        foreach ([
            $this->musicaGuardada->id,
            $this->lancamentoGuardado->id,
        ] as $identificador) {
            self::assertSame([
                'tipo_origem' => 'seccao-metal-thursday',
                'identificador_origem' => null,
                'total_origens' => 0,
            ], $origens[$identificador]);
        }

        self::assertSame(
            3,
            $this->servico->paginar($this->utilizador->id)->total(),
        );

        $this->travelBack();
    }

    public function test_nao_resolve_guardados_de_terceiros(): void
    {
        self::assertSame(
            [],
            $this->servico->obterOrigensDisponiveis(
                $this->outro->id,
                [
                    $this->publicacaoGuardada->id,
                    $this->lancamentoGuardado->id,
                    $this->musicaGuardada->id,
                ],
            ),
        );
    }

    public function test_nao_consulta_origens_quando_lista_vazia(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            self::assertSame(
                [],
                $this->servico->obterOrigensDisponiveis(
                    $this->utilizador->id,
                    [],
                ),
            );

            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_rejeita_identificador_de_guardado_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->obterOrigensDisponiveis(
            $this->utilizador->id,
            [0],
        );
    }

    public function test_rejeita_resolucao_excessiva_de_guardados(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->obterOrigensDisponiveis(
            $this->utilizador->id,
            range(1, 51),
        );
    }

    public function test_prepara_metadados_apenas_de_conteudos_disponiveis(): void
    {
        $publicacao = $this->publicacaoGuardada->metalThursday;
        $musica = $this->musicaGuardada->musica;
        $lancamento = $this->lancamentoGuardado->lancamento;

        self::assertNotNull($publicacao);
        self::assertNotNull($musica);
        self::assertNotNull($lancamento);

        $primeiroArtista = Artista::factory()->create([
            'nome' => 'Zeta Metal',
        ]);

        $segundoArtista = Artista::factory()->create([
            'nome' => 'Alpha Metal',
        ]);

        $musica->artistas()->attach([
            $primeiroArtista->id,
            $segundoArtista->id,
        ]);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create(['musica_id' => $musica->id]);

        $ids = [
            $this->publicacaoGuardada->id,
            $this->musicaGuardada->id,
            $this->lancamentoGuardado->id,
        ];

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            $ids,
        );

        self::assertCount(3, $dados);

        $dadosPublicacao = $dados[$this->publicacaoGuardada->id];

        self::assertTrue($dadosPublicacao['disponivel']);
        self::assertSame('metal_thursday', $dadosPublicacao['tipo']);
        self::assertSame($publicacao->id, $dadosPublicacao['identificador_origem']);

        $dadosMusica = $dados[$this->musicaGuardada->id];

        self::assertTrue($dadosMusica['disponivel']);
        self::assertSame($publicacao->id, $dadosMusica['metal_thursday_id']);
        self::assertSame('2026-01-08', $dadosMusica['data_publicacao']);
        self::assertFalse($dadosMusica['ouvido']);
        self::assertSame([], $dadosMusica['ligacoes']);
        self::assertSame($musica->titulo, $dadosMusica['titulo']);

        self::assertSame(
            ['Alpha Metal', 'Zeta Metal'],
            $dadosMusica['artistas'],
        );

        self::assertTrue(array_is_list($dadosMusica['artistas']));
        self::assertSame($seccao->id, $dadosMusica['identificador_origem']);
        self::assertSame(1, $dadosMusica['total_origens']);

        $dadosLancamento = $dados[$this->lancamentoGuardado->id];

        self::assertFalse($dadosLancamento['disponivel']);
        self::assertNull($dadosLancamento['metal_thursday_id']);
        self::assertNull($dadosLancamento['data_publicacao']);
        self::assertNull($dadosLancamento['ouvido']);
        self::assertSame([], $dadosLancamento['ligacoes']);
        self::assertSame('Conteúdo indisponível', $dadosLancamento['titulo']);
        self::assertSame([], $dadosLancamento['artistas']);
        self::assertNull($dadosLancamento['ano']);
        self::assertNull($dadosLancamento['identificador_origem']);
        self::assertNotNull($dadosLancamento['guardado_em']);

        DB::table('musicas')
            ->where('id', $musica->id)
            ->update(['deleted_at' => now()]);

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            $ids,
        );

        self::assertFalse($dados[$this->musicaGuardada->id]['disponivel']);
        self::assertSame(
            'Conteúdo indisponível',
            $dados[$this->musicaGuardada->id]['titulo'],
        );

        self::assertSame(
            [],
            $this->servico->obterDadosApresentacao(
                $this->outro->id,
                $ids,
            ),
        );
    }

    public function test_apresenta_ligacoes_validas_e_audicao_exclusivamente_pessoal(): void
    {
        $publicacao = $this->publicacaoGuardada->metalThursday;

        self::assertNotNull($publicacao);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create([
                'musica_id' => $this->musicaGuardada->musica_id,
            ]);

        $seccao->ligacoes()->create([
            'url' => 'https://example.com/segunda',
            'etiqueta' => 'Segunda ligação',
            'ordem' => 2,
            'incorporar' => false,
        ]);

        $seccao->ligacoes()->create([
            'url' => 'https://example.com/primeira',
            'etiqueta' => 'Primeira ligação',
            'ordem' => 1,
            'incorporar' => false,
        ]);

        $invalida = $seccao->ligacoes()->create([
            'url' => 'https://example.com/invalida',
            'etiqueta' => 'Ligação inválida',
            'ordem' => 3,
            'incorporar' => false,
        ]);

        DB::table('ligacoes_seccao_metal_thursday')
            ->where('id', $invalida->id)
            ->update([
                'url' => 'javascript:alert(1)',
            ]);

        $audicaoOutro = $seccao->audicoes()->make();

        $audicaoOutro->forceFill([
            'utilizador_id' => $this->outro->id,
        ])->saveOrFail();

        $identificador = $this->musicaGuardada->id;

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            [$identificador],
        )[$identificador];

        self::assertTrue($dados['disponivel']);
        self::assertFalse($dados['ouvido']);

        self::assertSame([
            [
                'url' => 'https://example.com/primeira',
                'etiqueta' => 'Primeira ligação',
            ],
            [
                'url' => 'https://example.com/segunda',
                'etiqueta' => 'Segunda ligação',
            ],
        ], $dados['ligacoes']);

        $audicaoPessoal = $seccao->audicoes()->make();

        $audicaoPessoal->forceFill([
            'utilizador_id' => $this->utilizador->id,
        ])->saveOrFail();

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            [$identificador],
        )[$identificador];

        self::assertTrue($dados['ouvido']);

        DB::table('seccoes_metal_thursday')
            ->where('id', $seccao->id)
            ->update(['deleted_at' => now()]);

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            [$identificador],
        )[$identificador];

        self::assertFalse($dados['disponivel']);
        self::assertNull($dados['ouvido']);
        self::assertNull($dados['metal_thursday_id']);
        self::assertSame([], $dados['ligacoes']);
    }

    public function test_prepara_guardados_sem_consultas_individuais(): void
    {
        $publicacao = $this->publicacaoGuardada->metalThursday;

        self::assertNotNull($publicacao);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->naOrdem(1)
            ->create([
                'musica_id' => $this->musicaGuardada->musica_id,
            ]);

        $identificadores = [$this->musicaGuardada->id];

        foreach (range(2, 10) as $ordem) {
            $musica = Musica::factory()->create();

            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipo)
                ->paraMetalThursday($publicacao)
                ->naOrdem($ordem)
                ->create([
                    'musica_id' => $musica->id,
                ]);

            $guardado = $this->criarGuardado(
                $this->utilizador,
                'musica_id',
                $musica->id,
                '2026-01-12 10:00:00',
            );

            $identificadores[] = $guardado->id;
        }

        $quantidades = [];

        foreach ([1, 10] as $quantidade) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            try {
                $dados = $this->servico->obterDadosApresentacao(
                    $this->utilizador->id,
                    array_slice($identificadores, 0, $quantidade),
                );

                $quantidades[] = count(DB::getQueryLog());

                self::assertCount($quantidade, $dados);

                foreach ($dados as $conteudo) {
                    self::assertTrue($conteudo['disponivel']);
                }
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        self::assertSame($quantidades[0], $quantidades[1]);

        self::assertLessThanOrEqual(20, $quantidades[1]);
    }

    public function test_respeita_preferencias_de_visualizacao_de_cada_utilizador(): void
    {
        $publicacao = $this->publicacaoGuardada->metalThursday;

        self::assertNotNull($publicacao);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create([
                'musica_id' => $this->musicaGuardada->musica_id,
            ]);

        $spotify = 'https://open.spotify.com/track/1234567890123456789012';
        $youtube = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
        $externa = 'https://example.com/musica';

        foreach ([
            $spotify,
            $youtube,
            $externa,
        ] as $indice => $url) {
            $seccao->ligacoes()->create([
                'url' => $url,
                'ordem' => $indice + 1,
                'incorporar' => false,
            ]);
        }

        $this->utilizador->forceFill([
            'preferencias_visualizacao_ligacoes' => [
                'spotify' => 'ocultar',
                'youtube' => 'incorporar',
                'apple_music' => 'ligacao',
            ],
        ])->saveOrFail();

        $identificador = $this->musicaGuardada->id;

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            [$identificador],
        )[$identificador];

        self::assertTrue($dados['disponivel']);

        self::assertSame(
            [$youtube, $externa],
            array_column($dados['ligacoes'], 'url'),
        );

        $guardadoOutro = ConteudoOuvirMaisTarde::query()
            ->where('utilizador_id', $this->outro->id)
            ->where('musica_id', $this->musicaGuardada->musica_id)
            ->firstOrFail();

        $dadosOutro = $this->servico->obterDadosApresentacao(
            $this->outro->id,
            [$guardadoOutro->id],
        )[$guardadoOutro->id];

        self::assertTrue($dadosOutro['disponivel']);

        self::assertSame(
            [$spotify, $youtube, $externa],
            array_column($dadosOutro['ligacoes'], 'url'),
        );

        $this->utilizador->forceFill([
            'preferencias_visualizacao_ligacoes' => [
                'spotify' => 'ligacao',
                'youtube' => 'ocultar',
                'apple_music' => 'ligacao',
            ],
        ])->saveOrFail();

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            [$identificador],
        )[$identificador];

        self::assertSame(
            [$spotify, $externa],
            array_column($dados['ligacoes'], 'url'),
        );
    }

    public function test_pesquisa_e_ordena_conteudos_disponiveis_antes_da_paginacao(): void
    {
        $publicacao = $this->publicacaoGuardada->metalThursday;
        $musica = $this->musicaGuardada->musica;
        $lancamento = $this->lancamentoGuardado->lancamento;

        self::assertNotNull($publicacao);
        self::assertNotNull($musica);
        self::assertNotNull($lancamento);

        $publicacao->forceFill(['nome' => 'Beta Metal'])->saveOrFail();
        $musica->forceFill(['titulo' => 'Alpha 100% Metal'])->saveOrFail();
        $lancamento->forceFill(['titulo' => 'Zeta Metal'])->saveOrFail();

        $artista = Artista::factory()->create([
            'nome' => 'Banda de Ensaio',
        ]);

        $musica->artistas()->attach($artista->id);
        $lancamento->artistas()->attach($artista->id);

        $tipoMusica = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $tipoLancamento = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'lancamento']);

        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoMusica)
            ->paraMetalThursday($publicacao)
            ->naOrdem(1)
            ->create(['musica_id' => $musica->id]);

        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoLancamento)
            ->paraMetalThursday($publicacao)
            ->naOrdem(2)
            ->create(['lancamento_id' => $lancamento->id]);

        $musicaIndisponivel = Musica::factory()->create([
            'titulo' => 'Aardvark Metal',
        ]);

        $indisponivel = $this->criarGuardado(
            $this->utilizador,
            'musica_id',
            $musicaIndisponivel->id,
            '2026-01-13 10:00:00',
        );

        $ascendente = [
            $this->musicaGuardada->id,
            $this->publicacaoGuardada->id,
            $this->lancamentoGuardado->id,
        ];

        foreach ([
            'alfabetica_asc' => $ascendente,
            'alfabetica_desc' => array_reverse($ascendente),
        ] as $ordenacao => $esperados) {
            $esperados[] = $indisponivel->id;

            foreach ([1, 2] as $numero) {
                $pagina = $this->servico->paginar(
                    $this->utilizador->id,
                    pagina: $numero,
                    porPagina: 2,
                    ordenacao: $ordenacao,
                );

                self::assertSame(4, $pagina->total());

                self::assertSame(
                    array_slice($esperados, ($numero - 1) * 2, 2),
                    $pagina->getCollection()->pluck('id')->all(),
                );
            }
        }

        foreach ([
            'Alpha' => [$this->musicaGuardada->id],
            '%' => [$this->musicaGuardada->id],
            '_' => [],
            'Aardvark' => [],
            'Beta' => [$this->publicacaoGuardada->id],
            'Banda de Ensaio' => [
                $this->musicaGuardada->id,
                $this->lancamentoGuardado->id,
            ],
        ] as $pesquisa => $esperados) {
            $pagina = $this->servico->paginar(
                $this->utilizador->id,
                ordenacao: 'alfabetica_asc',
                pesquisa: $pesquisa,
            );

            self::assertSame(count($esperados), $pagina->total());

            self::assertSame(
                $esperados,
                $pagina->getCollection()->pluck('id')->all(),
            );
        }

        $pagina = $this->servico->paginar(
            $this->utilizador->id,
            tipo: 'lancamento',
            pesquisa: 'Banda de Ensaio',
        );

        self::assertSame(
            [$this->lancamentoGuardado->id],
            $pagina->getCollection()->pluck('id')->all(),
        );

        $pagina = $this->servico->paginar(
            $this->outro->id,
            pesquisa: 'Alpha',
        );

        self::assertSame(1, $pagina->total());

        self::assertNotContains(
            $this->musicaGuardada->id,
            $pagina->getCollection()->pluck('id')->all(),
        );

        DB::table('metal_thursdays')
            ->where('id', $publicacao->id)
            ->update(['deleted_at' => now()]);

        self::assertSame(
            0,
            $this->servico->paginar(
                $this->utilizador->id,
                pesquisa: 'Metal',
            )->total(),
        );

        self::assertSame(
            4,
            $this->servico->paginar($this->utilizador->id)->total(),
        );
    }

    public function test_rejeita_ordenacao_invalida(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->paginar(
            $this->utilizador->id,
            ordenacao: 'invalida',
        );
    }

    public function test_rejeita_pesquisa_excessiva(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->paginar(
            $this->utilizador->id,
            pesquisa: str_repeat('a', 101),
        );
    }

    public function test_completa_metadados_musicais_com_os_dados_da_seccao(): void
    {
        $publicacao = $this->publicacaoGuardada->metalThursday;
        $musica = $this->musicaGuardada->musica;

        self::assertNotNull($publicacao);
        self::assertNotNull($musica);

        $musica->artistas()->detach();

        $artista = Artista::factory()->create([
            'nome' => 'Artista de referência',
        ]);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create([
                'musica_id' => $musica->id,
                'artista_id' => $artista->id,
                'ano' => 1996,
            ]);

        $identificador = $this->musicaGuardada->id;

        $dados = $this->servico->obterDadosApresentacao(
            $this->utilizador->id,
            [$identificador],
        )[$identificador];

        self::assertTrue($dados['disponivel']);
        self::assertSame(['Artista de referência'], $dados['artistas']);
        self::assertSame(1996, $dados['ano']);

        self::assertStringContainsString(
            '08/01/2026',
            $dados['titulo_publicacao'] ?? '',
        );

        self::assertStringContainsString(
            'Semana',
            $dados['titulo_publicacao'] ?? '',
        );

        self::assertSame(
            [$identificador],
            $this->servico->paginar(
                $this->utilizador->id,
                pesquisa: 'Artista de referência',
            )->getCollection()->pluck('id')->all(),
        );
    }

    public function test_rejeita_utilizador_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->paginar(0);
    }

    public function test_rejeita_tipo_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->paginar(
            $this->utilizador->id,
            'invalido',
        );
    }

    public function test_rejeita_paginacao_excessiva(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico->paginar(
            $this->utilizador->id,
            porPagina: 51,
        );
    }
}
