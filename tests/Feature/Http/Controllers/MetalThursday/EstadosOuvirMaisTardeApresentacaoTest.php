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
use Illuminate\Pagination\LengthAwarePaginator;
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

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $this->publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();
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

    public function test_vista_completa_respeita_paginacao_e_limite_de_consultas(): void
    {
        $publicacoes = [$this->publicacao->id];
        $estados = $this->obterEstadosEsperados();

        foreach ([
            '2026-01-15',
            '2026-01-22',
            '2026-01-29',
            '2026-02-05',
            '2026-02-12',
        ] as $data) {
            $publicacao = MetalThursday::factory()
                ->comEdicao($this->publicacao->edicao)
                ->comData(CarbonImmutable::parse($data))
                ->create();

            $seccao = SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($this->seccaoMusica->tipoSeccao)
                ->paraMetalThursday($publicacao)
                ->create([
                    'musica_id' => $this->musica->id,
                    'titulo' => $this->musica->titulo,
                ]);

            $publicacoes[] = $publicacao->id;

            $estados['metal-thursday'][$publicacao->id] = [
                'tipo_conteudo' => 'metal_thursday',
                'identificador_conteudo' => $publicacao->id,
                'guardado_para_ouvir_mais_tarde' => false,
            ];

            $estados['seccao-metal-thursday'][$seccao->id] = [
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => $this->musica->id,
                'guardado_para_ouvir_mais_tarde' => true,
            ];
        }

        $apresentadas = [];
        $seccoesApresentadas = [];

        foreach ([1 => 5, 2 => 1, 3 => 0] as $pagina => $quantidade) {
            $this->validarConsultasGuardados(
                $quantidade === 0 ? 0 : 3,
                function () use (
                    $pagina,
                    $quantidade,
                    $estados,
                    &$apresentadas,
                    &$seccoesApresentadas,
                ): void {
                    $resposta = $this->get(route('inicio', [
                        'vista' => 'completa',
                        'por_pagina' => 5,
                        'page' => $pagina,
                    ]))->assertOk();

                    /** @var LengthAwarePaginator<int, MetalThursday> $paginador */
                    $paginador = $resposta->viewData(
                        'registosMetalThursday',
                    );

                    self::assertCount($quantidade, $paginador);
                    self::assertSame(6, $paginador->total());

                    $idsPublicacoes = [];
                    $idsSeccoes = [];

                    foreach ($paginador as $publicacao) {
                        $idsPublicacoes[] = $publicacao->id;

                        foreach ($publicacao->seccoes as $seccao) {
                            $idsSeccoes[] = $seccao->id;
                        }
                    }

                    $esperados = [
                        'metal-thursday' => array_intersect_key(
                            $estados['metal-thursday'],
                            array_flip($idsPublicacoes),
                        ),
                        'seccao-metal-thursday' => array_intersect_key(
                            $estados['seccao-metal-thursday'],
                            array_flip($idsSeccoes),
                        ),
                    ];

                    $resposta->assertViewHas(
                        'estadosOuvirMaisTarde',
                        static function (array $dados) use ($esperados): bool {
                            self::assertEquals($esperados, $dados);

                            return true;
                        },
                    );

                    $apresentadas = [
                        ...$apresentadas,
                        ...$idsPublicacoes,
                    ];

                    $seccoesApresentadas = [
                        ...$seccoesApresentadas,
                        ...array_keys($esperados['seccao-metal-thursday']),
                    ];
                },
            );
        }

        self::assertEqualsCanonicalizing(
            $publicacoes,
            $apresentadas,
        );

        self::assertEqualsCanonicalizing(
            array_keys($estados['seccao-metal-thursday']),
            $seccoesApresentadas,
        );
    }

    public function test_vista_simplificada_respeita_paginacao_e_limite_de_consultas(): void
    {
        $estados = $this->obterEstadosEsperados();

        foreach (range(4, 9) as $ordem) {
            $seccao = SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($this->seccaoMusica->tipoSeccao)
                ->paraMetalThursday($this->publicacao)
                ->naOrdem($ordem)
                ->create([
                    'musica_id' => $this->musica->id,
                    'titulo' => $this->musica->titulo,
                ]);

            $estados['seccao-metal-thursday'][$seccao->id] = [
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => $this->musica->id,
                'guardado_para_ouvir_mais_tarde' => true,
            ];
        }

        $apresentadas = [];

        foreach ([1 => 5, 2 => 3, 3 => 0] as $pagina => $quantidade) {
            $this->validarConsultasGuardados(
                $quantidade === 0 ? 0 : 2,
                function () use (
                    $pagina,
                    $quantidade,
                    $estados,
                    &$apresentadas,
                ): void {
                    $resposta = $this->get(route('inicio', [
                        'vista' => 'simplificada',
                        'por_pagina' => 5,
                        'page' => $pagina,
                    ]))->assertOk();

                    /** @var LengthAwarePaginator<int, SeccaoMetalThursday> $paginador */
                    $paginador = $resposta->viewData(
                        'seccoesSimplificadas',
                    );

                    self::assertCount($quantidade, $paginador);
                    self::assertSame(8, $paginador->total());

                    $ids = [];

                    foreach ($paginador as $seccao) {
                        $ids[] = $seccao->id;
                    }

                    $esperados = [
                        'metal-thursday' => [],
                        'seccao-metal-thursday' => array_intersect_key(
                            $estados['seccao-metal-thursday'],
                            array_flip($ids),
                        ),
                    ];

                    $resposta->assertViewHas(
                        'estadosOuvirMaisTarde',
                        static function (array $dados) use ($esperados): bool {
                            self::assertEquals($esperados, $dados);

                            return true;
                        },
                    );

                    $apresentadas = [
                        ...$apresentadas,
                        ...$ids,
                    ];
                },
            );
        }

        self::assertEqualsCanonicalizing(
            array_keys($estados['seccao-metal-thursday']),
            $apresentadas,
        );
    }

    public function test_detalhes_mantem_limite_de_consultas_com_varias_seccoes(): void
    {
        $esperados = $this->obterEstadosEsperados();

        foreach (range(4, 13) as $ordem) {
            $seccao = SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($this->seccaoMusica->tipoSeccao)
                ->paraMetalThursday($this->publicacao)
                ->naOrdem($ordem)
                ->create([
                    'musica_id' => $this->musica->id,
                    'titulo' => $this->musica->titulo,
                ]);

            $esperados['seccao-metal-thursday'][$seccao->id] = [
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => $this->musica->id,
                'guardado_para_ouvir_mais_tarde' => true,
            ];
        }

        $this->validarConsultasGuardados(
            3,
            function () use ($esperados): void {
                $this->get(
                    route('metal-thursday.detalhes', $this->publicacao),
                )
                    ->assertOk()
                    ->assertViewHas(
                        'estadosOuvirMaisTarde',
                        static function (array $dados) use ($esperados): bool {
                            self::assertEquals($esperados, $dados);

                            return true;
                        },
                    );
            },
        );
    }

    /**
     * @param  callable(): void  $operacao
     */
    private function validarConsultasGuardados(
        int $quantidadeEsperada,
        callable $operacao,
    ): void {
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $operacao();

            $consultas = array_filter(
                DB::getQueryLog(),
                static fn (array $consulta): bool => str_contains(
                    strtolower($consulta['query']),
                    'conteudos_ouvir_mais_tarde',
                ),
            );

            self::assertCount(
                $quantidadeEsperada,
                $consultas,
                'Numero inesperado de consultas aos guardados.',
            );
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_botoes_apresentam_estados_corretos_nas_tres_vistas(): void
    {
        $esperados = $this->obterEstadosEsperados();

        $this->validarBotoesGuardados(
            route('inicio', ['vista' => 'completa']),
            $esperados,
            false,
        );

        $this->validarBotoesGuardados(
            route('metal-thursday.detalhes', $this->publicacao),
            $esperados,
            false,
        );

        $esperados['metal-thursday'] = [];

        $this->validarBotoesGuardados(
            route('inicio', ['vista' => 'simplificada']),
            $esperados,
            true,
        );
    }

    public function test_botoes_excluem_conteudos_sem_identidade_ou_indisponiveis(): void
    {
        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($this->seccaoMusica->tipoSeccao)
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(4)
            ->create([
                'musica_id' => null,
                'titulo' => 'Musica sem identidade',
            ]);

        $this->musica->delete();

        $esperados = $this->obterEstadosEsperados();

        unset(
            $esperados['seccao-metal-thursday'][$this->seccaoMusica->id],
        );

        $this->validarBotoesGuardados(
            route('inicio', ['vista' => 'completa']),
            $esperados,
            false,
        );

        $this->validarBotoesGuardados(
            route('metal-thursday.detalhes', $this->publicacao),
            $esperados,
            false,
        );

        $esperados['metal-thursday'] = [];

        $this->validarBotoesGuardados(
            route('inicio', ['vista' => 'simplificada']),
            $esperados,
            true,
        );
    }

    /**
     * @param  array<string, array<int, array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: bool
     * }>>  $esperados
     */
    private function validarBotoesGuardados(
        string $endereco,
        array $esperados,
        bool $compacto,
    ): void {
        $resposta = $this->get($endereco)->assertOk();

        $documento = new \DOMDocument;

        self::assertTrue(
            $documento->loadHTML(
                $resposta->getContent(),
                LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
            ),
        );

        $xpath = new \DOMXPath($documento);

        $botoes = $xpath->query(
            '//button[@data-botao-ouvir-mais-tarde]',
        );

        self::assertNotFalse($botoes);

        self::assertCount(
            array_sum(array_map('count', $esperados)),
            $botoes,
        );

        $encontrados = [
            'metal-thursday' => [],
            'seccao-metal-thursday' => [],
        ];

        foreach ($botoes as $botao) {
            self::assertInstanceOf(\DOMElement::class, $botao);

            $tipo = $botao->getAttribute('data-tipo-origem');
            $id = (int) $botao->getAttribute('data-identificador-origem');

            self::assertArrayHasKey($tipo, $esperados);
            self::assertArrayHasKey($id, $esperados[$tipo]);
            self::assertArrayNotHasKey($id, $encontrados[$tipo]);

            $estado = $esperados[$tipo][$id];

            $encontrados[$tipo][$id] = $estado;

            $guardado = $estado['guardado_para_ouvir_mais_tarde'];
            $valor = $guardado ? 'true' : 'false';

            self::assertSame(
                $estado['tipo_conteudo'],
                $botao->getAttribute('data-tipo-conteudo'),
            );

            self::assertSame(
                (string) $estado['identificador_conteudo'],
                $botao->getAttribute('data-identificador-conteudo'),
            );

            self::assertSame(
                $valor,
                $botao->getAttribute('data-estado-ouvir-mais-tarde'),
            );

            self::assertSame(
                $valor,
                $botao->getAttribute('aria-pressed'),
            );

            self::assertSame(
                route('ouvir-mais-tarde.definir-estado', [
                    'tipoOrigem' => $tipo,
                    'identificadorOrigem' => $id,
                ]),
                $botao->getAttribute('data-endereco-ouvir-mais-tarde'),
            );

            self::assertStringContainsString(
                $guardado ? 'btn-primary' : 'btn-secondary',
                $botao->getAttribute('class'),
            );

            self::assertTrue($botao->hasAttribute('disabled'));

            self::assertNotSame(
                '',
                $botao->getAttribute('aria-label'),
            );

            $textos = $xpath->query(
                './/*[@data-texto-ouvir-mais-tarde]',
                $botao,
            );

            self::assertNotFalse($textos);
            self::assertCount($compacto ? 0 : 1, $textos);
        }

        self::assertEquals($esperados, $encontrados);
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
                ->assertDontSee('data-botao-ouvir-mais-tarde', false)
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
