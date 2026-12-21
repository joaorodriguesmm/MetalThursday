<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LigacoesInternasArtistasTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    public function test_apresenta_ligacoes_dos_creditos_e_preserva_artistas_historicos(): void
    {
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-01-20', 'Europe/Lisbon'));

        $utilizador = Utilizador::factory()->create();
        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-02-28'),
        )->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($utilizador)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $tipoMusica = TipoSeccao::factory()->comDetalhes()->create(['identificador' => 'musica']);
        $tipoLancamento = TipoSeccao::factory()->comDetalhes()->create(['identificador' => 'lancamento']);

        $alfa = Artista::factory()->comNome('Artista Alfa')->create();
        $beta = Artista::factory()->comNome('Artista Beta')->create();
        $legado = Artista::factory()->comNome('Artista Legado')->create();
        $historico = Artista::factory()->comNome('Artista Histórico')->create();

        $musica = Musica::factory()->create(['titulo' => 'Música colaborativa']);
        $lancamento = Lancamento::factory()->create(['titulo' => 'Lançamento colaborativo']);
        $musicaLegada = Musica::factory()->create(['titulo' => 'Música legada']);
        $musicaHistorica = Musica::factory()->create(['titulo' => 'Música histórica']);

        $musica->artistas()->attach([$beta->id, $alfa->id]);
        $lancamento->artistas()->attach([$beta->id, $alfa->id]);

        $guardadoMusica = null;

        foreach ([
            [$musica, $tipoMusica, $alfa],
            [$lancamento, $tipoLancamento, $alfa],
            [$musicaLegada, $tipoMusica, $legado],
            [$musicaHistorica, $tipoMusica, $historico],
        ] as $ordem => [$conteudo, $tipo, $artista]) {
            $chave = $conteudo instanceof Musica ? 'musica_id' : 'lancamento_id';

            SeccaoMetalThursday::factory()
                ->paraMetalThursday($publicacao)
                ->comDetalhes($artista)
                ->doTipo($tipo)
                ->naOrdem($ordem + 1)
                ->create([
                    $chave => $conteudo->id,
                    'titulo' => $conteudo->titulo,
                    'ano' => 1999,
                ]);

            $guardado = new ConteudoOuvirMaisTarde;
            $guardado->forceFill([
                'utilizador_id' => $utilizador->id,
                $chave => $conteudo->id,
            ])->saveOrFail();

            if ($conteudo === $musica) {
                $guardadoMusica = $guardado;
            }
        }

        $historico->deleteOrFail();

        $this->actingAs($utilizador, 'sessao');

        foreach ([
            route('inicio', ['vista' => 'completa']),
            route('inicio', ['vista' => 'simplificada']),
            route('metal-thursday.detalhes', $publicacao),
            route('ouvir-mais-tarde.indice'),
        ] as $endereco) {
            DB::enableQueryLog();
            DB::flushQueryLog();

            try {
                $resposta = $this->get($endereco)->assertOk();

                foreach ([$alfa, $beta, $legado] as $artista) {
                    $resposta->assertSeeHtml(
                        'href="'.route('artistas.detalhes', $artista).'">'.e($artista->nome).'</a>',
                    );
                }

                $resposta
                    ->assertSeeText('Artista Histórico')
                    ->assertDontSeeHtml('href="'.route('artistas.detalhes', $historico).'"')
                    ->assertSeeText('Música colaborativa')
                    ->assertSeeText('Lançamento colaborativo')
                    ->assertSeeText('1999');

                foreach (['artista_musica', 'artista_lancamento'] as $tabela) {
                    $consultas = array_filter(
                        DB::getQueryLog(),
                        static fn (array $consulta): bool => str_contains(
                            strtolower($consulta['query']),
                            'join `'.$tabela.'`',
                        ),
                    );

                    self::assertCount(1, $consultas, 'Os créditos devem ser carregados em lote.');
                }
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        self::assertInstanceOf(ConteudoOuvirMaisTarde::class, $guardadoMusica);

        $this->get(route('ouvir-mais-tarde.lista.ocorrencias', [
            'identificadorRegisto' => $guardadoMusica->id,
        ]))->assertOk()
            ->assertSeeHtml('href="'.route('artistas.detalhes', $alfa).'">'.e($alfa->nome).'</a>')
            ->assertSeeHtml('href="'.route('artistas.detalhes', $beta).'">'.e($beta->nome).'</a>');
    }
}
