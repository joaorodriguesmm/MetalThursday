<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FiltroEstadoAudicaoTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private Edicao $edicao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-27 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this->seed(TipoSeccaoSeeder::class);

        $this->utilizador = Utilizador::factory()->create();

        $this->actingAs($this->utilizador, 'sessao');

        $this->edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-08-01'),
                CarbonImmutable::parse('2026-08-31'),
            )
            ->create();
    }

    public function test_disponibiliza_filtro_e_opcoes_na_interface(): void
    {
        $resposta = $this->get(route('inicio'));

        $resposta->assertOk()
            ->assertSeeHtml('value="estado_audicao"')
            ->assertSeeText('Estado de audição')
            ->assertDontSeeHtml('value="audicao"')
            ->assertSeeInOrder([
                'Filtros gerais',
                'Autor',
                'Artista',
                'Data até',
                'Data desde',
                'Data específica',
                'Edição',
                'Género',
                'Os meus filtros',
                'Da minha autoria',
                'Em que fui nomeado',
                'Estado de audição',
                'Que avaliei',
            ]);

        $configuracao = $resposta->viewData(
            'configuracaoListagemMetalThursday',
        );

        self::assertSame([
            'chave' => 'estado_audicao',
            'rotulo' => 'Estado de audição',
            'parametro' => 'estado_audicao',
            'tipo' => 'selecao',
            'chaveDados' => 'estados_audicao',
        ], $configuracao['filtrosDisponiveis']['estado_audicao']);

        self::assertSame([
            ['identificador' => 'todas', 'nome' => 'Todas'],
            ['identificador' => 'por_ouvir', 'nome' => 'Por ouvir'],
            ['identificador' => 'parcial', 'nome' => 'Parcialmente ouvidas'],
            ['identificador' => 'ouvidas', 'nome' => 'Ouvidas'],
        ], $configuracao['dadosFiltros']['estados_audicao']);

        self::assertArrayNotHasKey(
            'audicao',
            $configuracao['filtrosDisponiveis'],
        );
    }

    public function test_ignora_filtros_de_audicao_incompativeis_com_a_vista(): void
    {
        [$porOuvir, $parcial, $ouvida] = $this->criarPublicacoesMusicais();

        foreach (['sim', 'nao', ['sim']] as $valor) {
            $resposta = $this->get(route('inicio', [
                'filtro_estado_audicao' => 'parcial',
                'filtro_audicao' => $valor,
            ]));

            $resposta->assertOk();

            self::assertSame(
                [$parcial->id],
                $resposta->viewData('registosMetalThursday')
                    ->getCollection()->pluck('id')->all(),
            );
        }

        $ouvidas = [
            $parcial->seccoes()->where('ordem', 1)->firstOrFail()->id,
            ...$ouvida->seccoes()->pluck('id')->all(),
        ];

        $naoOuvidas = [
            ...$porOuvir->seccoes()->pluck('id')->all(),
            $parcial->seccoes()->where('ordem', 2)->firstOrFail()->id,
        ];

        foreach (['sim' => $ouvidas, 'nao' => $naoOuvidas] as $estado => $esperados) {
            $resposta = $this->get(route('inicio', [
                'vista' => 'simplificada',
                'filtro_estado_audicao' => 'parcial',
                'filtro_audicao' => $estado,
            ]));

            $resposta->assertOk();

            $paginador = $resposta->viewData('seccoesSimplificadas');

            self::assertSame(3, $paginador->total());
            self::assertEqualsCanonicalizing(
                $esperados,
                $paginador->getCollection()->pluck('id')->all(),
            );
            self::assertNull($resposta->viewData('estadoAudicaoAplicado'));
        }
    }

    public function test_vista_simplificada_disponibiliza_apenas_o_filtro_individual(): void
    {
        $resposta = $this->get(route('inicio', ['vista' => 'simplificada']));

        $resposta->assertOk()
            ->assertSeeHtml('value="audicao"')
            ->assertDontSeeHtml('value="estado_audicao"')
            ->assertSeeInOrder([
                'Os meus filtros',
                'Da minha autoria',
                'Em que fui nomeado',
                'Que avaliei',
                'Que ouvi',
            ]);

        $configuracao = $resposta->viewData('configuracaoListagemMetalThursday');

        self::assertArrayHasKey('audicao', $configuracao['filtrosDisponiveis']);
        self::assertArrayNotHasKey('estado_audicao', $configuracao['filtrosDisponiveis']);
        self::assertNull($resposta->viewData('estadoAudicaoAplicado'));
    }

    public function test_combina_estado_com_pesquisa_e_edicao(): void
    {
        [$porOuvir, $parcial, $ouvida] = $this->criarPublicacoesMusicais();

        $porOuvir->update(['nome' => 'Arquivo musical alfa']);
        $parcial->update(['nome' => 'Arquivo musical beta']);
        $ouvida->update(['nome' => 'Arquivo musical gama']);

        foreach (['completa', 'simplificada'] as $vista) {
            $resposta = $this->get(route('inicio', [
                'vista' => $vista,
                'pesquisa' => 'Arquivo musical beta',
                'filtro_edicao' => $this->edicao->id,
                ...($vista === 'completa'
                    ? ['filtro_estado_audicao' => 'parcial']
                    : ['filtro_audicao' => 'sim']),
            ]));

            $resposta->assertOk();

            $paginador = $resposta->viewData(
                $vista === 'completa'
                    ? 'registosMetalThursday'
                    : 'seccoesSimplificadas',
            );

            self::assertSame(
                1,
                $paginador->total(),
            );

            foreach ($paginador->items() as $registo) {
                self::assertSame(
                    $parcial->id,
                    $vista === 'completa'
                        ? $registo->id
                        : $registo->metal_thursday_id,
                );
            }
        }

        $resposta = $this->get(route('inicio', [
            'pesquisa' => 'Arquivo musical alfa',
            'filtro_estado_audicao' => 'parcial',
        ]));

        $resposta->assertOk();

        self::assertSame(
            0,
            $resposta->viewData('registosMetalThursday')->total(),
        );
    }

    public function test_normaliza_estado_recebido_no_url(): void
    {
        [, $parcial] = $this->criarPublicacoesMusicais();

        $this->afirmarResultados(' PARCIAL ', [$parcial->id]);
    }

    public function test_estado_de_audicao_e_independente_por_utilizador(): void
    {
        [$porOuvir, $parcial, $ouvida] = $this->criarPublicacoesMusicais();

        $this->afirmarResultados('ouvidas', [$ouvida->id]);

        $outro = Utilizador::factory()->create();

        $this->actingAs($outro, 'sessao');

        $this->afirmarResultados('por_ouvir', [
            $porOuvir->id,
            $parcial->id,
            $ouvida->id,
        ]);

        $this->afirmarResultados('parcial', []);
        $this->afirmarResultados('ouvidas', []);
    }

    public function test_exclui_publicacoes_futuras_e_eliminadas(): void
    {
        [$porOuvir, $parcial] = $this->criarPublicacoesMusicais();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-19 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $parcial->deleteOrFail();

        $this->afirmarResultados('todas', [$porOuvir->id]);
        $this->afirmarResultados('por_ouvir', [$porOuvir->id]);
        $this->afirmarResultados('parcial', []);
        $this->afirmarResultados('ouvidas', []);
    }

    public function test_paginacao_simplificada_preserva_total_filtrado(): void
    {
        $publicacoes = $this->criarPublicacoesMusicais();

        foreach ($publicacoes as $publicacao) {
            $publicacao->audicoes()
                ->where('utilizador_id', $this->utilizador->id)
                ->delete();

            foreach ($publicacao->seccoes as $seccao) {
                $seccao->audicoes()
                    ->where('utilizador_id', $this->utilizador->id)
                    ->delete();
            }
        }

        $extra = $this->criarPublicacao('2026-08-27');
        $this->marcarAudicao($this->criarSeccao($extra, 'musica', 1));

        $parametros = [
            'vista' => 'simplificada',
            'filtro_audicao' => 'nao',
            'por_pagina' => 5,
        ];

        $identificadores = [];

        foreach ([1 => 5, 2 => 1, 3 => 0] as $pagina => $quantidade) {
            $resposta = $this->get(route('inicio', [
                ...$parametros,
                'page' => $pagina,
            ]));

            $resposta->assertOk()
                ->assertSeeHtml('data-total-resultados="6"');

            $paginador = $resposta->viewData('seccoesSimplificadas');

            self::assertSame(6, $paginador->total());
            self::assertSame($quantidade, $paginador->count());

            foreach ($paginador->items() as $seccao) {
                $identificadores[] = $seccao->id;
            }
        }

        self::assertCount(6, array_unique($identificadores));
    }

    public function test_interface_recebe_o_estado_efetivamente_aplicado(): void
    {
        $this->criarPublicacoesMusicais();

        foreach ([
            ['parcial', 'parcial'],
            [' PARCIAL ', 'parcial'],
            ['por_ouvir', 'por_ouvir'],
            ['ouvidas', 'ouvidas'],
            ['todas', null],
            ['desconhecido', null],
            [['parcial'], null],
        ] as [$valor, $esperado]) {
            $resposta = $this->get(route('inicio', [
                'filtro_estado_audicao' => $valor,
            ]));

            $resposta->assertOk();

            self::assertSame(
                $esperado,
                $resposta->viewData('estadoAudicaoAplicado'),
            );

            $resposta->assertSeeHtml(
                'data-estado-audicao-aplicado="'.($esperado ?? '').'"',
            );
        }

        $resposta = $this->get(route('inicio'));

        $resposta->assertOk();

        self::assertNull(
            $resposta->viewData('estadoAudicaoAplicado'),
        );
    }

    public function test_vista_simplificada_exclui_publicacoes_eliminadas_com_filtro_individual(): void
    {
        $eliminadas = $this->criarPublicacoesMusicais();

        $ativa = $this->criarPublicacao('2026-08-27');

        $seccaoAtiva = $this->criarSeccao($ativa, 'musica', 1);

        foreach ($eliminadas as $publicacao) {
            // Simula dados históricos sem eliminar as secções associadas.
            DB::table('metal_thursdays')
                ->where('id', $publicacao->id)
                ->update(['deleted_at' => now()]);

            self::assertSame(
                2,
                $publicacao->seccoes()->count(),
            );
        }

        foreach ([null, 'sim', 'nao'] as $estado) {
            $parametros = ['vista' => 'simplificada'];

            if ($estado !== null) {
                $parametros['filtro_audicao'] = $estado;
            }

            $resposta = $this->get(route('inicio', $parametros));

            $resposta->assertOk();

            $esperados = $estado === 'sim'
                ? []
                : [$seccaoAtiva->id];

            $paginador = $resposta->viewData('seccoesSimplificadas');

            self::assertSame(
                count($esperados),
                $paginador->total(),
            );

            self::assertSame(
                $esperados,
                $paginador->getCollection()->pluck('id')->all(),
            );
        }
    }

    public function test_filtra_os_estados_na_vista_completa(): void
    {
        [$porOuvir, $parcial, $ouvida] = $this->criarPublicacoesMusicais();

        $this->afirmarResultados('por_ouvir', [$porOuvir->id]);
        $this->afirmarResultados('parcial', [$parcial->id]);
        $this->afirmarResultados('ouvidas', [$ouvida->id]);
        $this->afirmarResultados('todas', [
            $porOuvir->id,
            $parcial->id,
            $ouvida->id,
        ]);
    }

    public function test_vista_simplificada_ignora_todos_os_estados_da_publicacao(): void
    {
        $this->criarPublicacoesMusicais();

        foreach (['todas', 'por_ouvir', 'parcial', 'ouvidas', ['parcial']] as $estado) {
            $resposta = $this->get(route('inicio', [
                'vista' => 'simplificada',
                'filtro_estado_audicao' => $estado,
            ]));

            $resposta->assertOk();

            self::assertSame(6, $resposta->viewData('seccoesSimplificadas')->total());
            self::assertNull($resposta->viewData('estadoAudicaoAplicado'));
        }
    }

    public function test_publicacoes_textuais_utilizam_a_audicao_global(): void
    {
        $porOuvir = $this->criarPublicacao('2026-08-06');
        $ouvida = $this->criarPublicacao('2026-08-13');

        $texto = $this->criarSeccao($porOuvir, 'texto', 1);
        $this->criarSeccao($ouvida, 'texto', 1);

        $this->marcarAudicao($texto);
        $this->marcarAudicao($ouvida);

        $this->afirmarResultados('por_ouvir', [$porOuvir->id]);
        $this->afirmarResultados('parcial', []);
        $this->afirmarResultados('ouvidas', [$ouvida->id]);
    }

    public function test_ignora_estados_invalidos_e_o_filtro_antigo_na_vista_completa(): void
    {
        $this->criarPublicacoesMusicais();

        foreach (['desconhecido', 'sim', ['parcial'], "parcial' OR 1=1"] as $valor) {
            $resposta = $this->get(route('inicio', [
                'filtro_estado_audicao' => $valor,
            ]));

            $resposta->assertOk();

            self::assertSame(3, $resposta->viewData('registosMetalThursday')->total());
        }

        foreach (['sim', 'nao'] as $valor) {
            $resposta = $this->get(route('inicio', ['filtro_audicao' => $valor]));

            $resposta->assertOk();

            self::assertSame(3, $resposta->viewData('registosMetalThursday')->total());
        }
    }

    /**
     * @return array{MetalThursday, MetalThursday, MetalThursday}
     */
    private function criarPublicacoesMusicais(): array
    {
        $porOuvir = $this->criarPublicacao('2026-08-06');
        $parcial = $this->criarPublicacao('2026-08-13');
        $ouvida = $this->criarPublicacao('2026-08-20');

        $outro = Utilizador::factory()->create();

        foreach ([$porOuvir, $parcial, $ouvida] as $publicacao) {
            $musica = $this->criarSeccao($publicacao, 'musica', 1);
            $lancamento = $this->criarSeccao($publicacao, 'lancamento', 2);

            if ($publicacao->is($porOuvir)) {
                $musica->audicoes()->create([
                    'utilizador_id' => $outro->id,
                ]);

                continue;
            }

            $this->marcarAudicao($musica);

            if ($publicacao->is($ouvida)) {
                $this->marcarAudicao($lancamento);
                $this->marcarAudicao($publicacao);

                $this->criarSeccao($publicacao, 'musica', 3)
                    ->deleteOrFail();
            }
        }

        return [$porOuvir, $parcial, $ouvida];
    }

    private function criarPublicacao(string $data): MetalThursday
    {
        return MetalThursday::factory()
            ->comData(CarbonImmutable::parse($data))
            ->comEdicao($this->edicao)
            ->comAutor($this->utilizador)
            ->create();
    }

    private function criarSeccao(
        MetalThursday $publicacao,
        string $identificador,
        int $ordem,
    ): SeccaoMetalThursday {
        $tipo = TipoSeccao::query()
            ->where('identificador', $identificador)
            ->firstOrFail();

        $factory = SeccaoMetalThursday::factory();

        if ($tipo->exige_detalhes) {
            $factory = $factory->comDetalhes();
        }

        return $factory
            ->paraMetalThursday($publicacao)
            ->doTipo($tipo)
            ->naOrdem($ordem)
            ->create();
    }

    private function marcarAudicao(
        MetalThursday|SeccaoMetalThursday $audivel,
    ): void {
        $audivel->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);
    }

    /**
     * @param  list<int>  $identificadores
     */
    private function afirmarResultados(
        string $estado,
        array $identificadores,
    ): void {
        $resposta = $this->get(route('inicio', [
            'filtro_estado_audicao' => $estado,
        ]));

        $resposta->assertOk();

        $paginador = $resposta->viewData('registosMetalThursday');

        self::assertSame(count($identificadores), $paginador->total());

        self::assertEqualsCanonicalizing(
            $identificadores,
            $paginador->getCollection()->pluck('id')->all(),
        );
    }
}
