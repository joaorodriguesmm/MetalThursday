<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Genero;
use App\Servicos\MetalThursday\ServicoPaginacaoListagemMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Testa a integração das reservas em atraso na listagem principal.
 *
 * @since 2.0.0
 */
final class ListagemAtrasosMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $responsavel;

    private ReservaMetalThursday $atraso;

    private ReservaMetalThursday $atrasoSemResponsavel;

    private ReservaMetalThursday $reservaFutura;

    /** @var array<string, MetalThursday> */
    private array $publicacoes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-09-11 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this->responsavel = Utilizador::factory()->create([
            'nome' => 'Responsável pelo Atraso',
        ]);

        $autor = Utilizador::factory()->create();

        $agosto = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-08-31'),
        )->create();

        $setembro = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-09-01'),
            CarbonImmutable::parse('2026-09-30'),
        )->create();

        foreach ([
            '2026-08-06',
            '2026-08-13',
            '2026-08-27',
            '2026-09-03',
            '2026-09-10',
        ] as $data) {
            $this->publicacoes[$data] = MetalThursday::factory()
                ->comData(CarbonImmutable::parse($data))
                ->comEdicao(
                    str_starts_with($data, '2026-08')
                        ? $agosto
                        : $setembro,
                )
                ->comAutor($autor)
                ->create();
        }

        $this->atraso = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-20'))
            ->comResponsavel($this->responsavel)
            ->create();

        RascunhoMetalThursday::factory()
            ->comReserva($this->atraso)
            ->create();

        $this->atrasoSemResponsavel = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-07-30'))
            ->semResponsavel()
            ->create();

        $this->reservaFutura = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-09-17'))
            ->comResponsavel($this->responsavel)
            ->create();
    }

    #[Test]
    #[TestWith([PapelUtilizador::Utilizador])]
    #[TestWith([PapelUtilizador::Administrador])]
    #[TestWith([PapelUtilizador::SuperAdministrador])]
    public function atraso_integra_listagem_cronologica(
        PapelUtilizador $papel,
    ): void {
        $utilizador = Utilizador::factory()
            ->comPapel($papel)
            ->create();

        $this->actingAs($utilizador, 'sessao');

        $resposta = $this->consultar([
            'por_pagina' => 5,
        ]);

        $resposta
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertSeeInOrder([
                $this->marcadorPublicacao('2026-09-10'),
                $this->marcadorPublicacao('2026-09-03'),
                $this->marcadorPublicacao('2026-08-27'),
                $this->marcadorReserva($this->atraso),
                $this->marcadorPublicacao('2026-08-13'),
            ], false)
            ->assertDontSeeHtml(
                $this->marcadorPublicacao('2026-08-06'),
            );

        self::assertSame(
            1,
            substr_count(
                $resposta->getContent(),
                $this->marcadorReserva($this->atraso),
            ),
        );

        $resposta->assertDontSeeHtml(
            'href="'.route(
                'metal-thursday.reservas.preparar',
                $this->atraso,
            ).'"',
        );
    }

    #[Test]
    public function segunda_pagina_inclui_atraso_sem_responsavel(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->consultar([
            'por_pagina' => 5,
            'page' => 2,
        ])
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertSeeInOrder([
                $this->marcadorPublicacao('2026-08-06'),
                $this->marcadorReserva(
                    $this->atrasoSemResponsavel,
                ),
                'Por atribuir',
            ], false)
            ->assertDontSeeHtml(
                $this->marcadorReserva($this->atraso),
            )
            ->assertDontSeeHtml(
                $this->marcadorPublicacao('2026-09-10'),
            );
    }

    #[Test]
    public function ordenacao_ascendente_integra_atrasos(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->consultar([
            'por_pagina' => 5,
            'direcao_ordenacao' => 'ascendente',
        ])
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertSeeInOrder([
                $this->marcadorReserva(
                    $this->atrasoSemResponsavel,
                ),
                $this->marcadorPublicacao('2026-08-06'),
                $this->marcadorPublicacao('2026-08-13'),
                $this->marcadorReserva($this->atraso),
                $this->marcadorPublicacao('2026-08-27'),
            ], false)
            ->assertDontSeeHtml(
                $this->marcadorPublicacao('2026-09-03'),
            );
    }

    #[Test]
    public function responsavel_ve_atraso_uma_vez_com_acao(): void
    {
        $this->actingAs($this->responsavel, 'sessao');

        $resposta = $this->consultar();

        $resposta
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertSeeInOrder([
                $this->marcadorPublicacao('2026-08-27'),
                $this->marcadorReserva($this->atraso),
                $this->marcadorPublicacao('2026-08-13'),
            ], false)
            ->assertSee('Continuar preparação')
            ->assertSeeHtml(
                'href="'.route(
                    'metal-thursday.reservas.preparar',
                    $this->atraso,
                ).'"',
            );

        self::assertSame(
            1,
            substr_count(
                $resposta->getContent(),
                $this->marcadorReserva($this->atraso),
            ),
        );
    }

    #[Test]
    public function terceiro_nao_ve_rascunho_nem_reserva_futura(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->consultar()
            ->assertOk()
            ->assertSeeHtml(
                $this->marcadorReserva($this->atraso),
            )
            ->assertSee('Responsável pelo Atraso')
            ->assertSee('Em atraso')
            ->assertSee('22 dias de atraso')
            ->assertDontSee('Rascunho')
            ->assertDontSee('Continuar preparação')
            ->assertDontSeeHtml(
                $this->marcadorReserva($this->reservaFutura),
            )
            ->assertDontSeeHtml(
                'href="'.route(
                    'metal-thursday.reservas.preparar',
                    $this->atraso,
                ).'"',
            );
    }

    #[Test]
    public function filtro_por_data_inclui_atraso_correspondente(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->consultar([
            'filtro_data' => '2026-08-20',
        ])
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="1"')
            ->assertSeeHtml(
                $this->marcadorReserva($this->atraso),
            )
            ->assertDontSeeHtml(
                $this->marcadorReserva(
                    $this->atrasoSemResponsavel,
                ),
            );
    }

    #[Test]
    public function filtro_por_autor_inclui_atraso_do_responsavel(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->consultar([
            'filtro_autor' => $this->responsavel->id,
        ])
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="1"')
            ->assertSeeHtml(
                $this->marcadorReserva($this->atraso),
            )
            ->assertDontSeeHtml(
                $this->marcadorReserva(
                    $this->atrasoSemResponsavel,
                ),
            );
    }

    #[Test]
    #[TestWith([['pesquisa' => 'inexistente']])]
    #[TestWith([['ordenar_por' => 'classificacao']])]
    #[TestWith([['ordenar_por' => 'minha_classificacao']])]
    #[TestWith([['filtro_avaliacao' => 'nao']])]
    #[TestWith([['filtro_estado_audicao' => 'por_ouvir']])]
    #[TestWith([['filtro_guardados' => 'nao']])]
    #[TestWith([['vista' => 'simplificada']])]
    public function criterios_incompativeis_excluem_atrasos(
        array $parametros,
    ): void {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->consultar($parametros)
            ->assertOk()
            ->assertDontSeeHtml(
                $this->marcadorReserva($this->atraso),
            )
            ->assertDontSeeHtml(
                $this->marcadorReserva(
                    $this->atrasoSemResponsavel,
                ),
            );
    }

    #[Test]
    public function responsavel_mantem_acesso_com_pesquisa_ativa(): void
    {
        $this->actingAs($this->responsavel, 'sessao');

        $this->consultar([
            'pesquisa' => 'inexistente',
        ])
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="0"')
            ->assertSee('MetalThursdays por publicar')
            ->assertSeeHtml(
                $this->marcadorReserva($this->atraso),
            )
            ->assertSee('Continuar preparação');
    }

    #[Test]
    #[TestWith([['filtro_data_desde' => '2026-08-20'], 4, ['proprio']])]
    #[TestWith([['filtro_data_ate' => '2026-08-20'], 4, ['proprio', 'sem_responsavel']])]
    #[TestWith([['filtro_data_desde' => '2026-08-13', 'filtro_data_ate' => '2026-08-27'], 3, ['proprio']])]
    public function filtros_complementares_intervalo_datas(
        array $parametros,
        int $total,
        array $atrasos,
    ): void {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->validarAtrasosFiltrados(
            $parametros,
            $atrasos,
            $total,
        );
    }

    #[Test]
    #[TestWith(['2026-08-06', 4, ['proprio']])]
    #[TestWith(['2026-09-03', 2, []])]
    public function filtros_complementares_edicao(
        string $dataPublicacao,
        int $total,
        array $atrasos,
    ): void {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->validarAtrasosFiltrados(
            [
                'filtro_edicao' => $this->publicacoes[$dataPublicacao]->edicao_id,
            ],
            $atrasos,
            $total,
        );
    }

    #[Test]
    #[TestWith(['sim', 1, ['proprio']])]
    #[TestWith(['nao', 6, ['sem_responsavel']])]
    public function filtros_complementares_autoria(
        string $autoria,
        int $total,
        array $atrasos,
    ): void {
        $this->actingAs($this->responsavel, 'sessao');

        $this->validarAtrasosFiltrados(
            ['filtro_autoria_utilizador' => $autoria],
            $atrasos,
            $total,
        );
    }

    #[Test]
    #[TestWith([['filtro_nomeacao' => 'sim']])]
    #[TestWith([['filtro_nomeacao' => 'nao']])]
    #[TestWith([['filtro_conteudos_guardados' => 'sim']])]
    #[TestWith([['filtro_conteudos_guardados' => 'nao']])]
    public function filtros_complementares_interacoes(
        array $parametros,
    ): void {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->validarAtrasosFiltrados(
            $parametros,
            [],
        );
    }

    #[Test]
    public function publicacao_substitui_atraso_na_mesma_posicao(): void
    {
        Notification::fake();

        ReservaMetalThursday::factory()
            ->comMetalThursday(
                $this->publicacoes['2026-08-27'],
            )
            ->comResponsavel(
                $this->publicacoes['2026-08-27']->autor,
            )
            ->create();

        $leitores = [
            $this->responsavel,
            Utilizador::factory()->create(),
            Utilizador::factory()
                ->comPapel(PapelUtilizador::Administrador)
                ->create(),
            Utilizador::factory()
                ->comPapel(PapelUtilizador::SuperAdministrador)
                ->create(),
        ];

        $marcadorAtraso = $this->marcadorReserva(
            $this->atraso,
        );

        $marcadorOutroAtraso = $this->marcadorReserva(
            $this->atrasoSemResponsavel,
        );

        $validarOutroAtrasoForaDaPagina = static function (
            TestResponse $resposta,
            Utilizador $leitor,
        ) use ($marcadorOutroAtraso): void {
            self::assertSame(
                $leitor->eSuperAdministrador() ? 1 : 0,
                substr_count(
                    $resposta->getContent(),
                    $marcadorOutroAtraso,
                ),
            );

            if ($leitor->eSuperAdministrador()) {
                $resposta->assertSeeInOrder([
                    $marcadorOutroAtraso,
                    'id="resumo-resultados-arquivo"',
                ], false);
            } else {
                $resposta->assertDontSeeHtml(
                    $marcadorOutroAtraso,
                );
            }
        };

        foreach ($leitores as $leitor) {
            $this->actingAs($leitor, 'sessao');

            $resposta = $this->consultar(['por_pagina' => 5]);

            $resposta
                ->assertOk()
                ->assertSeeHtml('data-total-resultados="7"')
                ->assertSeeInOrder([
                    $this->marcadorPublicacao('2026-09-10'),
                    $this->marcadorPublicacao('2026-09-03'),
                    $this->marcadorPublicacao('2026-08-27'),
                    $marcadorAtraso,
                    $this->marcadorPublicacao('2026-08-13'),
                ], false);

            $validarOutroAtrasoForaDaPagina(
                $resposta,
                $leitor,
            );
        }

        self::assertTrue(
            $this->atraso->rascunho()->exists(),
        );

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->actingAs($this->responsavel, 'sessao');

        $this->postJson(
            route(
                'metal-thursday.reservas.guardar',
                $this->atraso,
            ),
            [
                'data' => '2026-08-20',
                'autor_id' => $this->responsavel->id,
                'seccoes' => [
                    [
                        'id' => null,
                        'tipo_seccao_id' => $tipoSeccao->id,
                        'descricao' => 'Conteúdo publicado após o atraso.',
                    ],
                ],
            ],
        )
            ->assertCreated()
            ->assertJsonPath(
                'metal_thursday.data',
                '2026-08-20',
            );

        $this->atraso->refresh();

        self::assertTrue(
            $this->atraso->estaCumprida(),
        );

        self::assertFalse(
            $this->atraso->rascunho()->exists(),
        );

        $publicacao = MetalThursday::query()
            ->where('data', '2026-08-20')
            ->sole();

        self::assertSame(
            $publicacao->id,
            $this->atraso->metal_thursday_id,
        );

        self::assertSame(
            $this->responsavel->id,
            $publicacao->autor_id,
        );

        self::assertTrue(
            $publicacao->estaPublicada(),
        );

        self::assertSame(
            6,
            MetalThursday::query()->publicadas()->count(),
        );

        $marcadorNovaPublicacao =
            'id="metal-thursday-'.$publicacao->id.'"';

        foreach ($leitores as $leitor) {
            $this->actingAs($leitor, 'sessao');

            $resposta = $this->consultar([
                'por_pagina' => 5,
            ]);

            $resposta
                ->assertOk()
                ->assertSeeHtml('data-total-resultados="7"')
                ->assertSeeInOrder([
                    $this->marcadorPublicacao('2026-09-10'),
                    $this->marcadorPublicacao('2026-09-03'),
                    $this->marcadorPublicacao('2026-08-27'),
                    $marcadorNovaPublicacao,
                    $this->marcadorPublicacao('2026-08-13'),
                ], false)
                ->assertDontSeeHtml($marcadorAtraso)
                ->assertDontSeeHtml(
                    'href="'.route(
                        'metal-thursday.reservas.preparar',
                        $this->atraso,
                    ).'"',
                );

            $validarOutroAtrasoForaDaPagina(
                $resposta,
                $leitor,
            );

            self::assertSame(
                1,
                substr_count(
                    $resposta->getContent(),
                    $marcadorNovaPublicacao,
                ),
            );

            $this->consultar([
                'por_pagina' => 5,
                'page' => 2,
            ])
                ->assertOk()
                ->assertSeeHtml('data-total-resultados="7"')
                ->assertSeeInOrder([
                    $this->marcadorPublicacao('2026-08-06'),
                    $marcadorOutroAtraso,
                ], false)
                ->assertDontSeeHtml($marcadorAtraso)
                ->assertDontSeeHtml($marcadorNovaPublicacao);

            $this->consultar([
                'filtro_data' => '2026-08-20',
            ])
                ->assertOk()
                ->assertSeeHtml('data-total-resultados="1"')
                ->assertSeeHtml($marcadorNovaPublicacao)
                ->assertDontSeeHtml($marcadorAtraso);
        }

        $this->actingAs($this->responsavel, 'sessao');

        $this->get(route(
            'metal-thursday.reservas.preparar',
            $this->atraso,
        ))->assertForbidden();
    }

    #[Test]
    #[TestWith([PapelUtilizador::Utilizador, true])]
    #[TestWith([PapelUtilizador::Administrador, true])]
    #[TestWith([PapelUtilizador::Utilizador, false])]
    #[TestWith([PapelUtilizador::Administrador, false])]
    #[TestWith([PapelUtilizador::SuperAdministrador, false])]
    public function seguranca_cartao_atraso(
        PapelUtilizador $papel,
        bool $eResponsavel,
    ): void {
        $utilizador = Utilizador::factory()
            ->comPapel($papel)
            ->create();

        if ($eResponsavel) {
            $this->atraso->responsavel()->associate($utilizador);
            $this->atraso->saveOrFail();
        }

        $rascunho = $this->atraso
            ->rascunho()
            ->firstOrFail();

        $conteudoPrivado = 'CONTEUDO PRIVADO DO RASCUNHO 729418';

        $rascunho->dados = array_replace(
            $rascunho->dados,
            [
                'nome' => $conteudoPrivado,
            ],
        );

        $rascunho->saveOrFail();

        $this->actingAs($utilizador, 'sessao');

        $resposta = $this->consultar([
            'por_pagina' => 5,
        ]);

        $resposta
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertDontSee($conteudoPrivado);

        $marcador = $this->marcadorReserva(
            $this->atraso,
        );

        $html = $resposta->getContent();

        self::assertIsString($html);

        self::assertSame(
            1,
            substr_count($html, $marcador),
        );

        self::assertSame(
            1,
            preg_match(
                '~<article\b[^>]*'.
                preg_quote($marcador, '~').
                '[^>]*>.*?</article>~s',
                $html,
                $correspondencias,
            ),
        );

        $cartao = $correspondencias[0];

        foreach ([
            'data-identificador-metal-thursday',
            'data-contentor-interacoes',
            'data-acao-comentarios',
            'data-endereco-comentarios',
            'data-tipo-avaliavel',
            'data-endereco-avaliacao',
            'data-tipo-audivel',
            'data-estado-audicao',
            'data-botao-ouvir-mais-tarde',
            'data-tipo-interacao',
            'data-bs-toggle="modal"',
            'btn-outline-',
            '<form',
            '<button',
            $conteudoPrivado,
        ] as $elementoProibido) {
            self::assertStringNotContainsString(
                $elementoProibido,
                $cartao,
            );
        }

        self::assertStringContainsString(
            'Em atraso',
            $cartao,
        );

        self::assertStringContainsString(
            '22 dias de atraso',
            $cartao,
        );

        $podeConsultarEstado = $eResponsavel
            || $utilizador->eSuperAdministrador();

        self::assertSame(
            $podeConsultarEstado,
            str_contains($cartao, 'Rascunho'),
        );

        $ligacaoPreparacao = 'href="'.route(
            'metal-thursday.reservas.preparar',
            $this->atraso,
        ).'"';

        self::assertSame(
            $eResponsavel,
            str_contains($cartao, $ligacaoPreparacao),
        );

        self::assertSame(
            $eResponsavel,
            str_contains($cartao, 'Continuar preparação'),
        );

        $paginador = $resposta->viewData(
            'registosMetalThursday',
        );

        $modeloReserva = $paginador->getCollection()
            ->first(
                fn ($registo): bool => $registo instanceof ReservaMetalThursday
                    && $registo->id === $this->atraso->id,
            );

        self::assertInstanceOf(
            ReservaMetalThursday::class,
            $modeloReserva,
        );

        self::assertSame(
            $podeConsultarEstado,
            $modeloReserva->relationLoaded('rascunho'),
        );

        if ($podeConsultarEstado) {
            self::assertNotNull($modeloReserva->rascunho);

            self::assertArrayNotHasKey(
                'dados',
                $modeloReserva->rascunho->getAttributes(),
            );
        }

        $segundaPagina = $this->consultar([
            'por_pagina' => 5,
            'page' => 2,
        ]);

        $segundaPagina
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertDontSee($conteudoPrivado);

        self::assertSame(
            $podeConsultarEstado ? 1 : 0,
            substr_count(
                $segundaPagina->getContent(),
                $marcador,
            ),
        );

        if ($podeConsultarEstado) {
            $segundaPagina->assertSeeInOrder([
                $marcador,
                'id="resumo-resultados-arquivo"',
            ], false);
        }

        if ($eResponsavel) {
            $segundaPagina->assertSeeHtml(
                $ligacaoPreparacao,
            );

            $this->get(route(
                'metal-thursday.reservas.preparar',
                $this->atraso,
            ))->assertOk();
        } else {
            $segundaPagina->assertDontSeeHtml(
                $ligacaoPreparacao,
            );

            $this->get(route(
                'metal-thursday.reservas.preparar',
                $this->atraso,
            ))->assertForbidden();
        }
    }

    #[Test]
    public function desempenho_paginacao_combinada_crescimento(): void
    {
        $servico = app(
            ServicoPaginacaoListagemMetalThursday::class,
        );

        $ligacao = DB::connection();

        $medir = static function () use (
            $servico,
            $ligacao,
        ): array {
            $ligacao->flushQueryLog();
            $ligacao->enableQueryLog();

            try {
                $paginador = $servico->paginarComAtrasos(
                    MetalThursday::query()
                        ->publicadas()
                        ->with('autor:id,nome'),
                    ReservaMetalThursday::query()
                        ->whereNull('metal_thursday_id')
                        ->where('data', '<', '2026-09-11'),
                    5,
                    Request::create('/'),
                );

                $consultas = array_column(
                    $ligacao->getQueryLog(),
                    'query',
                );

                return [$paginador, $consultas];
            } finally {
                $ligacao->disableQueryLog();
                $ligacao->flushQueryLog();
            }
        };

        [$paginadorInicial, $consultasIniciais] = $medir();

        self::assertSame(7, $paginadorInicial->total());
        self::assertCount(5, $paginadorInicial->items());
        self::assertCount(5, $consultasIniciais);

        self::assertStringContainsString(
            'union all',
            strtolower($consultasIniciais[0]),
        );

        self::assertStringContainsString(
            'count(*) over()',
            strtolower($consultasIniciais[0]),
        );

        $identificadoresPublicacoes = [
            $this->publicacoes['2026-09-10']->id,
            $this->publicacoes['2026-09-03']->id,
            $this->publicacoes['2026-08-27']->id,
            $this->publicacoes['2026-08-13']->id,
        ];

        self::assertStringContainsString(
            '`metal_thursdays`.`id` in ('.
            implode(', ', $identificadoresPublicacoes).
            ')',
            $consultasIniciais[1],
        );

        self::assertStringContainsString(
            '`reservas_metal_thursday`.`id` in ('.
            $this->atraso->id.
            ')',
            $consultasIniciais[3],
        );

        $data = CarbonImmutable::parse('2026-07-23');

        for ($indice = 0; $indice < 24; $indice++) {
            ReservaMetalThursday::factory()
                ->comData($data->subWeeks($indice))
                ->semResponsavel()
                ->create();
        }

        [$paginadorAmpliado, $consultasAmpliadas] = $medir();

        self::assertSame(31, $paginadorAmpliado->total());
        self::assertCount(5, $paginadorAmpliado->items());

        self::assertSame(
            $consultasIniciais,
            $consultasAmpliadas,
        );

        $identificar = static fn ($registo): string => $registo::class.':'.$registo->id;

        self::assertSame(
            array_map(
                $identificar,
                $paginadorInicial->items(),
            ),
            array_map(
                $identificar,
                $paginadorAmpliado->items(),
            ),
        );
    }

    #[Test]
    public function desempenho_paginacao_combinada_pagina_inexistente(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $ligacao = DB::connection();

        $ligacao->flushQueryLog();
        $ligacao->enableQueryLog();

        try {
            $resposta = $this->consultar([
                'por_pagina' => 5,
                'page' => 99,
            ]);

            $consultasCombinadas = array_values(
                array_filter(
                    array_column(
                        $ligacao->getQueryLog(),
                        'query',
                    ),
                    static fn (string $consulta): bool => str_contains(
                        strtolower($consulta),
                        'union all',
                    ),
                ),
            );
        } finally {
            $ligacao->disableQueryLog();
            $ligacao->flushQueryLog();
        }

        $resposta
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="7"')
            ->assertSee('Nenhum resultado encontrado.');

        $paginador = $resposta->viewData(
            'registosMetalThursday',
        );

        self::assertSame(7, $paginador->total());
        self::assertSame(99, $paginador->currentPage());
        self::assertSame(2, $paginador->lastPage());
        self::assertCount(0, $paginador->items());

        self::assertCount(2, $consultasCombinadas);

        self::assertStringContainsString(
            'count(*) over()',
            strtolower($consultasCombinadas[0]),
        );

        self::assertStringContainsString(
            'count(*) as `aggregate`',
            strtolower($consultasCombinadas[1]),
        );
    }

    #[Test]
    public function filtros_complementares_genero_inexistente(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $identificador = 999999999;

        self::assertFalse(
            Genero::query()
                ->whereKey($identificador)
                ->exists(),
        );

        $this->validarAtrasosFiltrados(
            ['filtro_genero' => $identificador],
            ['proprio', 'sem_responsavel'],
            7,
        );
    }

    #[Test]
    public function filtros_complementares_artista(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $artista = Artista::factory()
            ->create();

        $this->validarAtrasosFiltrados(
            ['filtro_artista' => $artista->id],
            [],
            0,
        );
    }

    #[Test]
    public function filtros_complementares_genero(): void
    {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $genero = Genero::factory()
            ->create();

        $this->validarAtrasosFiltrados(
            ['filtro_genero' => $genero->id],
            [],
            0,
        );
    }

    #[Test]
    #[TestWith([['filtro_estado_audicao' => 'todas']])]
    #[TestWith([['pesquisa' => '   ']])]
    #[TestWith([['filtro_data' => '2026-02-30']])]
    #[TestWith([['filtro_autoria_utilizador' => 'invalido']])]
    public function filtros_complementares_valores_neutros(
        array $parametros,
    ): void {
        $this->actingAs(
            Utilizador::factory()->create(),
            'sessao',
        );

        $this->validarAtrasosFiltrados(
            $parametros,
            ['proprio', 'sem_responsavel'],
            7,
        );
    }

    /**
     * Valida apenas os atrasos integrados no paginador principal,
     * independentemente da área operacional.
     *
     * @param  array<string, mixed>  $parametros
     * @param  list<string>  $atrasos
     */
    private function validarAtrasosFiltrados(
        array $parametros,
        array $atrasos,
        ?int $total = null,
    ): void {
        $resposta = $this->consultar($parametros)
            ->assertOk();

        $paginador = $resposta->viewData(
            'registosMetalThursday',
        );

        self::assertInstanceOf(
            LengthAwarePaginator::class,
            $paginador,
        );

        $identificadores = [];

        foreach ($paginador->items() as $registo) {
            if ($registo instanceof ReservaMetalThursday) {
                $identificadores[] = $registo->id;
            }
        }

        $esperados = array_map(
            fn (string $atraso): int => match ($atraso) {
                'proprio' => $this->atraso->id,
                'sem_responsavel' => $this->atrasoSemResponsavel->id,
            },
            $atrasos,
        );

        self::assertSame(
            $esperados,
            $identificadores,
        );

        if ($total !== null) {
            self::assertSame(
                $total,
                $paginador->total(),
            );

            $resposta->assertSeeHtml(
                'data-total-resultados="'.$total.'"',
            );
        }

        self::assertNotContains(
            $this->reservaFutura->id,
            $identificadores,
        );
    }

    /** @param array<string, mixed> $parametros */
    private function consultar(
        array $parametros = [],
    ): TestResponse {
        return $this->get(route('inicio', $parametros));
    }

    private function marcadorPublicacao(string $data): string
    {
        return 'id="metal-thursday-'.
            $this->publicacoes[$data]->id.'"';
    }

    private function marcadorReserva(
        ReservaMetalThursday $reserva,
    ): string {
        return 'id="reserva-metal-thursday-'.$reserva->id.'"';
    }
}
