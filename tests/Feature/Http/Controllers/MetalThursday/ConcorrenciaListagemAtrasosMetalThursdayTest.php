<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Servicos\MetalThursday\ServicoPaginacaoListagemMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a consistência da paginação perante escritas concorrentes.
 *
 * @since 2.0.0
 */
final class ConcorrenciaListagemAtrasosMetalThursdayTest extends TestCase
{
    use DatabaseMigrations;

    #[Test]
    public function publicacao_concorrente_preserva_estado_rascunho(): void
    {
        $this->withoutVite();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-09-11 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $leitura = DB::connection();

        self::assertSame(0, $leitura->transactionLevel());

        $responsavel = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-08-01'),
                CarbonImmutable::parse('2026-08-31'),
            )
            ->create();

        $publicacaoAnterior = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-13'))
            ->comEdicao($edicao)
            ->comAutor($responsavel)
            ->create();

        $reserva = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-20'))
            ->comResponsavel($responsavel)
            ->create();

        $rascunho = RascunhoMetalThursday::factory()
            ->comReserva($reserva)
            ->create();

        $novaPublicacao = $publicacaoAnterior->replicate();

        $novaPublicacao->data =
            CarbonImmutable::parse('2026-08-20');

        $novaPublicacao->created_at = now();
        $novaPublicacao->updated_at = now();

        $atributos = $novaPublicacao->getAttributes();

        $nomeLigacaoEscrita = 'mariadb_concorrencia_pagina';

        config([
            'database.connections.'.$nomeLigacaoEscrita => $leitura->getConfig(),
        ]);

        $escrita = DB::connection($nomeLigacaoEscrita);

        try {
            self::assertSame(
                'metalthursday_testes',
                $escrita->getDatabaseName(),
            );

            self::assertNotSame(
                (int) $leitura->selectOne(
                    'SELECT CONNECTION_ID() AS identificador',
                )->identificador,
                (int) $escrita->selectOne(
                    'SELECT CONNECTION_ID() AS identificador',
                )->identificador,
            );

            $escritaExecutada = false;
            $identificadorPublicacao = null;

            DB::listen(
                static function (QueryExecuted $evento) use (
                    $leitura,
                    $escrita,
                    $reserva,
                    $rascunho,
                    $atributos,
                    &$escritaExecutada,
                    &$identificadorPublicacao,
                ): void {
                    if (
                        $escritaExecutada
                        || $evento->connection !== $leitura
                        || ! str_contains(
                            strtolower($evento->sql),
                            'union all',
                        )
                    ) {
                        return;
                    }

                    $escritaExecutada = true;

                    $identificadorPublicacao =
                        $escrita->transaction(
                            static function () use (
                                $escrita,
                                $reserva,
                                $rascunho,
                                $atributos,
                            ): int {
                                $identificador = (int) $escrita
                                    ->table('metal_thursdays')
                                    ->insertGetId($atributos);

                                $alteradas = $escrita
                                    ->table('reservas_metal_thursday')
                                    ->where('id', $reserva->id)
                                    ->whereNull('metal_thursday_id')
                                    ->update([
                                        'metal_thursday_id' => $identificador,
                                        'updated_at' => now(),
                                    ]);

                                self::assertSame(1, $alteradas);

                                $removidos = $escrita
                                    ->table($rascunho->getTable())
                                    ->where('id', $rascunho->id)
                                    ->delete();

                                self::assertSame(1, $removidos);

                                return $identificador;
                            },
                        );
                },
            );

            $this->actingAs($responsavel, 'sessao');

            $primeiraResposta = $this->get(route('inicio'));

            $primeiraResposta->assertOk();

            self::assertTrue($escritaExecutada);
            self::assertNotNull($identificadorPublicacao);

            self::assertSame(0, $escrita->transactionLevel());
            self::assertSame(0, $leitura->transactionLevel());

            $marcadorReserva =
                'id="reserva-metal-thursday-'.$reserva->id.'"';

            $marcadorPublicacao =
                'id="metal-thursday-'.$identificadorPublicacao.'"';

            $primeiraResposta
                ->assertSeeHtml('data-total-resultados="2"')
                ->assertSeeHtml($marcadorReserva)
                ->assertDontSeeHtml($marcadorPublicacao);

            $paginador = $primeiraResposta->viewData(
                'registosMetalThursday',
            );

            $atraso = $paginador->items()[0];

            self::assertInstanceOf(
                ReservaMetalThursday::class,
                $atraso,
            );

            self::assertTrue($atraso->estaPendente());
            self::assertTrue($atraso->relationLoaded('rascunho'));

            self::assertNotNull(
                $atraso->rascunho,
                'O estado do rascunho divergiu da imagem temporal da reserva.',
            );

            $primeiraResposta
                ->assertSee('Rascunho')
                ->assertSee('Continuar preparação');

            self::assertSame(
                1,
                substr_count(
                    $primeiraResposta->getContent(),
                    $marcadorReserva,
                ),
            );

            $segundaResposta = $this->get(route('inicio'));

            $segundaResposta
                ->assertOk()
                ->assertSeeHtml('data-total-resultados="2"')
                ->assertSeeHtml($marcadorPublicacao)
                ->assertDontSeeHtml($marcadorReserva)
                ->assertDontSee('Continuar preparação');

            self::assertTrue(
                $reserva->refresh()->estaCumprida(),
            );

            self::assertFalse(
                $reserva->rascunho()->exists(),
            );

        } finally {
            DB::purge($nomeLigacaoEscrita);
        }
    }

    #[Test]
    public function publicacao_concorrente_preserva_consistencia_da_pagina(): void
    {
        $this->travelTo(
            CarbonImmutable::parse(
                '2026-09-11 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $leitura = DB::connection();

        self::assertSame(0, $leitura->transactionLevel());

        self::assertSame(
            'REPEATABLE-READ',
            $leitura->selectOne(
                'SELECT @@session.tx_isolation AS isolamento',
            )->isolamento,
        );

        $autor = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-08-01'),
                CarbonImmutable::parse('2026-08-31'),
            )
            ->create();

        $publicacaoAnterior = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-13'))
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->create();

        $publicacaoPosterior = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-27'))
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->create();

        $reserva = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-20'))
            ->comResponsavel($autor)
            ->create();

        $novaPublicacao = $publicacaoAnterior->replicate();

        $novaPublicacao->data =
            CarbonImmutable::parse('2026-08-20');

        $novaPublicacao->created_at = now();
        $novaPublicacao->updated_at = now();

        $atributos = $novaPublicacao->getAttributes();

        $nomeLigacaoEscrita = 'mariadb_concorrencia';

        config([
            'database.connections.'.$nomeLigacaoEscrita => $leitura->getConfig(),
        ]);

        $escrita = DB::connection($nomeLigacaoEscrita);

        try {
            self::assertSame(
                $leitura->getDatabaseName(),
                $escrita->getDatabaseName(),
            );

            self::assertNotSame(
                (int) $leitura->selectOne(
                    'SELECT CONNECTION_ID() AS identificador',
                )->identificador,
                (int) $escrita->selectOne(
                    'SELECT CONNECTION_ID() AS identificador',
                )->identificador,
            );

            $publicacaoConcorrenteExecutada = false;
            $identificadorNovaPublicacao = null;

            DB::listen(
                static function (QueryExecuted $evento) use (
                    $leitura,
                    $escrita,
                    $reserva,
                    $atributos,
                    &$publicacaoConcorrenteExecutada,
                    &$identificadorNovaPublicacao,
                ): void {
                    if (
                        $publicacaoConcorrenteExecutada
                        || $evento->connection !== $leitura
                        || ! str_contains(
                            strtolower($evento->sql),
                            'union all',
                        )
                    ) {
                        return;
                    }

                    self::assertSame(
                        1,
                        $leitura->transactionLevel(),
                    );

                    $publicacaoConcorrenteExecutada = true;

                    $identificadorNovaPublicacao =
                        $escrita->transaction(
                            static function () use (
                                $escrita,
                                $reserva,
                                $atributos,
                            ): int {
                                $identificador = (int) $escrita
                                    ->table('metal_thursdays')
                                    ->insertGetId($atributos);

                                $alteradas = $escrita
                                    ->table('reservas_metal_thursday')
                                    ->where('id', $reserva->id)
                                    ->whereNull('metal_thursday_id')
                                    ->update([
                                        'metal_thursday_id' => $identificador,
                                        'updated_at' => now(),
                                    ]);

                                self::assertSame(1, $alteradas);

                                return $identificador;
                            },
                        );
                },
            );

            $servico = app(
                ServicoPaginacaoListagemMetalThursday::class,
            );

            $paginar = static fn () => $servico->paginarComAtrasos(
                MetalThursday::query()
                    ->publicadas()
                    ->with('autor:id,nome'),
                ReservaMetalThursday::query()
                    ->whereNull('metal_thursday_id')
                    ->where('data', '<', '2026-09-11'),
                5,
                Request::create('/'),
            );

            $primeiraPagina = $paginar();

            self::assertTrue($publicacaoConcorrenteExecutada);
            self::assertNotNull($identificadorNovaPublicacao);
            self::assertSame(0, $escrita->transactionLevel());

            self::assertSame(3, $primeiraPagina->total());
            self::assertCount(3, $primeiraPagina->items());

            $identificar = static fn ($registo): string => $registo::class.':'.$registo->id;

            self::assertSame(
                [
                    MetalThursday::class.':'.$publicacaoPosterior->id,
                    ReservaMetalThursday::class.':'.$reserva->id,
                    MetalThursday::class.':'.$publicacaoAnterior->id,
                ],
                array_map(
                    $identificar,
                    $primeiraPagina->items(),
                ),
            );

            $atraso = $primeiraPagina->items()[1];

            self::assertInstanceOf(
                ReservaMetalThursday::class,
                $atraso,
            );

            self::assertTrue($atraso->estaPendente());

            self::assertSame(0, $leitura->transactionLevel());

            $segundaPagina = $paginar();

            self::assertSame(3, $segundaPagina->total());
            self::assertCount(3, $segundaPagina->items());

            self::assertSame(
                [
                    MetalThursday::class.':'.$publicacaoPosterior->id,
                    MetalThursday::class.':'.$identificadorNovaPublicacao,
                    MetalThursday::class.':'.$publicacaoAnterior->id,
                ],
                array_map(
                    $identificar,
                    $segundaPagina->items(),
                ),
            );

            self::assertSame(
                $identificadorNovaPublicacao,
                $reserva->refresh()->metal_thursday_id,
            );

            self::assertTrue($reserva->estaCumprida());

        } finally {
            DB::purge($nomeLigacaoEscrita);
        }
    }
}
