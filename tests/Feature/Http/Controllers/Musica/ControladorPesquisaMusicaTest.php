<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Musica;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorPesquisaMusicaTest extends TestCase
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
    public function rejeita_visitante_nao_autenticado(): void
    {
        $this->getJson(route('musicas.pesquisar'))
            ->assertUnauthorized();
    }

    #[Test]
    public function rejeita_utilizador_sem_permissao_de_criacao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('musicas.pesquisar'))
            ->assertForbidden();
    }

    #[Test]
    public function permite_pesquisa_ao_superadministrador(): void
    {
        $utilizador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->getJson(route('musicas.pesquisar', [
                'artista_id' => $artista->id,
                'titulo' => 'Orion',
            ]));

        $resposta->assertOk()
            ->assertExactJson([
                'resultados' => [
                    [
                        'id' => $musica->id,
                        'titulo' => 'Orion',
                        'lancamentos' => [],
                        'aparicoes' => [],
                    ],
                ],
            ]);

        self::assertTrue(
            $resposta->headers->hasCacheControlDirective('no-store'),
        );

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('artista_musica', 1);
    }

    #[Test]
    public function permite_pesquisa_ao_responsavel_por_reserva(): void
    {
        $utilizador = Utilizador::factory()->create();

        ReservaMetalThursday::factory()
            ->comResponsavel($utilizador)
            ->create();

        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('musicas.pesquisar', [
                'artista_id' => $artista->id,
                'titulo' => 'Orion',
            ]))
            ->assertOk()
            ->assertJsonPath('resultados.0.id', $musica->id);
    }

    #[Test]
    public function protege_contexto_de_edicao(): void
    {
        $autor = Utilizador::factory()->create();
        $outroUtilizador = Utilizador::factory()->create();

        $metalThursday = MetalThursday::factory()
            ->comAutor($autor)
            ->create();

        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);

        $url = route('musicas.pesquisar', [
            'metal_thursday_id' => $metalThursday->id,
            'artista_id' => $artista->id,
            'titulo' => 'Orion',
        ]);

        $this->actingAs($outroUtilizador, 'sessao')
            ->getJson($url)
            ->assertForbidden();

        $this->actingAs($autor, 'sessao')
            ->getJson($url)
            ->assertOk()
            ->assertJsonPath('resultados.0.id', $musica->id);
    }

    #[Test]
    public function rejeita_parametros_invalidos(): void
    {
        $utilizador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $artista = Artista::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        $casos = [
            [[], ['artista_id', 'titulo']],
            [
                ['artista_id' => -1, 'titulo' => 'Orion'],
                ['artista_id'],
            ],
            [
                ['artista_id' => 'invalido', 'titulo' => 'Orion'],
                ['artista_id'],
            ],
            [
                [
                    'artista_id' => $artista->id,
                    'titulo' => str_repeat(
                        'a',
                        Musica::COMPRIMENTO_MAXIMO_TITULO + 1,
                    ),
                ],
                ['titulo'],
            ],
            [
                ['artista_id' => $artista->id, 'titulo' => ['Orion']],
                ['titulo'],
            ],
            [
                ['metal_thursday_id' => -1],
                ['metal_thursday_id'],
            ],
        ];

        foreach ($casos as [$parametros, $campos]) {
            $this->getJson(route('musicas.pesquisar', $parametros))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campos);
        }

        $this->getJson(route('musicas.pesquisar', [
            'artista_id' => PHP_INT_MAX,
            'titulo' => 'Orion',
        ]))->assertNotFound();

        $this->assertDatabaseCount('musicas', 0);
    }

    #[Test]
    public function exclui_musicas_de_publicacoes_futuras(): void
    {
        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-27 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $utilizador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $autor = Utilizador::factory()->create();

        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-09-30'),
        )->create();

        $publicada = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->comData(CarbonImmutable::parse('2026-08-20'))
            ->create();

        $futura = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->comData(CarbonImmutable::parse('2026-09-03'))
            ->create();

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $artista = Artista::factory()->create();

        $musicaPublicada = Musica::factory()->create([
            'titulo' => 'Orion',
        ]);

        $musicaFutura = Musica::factory()->create([
            'titulo' => 'Orion',
        ]);

        foreach ([
            [$publicada, $musicaPublicada],
            [$futura, $musicaFutura],
        ] as [$metalThursday, $musica]) {
            SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipo)
                ->create([
                    'metal_thursday_id' => $metalThursday->id,
                    'musica_id' => $musica->id,
                    'titulo' => 'Orion',
                    'ano' => 1986,
                ]);
        }

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('musicas.pesquisar', [
                'artista_id' => $artista->id,
                'titulo' => 'Orion',
            ]))
            ->assertOk()
            ->assertExactJson([
                'resultados' => [
                    [
                        'id' => $musicaPublicada->id,
                        'titulo' => 'Orion',
                        'lancamentos' => [],
                        'aparicoes' => [
                            [
                                'metal_thursday_id' => $publicada->id,
                                'data' => '2026-08-20',
                                'ano' => 1986,
                            ],
                        ],
                    ],
                ],
            ]);

        $this->travelBack();
    }

    #[Test]
    public function devolve_homonimos_sem_fundir_identidades(): void
    {
        $utilizador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $artista = Artista::factory()->create();

        $musicas = Musica::factory()
            ->count(2)
            ->create(['titulo' => 'Orion']);

        $artista->musicas()->attach($musicas->modelKeys());

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('musicas.pesquisar', [
                'artista_id' => $artista->id,
                'titulo' => 'Orion',
            ]))
            ->assertOk()
            ->assertJsonCount(2, 'resultados')
            ->assertJsonPath('resultados.0.id', $musicas[0]->id)
            ->assertJsonPath('resultados.1.id', $musicas[1]->id);

        $this->assertDatabaseCount('musicas', 2);
    }
}
