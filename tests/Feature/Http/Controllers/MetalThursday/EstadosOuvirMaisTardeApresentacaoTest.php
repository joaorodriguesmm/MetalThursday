<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EstadosOuvirMaisTardeApresentacaoTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $seccaoMusica;

    private SeccaoMetalThursday $seccaoLancamento;

    private Musica $musica;

    private Lancamento $lancamento;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->publicacao = MetalThursday::factory()->create();
        $this->musica = Musica::factory()->create();
        $this->lancamento = Lancamento::factory()->create();

        $tipoMusica = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $tipoLancamento = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'lancamento']);

        $this->seccaoMusica = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoMusica)
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(1)
            ->create([
                'musica_id' => $this->musica->id,
                'titulo' => $this->musica->titulo,
            ]);

        $this->seccaoLancamento = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoLancamento)
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(2)
            ->create([
                'lancamento_id' => $this->lancamento->id,
                'titulo' => $this->lancamento->titulo,
            ]);

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(3)
            ->create();

        $servico = app(ServicoOuvirMaisTarde::class);

        $servico->definirEstado(
            $this->publicacao,
            $this->utilizador->id,
            true,
            'metal_thursday',
            $this->publicacao->id,
        );

        $servico->definirEstado(
            $this->seccaoMusica,
            $this->utilizador->id,
            true,
            'musica',
            $this->musica->id,
        );

        $servico->definirEstado(
            $this->seccaoLancamento,
            $outro->id,
            true,
            'lancamento',
            $this->lancamento->id,
        );

        $this->actingAs($this->utilizador, 'sessao');
    }

    public function test_vista_completa_carrega_estados_pessoais(): void
    {
        $this->get(route('inicio', ['vista' => 'completa']))
            ->assertOk()
            ->assertViewHas(
                'estadosOuvirMaisTarde',
                $this->obterEstadosEsperados(),
            );
    }

    public function test_vista_simplificada_carrega_apenas_estados_das_seccoes(): void
    {
        $esperados = $this->obterEstadosEsperados();

        $esperados['metal-thursday'] = [];

        $this->get(route('inicio', ['vista' => 'simplificada']))
            ->assertOk()
            ->assertViewHas('estadosOuvirMaisTarde', $esperados);
    }

    public function test_detalhes_carregam_estados_pessoais(): void
    {
        $this->get(route('metal-thursday.detalhes', $this->publicacao))
            ->assertOk()
            ->assertViewHas(
                'estadosOuvirMaisTarde',
                $this->obterEstadosEsperados(),
            );
    }

    public function test_publicacao_preparada_nao_carrega_estados(): void
    {
        $data = CarbonImmutable::today()->addWeek();

        $edicao = Edicao::factory()
            ->comPeriodo($data->startOfMonth(), $data->endOfMonth())
            ->create();

        $preparada = MetalThursday::factory()
            ->comData($data)
            ->comEdicao($edicao)
            ->comAutor($this->utilizador)
            ->create();

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($preparada)
            ->create();

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $this->get(route('metal-thursday.detalhes', $preparada))
                ->assertOk()
                ->assertViewHas('estadosOuvirMaisTarde', [
                    'metal-thursday' => [],
                    'seccao-metal-thursday' => [],
                ]);

            $consultasGuardados = array_filter(
                DB::getQueryLog(),
                static fn (array $consulta): bool => str_contains(
                    strtolower($consulta['query']),
                    'conteudos_ouvir_mais_tarde',
                ),
            );

            self::assertCount(0, $consultasGuardados);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    /**
     * @return array<string, array<int, array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: bool
     * }>>
     */
    private function obterEstadosEsperados(): array
    {
        return [
            'metal-thursday' => [
                $this->publicacao->id => [
                    'tipo_conteudo' => 'metal_thursday',
                    'identificador_conteudo' => $this->publicacao->id,
                    'guardado_para_ouvir_mais_tarde' => true,
                ],
            ],
            'seccao-metal-thursday' => [
                $this->seccaoMusica->id => [
                    'tipo_conteudo' => 'musica',
                    'identificador_conteudo' => $this->musica->id,
                    'guardado_para_ouvir_mais_tarde' => true,
                ],
                $this->seccaoLancamento->id => [
                    'tipo_conteudo' => 'lancamento',
                    'identificador_conteudo' => $this->lancamento->id,
                    'guardado_para_ouvir_mais_tarde' => false,
                ],
            ],
        ];
    }
}
