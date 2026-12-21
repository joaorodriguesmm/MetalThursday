<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApresentacaoFaixasLancamentosTest extends TestCase
{
    use RefreshDatabase;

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
        $this->travelTo(CarbonImmutable::parse('2026-08-27 12:00:00', 'Europe/Lisbon'));
        $this->seed(TipoSeccaoSeeder::class);
    }

    #[Test]
    public function apresenta_faixas_ordenadas_e_historicas_sem_consultas_individuais(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = $this->criarPublicacao($autor);
        $lancamento = Lancamento::factory()->create();
        $outro = Lancamento::factory()->create();
        $vazio = Lancamento::factory()->create();

        $primeira = Musica::factory()->create(['titulo' => 'Primeira faixa']);
        $segunda = Musica::factory()->create(['titulo' => 'Segunda <faixa>']);
        $historica = Musica::factory()->create(['titulo' => 'Faixa histórica']);

        FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $segunda->id,
            'ordem' => 2,
            'posicao' => null,
        ]);

        FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $primeira->id,
            'ordem' => 1,
            'posicao' => 'A1',
        ]);

        FaixaLancamento::factory()->create([
            'lancamento_id' => $outro->id,
            'musica_id' => $historica->id,
            'ordem' => 1,
        ]);

        $this->criarSeccao($publicacao, $lancamento, 1);
        $this->criarSeccao($publicacao, $outro, 2);
        $this->criarSeccao($publicacao, $vazio, 3);
        $this->criarSeccao($publicacao, null, 4);

        $historica->deleteOrFail();
        $outro->deleteOrFail();

        $this->actingAs($autor, 'sessao');

        foreach ([route('inicio', ['vista' => 'completa']), route('metal-thursday.detalhes', $publicacao)] as $endereco) {
            DB::enableQueryLog();
            DB::flushQueryLog();

            try {
                $resposta = $this->get($endereco)->assertOk()
                    ->assertSeeInOrder(['Primeira faixa', 'Segunda <faixa>'])
                    ->assertSeeHtml('>A1</span>')
                    ->assertSeeHtml('>2</span>')
                    ->assertSee('Faixa histórica')
                    ->assertSeeHtml('data-musica-id="'.$historica->id.'"')
                    ->assertSeeHtml('data-musica-id="'.$primeira->id.'"')
                    ->assertDontSeeHtml('Segunda <faixa>')
                    ->assertSeeHtml('Segunda &lt;faixa&gt;');

                self::assertSame(2, substr_count((string) $resposta->getContent(), 'data-lista-faixas'));

                $consultasFaixas = array_filter(
                    DB::getQueryLog(),
                    static fn (array $consulta): bool => str_contains(strtolower($consulta['query']), 'from `faixas_lancamento`'),
                );

                self::assertCount(1, $consultasFaixas);
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        $this->get(route('inicio', ['vista' => 'simplificada']))->assertOk()
            ->assertDontSeeHtml('data-lista-faixas')
            ->assertDontSee('Primeira faixa');
    }

    #[Test]
    public function apresenta_faixas_na_publicacao_preparada(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = $this->criarPublicacao($autor, '2026-09-03');
        $lancamento = Lancamento::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Faixa preparada']);

        FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musica->id,
            'ordem' => 1,
        ]);

        $this->criarSeccao($publicacao, $lancamento, 1);

        $this->actingAs($autor, 'sessao')
            ->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('Faixa preparada')
            ->assertSeeHtml('data-musica-id="'.$musica->id.'"');
    }

    private function criarPublicacao(Utilizador $autor, string $data = '2026-08-27'): MetalThursday
    {
        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-09-30'),
        )->create();

        return MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->comData(CarbonImmutable::parse($data))
            ->create();
    }

    private function criarSeccao(MetalThursday $publicacao, ?Lancamento $lancamento, int $ordem): void
    {
        $tipo = TipoSeccao::query()->where('identificador', 'lancamento')->firstOrFail();

        SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)
            ->comDetalhes()
            ->doTipo($tipo)
            ->naOrdem($ordem)
            ->create(['lancamento_id' => $lancamento?->id]);
    }
}
