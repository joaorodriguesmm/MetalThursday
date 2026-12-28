<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a apresentação das músicas favoritas no perfil comunitário.
 *
 * @since 2.0.0
 */
final class PerfilMembroFavoritasTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $membro;

    private Edicao $edicao;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-05-01 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this->seed(TipoSeccaoSeeder::class);

        $this->membro = Utilizador::factory()->create();

        $this->edicao = Edicao::factory()
            ->comNome('Edição de teste')
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-06-30'),
            )
            ->create();
    }

    #[Test]
    public function respeita_privacidade_das_musicas_favoritas(): void
    {
        $musica = $this->criarFavorito('Música favorita reservada');

        $this->criarSeccao(
            $this->criarPublicacao('2026-04-09'),
            $musica,
            1,
        );

        $endereco = route('utilizadores.perfil', $this->membro);

        $visitante = Utilizador::factory()->create();

        $superadministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        foreach ([$visitante, $superadministrador] as $utilizador) {
            $this->actingAs($utilizador, 'sessao')
                ->get($endereco)
                ->assertOk()
                ->assertViewHas(
                    'favoritas',
                    static fn (mixed $valor): bool => $valor === null,
                )
                ->assertViewHas('origensFavoritas', [])
                ->assertDontSee('id="musicas-favoritas-membro"', false)
                ->assertDontSeeText($musica->titulo);
        }

        $this->actingAs($this->membro, 'sessao')
            ->get($endereco)
            ->assertOk()
            ->assertSeeText($musica->titulo)
            ->assertSeeText('Gerir músicas favoritas')
            ->assertSeeText('Só tu podes ver esta informação.');

        $this->membro->forceFill([
            'partilhar_musicas_favoritas' => true,
        ])->saveOrFail();

        foreach ([$visitante, $superadministrador] as $utilizador) {
            $this->actingAs($utilizador, 'sessao')
                ->get($endereco)
                ->assertOk()
                ->assertSeeText($musica->titulo)
                ->assertDontSeeText('Gerir músicas favoritas')
                ->assertDontSeeText('Remover dos favoritos');
        }

        $this->membro->forceFill([
            'partilhar_musicas_favoritas' => false,
        ])->saveOrFail();

        $resposta = $this->actingAs($visitante, 'sessao')
            ->get($endereco)
            ->assertOk()
            ->assertDontSeeText($musica->titulo);

        $cache = $resposta->headers->get('Cache-Control', '');

        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-store', $cache);
    }

    #[Test]
    public function apresenta_apenas_favoritos_do_membro_sem_duplicacoes(): void
    {
        $this->membro->forceFill([
            'partilhar_musicas_favoritas' => true,
        ])->saveOrFail();

        $antiga = $this->criarPublicacao('2026-04-09');
        $recente = $this->criarPublicacao('2026-04-16');

        $musica = $this->criarFavorito('Música com várias ocorrências');

        $artista = Artista::factory()->create([
            'nome' => 'Banda de teste comunitária',
        ]);

        $musica->artistas()->attach($artista->id);

        $seccaoAntiga = $this->criarSeccao($antiga, $musica, 1);

        $seccaoRecente = $this->criarSeccao($recente, $musica, 1);

        $musicaFaixa = $this->criarFavorito('Faixa favorita do membro');

        $lancamento = Lancamento::factory()->create();

        $faixa = FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musicaFaixa->id,
            'ordem' => 1,
        ]);

        $seccaoLancamento = $this->criarSeccao(
            $recente,
            $lancamento,
            2,
        );

        $visitante = Utilizador::factory()->create();

        $outra = $this->criarFavorito(
            'Favorita exclusiva de outro utilizador',
            $visitante,
        );

        $this->criarSeccao($recente, $outra, 3);

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $this->membro))
            ->assertOk()
            ->assertViewHas(
                'favoritas',
                static fn (LengthAwarePaginator $paginador): bool => $paginador->total() === 2,
            )
            ->assertSeeText($musica->titulo)
            ->assertSeeText($artista->nome)
            ->assertSeeText($musicaFaixa->titulo)
            ->assertSeeText($lancamento->titulo)
            ->assertSee(
                route('metal-thursday.detalhes', $recente->id)
                    .'#musica-seccao-'.$seccaoRecente->id,
            )
            ->assertSee(
                route('metal-thursday.detalhes', $recente->id)
                    .'#faixa-'.$seccaoLancamento->id.'-'.$faixa->id,
            )
            ->assertDontSee(
                route('metal-thursday.detalhes', $antiga->id)
                    .'#musica-seccao-'.$seccaoAntiga->id,
            )
            ->assertDontSeeText($outra->titulo);
    }

    #[Test]
    public function exclui_musicas_indisponiveis_sem_eliminar_favoritos(): void
    {
        $publicacao = $this->criarPublicacao('2026-04-09');
        $eliminada = $this->criarPublicacao('2026-04-16');
        $futura = $this->criarPublicacao('2026-05-07');

        $disponivel = $this->criarFavorito('Favorita disponível');

        $semOrigem = $this->criarFavorito('Favorita sem ocorrência');
        $musicaFutura = $this->criarFavorito('Favorita de publicação futura');
        $musicaEliminada = $this->criarFavorito('Favorita eliminada');
        $musicaSeccao = $this->criarFavorito('Favorita de secção eliminada');
        $musicaPublicacao = $this->criarFavorito('Favorita de publicação eliminada');
        $musicaLancamento = $this->criarFavorito('Favorita de lançamento eliminado');

        $this->criarSeccao($publicacao, $disponivel, 1);
        $this->criarSeccao($publicacao, $musicaEliminada, 2);

        $this->criarSeccao($publicacao, $musicaSeccao, 3)
            ->deleteOrFail();

        $this->criarSeccao($eliminada, $musicaPublicacao, 1);
        $this->criarSeccao($futura, $musicaFutura, 1);

        $lancamento = Lancamento::factory()->create();

        FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musicaLancamento->id,
            'ordem' => 1,
        ]);

        $this->criarSeccao($publicacao, $lancamento, 4);

        $indisponiveis = [
            $semOrigem,
            $musicaFutura,
            $musicaEliminada,
            $musicaSeccao,
            $musicaPublicacao,
            $musicaLancamento,
        ];

        $musicaEliminada->deleteOrFail();
        $eliminada->deleteOrFail();
        $lancamento->deleteOrFail();

        $resposta = $this->actingAs($this->membro, 'sessao')
            ->get(route('utilizadores.perfil', $this->membro))
            ->assertOk()
            ->assertSeeText($disponivel->titulo)
            ->assertViewHas(
                'favoritas',
                static fn (LengthAwarePaginator $paginador): bool => $paginador->total() === 1,
            );

        foreach ($indisponiveis as $musica) {
            $resposta->assertDontSeeText($musica->titulo);

            $this->assertDatabaseHas(
                'musicas_favoritas_utilizadores',
                [
                    'utilizador_id' => $this->membro->id,
                    'musica_id' => $musica->id,
                ],
            );
        }

        $this->assertDatabaseCount(
            'musicas_favoritas_utilizadores',
            7,
        );
    }

    #[Test]
    public function pagina_favoritas_independentemente_das_publicacoes(): void
    {
        $primeira = null;

        for ($indice = 0; $indice < 9; $indice++) {
            $data = CarbonImmutable::parse('2026-01-08')
                ->addWeeks($indice)
                ->toDateString();

            $musica = $this->criarFavorito(
                'Música de paginação '.($indice + 1),
            );

            $primeira ??= $musica;

            $this->criarSeccao(
                $this->criarPublicacao($data),
                $musica,
                1,
            );
        }

        self::assertNotNull($primeira);

        $this->actingAs($this->membro, 'sessao');

        $this->get(route('utilizadores.perfil', [
            'utilizador' => $this->membro->id,
            'pagina_publicacoes' => 2,
            'pagina_favoritas' => 2,
        ]))
            ->assertOk()
            ->assertSeeText($primeira->titulo)
            ->assertViewHas(
                'favoritas',
                static fn (LengthAwarePaginator $paginador): bool => $paginador->total() === 9
                    && $paginador->count() === 1
                    && $paginador->currentPage() === 2
                    && str_contains($paginador->url(1), 'pagina_publicacoes=2'),
            )
            ->assertViewHas(
                'publicacoes',
                static fn (LengthAwarePaginator $paginador): bool => $paginador->currentPage() === 2
                    && str_contains($paginador->url(1), 'pagina_favoritas=2'),
            );

        $this->get(route('utilizadores.perfil', [
            'utilizador' => $this->membro->id,
            'pagina_favoritas' => 999,
        ]))
            ->assertOk()
            ->assertViewHas(
                'favoritas',
                static fn (LengthAwarePaginator $paginador): bool => $paginador->currentPage() === 2,
            );
    }

    #[Test]
    public function apresenta_estado_vazio_ao_proprio_membro(): void
    {
        $this->actingAs($this->membro, 'sessao')
            ->get(route('utilizadores.perfil', $this->membro))
            ->assertOk()
            ->assertSeeText('Ainda não tens músicas favoritas disponíveis.')
            ->assertSeeText('Gerir músicas favoritas');
    }

    private function criarFavorito(
        string $titulo,
        ?Utilizador $utilizador = null,
    ): Musica {
        $musica = Musica::factory()->create([
            'titulo' => $titulo,
        ]);

        MusicaFavoritaUtilizador::factory()
            ->for($utilizador ?? $this->membro, 'utilizador')
            ->for($musica, 'musica')
            ->create();

        return $musica;
    }

    private function criarPublicacao(string $data): MetalThursday
    {
        return MetalThursday::factory()
            ->comEdicao($this->edicao)
            ->comAutor($this->membro)
            ->comData(CarbonImmutable::parse($data))
            ->create();
    }

    private function criarSeccao(
        MetalThursday $publicacao,
        Musica|Lancamento $conteudo,
        int $ordem,
    ): SeccaoMetalThursday {
        $tipo = $conteudo instanceof Musica
            ? 'musica'
            : 'lancamento';

        return SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo(
                TipoSeccao::query()
                    ->where('identificador', $tipo)
                    ->firstOrFail(),
            )
            ->paraMetalThursday($publicacao)
            ->naOrdem($ordem)
            ->create([
                $tipo.'_id' => $conteudo->id,
                'titulo' => $conteudo->titulo,
            ]);
    }
}
