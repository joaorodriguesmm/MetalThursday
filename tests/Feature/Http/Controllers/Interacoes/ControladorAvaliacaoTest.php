<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Testa a atualização e a apresentação das avaliações.
 *
 * @since 2.0.0
 */
final class ControladorAvaliacaoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Confirma que a média, a contagem e o indicador são construídos sem uma
     * consulta agregada adicional.
     *
     * @since 2.0.0
     */
    #[Test]
    public function guarda_avaliacao_sem_consulta_agregada_redundante(): void
    {
        Notification::fake();

        $primeiroUtilizador = Utilizador::factory()
            ->create([
                'nome' => 'Primeiro avaliador',
            ]);

        $segundoUtilizador = Utilizador::factory()
            ->create([
                'nome' => 'Segundo avaliador',
            ]);

        $metalThursday = MetalThursday::factory()
            ->create();

        $metalThursday
            ->avaliacoes()
            ->create([
                'utilizador_id' => $primeiroUtilizador->getKey(),

                'pontuacao' => 6.5,
            ]);

        $consultas = [];

        DB::listen(
            static function (
                QueryExecuted $consulta,
            ) use (&$consultas): void {
                $consultas[] =
                    mb_strtolower(
                        $consulta->sql,
                    );
            },
        );

        $this
            ->actingAs(
                $segundoUtilizador,
                'sessao',
            )
            ->postJson(
                route(
                    'avaliacoes.guardar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,

                        'identificadorAvaliavel' => $metalThursday->getKey(),
                    ],
                ),
                [
                    'pontuacao' => '8,5',
                ],
            )
            ->assertOk()
            ->assertJsonPath(
                'media_avaliacoes',
                7.5,
            )
            ->assertJsonPath(
                'numero_avaliacoes',
                2,
            )
            ->assertJsonPath(
                'pontuacao_utilizador',
                8.5,
            )
            ->assertJsonPath(
                'conteudo_indicador_html',
                'Segundo avaliador: 8,5<br>Primeiro avaliador: 6,5',
            );

        self::assertSame(
            [],
            array_values(
                array_filter(
                    $consultas,
                    static fn (
                        string $consulta,
                    ): bool => str_contains(
                        $consulta,
                        'avaliacoes',
                    )
                        && (
                            str_contains(
                                $consulta,
                                'count(*)',
                            )
                            || str_contains(
                                $consulta,
                                'avg(',
                            )
                        ),
                ),
            ),
        );

        $this->assertDatabaseHas(
            'avaliacoes',
            [
                'utilizador_id' => $segundoUtilizador->getKey(),

                'tipo_avaliavel' => $metalThursday->getMorphClass(),

                'avaliavel_id' => $metalThursday->getKey(),

                'pontuacao' => 8.5,
            ],
        );
    }

    /**
     * Confirma a atualização de uma avaliação já existente numa secção.
     *
     * @since 2.0.0
     */
    #[Test]
    public function atualiza_avaliacao_existente_de_uma_seccao(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()
            ->create([
                'nome' => 'Avaliador',
            ]);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo(
                TipoSeccao::factory()
                    ->comDetalhes()
                    ->create(['identificador' => 'musica']),
            )
            ->create();

        $seccao
            ->avaliacoes()
            ->create([
                'utilizador_id' => $utilizador->getKey(),

                'pontuacao' => 4.0,
            ]);

        $this
            ->actingAs(
                $utilizador,
                'sessao',
            )
            ->postJson(
                route(
                    'avaliacoes.guardar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::SeccaoMetalThursday->value,

                        'identificadorAvaliavel' => $seccao->getKey(),
                    ],
                ),
                [
                    'pontuacao' => '9,5',
                ],
            )
            ->assertOk()
            ->assertJsonPath(
                'media_avaliacoes',
                9.5,
            )
            ->assertJsonPath(
                'numero_avaliacoes',
                1,
            )
            ->assertJsonPath(
                'pontuacao_utilizador',
                9.5,
            )
            ->assertJsonPath(
                'conteudo_indicador_html',
                'Avaliador: 9,5',
            );

        $this->assertDatabaseCount(
            'avaliacoes',
            1,
        );

        $this->assertDatabaseHas(
            'avaliacoes',
            [
                'utilizador_id' => $utilizador->getKey(),

                'tipo_avaliavel' => $seccao->getMorphClass(),

                'avaliavel_id' => $seccao->getKey(),

                'pontuacao' => 9.5,
            ],
        );
    }

    /**
     * Confirma que reenviar a mesma pontuação não gera nova interação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function mantem_avaliacao_quando_a_pontuacao_nao_muda(): void
    {
        $utilizador = Utilizador::factory()
            ->create([
                'nome' => 'Avaliador',
            ]);

        Utilizador::factory()
            ->create();

        $metalThursday = MetalThursday::factory()
            ->create();

        $metalThursday
            ->avaliacoes()
            ->create([
                'utilizador_id' => $utilizador->getKey(),

                'pontuacao' => 7.5,
            ]);

        Notification::fake();

        $this
            ->actingAs(
                $utilizador,
                'sessao',
            )
            ->postJson(
                route(
                    'avaliacoes.guardar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,

                        'identificadorAvaliavel' => $metalThursday->getKey(),
                    ],
                ),
                [
                    'pontuacao' => '7,5',
                ],
            )
            ->assertOk()
            ->assertJsonPath(
                'media_avaliacoes',
                7.5,
            )
            ->assertJsonPath(
                'numero_avaliacoes',
                1,
            )
            ->assertJsonPath(
                'pontuacao_utilizador',
                7.5,
            )
            ->assertJsonPath(
                'conteudo_indicador_html',
                'Avaliador: 7,5',
            );

        $this->assertDatabaseCount(
            'avaliacoes',
            1,
        );

        Notification::assertNothingSent();
    }

    /**
     * Confirma que limpar uma avaliação preserva as avaliações dos restantes
     * utilizadores e recalcula o indicador.
     *
     * @since 2.0.0
     */
    #[Test]
    public function limpa_avaliacao_existente_de_uma_seccao(): void
    {
        Notification::fake();

        $utilizador =
            Utilizador::factory()
                ->create([
                    'nome' => 'Avaliador',
                ]);

        $outroUtilizador =
            Utilizador::factory()
                ->create([
                    'nome' => 'Outro avaliador',
                ]);

        $seccao =
            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo(
                    TipoSeccao::factory()
                        ->comDetalhes()
                        ->create(['identificador' => 'musica']),
                )
                ->create();

        $seccao
            ->avaliacoes()
            ->createMany([
                [
                    'utilizador_id' => $utilizador->getKey(),

                    'pontuacao' => 8.5,
                ],
                [
                    'utilizador_id' => $outroUtilizador->getKey(),

                    'pontuacao' => 6.5,
                ],
            ]);

        $this
            ->actingAs(
                $utilizador,
                'sessao',
            )
            ->deleteJson(
                route(
                    'avaliacoes.eliminar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::SeccaoMetalThursday->value,

                        'identificadorAvaliavel' => $seccao->getKey(),
                    ],
                ),
            )
            ->assertOk()
            ->assertJsonPath(
                'mensagem',
                'Avaliação limpa com sucesso.',
            )
            ->assertJsonPath(
                'media_avaliacoes',
                6.5,
            )
            ->assertJsonPath(
                'numero_avaliacoes',
                1,
            )
            ->assertJsonPath(
                'pontuacao_utilizador',
                0,
            )
            ->assertJsonPath(
                'conteudo_indicador_html',
                'Outro avaliador: 6,5',
            );

        $this->assertDatabaseMissing(
            'avaliacoes',
            [
                'utilizador_id' => $utilizador->getKey(),

                'tipo_avaliavel' => $seccao->getMorphClass(),

                'avaliavel_id' => $seccao->getKey(),
            ],
        );

        $this->assertDatabaseHas(
            'avaliacoes',
            [
                'utilizador_id' => $outroUtilizador->getKey(),

                'tipo_avaliavel' => $seccao->getMorphClass(),

                'avaliavel_id' => $seccao->getKey(),

                'pontuacao' => 6.5,
            ],
        );

        Notification::assertNothingSent();
    }

    /**
     * Confirma que o tipo da secção é bloqueado antes do utilizador,
     * seguindo a mesma ordem utilizada nos conteúdos guardados.
     */
    #[Test]
    public function avaliacoes_bloqueiam_tipo_antes_do_utilizador(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->create();

        $tabelaTipo = $tipo->getTable();
        $tabelaUtilizadores = $utilizador->getTable();

        $nivelInicial = DB::transactionLevel();
        $bloqueios = [];

        DB::listen(
            static function (QueryExecuted $consulta) use (
                &$bloqueios,
                $nivelInicial,
                $tabelaTipo,
                $tabelaUtilizadores,
            ): void {
                $sql = mb_strtolower($consulta->sql);

                if (
                    $consulta->connection->transactionLevel() <= $nivelInicial
                    || (
                        ! str_contains($sql, 'for update')
                        && ! str_contains($sql, 'lock in share mode')
                        && ! str_contains($sql, 'for share')
                    )
                ) {
                    return;
                }

                if (str_contains($sql, 'from `'.$tabelaTipo.'`')) {
                    $bloqueios[] = 'tipo';
                }

                if (str_contains($sql, 'from `'.$tabelaUtilizadores.'`')) {
                    $bloqueios[] = 'utilizador';
                }
            },
        );

        $parametros = [
            'tipoAvaliavel' => TipoEntidadeInteracao::SeccaoMetalThursday->value,
            'identificadorAvaliavel' => $seccao->getKey(),
        ];

        $this->actingAs($utilizador, 'sessao');

        $this->postJson(
            route('avaliacoes.guardar', $parametros),
            ['pontuacao' => '8,5'],
        )->assertOk();

        $ordemGravacao = array_values(array_unique($bloqueios));

        $bloqueios = [];

        $this->deleteJson(
            route('avaliacoes.eliminar', $parametros),
        )->assertOk();

        $ordemEliminacao = array_values(array_unique($bloqueios));

        self::assertSame(
            [
                'gravacao' => ['tipo', 'utilizador'],
                'eliminacao' => ['tipo', 'utilizador'],
            ],
            [
                'gravacao' => $ordemGravacao,
                'eliminacao' => $ordemEliminacao,
            ],
        );
    }

    /**
     * Confirma que os indicadores da eliminação são obtidos
     * antes de libertar o bloqueio da publicação.
     */
    #[Test]
    public function prepara_indicadores_da_eliminacao_na_transacao(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();

        $outroUtilizador = Utilizador::factory()->create([
            'nome' => 'Outro avaliador',
        ]);

        $metalThursday = MetalThursday::factory()->create();

        $metalThursday->avaliacoes()->createMany([
            [
                'utilizador_id' => $utilizador->getKey(),
                'pontuacao' => 8.5,
            ],
            [
                'utilizador_id' => $outroUtilizador->getKey(),
                'pontuacao' => 6.5,
            ],
        ]);

        $nivelInicial = DB::transactionLevel();
        $niveisConsultas = [];

        DB::listen(
            static function (QueryExecuted $consulta) use (&$niveisConsultas): void {
                $sql = mb_strtolower($consulta->sql);

                if (
                    str_contains($sql, 'avaliacoes')
                    && str_contains($sql, 'join')
                    && str_contains($sql, 'utilizadores')
                ) {
                    $niveisConsultas[] =
                        $consulta->connection->transactionLevel();
                }
            },
        );

        $resposta = $this
            ->actingAs($utilizador, 'sessao')
            ->deleteJson(route('avaliacoes.eliminar', [
                'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,
                'identificadorAvaliavel' => $metalThursday->getKey(),
            ]))
            ->assertOk()
            ->assertJsonPath('media_avaliacoes', 6.5)
            ->assertJsonPath('numero_avaliacoes', 1)
            ->assertJsonPath('pontuacao_utilizador', 0)
            ->assertJsonPath(
                'conteudo_indicador_html',
                'Outro avaliador: 6,5',
            );

        self::assertSame(
            [$nivelInicial + 1],
            $niveisConsultas,
            'Os indicadores devem ser preparados dentro da transação de eliminação.',
        );

        self::assertStringContainsString(
            'no-store',
            (string) $resposta->headers->get('Cache-Control'),
        );

        self::assertSame($nivelInicial, DB::transactionLevel());

        $this->assertDatabaseCount('avaliacoes', 1);

        Notification::assertNothingSent();
    }

    /**
     * Confirma que limpar a última avaliação devolve o estado vazio.
     *
     * @since 2.0.0
     */
    #[Test]
    public function limpa_ultima_avaliacao_de_uma_metal_thursday(): void
    {
        Notification::fake();

        $utilizador =
            Utilizador::factory()
                ->create();

        $metalThursday =
            MetalThursday::factory()
                ->create();

        $metalThursday
            ->avaliacoes()
            ->create([
                'utilizador_id' => $utilizador->getKey(),

                'pontuacao' => 8.5,
            ]);

        $this
            ->actingAs(
                $utilizador,
                'sessao',
            )
            ->deleteJson(
                route(
                    'avaliacoes.eliminar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,

                        'identificadorAvaliavel' => $metalThursday->getKey(),
                    ],
                ),
            )
            ->assertOk()
            ->assertJsonPath(
                'mensagem',
                'Avaliação limpa com sucesso.',
            )
            ->assertJsonPath(
                'media_avaliacoes',
                0,
            )
            ->assertJsonPath(
                'numero_avaliacoes',
                0,
            )
            ->assertJsonPath(
                'pontuacao_utilizador',
                0,
            )
            ->assertJsonPath(
                'conteudo_indicador_html',
                'Ainda sem avaliações.',
            );

        $this->assertDatabaseCount(
            'avaliacoes',
            0,
        );

        Notification::assertNothingSent();
    }

    /**
     * Confirma que limpar uma avaliação inexistente é uma operação idempotente.
     *
     * @since 2.0.0
     */
    #[Test]
    public function limpar_avaliacao_inexistente_e_idempotente(): void
    {
        Notification::fake();

        $utilizador =
            Utilizador::factory()
                ->create();

        $outroUtilizador =
            Utilizador::factory()
                ->create([
                    'nome' => 'Outro avaliador',
                ]);

        $metalThursday =
            MetalThursday::factory()
                ->create();

        $metalThursday
            ->avaliacoes()
            ->create([
                'utilizador_id' => $outroUtilizador->getKey(),

                'pontuacao' => 7.0,
            ]);

        for ($tentativa = 0; $tentativa < 2; $tentativa++) {
            $this
                ->actingAs(
                    $utilizador,
                    'sessao',
                )
                ->deleteJson(
                    route(
                        'avaliacoes.eliminar',
                        [
                            'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,

                            'identificadorAvaliavel' => $metalThursday->getKey(),
                        ],
                    ),
                )
                ->assertOk()
                ->assertJsonPath(
                    'media_avaliacoes',
                    7,
                )
                ->assertJsonPath(
                    'numero_avaliacoes',
                    1,
                )
                ->assertJsonPath(
                    'pontuacao_utilizador',
                    0,
                )
                ->assertJsonPath(
                    'conteudo_indicador_html',
                    'Outro avaliador: 7,0',
                );
        }

        $this->assertDatabaseCount(
            'avaliacoes',
            1,
        );

        Notification::assertNothingSent();
    }

    /**
     * Confirma que nem o autor pode avaliar uma MetalThursday antes da respetiva
     * publicação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function autor_nao_pode_avaliar_metal_thursday_preparada(): void
    {
        Notification::fake();

        $autor =
            Utilizador::factory()
                ->create();

        $dataFutura =
            CarbonImmutable::now(
                config(
                    'app.timezone',
                ),
            )->addWeek();

        $edicao =
            Edicao::factory()
                ->comPeriodo(
                    $dataFutura->startOfMonth(),
                    $dataFutura->endOfMonth(),
                )
                ->create();

        $metalThursday =
            MetalThursday::factory()
                ->comData(
                    $dataFutura,
                )
                ->comEdicao(
                    $edicao,
                )
                ->comAutor(
                    $autor,
                )
                ->create();

        $this
            ->actingAs(
                $autor,
                'sessao',
            )
            ->postJson(
                route(
                    'avaliacoes.guardar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,

                        'identificadorAvaliavel' => $metalThursday->getKey(),
                    ],
                ),
                [
                    'pontuacao' => '8,5',
                ],
            )
            ->assertNotFound();

        $this->assertDatabaseMissing(
            'avaliacoes',
            [
                'utilizador_id' => $autor->getKey(),

                'tipo_avaliavel' => $metalThursday->getMorphClass(),

                'avaliavel_id' => $metalThursday->getKey(),
            ],
        );

        Notification::assertNothingSent();
    }

    /**
     * Confirma que uma avaliação existente numa secção de uma MetalThursday
     * preparada não pode ser removida antes da publicação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function nao_pode_limpar_avaliacao_de_seccao_de_metal_thursday_preparada(): void
    {
        Notification::fake();

        $utilizador =
            Utilizador::factory()
                ->create();

        $dataFutura =
            CarbonImmutable::now(
                config(
                    'app.timezone',
                ),
            )->addWeek();

        $edicao =
            Edicao::factory()
                ->comPeriodo(
                    $dataFutura->startOfMonth(),
                    $dataFutura->endOfMonth(),
                )
                ->create();

        $metalThursday =
            MetalThursday::factory()
                ->comData(
                    $dataFutura,
                )
                ->comEdicao(
                    $edicao,
                )
                ->create();

        $seccao =
            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo(
                    TipoSeccao::factory()
                        ->comDetalhes()
                        ->create(['identificador' => 'musica']),
                )
                ->paraMetalThursday(
                    $metalThursday,
                )
                ->create();

        $seccao
            ->avaliacoes()
            ->create([
                'utilizador_id' => $utilizador->getKey(),

                'pontuacao' => 7.5,
            ]);

        $this
            ->actingAs(
                $utilizador,
                'sessao',
            )
            ->deleteJson(
                route(
                    'avaliacoes.eliminar',
                    [
                        'tipoAvaliavel' => TipoEntidadeInteracao::SeccaoMetalThursday->value,

                        'identificadorAvaliavel' => $seccao->getKey(),
                    ],
                ),
            )
            ->assertNotFound();

        $this->assertDatabaseHas(
            'avaliacoes',
            [
                'utilizador_id' => $utilizador->getKey(),

                'tipo_avaliavel' => $seccao->getMorphClass(),

                'avaliavel_id' => $seccao->getKey(),

                'pontuacao' => 7.5,
            ],
        );

        Notification::assertNothingSent();
    }
}
