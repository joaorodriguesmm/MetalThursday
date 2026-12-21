<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a consulta e a gestão da lista pessoal de favoritos.
 *
 * @since 2.0.0
 */
final class ControladorListagemFavoritosMusicasTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'musicas_favoritas_utilizadores';

    private Utilizador $utilizador;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 12:00:00', 'Europe/Lisbon'));
        $this->seed(TipoSeccaoSeeder::class);

        $this->utilizador = Utilizador::factory()->create();
    }

    #[Test]
    public function visitante_nao_pode_consultar_ou_remover_favoritos(): void
    {
        $favorito = $this->criarFavorito();

        $this->getJson(route('musicas-favoritas.indice'))->assertUnauthorized();
        $this->deleteJson(route('musicas-favoritas.lista.remover', $favorito->id))
            ->assertUnauthorized();

        $this->assertDatabaseHas(self::TABELA, ['id' => $favorito->id]);
    }

    #[Test]
    public function utilizador_nao_verificado_nao_pode_consultar_ou_remover_favoritos(): void
    {
        $favorito = $this->criarFavorito();

        $this->actingAs(Utilizador::factory()->naoVerificado()->create(), 'sessao')
            ->getJson(route('musicas-favoritas.indice'))
            ->assertForbidden();

        $this->deleteJson(route('musicas-favoritas.lista.remover', $favorito->id))
            ->assertForbidden();

        $this->assertDatabaseHas(self::TABELA, ['id' => $favorito->id]);
    }

    /** @return array<string, array{string}> */
    public static function acoesProtegidas(): array
    {
        return [
            'Consulta' => ['GET'],
            'Remoção' => ['DELETE'],
        ];
    }

    #[Test]
    #[DataProvider('acoesProtegidas')]
    public function utilizador_suspenso_nao_tem_acesso_a_listagem(string $metodo): void
    {
        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create();
        $favorito = $this->criarFavorito(utilizador: $suspenso);

        $this->actingAs($suspenso, 'sessao');

        $endereco = $metodo === 'GET'
            ? route('musicas-favoritas.indice')
            : route('musicas-favoritas.lista.remover', $favorito->id);

        $this->json($metodo, $endereco)->assertForbidden();

        $this->assertDatabaseHas(self::TABELA, ['id' => $favorito->id]);
    }

    #[Test]
    public function apresenta_lista_vazia_e_cache_privada(): void
    {
        $resposta = $this->actingAs($this->utilizador, 'sessao')
            ->get(route('musicas-favoritas.indice'))
            ->assertOk()
            ->assertViewIs('musicas-favoritas.indice')
            ->assertSeeText('Ainda não tens músicas favoritas.')
            ->assertSee(route('musicas-favoritas.indice'));

        $cache = $resposta->headers->get('Cache-Control', '');

        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-store', $cache);
    }

    #[Test]
    public function apresenta_apenas_favoritos_do_proprietario_com_titulo_e_artistas(): void
    {
        $musica = Musica::factory()->create(['titulo' => 'Música pessoal exclusiva']);
        $artista = Artista::factory()->create(['nome' => 'Artista da música pessoal']);
        $musica->artistas()->attach($artista->id);
        $favorito = $this->criarFavorito($musica);
        $outro = $this->criarFavorito(
            Musica::factory()->create(['titulo' => 'Música privada de terceiro']),
            Utilizador::factory()->create(),
        );

        $this->actingAs($this->utilizador, 'sessao')
            ->get(route('musicas-favoritas.indice', ['utilizador_id' => $outro->utilizador_id]))
            ->assertOk()
            ->assertSeeText('Música pessoal exclusiva')
            ->assertSeeText('Artista da música pessoal')
            ->assertSee(route('artistas.detalhes', $artista))
            ->assertDontSeeText('Música privada de terceiro')
            ->assertSee('data-favorito-id="'.$favorito->id.'"', false)
            ->assertDontSee('data-favorito-id="'.$outro->id.'"', false);
    }

    #[Test]
    public function filtra_as_duas_origens_por_edicao_sem_duplicar_musicas(): void
    {
        $primeira = $this->criarEdicao('Primeira edição', '2026-01-01', '2026-03-31');
        $segunda = $this->criarEdicao('Segunda edição', '2026-04-01', '2026-06-30');

        $publicacao = $this->criarPublicacao($primeira, '2026-01-08');
        $outraPublicacao = $this->criarPublicacao($segunda, '2026-04-09');

        $individual = Musica::factory()->create(['titulo' => 'Individual exclusiva']);
        $partilhada = Musica::factory()->create(['titulo' => 'Partilhada entre edições']);
        $faixa = Musica::factory()->create(['titulo' => 'Faixa exclusiva']);
        $outra = Musica::factory()->create(['titulo' => 'Música da segunda edição']);
        $semOrigem = $this->criarFavorito();

        $favoritoIndividual = $this->criarFavorito($individual);
        $favoritoPartilhado = $this->criarFavorito($partilhada);
        $favoritoFaixa = $this->criarFavorito($faixa);
        $favoritoOutro = $this->criarFavorito($outra);

        $origemIndividual = $this->criarSeccao($publicacao, $individual, 1);
        $origemPartilhada = $this->criarSeccao($publicacao, $partilhada, 2);
        $origemOutraEdicao = $this->criarSeccao($outraPublicacao, $partilhada, 1);
        $this->criarSeccao($outraPublicacao, $outra, 2);

        $lancamento = $this->criarLancamento([$faixa, $partilhada, $partilhada]);
        $origemLancamento = $this->criarSeccao($publicacao, $lancamento, 3);
        $faixaExclusiva = FaixaLancamento::query()
            ->where('lancamento_id', $lancamento->id)
            ->where('musica_id', $faixa->id)
            ->firstOrFail();

        $this->criarFavorito($faixa, Utilizador::factory()->create());

        $this->actingAs($this->utilizador, 'sessao');

        $resposta = $this->get(route('musicas-favoritas.indice', ['edicao_id' => $primeira->id]))
            ->assertOk()
            ->assertViewHas('edicaoAtual', $primeira->id)
            ->assertSeeText('Primeira edição')
            ->assertSeeText('Segunda edição')
            ->assertDontSeeText('Música da segunda edição')
            ->assertSee(route('metal-thursday.detalhes', $publicacao->id).'#musica-seccao-'.$origemIndividual->id)
            ->assertSee(route('metal-thursday.detalhes', $publicacao->id).'#musica-seccao-'.$origemPartilhada->id)
            ->assertSee(route('metal-thursday.detalhes', $publicacao->id).'#faixa-'.$origemLancamento->id.'-'.$faixaExclusiva->id)
            ->assertSeeText($lancamento->titulo)
            ->assertDontSee(route('metal-thursday.detalhes', $outraPublicacao->id).'#musica-seccao-'.$origemOutraEdicao->id);

        $html = $resposta->getContent();
        self::assertIsString($html);
        self::assertSame(3, substr_count($html, 'data-favorito-id='));

        foreach ([$favoritoIndividual, $favoritoPartilhado, $favoritoFaixa] as $registo) {
            self::assertSame(1, substr_count($html, 'data-favorito-id="'.$registo->id.'"'));
        }

        $resposta->assertDontSee('data-favorito-id="'.$semOrigem->id.'"', false);

        $this->get(route('metal-thursday.detalhes', $publicacao->id))
            ->assertOk()
            ->assertSeeHtml('id="musica-seccao-'.$origemIndividual->id.'"')
            ->assertSeeHtml('id="faixa-'.$origemLancamento->id.'-'.$faixaExclusiva->id.'"')
            ->assertSeeHtml('<details class="mt-3" data-lista-faixas>');

        $this->get(route('musicas-favoritas.indice', ['edicao_id' => $segunda->id]))
            ->assertOk()
            ->assertSee('data-favorito-id="'.$favoritoPartilhado->id.'"', false)
            ->assertSee('data-favorito-id="'.$favoritoOutro->id.'"', false)
            ->assertDontSee('data-favorito-id="'.$favoritoFaixa->id.'"', false)
            ->assertDontSee('data-favorito-id="'.$favoritoIndividual->id.'"', false);

        $this->get(route('musicas-favoritas.indice'))
            ->assertOk()
            ->assertSee('data-favorito-id="'.$semOrigem->id.'"', false)
            ->assertSee(route('metal-thursday.detalhes', $outraPublicacao->id).'#musica-seccao-'.$origemOutraEdicao->id)
            ->assertDontSee(route('metal-thursday.detalhes', $publicacao->id).'#musica-seccao-'.$origemPartilhada->id);
    }

    #[Test]
    public function exclui_origens_indisponiveis_do_filtro_mas_preserva_os_favoritos(): void
    {
        $edicao = $this->criarEdicao('Edição de teste', '2026-04-01', '2026-06-30');
        $publicacao = $this->criarPublicacao($edicao, '2026-04-09');
        $futura = $this->criarPublicacao($edicao, '2026-05-07');
        $eliminada = $this->criarPublicacao($edicao, '2026-04-16');

        $musicaFutura = Musica::factory()->create();
        $musicaSeccao = Musica::factory()->create();
        $musicaEliminada = Musica::factory()->create(['titulo' => 'Título histórico reservado']);
        $musicaLancamento = Musica::factory()->create();
        $musicaPublicacao = Musica::factory()->create();

        $this->criarSeccao($futura, $musicaFutura, 1);
        $this->criarSeccao($publicacao, $musicaSeccao, 1)->deleteOrFail();
        $this->criarSeccao($publicacao, $musicaEliminada, 2);
        $this->criarSeccao($eliminada, $musicaPublicacao, 1);

        $lancamento = $this->criarLancamento([$musicaLancamento]);
        $this->criarSeccao($publicacao, $lancamento, 3);

        $favoritos = [];

        foreach ([$musicaFutura, $musicaSeccao, $musicaEliminada, $musicaLancamento, $musicaPublicacao] as $musica) {
            $favoritos[] = $this->criarFavorito($musica);
        }

        $musicaEliminada->deleteOrFail();
        $lancamento->deleteOrFail();
        $eliminada->deleteOrFail();

        $this->actingAs($this->utilizador, 'sessao')
            ->get(route('musicas-favoritas.indice', ['edicao_id' => $edicao->id]))
            ->assertOk()
            ->assertSeeText('Não tens músicas favoritas nesta edição.')
            ->assertDontSee('data-favorito-id=', false);

        $resposta = $this->get(route('musicas-favoritas.indice'))
            ->assertOk()
            ->assertSeeText('Música indisponível')
            ->assertDontSeeText('Título histórico reservado')
            ->assertDontSeeText('Consultar MetalThursday');

        foreach ($favoritos as $favorito) {
            $resposta->assertSee('data-favorito-id="'.$favorito->id.'"', false);
        }

        $this->assertDatabaseCount(self::TABELA, 5);
    }

    #[Test]
    public function remocao_pela_listagem_preserva_filtro_e_isolamento(): void
    {
        $edicao = $this->criarEdicao('Edição de teste', '2026-04-01', '2026-06-30');
        $musica = Musica::factory()->create();
        $proprio = $this->criarFavorito($musica);
        $outro = $this->criarFavorito($musica, Utilizador::factory()->create());
        $musica->deleteOrFail();

        $this->actingAs($this->utilizador, 'sessao');

        $parametros = ['page' => 2, 'edicao_id' => $edicao->id];
        $destino = route('musicas-favoritas.indice', $parametros);

        foreach ([$outro->id, $outro->id + 1000, $proprio->id, $proprio->id] as $id) {
            $this->delete(route('musicas-favoritas.lista.remover', [
                'identificadorRegisto' => $id,
                ...$parametros,
                'redirect' => 'https://example.com',
            ]))
                ->assertRedirect($destino)
                ->assertSessionHas('sucesso');
        }

        $this->assertDatabaseMissing(self::TABELA, ['id' => $proprio->id]);
        $this->assertDatabaseHas(self::TABELA, ['id' => $outro->id]);
    }

    #[Test]
    public function rejeita_tentativa_de_indicar_proprietario_na_remocao(): void
    {
        $favorito = $this->criarFavorito();
        $this->actingAs($this->utilizador, 'sessao')
            ->deleteJson(route('musicas-favoritas.lista.remover', $favorito->id), [
                'utilizador_id' => $this->utilizador->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('utilizador_id');

        $this->assertDatabaseHas(self::TABELA, ['id' => $favorito->id]);
    }

    #[Test]
    public function normaliza_filtros_invalidos_e_paginas_fora_do_intervalo(): void
    {
        $favorito = $this->criarFavorito();
        $this->actingAs($this->utilizador, 'sessao');

        foreach (['abc', '0', '99999999', ['1'], (string) PHP_INT_MAX.'0'] as $edicao) {
            $this->get(route('musicas-favoritas.indice', [
                'edicao_id' => $edicao,
                'page' => 999,
            ]))
                ->assertOk()
                ->assertViewHas('edicaoAtual', static fn (mixed $valor): bool => $valor === null)
                ->assertSee('data-favorito-id="'.$favorito->id.'"', false);
        }
    }

    #[Test]
    public function pagina_favoritos_e_recua_quando_a_ultima_pagina_fica_vazia(): void
    {
        $primeiro = $this->criarFavorito();

        MusicaFavoritaUtilizador::factory()
            ->count(10)
            ->for($this->utilizador, 'utilizador')
            ->create();

        $this->actingAs($this->utilizador, 'sessao');

        $resposta = $this->get(route('musicas-favoritas.indice'))->assertOk();
        $html = $resposta->getContent();

        self::assertIsString($html);
        self::assertSame(10, substr_count($html, 'data-favorito-id='));
        $resposta->assertDontSee('data-favorito-id="'.$primeiro->id.'"', false);

        $this->get(route('musicas-favoritas.indice', ['page' => 2]))
            ->assertOk()
            ->assertSee('data-favorito-id="'.$primeiro->id.'"', false);

        $this->delete(route('musicas-favoritas.lista.remover', [
            'identificadorRegisto' => $primeiro->id,
            'page' => 2,
        ]))->assertRedirect(route('musicas-favoritas.indice', ['page' => 2]));

        $resposta = $this->get(route('musicas-favoritas.indice', ['page' => 2]))->assertOk();
        $html = $resposta->getContent();

        self::assertIsString($html);
        self::assertSame(10, substr_count($html, 'data-favorito-id='));
    }

    #[Test]
    public function pesquisa_titulo_e_artista_sem_expor_favoritos_de_terceiros(): void
    {
        $musica = Musica::factory()->create(['titulo' => 'Tema 100% puro']);
        $artista = Artista::factory()->create(['nome' => 'Banda exclusiva']);
        $musica->artistas()->attach($artista->id);
        $favorito = $this->criarFavorito($musica);
        $outro = $this->criarFavorito(Musica::factory()->create(['titulo' => 'Tema 100X puro']));
        $privado = $this->criarFavorito(
            Musica::factory()->create(['titulo' => 'Tema 100% privado']),
            Utilizador::factory()->create(),
        );

        $this->actingAs($this->utilizador, 'sessao');

        foreach (['100%', ' Banda exclusiva '] as $pesquisa) {
            $this->get(route('musicas-favoritas.indice', ['pesquisa' => $pesquisa]))
                ->assertOk()
                ->assertSee('data-favorito-id="'.$favorito->id.'"', false)
                ->assertDontSee('data-favorito-id="'.$outro->id.'"', false)
                ->assertDontSee('data-favorito-id="'.$privado->id.'"', false);
        }

        $this->get(route('musicas-favoritas.indice', ['pesquisa' => 'Sem resultados']))
            ->assertOk()
            ->assertSeeText('Não foram encontradas músicas favoritas para a pesquisa.')
            ->assertDontSee('data-favorito-id=', false);
    }

    #[Test]
    public function ordena_pagina_e_preserva_os_parametros_na_remocao(): void
    {
        $primeiro = $this->criarFavorito(Musica::factory()->create(['titulo' => 'Zeta']));
        $segundo = $this->criarFavorito(Musica::factory()->create(['titulo' => 'Alfa']));

        $this->actingAs($this->utilizador, 'sessao');
        $parametros = ['pesquisa' => 'a', 'por_pagina' => 5, 'ordenar_por' => 'titulo', 'ordem' => 'asc'];

        $this->get(route('musicas-favoritas.indice', $parametros))
            ->assertOk()
            ->assertViewHas('porPagina', 5)
            ->assertSeeInOrder([
                'data-favorito-id="'.$segundo->id.'"',
                'data-favorito-id="'.$primeiro->id.'"',
            ], false);

        $this->get(route('musicas-favoritas.indice', array_replace($parametros, ['ordem' => 'desc'])))
            ->assertOk()
            ->assertSeeInOrder([
                'data-favorito-id="'.$primeiro->id.'"',
                'data-favorito-id="'.$segundo->id.'"',
            ], false);

        $this->get(route('musicas-favoritas.indice', ['ordem' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder([
                'data-favorito-id="'.$primeiro->id.'"',
                'data-favorito-id="'.$segundo->id.'"',
            ], false);

        $this->delete(route('musicas-favoritas.lista.remover', [
            'identificadorRegisto' => $primeiro->id,
            ...$parametros,
            'page' => 1,
        ]))->assertRedirect(route('musicas-favoritas.indice', ['page' => 1, ...$parametros]));

        $this->assertDatabaseMissing(self::TABELA, ['id' => $primeiro->id]);
        $this->assertDatabaseHas(self::TABELA, ['id' => $segundo->id]);
    }

    #[Test]
    public function normaliza_pesquisa_e_ordenacao_invalidas(): void
    {
        $favorito = $this->criarFavorito();

        $this->actingAs($this->utilizador, 'sessao')
            ->get(route('musicas-favoritas.indice', [
                'pesquisa' => ['a'],
                'por_pagina' => 10000,
                'ordenar_por' => ['titulo'],
                'ordem' => 'invalida',
            ]))
            ->assertOk()
            ->assertViewHas('pesquisaAtual', static fn (mixed $valor): bool => $valor === null)
            ->assertViewHas('porPagina', 10)
            ->assertViewHas('ordenarPor', 'data')
            ->assertViewHas('ordem', 'desc')
            ->assertSee('data-favorito-id="'.$favorito->id.'"', false);
    }

    private function criarFavorito(?Musica $musica = null, ?Utilizador $utilizador = null): MusicaFavoritaUtilizador
    {
        return MusicaFavoritaUtilizador::factory()
            ->for($utilizador ?? $this->utilizador, 'utilizador')
            ->for($musica ?? Musica::factory()->create(), 'musica')
            ->create();
    }

    private function criarEdicao(string $nome, string $inicio, string $fim): Edicao
    {
        return Edicao::factory()
            ->comNome($nome)
            ->comPeriodo(CarbonImmutable::parse($inicio), CarbonImmutable::parse($fim))
            ->create();
    }

    private function criarPublicacao(Edicao $edicao, string $data): MetalThursday
    {
        return MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($this->utilizador)
            ->comData(CarbonImmutable::parse($data))
            ->create();
    }

    /** @param list<Musica> $musicas */
    private function criarLancamento(array $musicas): Lancamento
    {
        $lancamento = Lancamento::factory()->create();

        foreach ($musicas as $indice => $musica) {
            FaixaLancamento::factory()->create([
                'lancamento_id' => $lancamento->id,
                'musica_id' => $musica->id,
                'ordem' => $indice + 1,
            ]);
        }

        return $lancamento;
    }

    private function criarSeccao(
        MetalThursday $publicacao,
        Musica|Lancamento $conteudo,
        int $ordem,
    ): SeccaoMetalThursday {
        $tipo = $conteudo instanceof Musica ? 'musica' : 'lancamento';

        return SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo(TipoSeccao::query()->where('identificador', $tipo)->firstOrFail())
            ->paraMetalThursday($publicacao)
            ->naOrdem($ordem)
            ->create([
                $tipo.'_id' => $conteudo->id,
                'titulo' => $conteudo->titulo,
            ]);
    }
}
