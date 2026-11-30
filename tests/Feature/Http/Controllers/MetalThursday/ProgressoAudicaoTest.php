<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\View\Components\MetalThursday\CartaoVistaCompleta;
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProgressoAudicaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-27 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this->seed(TipoSeccaoSeeder::class);
    }

    public function test_apresenta_progresso_individual_nos_detalhes_e_listagem(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $publicacao = $this->criarPublicacao($autor);

        $musica = $this->criarSeccao($publicacao, 'musica', 1);
        $lancamento = $this->criarSeccao($publicacao, 'lancamento', 2);
        $texto = $this->criarSeccao($publicacao, 'texto', 3);
        $eliminada = $this->criarSeccao($publicacao, 'musica', 4);

        $this->actingAs($autor, 'sessao');

        $resposta = $this->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('0 de 3 secções ouvidas')
            ->assertSee('data-progresso-audicao-percentagem>0%', false)
            ->assertSee('data-progresso-audicao-barra', false);

        self::assertSame(
            3,
            substr_count((string) $resposta->getContent(), 'data-conta-progresso-audicao'),
        );

        $musica->audicoes()->create(['utilizador_id' => $autor->id]);
        $texto->audicoes()->create(['utilizador_id' => $autor->id]);
        $eliminada->audicoes()->create(['utilizador_id' => $autor->id]);

        $eliminada->deleteOrFail();

        $publicacao->audicoes()->create(['utilizador_id' => $autor->id]);

        $musica->audicoes()->create(['utilizador_id' => $outro->id]);
        $lancamento->audicoes()->create(['utilizador_id' => $outro->id]);

        $this->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('1 de 2 secções ouvidas')
            ->assertSee('data-progresso-audicao-percentagem>50%', false);

        $resposta = $this->get(route('inicio', ['vista' => 'completa']))
            ->assertOk()
            ->assertSee('1 de 2 secções ouvidas')
            ->assertSee('data-progresso-audicao-percentagem>50%', false);

        self::assertSame(
            2,
            substr_count((string) $resposta->getContent(), 'data-conta-progresso-audicao'),
        );

        $this->get(route('inicio', ['vista' => 'simplificada']))
            ->assertOk()
            ->assertDontSee('data-progresso-audicao-barra', false);

        $this->actingAs($outro, 'sessao')
            ->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('2 de 2 secções ouvidas')
            ->assertSee('data-progresso-audicao-percentagem>100%', false);
    }

    public function test_oculta_progresso_em_publicacao_exclusivamente_textual(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = $this->criarPublicacao($autor);

        $this->criarSeccao($publicacao, 'texto', 1);

        $this->actingAs($autor, 'sessao')
            ->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertDontSee('data-progresso-audicao-barra', false);
    }

    public function test_oculta_progresso_em_publicacao_preparada(): void
    {
        $autor = Utilizador::factory()->create();

        $publicacao = $this->criarPublicacao(
            $autor,
            '2026-09-03',
        );

        $this->criarSeccao($publicacao, 'musica', 1);

        $this->actingAs($autor, 'sessao')
            ->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertDontSee('data-progresso-audicao-barra', false);
    }

    public function test_apresenta_progresso_de_uma_unica_seccao(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = $this->criarPublicacao($autor);

        $seccao = $this->criarSeccao($publicacao, 'musica', 1);

        $this->actingAs($autor, 'sessao')
            ->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('0 de 1 secção ouvida')
            ->assertSee('data-progresso-audicao-percentagem>0%', false);

        $seccao->audicoes()->create(['utilizador_id' => $autor->id]);

        $resposta = $this->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('1 de 1 secção ouvida')
            ->assertSee('data-progresso-audicao-percentagem>100%', false);

        self::assertSame(
            1,
            substr_count((string) $resposta->getContent(), 'data-conta-progresso-audicao'),
        );
    }

    public function test_exclui_seccoes_musicais_sem_interacoes_disponiveis(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = $this->criarPublicacao($autor);

        $tipo = TipoSeccao::query()
            ->where('identificador', 'musica')
            ->firstOrFail();

        $tipo->update(['exige_detalhes' => false]);

        $this->criarSeccao($publicacao, 'musica', 1);
        $this->criarSeccao($publicacao, 'lancamento', 2);

        $resposta = $this->actingAs($autor, 'sessao')
            ->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('0 de 1 secção ouvida');

        self::assertSame(
            1,
            substr_count((string) $resposta->getContent(), 'data-conta-progresso-audicao'),
        );
    }

    public function test_prepara_progresso_na_listagem_sem_consultas_adicionais(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = $this->criarPublicacao($autor);

        $seccao = $this->criarSeccao($publicacao, 'musica', 1);
        $this->criarSeccao($publicacao, 'lancamento', 2);

        $seccao->audicoes()->create(['utilizador_id' => $autor->id]);

        $resposta = $this->actingAs($autor, 'sessao')
            ->get(route('inicio', ['vista' => 'completa']))
            ->assertOk();

        $registos = $resposta->viewData('registosMetalThursday');

        $modelo = $registos->getCollection()
            ->firstWhere('id', $publicacao->id);

        self::assertInstanceOf(MetalThursday::class, $modelo);

        $interacoes = $resposta->viewData('dadosInteracoesListagem');

        $ligacao = DB::connection();

        $ligacao->enableQueryLog();
        $ligacao->flushQueryLog();

        try {
            $cartao = new CartaoVistaCompleta(
                $modelo,
                true,
                $interacoes,
            );

            self::assertSame(
                ['total' => 2, 'ouvidas' => 1, 'percentagem' => 50],
                $cartao->progressoAudicao,
            );

            self::assertSame([], $ligacao->getQueryLog());
        } finally {
            $ligacao->disableQueryLog();
            $ligacao->flushQueryLog();
        }
    }

    private function criarPublicacao(
        Utilizador $autor,
        string $data = '2026-08-27',
    ): MetalThursday {
        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-08-01'),
                CarbonImmutable::parse('2026-09-30'),
            )
            ->create();

        return MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->comData(CarbonImmutable::parse($data))
            ->create();
    }

    private function criarSeccao(
        MetalThursday $publicacao,
        string $tipo,
        int $ordem,
    ): SeccaoMetalThursday {
        $tipoSeccao = TipoSeccao::query()
            ->where('identificador', $tipo)
            ->firstOrFail();

        $factory = SeccaoMetalThursday::factory();

        if ($tipoSeccao->exige_detalhes) {
            $factory = $factory->comDetalhes();
        }

        return $factory
            ->paraMetalThursday($publicacao)
            ->doTipo($tipoSeccao)
            ->naOrdem($ordem)
            ->create();
    }
}
