<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Musica;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Musica\ServicoContextoIdentidadeMusical;
use App\Servicos\Musica\ServicoIdentidadeMusical;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoContextoIdentidadeMusicalTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function distingue_musicas_homonimas_atraves_dos_lancamentos(): void
    {
        $artista = Artista::factory()->create();

        $primeira = Musica::factory()->create(['titulo' => 'Orion']);
        $segunda = Musica::factory()->create(['titulo' => 'Orion']);

        $album = $this->criarLancamento($primeira, 'Álbum original', 1986);
        $aoVivo = $this->criarLancamento($segunda, 'Concerto ao vivo', 1995);

        $album->artistas()->attach($artista->id);
        $aoVivo->artistas()->attach($artista->id);

        $servico = app(ServicoContextoIdentidadeMusical::class);

        self::assertSame([
            'lancamentos' => [
                [
                    'id' => $album->id,
                    'titulo' => 'Álbum original',
                    'ano' => 1986,
                ],
            ],
            'aparicoes' => [],
        ], $servico->obterContexto($primeira, $artista->id));

        self::assertSame([
            'lancamentos' => [
                [
                    'id' => $aoVivo->id,
                    'titulo' => 'Concerto ao vivo',
                    'ano' => 1995,
                ],
            ],
            'aparicoes' => [],
        ], $servico->obterContexto($segunda, $artista->id));
    }

    #[Test]
    public function protege_contexto_de_publicacoes_futuras_e_outros_artistas(): void
    {
        [$artista, $tipoMusica, $tipoLancamento, $publicada, $futura]
            = $this->contexto();

        $outroArtista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);

        $direto = $this->criarLancamento($musica, 'Álbum direto', 1986);
        $historico = $this->criarLancamento($musica, 'Álbum histórico', 1987);
        $privado = $this->criarLancamento($musica, 'Álbum futuro', 1988);
        $alheio = $this->criarLancamento($musica, 'Outro artista', 1989);
        $eliminado = $this->criarLancamento($musica, 'Álbum eliminado', 1990);

        $direto->artistas()->attach($artista->id);
        $alheio->artistas()->attach($outroArtista->id);
        $eliminado->artistas()->attach($artista->id);

        $eliminado->deleteOrFail();

        SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipoLancamento)
            ->create([
                'metal_thursday_id' => $publicada->id,
                'lancamento_id' => $historico->id,
                'ordem' => 1,
            ]);

        SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipoLancamento)
            ->create([
                'metal_thursday_id' => $futura->id,
                'lancamento_id' => $privado->id,
                'ordem' => 1,
            ]);

        foreach ([
            [$publicada, $artista, 2],
            [$publicada, $outroArtista, 3],
            [$futura, $artista, 2],
        ] as [$metalThursday, $responsavel, $ordem]) {
            SeccaoMetalThursday::factory()
                ->comDetalhes($responsavel)
                ->doTipo($tipoMusica)
                ->create([
                    'metal_thursday_id' => $metalThursday->id,
                    'musica_id' => $musica->id,
                    'titulo' => 'Orion',
                    'ano' => 1986,
                    'ordem' => $ordem,
                ]);
        }

        $seccaoEliminada = SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipoMusica)
            ->create([
                'metal_thursday_id' => $publicada->id,
                'musica_id' => $musica->id,
                'titulo' => 'Orion',
                'ano' => 1999,
                'ordem' => 4,
            ]);

        $seccaoEliminada->deleteOrFail();

        $obtido = app(ServicoContextoIdentidadeMusical::class)
            ->obterContexto($musica, $artista->id);

        self::assertSame([
            'lancamentos' => [
                [
                    'id' => $direto->id,
                    'titulo' => 'Álbum direto',
                    'ano' => 1986,
                ],
                [
                    'id' => $historico->id,
                    'titulo' => 'Álbum histórico',
                    'ano' => 1987,
                ],
            ],
            'aparicoes' => [
                [
                    'metal_thursday_id' => $publicada->id,
                    'data' => '2026-08-20',
                    'ano' => 1986,
                ],
            ],
        ], $obtido);
    }

    #[Test]
    public function limita_cada_categoria_a_cinco_referencias(): void
    {
        [$artista, $tipoMusica, , $publicada] = $this->contexto();

        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $identificadores = [];

        for ($indice = 0; $indice < 7; $indice++) {
            $lancamento = $this->criarLancamento(
                $musica,
                'Álbum '.$indice,
                1986 + $indice,
            );

            $lancamento->artistas()->attach($artista->id);

            $identificadores[] = $lancamento->id;

            SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipoMusica)
                ->create([
                    'metal_thursday_id' => $publicada->id,
                    'musica_id' => $musica->id,
                    'titulo' => 'Orion',
                    'ano' => 1986 + $indice,
                    'ordem' => $indice + 1,
                ]);
        }

        $obtido = app(ServicoContextoIdentidadeMusical::class)
            ->obterContexto($musica, $artista->id);

        self::assertCount(5, $obtido['lancamentos']);
        self::assertCount(5, $obtido['aparicoes']);

        self::assertSame(
            array_slice($identificadores, 0, 5),
            array_column($obtido['lancamentos'], 'id'),
        );

        self::assertSame(
            [1986, 1987, 1988, 1989, 1990],
            array_column($obtido['aparicoes'], 'ano'),
        );
    }

    #[Test]
    public function obtem_contexto_de_vinte_candidatas_em_duas_consultas(): void
    {
        [$artista, $tipoMusica, , $publicada] = $this->contexto();

        $musicas = Musica::factory()
            ->count(20)
            ->create(['titulo' => 'Orion']);

        foreach ($musicas as $indice => $musica) {
            $lancamento = $this->criarLancamento(
                $musica,
                'Álbum '.$indice,
                1986,
            );

            $lancamento->artistas()->attach($artista->id);

            SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipoMusica)
                ->create([
                    'metal_thursday_id' => $publicada->id,
                    'musica_id' => $musica->id,
                    'titulo' => 'Orion',
                    'ano' => 1986,
                    'ordem' => $indice + 1,
                ]);
        }

        $candidatas = app(ServicoIdentidadeMusical::class)
            ->obterCandidatas($artista->id, 'Orion');

        self::assertCount(20, $candidatas);

        $servico = app(ServicoContextoIdentidadeMusical::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $contextos = $servico->obterContextos(
                array_values(
                    $candidatas->map(
                        static fn (Musica $musica): int => $musica->id,
                    )->all(),
                ),
                $artista->id,
            );

            $consultas = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame(2, $consultas);
        self::assertCount(20, $contextos);

        foreach ($candidatas as $indice => $musica) {
            $contexto = $contextos[$musica->id];

            self::assertCount(1, $contexto['lancamentos']);
            self::assertCount(1, $contexto['aparicoes']);
            self::assertSame(
                'Álbum '.$indice,
                $contexto['lancamentos'][0]['titulo'],
            );
        }
    }

    #[Test]
    public function pesquisa_sem_candidatas_nao_executa_consultas_de_contexto(): void
    {
        $artista = Artista::factory()->create();
        $servico = app(ServicoContextoIdentidadeMusical::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            self::assertSame(
                [],
                $servico->obterContextos([], $artista->id),
            );

            self::assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function criarLancamento(
        Musica $musica,
        string $titulo,
        int $ano,
    ): Lancamento {
        $lancamento = Lancamento::factory()->create([
            'titulo' => $titulo,
            'ano_original' => $ano,
        ]);

        FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musica->id,
            'ordem' => 1,
        ]);

        return $lancamento;
    }

    /**
     * @return array{
     *     Artista,
     *     TipoSeccao,
     *     TipoSeccao,
     *     MetalThursday,
     *     MetalThursday
     * }
     */
    private function contexto(): array
    {
        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-27 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $autor = Utilizador::factory()->create();

        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-09-30'),
        )->create();

        $publicada = MetalThursday::factory()
            ->comAutor($autor)
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-08-20'))
            ->create();

        $futura = MetalThursday::factory()
            ->comAutor($autor)
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-09-03'))
            ->create();

        $tipoMusica = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $tipoLancamento = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'lancamento',
        ]);

        return [
            Artista::factory()->create(),
            $tipoMusica,
            $tipoLancamento,
            $publicada,
            $futura,
        ];
    }
}
