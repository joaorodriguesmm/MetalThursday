<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoEstadosFavoritosMusicas;
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o carregamento em lote e a visibilidade dos favoritos pessoais.
 *
 * @since 2.0.0
 */
final class EstadosFavoritosMusicasApresentacaoTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private Utilizador $outro;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $individual;

    private SeccaoMetalThursday $album;

    private Lancamento $lancamento;

    private Musica $favorita;

    private Musica $naoFavorita;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-03-01 12:00:00', 'Europe/Lisbon'));
        $this->seed(TipoSeccaoSeeder::class);

        $this->utilizador = Utilizador::factory()->create();
        $this->outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-03-31'),
        )->create();

        $this->publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($this->utilizador)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $this->favorita = Musica::factory()->create();
        $this->naoFavorita = Musica::factory()->create();
        $this->lancamento = Lancamento::factory()->create();

        $this->individual = $this->criarSeccao(
            $this->publicacao,
            $this->favorita,
            1,
        );

        $this->album = $this->criarSeccao(
            $this->publicacao,
            $this->lancamento,
            2,
        );

        foreach ([$this->favorita, $this->naoFavorita, $this->favorita] as $indice => $musica) {
            FaixaLancamento::factory()->create([
                'lancamento_id' => $this->lancamento->id,
                'musica_id' => $musica->id,
                'ordem' => $indice + 1,
            ]);
        }

        $this->guardarFavorita($this->utilizador, $this->favorita);
        $this->guardarFavorita($this->outro, $this->naoFavorita);

        $this->actingAs($this->utilizador, 'sessao');
    }

    #[Test]
    public function carrega_estados_distintos_por_musica_em_uma_consulta(): void
    {
        $esperados = [
            $this->individual->id => [$this->favorita->id => true],
            $this->album->id => [
                $this->favorita->id => true,
                $this->naoFavorita->id => false,
            ],
        ];

        foreach ($this->enderecos() as $endereco) {
            $this->validarConsulta(
                $endereco,
                $esperados,
                1,
            );
        }
    }

    #[Test]
    public function apresenta_apenas_os_estados_do_utilizador_autenticado(): void
    {
        $this->actingAs($this->outro, 'sessao');

        $esperados = [
            $this->individual->id => [$this->favorita->id => false],
            $this->album->id => [
                $this->favorita->id => false,
                $this->naoFavorita->id => true,
            ],
        ];

        foreach ($this->enderecos() as $endereco) {
            $this->validarConsulta($endereco, $esperados, 1);
        }
    }

    #[Test]
    public function exclui_faixas_de_lancamento_eliminado_mesmo_com_musica_ativa(): void
    {
        $this->lancamento->deleteOrFail();

        foreach ($this->enderecos() as $endereco) {
            $this->validarConsulta(
                $endereco,
                [$this->individual->id => [$this->favorita->id => true]],
                1,
            );
        }
    }

    #[Test]
    public function exclui_musicas_e_seccoes_eliminadas_logicamente(): void
    {
        $this->favorita->deleteOrFail();

        $esperados = [
            $this->album->id => [$this->naoFavorita->id => false],
        ];

        foreach ($this->enderecos() as $endereco) {
            $this->validarConsulta($endereco, $esperados, 1);
        }

        $this->favorita->restore();
        $this->individual->deleteOrFail();

        foreach ($this->enderecos() as $endereco) {
            $this->validarConsulta(
                $endereco,
                [$this->album->id => [
                    $this->favorita->id => true,
                    $this->naoFavorita->id => false,
                ]],
                1,
            );
        }
    }

    #[Test]
    public function vista_simplificada_nao_consulta_favoritos(): void
    {
        $this->validarConsulta(
            route('inicio', ['vista' => 'simplificada']),
            [],
            0,
        );
    }

    #[Test]
    public function publicacao_futura_nao_revela_estados_dos_favoritos(): void
    {
        $futura = $this->criarPublicacao('2026-03-05');

        $seccao = $this->criarSeccao($futura, $this->favorita, 1);

        $this->validarConsulta(
            route('metal-thursday.detalhes', $futura),
            [],
            0,
        );

        self::assertSame(
            [],
            app(ServicoEstadosFavoritosMusicas::class)->obter(
                [$seccao->id],
                $this->utilizador->id,
            ),
        );
    }

    #[Test]
    public function exclui_seccoes_textuais_e_publicacoes_eliminadas(): void
    {
        $textual = SeccaoMetalThursday::factory()
            ->doTipo(
                TipoSeccao::query()
                    ->where('identificador', 'texto')
                    ->firstOrFail(),
            )
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(3)
            ->create();

        $servico = app(ServicoEstadosFavoritosMusicas::class);

        self::assertSame([], $servico->obter([$textual->id], $this->utilizador->id));

        $this->publicacao->deleteOrFail();

        self::assertSame(
            [],
            $servico->obter(
                [$this->individual->id, $this->album->id],
                $this->utilizador->id,
            ),
        );
    }

    #[Test]
    public function limita_estados_a_pagina_atual_sem_aumentar_consultas(): void
    {
        $seccoes = [];

        foreach (['2026-01-15', '2026-01-22', '2026-01-29', '2026-02-05', '2026-02-12'] as $data) {
            $publicacao = $this->criarPublicacao($data);
            $seccao = $this->criarSeccao($publicacao, $this->favorita, 1);
            $seccoes[$seccao->id] = [$this->favorita->id => true];
        }

        $endereco = fn (int $pagina): string => route('inicio', [
            'vista' => 'completa',
            'filtro_edicao' => $this->publicacao->edicao_id,
            'ordenar_por' => 'data',
            'por_pagina' => 5,
            'page' => $pagina,
        ]);

        $this->validarConsulta($endereco(1), $seccoes, 1);

        $this->validarConsulta(
            $endereco(2),
            [
                $this->individual->id => [$this->favorita->id => true],
                $this->album->id => [
                    $this->favorita->id => true,
                    $this->naoFavorita->id => false,
                ],
            ],
            1,
        );

        $this->validarConsulta($endereco(3), [], 0);
    }

    #[Test]
    public function rejeita_identificadores_de_seccao_invalidos(): void
    {
        $this->expectException(LogicException::class);

        app(ServicoEstadosFavoritosMusicas::class)->obter([0], $this->utilizador->id);
    }

    #[Test]
    public function rejeita_identificador_de_utilizador_invalido(): void
    {
        $this->expectException(LogicException::class);

        app(ServicoEstadosFavoritosMusicas::class)->obter([], 0);
    }

    /** @return list<string> */
    private function enderecos(): array
    {
        return [
            route('inicio', ['vista' => 'completa']),
            route('metal-thursday.detalhes', $this->publicacao),
        ];
    }

    /** @param array<int, array<int, bool>> $esperados */
    private function validarConsulta(string $endereco, array $esperados, int $quantidade): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $resposta = $this->get($endereco)->assertOk();

            self::assertSame($esperados, $resposta->viewData('estadosFavoritosMusicas'));

            $consultas = array_filter(
                DB::getQueryLog(),
                static fn (array $consulta): bool => str_contains(
                    $consulta['query'],
                    'musicas_favoritas_utilizadores',
                ),
            );

            self::assertCount($quantidade, $consultas);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function criarPublicacao(string $data): MetalThursday
    {
        return MetalThursday::factory()
            ->comEdicao($this->publicacao->edicao)
            ->comAutor($this->utilizador)
            ->comData(CarbonImmutable::parse($data))
            ->create();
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

    private function guardarFavorita(Utilizador $utilizador, Musica $musica): void
    {
        MusicaFavoritaUtilizador::factory()
            ->for($utilizador, 'utilizador')
            ->for($musica, 'musica')
            ->create();
    }
}
