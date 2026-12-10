<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoListagemOuvirMaisTarde;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Valida o desempenho da lista pessoal com grandes volumes.
 *
 * @since 2.0.0
 */
final class DesempenhoListagemOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    public function test_lista_extensa_mantem_consultas_limitadas(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2025-01-01'),
                CarbonImmutable::parse('2025-12-31'),
            )
            ->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $musicas = Musica::factory()
            ->count(1000)
            ->sequence(
                static fn (Sequence $sequencia): array => [
                    'titulo' => sprintf(
                        'Volume audicao %04d',
                        $sequencia->index + 1,
                    ),
                ],
            )
            ->create();

        $this->travelTo(
            CarbonImmutable::parse('2026-01-20'),
        );

        $registos = [];
        $data = now();

        foreach ($musicas as $indice => $musica) {
            $registos[] = [
                'utilizador_id' => $utilizador->id,
                'musica_id' => $musica->id,
                'created_at' => $data,
                'updated_at' => $data,
            ];

            if ($indice >= 52) {
                continue;
            }

            $publicacao = MetalThursday::factory()
                ->comEdicao($edicao)
                ->comData(
                    CarbonImmutable::parse('2025-01-02')
                        ->addWeeks($indice),
                )
                ->create();

            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipo)
                ->paraMetalThursday($publicacao)
                ->create([
                    'musica_id' => $musica->id,
                    'titulo' => $musica->titulo,
                ]);

            $registos[] = [
                'utilizador_id' => $outro->id,
                'musica_id' => $musica->id,
                'created_at' => $data,
                'updated_at' => $data,
            ];
        }

        foreach (array_chunk($registos, 250) as $lote) {
            DB::table(self::TABELA)->insert($lote);
        }

        $this->assertDatabaseCount(self::TABELA, 1052);

        $servico = app(ServicoListagemOuvirMaisTarde::class);

        self::assertSame([
            'todos' => 1000,
            'metal_thursday' => 0,
            'lancamento' => 0,
            'musica' => 1000,
        ], $servico->contarPorTipo($utilizador->id));

        self::assertSame(
            52,
            $servico->contarPorTipo($outro->id)['todos'],
        );

        $contagens = [];

        foreach ([5, 50] as $porPagina) {
            DB::enableQueryLog();
            DB::flushQueryLog();

            try {
                $pagina = $servico->paginar(
                    $utilizador->id,
                    'musica',
                    1,
                    $porPagina,
                    'alfabetica_asc',
                    'Volume audicao',
                );

                $dados = $servico->obterDadosApresentacao(
                    $utilizador->id,
                    $pagina->getCollection()->pluck('id')->all(),
                );

                $contagens[$porPagina] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }

            self::assertSame(52, $pagina->total());
            self::assertCount($porPagina, $dados);

            foreach (array_values($dados) as $indice => $conteudo) {
                self::assertTrue($conteudo['disponivel']);

                self::assertSame(
                    sprintf('Volume audicao %04d', $indice + 1),
                    $conteudo['titulo'],
                );
            }
        }

        self::assertLessThanOrEqual(
            30,
            $contagens[50],
            'Uma página completa deve manter um número limitado de consultas.',
        );

        self::assertLessThanOrEqual(
            $contagens[5] + 2,
            $contagens[50],
            'O número de consultas não deve crescer por cada guardado.',
        );

        $ultimaPagina = $servico->paginar(
            $utilizador->id,
            'musica',
            2,
            50,
            'alfabetica_asc',
            'Volume audicao',
        );

        self::assertSame(52, $ultimaPagina->total());
        self::assertCount(2, $ultimaPagina->items());

        $listaCompleta = $servico->paginar(
            $utilizador->id,
            'todos',
            20,
            50,
        );

        self::assertSame(1000, $listaCompleta->total());
        self::assertSame(20, $listaCompleta->lastPage());
        self::assertCount(50, $listaCompleta->items());

        $this->assertDatabaseCount(self::TABELA, 1052);
        $this->assertDatabaseCount('audicoes', 0);
    }

    public function test_lista_mista_mantem_consultas_limitadas(): void
    {
        $utilizador = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2025-01-01'),
                CarbonImmutable::parse('2025-12-31'),
            )
            ->create();

        $tipoLancamento = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'lancamento']);

        $tipoMusica = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $this->travelTo(
            CarbonImmutable::parse('2026-01-20'),
        );

        $data = now();
        $registos = [];
        $titulos = [];

        foreach (range(1, 52) as $indice) {
            $prefixo = sprintf('Volume misto %04d', $indice);

            $publicacao = MetalThursday::factory()
                ->comEdicao($edicao)
                ->comData(
                    CarbonImmutable::parse('2025-01-02')
                        ->addWeeks($indice - 1),
                )
                ->create(['nome' => $prefixo.' A']);

            $lancamento = Lancamento::factory()->create([
                'titulo' => $prefixo.' B',
            ]);

            $musica = Musica::factory()->create([
                'titulo' => $prefixo.' C',
            ]);

            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipoLancamento)
                ->paraMetalThursday($publicacao)
                ->create([
                    'lancamento_id' => $lancamento->id,
                    'musica_id' => null,
                    'titulo' => $lancamento->titulo,
                    'ordem' => 1,
                ]);

            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipoMusica)
                ->paraMetalThursday($publicacao)
                ->create([
                    'musica_id' => $musica->id,
                    'lancamento_id' => null,
                    'titulo' => $musica->titulo,
                    'ordem' => 2,
                ]);

            foreach ([
                'metal_thursday_id' => $publicacao->id,
                'lancamento_id' => $lancamento->id,
                'musica_id' => $musica->id,
            ] as $campo => $identificador) {
                $registo = [
                    'utilizador_id' => $utilizador->id,
                    'metal_thursday_id' => null,
                    'lancamento_id' => null,
                    'musica_id' => null,
                    'created_at' => $data,
                    'updated_at' => $data,
                ];

                $registo[$campo] = $identificador;
                $registos[] = $registo;
            }

            array_push(
                $titulos,
                $publicacao->nome,
                $lancamento->titulo,
                $musica->titulo,
            );
        }

        DB::table(self::TABELA)->insert($registos);

        $servico = app(ServicoListagemOuvirMaisTarde::class);

        self::assertSame([
            'todos' => 156,
            'metal_thursday' => 52,
            'lancamento' => 52,
            'musica' => 52,
        ], $servico->contarPorTipo($utilizador->id));

        $contagens = [];

        foreach ([5, 50] as $porPagina) {
            DB::enableQueryLog();
            DB::flushQueryLog();

            try {
                $pagina = $servico->paginar(
                    $utilizador->id,
                    'todos',
                    1,
                    $porPagina,
                    'alfabetica_asc',
                    'Volume misto',
                );

                $dados = $servico->obterDadosApresentacao(
                    $utilizador->id,
                    $pagina->getCollection()->pluck('id')->all(),
                );

                $contagens[$porPagina] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }

            self::assertSame(156, $pagina->total());
            self::assertCount($porPagina, $dados);

            $titulosObtidos = [];

            foreach ($pagina as $registo) {
                self::assertArrayHasKey($registo->id, $dados);

                $conteudo = $dados[$registo->id];

                self::assertTrue($conteudo['disponivel']);
                self::assertFalse($conteudo['ouvido']);
                self::assertSame(1, $conteudo['total_origens']);

                $titulosObtidos[] = $conteudo['titulo'];
            }

            self::assertSame(
                array_slice($titulos, 0, $porPagina),
                $titulosObtidos,
            );

            $tipos = array_values(array_unique(
                array_column($dados, 'tipo'),
            ));

            sort($tipos);

            self::assertSame(
                ['lancamento', 'metal_thursday', 'musica'],
                $tipos,
            );
        }

        self::assertLessThanOrEqual(30, $contagens[50]);

        self::assertLessThanOrEqual(
            $contagens[5] + 2,
            $contagens[50],
        );

        foreach (['metal_thursday', 'lancamento', 'musica'] as $tipo) {
            $pagina = $servico->paginar(
                $utilizador->id,
                $tipo,
                1,
                50,
                'alfabetica_asc',
                'Volume misto',
            );

            self::assertSame(52, $pagina->total());
            self::assertCount(50, $pagina->items());
        }

        $ultimaPagina = $servico->paginar(
            $utilizador->id,
            'todos',
            4,
            50,
            'alfabetica_asc',
            'Volume misto',
        );

        self::assertSame(156, $ultimaPagina->total());
        self::assertSame(4, $ultimaPagina->lastPage());
        self::assertCount(6, $ultimaPagina->items());

        $this->assertDatabaseCount(self::TABELA, 156);
        $this->assertDatabaseCount('audicoes', 0);
    }
}
