<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use App\Servicos\Interacoes\ServicoSincronizacaoAudicoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class RemocaoGuardadosAposAudicaoTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    private Utilizador $utilizador;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $seccaoMusica;

    private SeccaoMetalThursday $seccaoLancamento;

    private SeccaoMetalThursday $seccaoTexto;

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

        $this->utilizador = Utilizador::factory()->create();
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

        $this->seccaoTexto = SeccaoMetalThursday::factory()
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(3)
            ->create();

        $this->travelTo($this->publicacao->data->addDay());

        $this->actingAs($this->utilizador, 'sessao');
    }

    public function test_audicao_global_remove_publicacao_e_conteudos(): void
    {
        $this->guardarTodos();

        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 3);
    }

    public function test_audicoes_individuais_removem_conteudos_e_concluem_publicacao(): void
    {
        $this->guardarTodos();

        $this->alternar($this->seccaoMusica, true);

        $this->assertDatabaseMissing(self::TABELA, [
            'utilizador_id' => $this->utilizador->id,
            'musica_id' => $this->musica->id,
        ]);

        $this->assertDatabaseCount(self::TABELA, 2);
        $this->assertDatabaseCount('audicoes', 1);

        $this->alternar($this->seccaoLancamento, true);

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 3);
    }

    public function test_audicao_global_preserva_seccao_ouvida_e_guardada_novamente(): void
    {
        $this->guardarTodos();

        $this->alternar($this->seccaoMusica, true);

        $this->guardar($this->seccaoMusica);

        $antes = DB::table(self::TABELA)
            ->where('musica_id', $this->musica->id)
            ->sole();

        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount(self::TABELA, 1);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->sole(),
        );
    }

    public function test_pedidos_repetidos_preservam_conteudos_guardados_novamente(): void
    {
        $this->alternar($this->publicacao, true);

        $this->guardarTodos();

        $antes = DB::table(self::TABELA)
            ->orderBy('id')
            ->get()
            ->all();

        $this->alternar($this->publicacao, true);
        $this->alternar($this->seccaoMusica, true);
        $this->alternar($this->seccaoLancamento, true);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->orderBy('id')->get()->all(),
        );
    }

    public function test_desmarcacao_nao_recria_guardados(): void
    {
        $this->guardarTodos();

        $this->alternar($this->publicacao, true);
        $this->alternar($this->publicacao, false);

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 0);
    }

    public function test_preferencia_desativada_preserva_guardados(): void
    {
        $this->guardarTodos();

        $this->utilizador->remover_guardados_ao_ouvir = false;
        $this->utilizador->saveOrFail();

        $antes = DB::table(self::TABELA)
            ->orderBy('id')
            ->get()
            ->all();

        $this->alternar($this->publicacao, true);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->orderBy('id')->get()->all(),
        );

        $this->assertDatabaseCount('audicoes', 3);
    }

    public function test_reativar_preferencia_nao_remove_guardados_retroativamente(): void
    {
        $this->guardarTodos();

        $this->utilizador->remover_guardados_ao_ouvir = false;
        $this->utilizador->saveOrFail();

        $this->alternar($this->publicacao, true);

        $this->utilizador->remover_guardados_ao_ouvir = true;
        $this->utilizador->saveOrFail();

        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount(self::TABELA, 3);

        $this->alternar($this->publicacao, false);

        $this->assertDatabaseCount(self::TABELA, 3);

        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    public function test_audicao_textual_rejeitada_preserva_guardados(): void
    {
        $this->guardarTodos();

        $this->postJson(
            route('audicoes.alternar', [
                'tipoAudivel' => TipoEntidadeInteracao::SeccaoMetalThursday->value,
                'identificadorAudivel' => $this->seccaoTexto->id,
            ]),
            ['estado_desejado' => true],
        )->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 3);
        $this->assertDatabaseCount('audicoes', 0);
    }

    public function test_publicacao_sem_seccoes_musicais_remove_guardado_global(): void
    {
        $this->seccaoMusica->deleteOrFail();
        $this->seccaoLancamento->deleteOrFail();

        $this->guardar($this->publicacao);

        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 1);
    }

    public function test_audicao_preserva_guardados_de_outro_utilizador(): void
    {
        $outro = Utilizador::factory()->create();

        $this->guardarTodos();
        $this->guardarTodos($outro);

        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount(self::TABELA, 3);

        self::assertSame(
            3,
            $outro->conteudosOuvirMaisTarde()->count(),
        );

        self::assertSame(
            0,
            $this->utilizador->conteudosOuvirMaisTarde()->count(),
        );
    }

    public function test_falha_na_remocao_reverte_audicoes_e_guardados(): void
    {
        $this->guardarTodos();

        $antes = DB::table(self::TABELA)
            ->orderBy('id')
            ->get()
            ->all();

        $falhaAtiva = true;
        $tentativasRemocao = 0;

        DB::connection()->beforeExecuting(
            static function (string $sql) use (
                &$falhaAtiva,
                &$tentativasRemocao,
            ): void {
                $sql = strtolower($sql);

                if (
                    ! $falhaAtiva
                    || ! str_contains($sql, 'delete from')
                    || ! str_contains($sql, 'conteudos_ouvir_mais_tarde')
                ) {
                    return;
                }

                $tentativasRemocao++;

                if (str_contains($sql, 'musica_id')) {
                    $falhaAtiva = false;

                    throw new RuntimeException(
                        'Falha simulada na remocao da musica.',
                    );
                }
            },
        );

        $this->withoutExceptionHandling();

        try {
            $this->alternar($this->publicacao, true);

            self::fail('A operacao deveria ter falhado.');
        } catch (RuntimeException $erro) {
            self::assertSame(
                'Falha simulada na remocao da musica.',
                $erro->getMessage(),
            );
        }

        self::assertFalse($falhaAtiva);
        self::assertSame(3, $tentativasRemocao);

        $this->assertDatabaseCount('audicoes', 0);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)
                ->orderBy('id')
                ->get()
                ->all(),
        );

        // Confirma que um novo pedido pode concluir normalmente.
        $this->alternar($this->publicacao, true);

        $this->assertDatabaseCount('audicoes', 3);
        $this->assertDatabaseCount(self::TABELA, 0);
    }

    public function test_regularizacao_historica_preserva_guardados(): void
    {
        $this->guardarTodos();

        foreach ([
            $this->seccaoMusica,
            $this->seccaoLancamento,
        ] as $seccao) {
            $seccao->audicoes()->create([
                'utilizador_id' => $this->utilizador->id,
            ]);
        }

        $antes = DB::table(self::TABELA)
            ->orderBy('id')
            ->get()
            ->all();

        $resultado = DB::transaction(function (): array {
            $publicacao = MetalThursday::query()
                ->whereKey($this->publicacao->id)
                ->lockForUpdate()
                ->firstOrFail();

            return app(ServicoSincronizacaoAudicoes::class)
                ->regularizarHistorico($publicacao, true);
        });

        self::assertSame(
            ['globais' => 1, 'individuais' => 0],
            $resultado,
        );

        $this->assertDatabaseCount('audicoes', 3);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)
                ->orderBy('id')
                ->get()
                ->all(),
        );
    }

    public function test_recalculo_apos_edicao_preserva_guardados(): void
    {
        $this->guardarTodos();

        $this->seccaoMusica->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $antes = DB::table(self::TABELA)
            ->orderBy('id')
            ->get()
            ->all();

        DB::transaction(function (): void {
            $publicacao = MetalThursday::query()
                ->whereKey($this->publicacao->id)
                ->lockForUpdate()
                ->firstOrFail();

            $servico = app(ServicoSincronizacaoAudicoes::class);

            $seccoesAnteriores = $servico
                ->obterSeccoesMusicais($publicacao);

            self::assertCount(2, $seccoesAnteriores);

            $this->seccaoLancamento->deleteOrFail();

            $servico->recalcularAposEdicao(
                $publicacao,
                $seccoesAnteriores,
            );
        });

        $this->assertDatabaseCount('audicoes', 2);

        $this->assertDatabaseHas('audicoes', [
            'utilizador_id' => $this->utilizador->id,
            'tipo_audivel' => $this->publicacao->getMorphClass(),
            'audivel_id' => $this->publicacao->id,
        ]);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)
                ->orderBy('id')
                ->get()
                ->all(),
        );
    }

    public function test_resposta_global_comunica_estados_confirmados_dos_guardados(): void
    {
        $this->guardarTodos();

        $this->alternar(
            $this->publicacao,
            true,
            [
                $this->estadoNaoGuardado('metal_thursday', $this->publicacao->id),
                $this->estadoNaoGuardado('lancamento', $this->lancamento->id),
                $this->estadoNaoGuardado('musica', $this->musica->id),
            ],
        );

        $this->assertDatabaseCount(self::TABELA, 0);

        $this->alternar($this->publicacao, false, []);
    }

    public function test_resposta_individual_confirma_estado_mesmo_sem_guardado_previo(): void
    {
        $this->alternar(
            $this->seccaoMusica,
            true,
            [
                $this->estadoNaoGuardado('musica', $this->musica->id),
            ],
        );

        $this->alternar(
            $this->seccaoLancamento,
            true,
            [
                $this->estadoNaoGuardado('metal_thursday', $this->publicacao->id),
                $this->estadoNaoGuardado('lancamento', $this->lancamento->id),
            ],
        );

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 3);
    }

    public function test_resposta_preserva_conteudos_ouvidos_e_guardados_novamente(): void
    {
        $this->guardarTodos();

        $this->alternar(
            $this->seccaoMusica,
            true,
            [
                $this->estadoNaoGuardado('musica', $this->musica->id),
            ],
        );

        $this->guardar($this->seccaoMusica);

        $this->alternar(
            $this->publicacao,
            true,
            [
                $this->estadoNaoGuardado('metal_thursday', $this->publicacao->id),
                $this->estadoNaoGuardado('lancamento', $this->lancamento->id),
            ],
        );

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $this->utilizador->id,
            'musica_id' => $this->musica->id,
        ]);

        $this->alternar($this->publicacao, true, []);
        $this->alternar($this->seccaoMusica, true, []);

        $this->assertDatabaseCount(self::TABELA, 1);
    }

    public function test_resposta_sem_remocao_automatica_nao_comunica_alteracoes(): void
    {
        $this->guardarTodos();

        $this->utilizador->remover_guardados_ao_ouvir = false;
        $this->utilizador->saveOrFail();

        $this->alternar($this->publicacao, true, []);
        $this->alternar($this->publicacao, false, []);

        $this->assertDatabaseCount(self::TABELA, 3);
    }

    public function test_resposta_nao_repete_identidades_musicais_partilhadas(): void
    {
        SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($this->seccaoMusica->tipoSeccao)
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(4)
            ->create([
                'musica_id' => $this->musica->id,
                'titulo' => $this->musica->titulo,
            ]);

        $this->guardarTodos();

        $this->alternar(
            $this->publicacao,
            true,
            [
                $this->estadoNaoGuardado('metal_thursday', $this->publicacao->id),
                $this->estadoNaoGuardado('lancamento', $this->lancamento->id),
                $this->estadoNaoGuardado('musica', $this->musica->id),
            ],
        );

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 4);
    }

    /**
     * @return array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: false
     * }
     */
    private function estadoNaoGuardado(
        string $tipo,
        int $identificador,
    ): array {
        return [
            'tipo_conteudo' => $tipo,
            'identificador_conteudo' => $identificador,
            'guardado_para_ouvir_mais_tarde' => false,
        ];
    }

    private function guardarTodos(?Utilizador $utilizador = null): void
    {
        $this->guardar($this->publicacao, $utilizador);
        $this->guardar($this->seccaoMusica, $utilizador);
        $this->guardar($this->seccaoLancamento, $utilizador);
    }

    private function guardar(
        MetalThursday|SeccaoMetalThursday $origem,
        ?Utilizador $utilizador = null,
    ): void {
        $utilizador ??= $this->utilizador;

        $tipo = match (true) {
            $origem instanceof MetalThursday => 'metal_thursday',
            $origem->musica_id !== null => 'musica',
            default => 'lancamento',
        };

        $identificador = match ($tipo) {
            'metal_thursday' => $this->publicacao->id,
            'musica' => $this->musica->id,
            'lancamento' => $this->lancamento->id,
        };

        self::assertTrue(
            app(ServicoOuvirMaisTarde::class)->definirEstado(
                $origem,
                $utilizador->id,
                true,
                $tipo,
                $identificador,
            ),
        );
    }

    /**
     * @param  list<array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: false
     * }>|null  $guardadosEsperados
     */
    private function alternar(
        MetalThursday|SeccaoMetalThursday $audivel,
        bool $estado,
        ?array $guardadosEsperados = null,
    ): void {
        $tipo = $audivel instanceof MetalThursday
            ? TipoEntidadeInteracao::MetalThursday->value
            : TipoEntidadeInteracao::SeccaoMetalThursday->value;

        $resposta = $this->postJson(
            route('audicoes.alternar', [
                'tipoAudivel' => $tipo,
                'identificadorAudivel' => $audivel->id,
            ]),
            ['estado_desejado' => $estado],
        )
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', $estado)
            ->assertJsonStructure([
                'guardados_sincronizados',
            ]);

        self::assertStringContainsString(
            'no-store',
            (string) $resposta->headers->get('Cache-Control'),
        );

        if ($guardadosEsperados !== null) {
            $resposta->assertJsonPath(
                'guardados_sincronizados',
                $guardadosEsperados,
            );
        }
    }
}
