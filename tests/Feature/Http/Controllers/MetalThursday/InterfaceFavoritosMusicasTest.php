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
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a apresentação acessível dos favoritos e as origens disponíveis.
 *
 * @since 2.0.0
 */
final class InterfaceFavoritosMusicasTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $individual;

    private SeccaoMetalThursday $album;

    private Lancamento $lancamento;

    private Musica $favorita;

    private Musica $outra;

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

        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-03-31'),
        )->create();

        $this->publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($this->utilizador)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $this->favorita = Musica::factory()->create(['titulo' => 'Faixa favorita']);
        $this->outra = Musica::factory()->create(['titulo' => 'Faixa <especial>']);
        $this->lancamento = Lancamento::factory()->create();

        $this->individual = $this->criarSeccao($this->publicacao, $this->favorita, 1);
        $this->album = $this->criarSeccao($this->publicacao, $this->lancamento, 2);

        SeccaoMetalThursday::factory()
            ->doTipo(TipoSeccao::query()->where('identificador', 'texto')->firstOrFail())
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(3)
            ->create();

        foreach ([$this->favorita, $this->outra, $this->favorita] as $indice => $musica) {
            FaixaLancamento::factory()->create([
                'lancamento_id' => $this->lancamento->id,
                'musica_id' => $musica->id,
                'ordem' => $indice + 1,
            ]);
        }

        MusicaFavoritaUtilizador::factory()
            ->for($this->utilizador, 'utilizador')
            ->for($this->favorita, 'musica')
            ->create();

        $this->actingAs($this->utilizador, 'sessao');
    }

    #[Test]
    public function apresenta_botoes_e_estados_coerentes_na_listagem_e_nos_detalhes(): void
    {
        foreach ($this->enderecos() as $endereco) {
            $xpath = $this->obterXPath($endereco);

            $todos = '//button[@data-botao-favorito-musica]';

            self::assertSame(4.0, $xpath->evaluate("count({$todos})"));

            $individual = $todos."[@data-identificador-seccao='{$this->individual->id}']";
            $faixas = $todos."[@data-identificador-seccao='{$this->album->id}']";

            self::assertSame(1.0, $xpath->evaluate("count({$individual})"));
            self::assertSame(3.0, $xpath->evaluate("count({$faixas})"));

            $favoritas = $todos."[@data-identificador-musica='{$this->favorita->id}']";
            $outras = $todos."[@data-identificador-musica='{$this->outra->id}']";

            self::assertSame(3.0, $xpath->evaluate("count({$favoritas}[@aria-pressed='true' and @data-estado-favorito='true'])"));
            self::assertSame(1.0, $xpath->evaluate("count({$outras}[@aria-pressed='false' and @data-estado-favorito='false'])"));

            self::assertSame(3.0, $xpath->evaluate("count({$favoritas}[contains(@class, 'btn-primary')]//i[contains(@class, 'bi-star-fill') and @aria-hidden='true'])"));
            self::assertSame(1.0, $xpath->evaluate("count({$outras}[contains(@class, 'btn-secondary')]//i[contains(@class, 'bi-star') and not(contains(@class, 'bi-star-fill'))])"));

            self::assertSame(
                'Nos favoritos',
                $xpath->evaluate("normalize-space({$individual}/span[@data-texto-favorito-musica])"),
            );

            self::assertSame(0.0, $xpath->evaluate("count({$faixas}/span[@data-texto-favorito-musica])"));

            self::assertSame(
                'Favoritos: Faixa <especial>',
                $xpath->evaluate("string({$outras}/@aria-label)"),
            );

            self::assertSame(
                'Remover dos favoritos',
                $xpath->evaluate("string({$individual}/@title)"),
            );

            self::assertSame(
                route('musicas-favoritas.definir-estado', $this->album->id),
                $xpath->evaluate("string({$faixas}/@data-endereco-favorito)"),
            );

            self::assertSame(4.0, $xpath->evaluate("count({$todos}[@type='button' and @disabled])"));

            self::assertSame(
                3.0,
                $xpath->evaluate("count(//li[contains(@class, 'faixa-lancamento-com-favorito')]/button[@data-botao-favorito-musica])"),
            );

            self::assertSame(0.0, $xpath->evaluate('count(//details[@data-lista-faixas and @open])'));
        }
    }

    #[Test]
    public function nao_exibe_estado_favorito_de_outro_utilizador(): void
    {
        $this->actingAs(Utilizador::factory()->create(), 'sessao');

        foreach ($this->enderecos() as $endereco) {
            $xpath = $this->obterXPath($endereco);

            self::assertSame(
                4.0,
                $xpath->evaluate("count(//button[@data-botao-favorito-musica and @aria-pressed='false'])"),
            );

            self::assertSame(
                'Adicionar aos favoritos',
                $xpath->evaluate('normalize-space(//button[@data-botao-favorito-musica]/span[@data-texto-favorito-musica])'),
            );
        }
    }

    #[Test]
    public function mantem_faixas_historicas_sem_botoes_indisponiveis(): void
    {
        $historico = Lancamento::factory()->create();

        FaixaLancamento::factory()->create([
            'lancamento_id' => $historico->id,
            'musica_id' => $this->favorita->id,
            'ordem' => 1,
        ]);

        $seccaoHistorica = $this->criarSeccao($this->publicacao, $historico, 4);

        $historico->deleteOrFail();
        $this->outra->deleteOrFail();

        foreach ($this->enderecos() as $endereco) {
            $xpath = $this->obterXPath($endereco);

            self::assertSame(3.0, $xpath->evaluate('count(//button[@data-botao-favorito-musica])'));

            self::assertSame(
                1.0,
                $xpath->evaluate("count(//section[@id='seccao-{$seccaoHistorica->id}']//li[@data-musica-id='{$this->favorita->id}'])"),
            );

            self::assertSame(
                0.0,
                $xpath->evaluate("count(//section[@id='seccao-{$seccaoHistorica->id}']//button[@data-botao-favorito-musica])"),
            );

            self::assertSame(
                1.0,
                $xpath->evaluate("count(//li[@data-musica-id='{$this->outra->id}'])"),
            );

            self::assertSame(
                0.0,
                $xpath->evaluate("count(//li[@data-musica-id='{$this->outra->id}']//button[@data-botao-favorito-musica])"),
            );
        }
    }

    #[Test]
    public function nao_apresenta_botoes_na_vista_simplificada_ou_na_pre_visualizacao(): void
    {
        $futura = MetalThursday::factory()
            ->comEdicao($this->publicacao->edicao)
            ->comAutor($this->utilizador)
            ->comData(CarbonImmutable::parse('2026-03-05'))
            ->create();

        $this->criarSeccao($futura, $this->favorita, 1);
        $this->criarSeccao($futura, $this->lancamento, 2);

        foreach ([
            route('inicio', ['vista' => 'simplificada']),
            route('metal-thursday.detalhes', $futura),
        ] as $endereco) {
            $xpath = $this->obterXPath($endereco);

            self::assertSame(0.0, $xpath->evaluate('count(//button[@data-botao-favorito-musica])'));
        }
    }

    /** @return list<string> */
    private function enderecos(): array
    {
        return [
            route('inicio', ['vista' => 'completa']),
            route('metal-thursday.detalhes', $this->publicacao),
        ];
    }

    private function obterXPath(string $endereco): DOMXPath
    {
        $html = $this->get($endereco)->assertOk()->getContent();

        self::assertIsString($html);

        $documento = new DOMDocument;

        self::assertTrue($documento->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));

        return new DOMXPath($documento);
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
