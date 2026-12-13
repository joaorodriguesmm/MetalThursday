<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Servicos\Interacoes\ServicoSincronizacaoAudicoes;
use App\Servicos\MetalThursday\ServicoPersistenciaMetalThursday;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class ServicoSincronizacaoAudicoesTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $musica;

    private SeccaoMetalThursday $lancamento;

    private SeccaoMetalThursday $texto;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->seed(TipoSeccaoSeeder::class);

        $this->utilizador = Utilizador::factory()->create();
        $this->publicacao = MetalThursday::factory()->create();

        $this->musica = $this->criarSeccao('musica', 1);
        $this->lancamento = $this->criarSeccao('lancamento', 2);
        $this->texto = $this->criarSeccao('texto', 3);
    }

    public function test_audicao_global_marca_todas_as_seccoes_musicais(): void
    {
        self::assertTrue($this->alternar($this->publicacao, true));

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->musica, true);
        $this->afirmarEstado($this->lancamento, true);
        $this->afirmarEstado($this->texto, false);

        $this->assertDatabaseCount('audicoes', 3);

        Notification::assertNothingSent();
    }

    public function test_desmarcacao_global_preserva_audicoes_alheias_e_historicas(): void
    {
        $outro = Utilizador::factory()->create();

        $this->musica->audicoes()->create([
            'utilizador_id' => $outro->id,
        ]);

        $eliminada = $this->criarSeccao('musica', 4);

        $historica = $eliminada->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $eliminada->deleteOrFail();

        $this->alternar($this->publicacao, true);

        self::assertFalse($this->alternar($this->publicacao, false));

        $this->afirmarEstado($this->publicacao, false);
        $this->afirmarEstado($this->musica, false);
        $this->afirmarEstado($this->lancamento, false);

        $this->assertDatabaseHas('audicoes', [
            'id' => $historica->id,
        ]);

        $this->assertDatabaseHas('audicoes', [
            'utilizador_id' => $outro->id,
            'tipo_audivel' => $this->musica->getMorphClass(),
            'audivel_id' => $this->musica->id,
        ]);

        $this->assertDatabaseCount('audicoes', 2);
    }

    public function test_ultima_seccao_conclui_publicacao_e_desmarcacao_reabre_progresso(): void
    {
        $this->alternar($this->musica, true);

        $this->afirmarEstado($this->publicacao, false);

        $this->alternar($this->lancamento, true);

        $this->afirmarEstado($this->publicacao, true);

        $this->alternar($this->musica, false);

        $this->afirmarEstado($this->publicacao, false);
        $this->afirmarEstado($this->musica, false);
        $this->afirmarEstado($this->lancamento, true);
    }

    public function test_pedidos_repetidos_preservam_registos_e_datas(): void
    {
        $this->alternar($this->musica, true);

        $antes = $this->musica->audicoes()->firstOrFail()->getAttributes();

        $this->alternar($this->publicacao, true);

        $registos = DB::table('audicoes')->orderBy('id')->get()->toArray();

        $this->alternar($this->publicacao, true);

        self::assertEquals(
            $registos,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        self::assertSame(
            $antes,
            $this->musica->audicoes()->firstOrFail()->getAttributes(),
        );

        $this->alternar($this->publicacao, false);
        $this->alternar($this->publicacao, false);

        $this->assertDatabaseCount('audicoes', 0);
    }

    public function test_publicacao_sem_seccoes_musicais_mantem_marcacao_manual(): void
    {
        $this->musica->deleteOrFail();
        $this->lancamento->deleteOrFail();

        self::assertTrue($this->alternar($this->publicacao, null));

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->texto, false);

        self::assertFalse($this->alternar($this->publicacao, null));

        $this->assertDatabaseCount('audicoes', 0);
    }

    public function test_audicao_textual_historica_nao_afeta_progresso_musical(): void
    {
        $this->texto->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $this->afirmarEstado($this->publicacao, false);
        $this->afirmarEstado($this->musica, false);
        $this->afirmarEstado($this->lancamento, false);

        $this->alternar($this->publicacao, true);
        $this->alternar($this->publicacao, false);

        $this->afirmarEstado($this->texto, true);

        $this->assertDatabaseCount('audicoes', 1);
    }

    public function test_rejeita_audicoes_textuais_diretamente_no_servico(): void
    {
        foreach ([true, false, null] as $estado) {
            try {
                $this->alternar($this->texto, $estado);

                self::fail('A secção textual não devia suportar audições.');
            } catch (NotFoundHttpException $excecao) {
                self::assertSame(404, $excecao->getStatusCode());
            }

            $this->assertDatabaseCount('audicoes', 0);
        }

        Notification::assertNothingSent();
    }

    public function test_rejeita_sincronizacao_textual_apos_avaliacao(): void
    {
        try {
            DB::transaction(function (): void {
                $publicacao = MetalThursday::query()
                    ->lockForUpdate()
                    ->findOrFail($this->publicacao->id);

                $seccao = SeccaoMetalThursday::query()
                    ->lockForUpdate()
                    ->findOrFail($this->texto->id);

                app(ServicoSincronizacaoAudicoes::class)
                    ->marcarAposAvaliacao(
                        $publicacao,
                        $seccao,
                        $this->utilizador->id,
                    );
            });

            self::fail('A secção textual não devia suportar avaliações.');
        } catch (NotFoundHttpException $excecao) {
            self::assertSame(404, $excecao->getStatusCode());
        }

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount('avaliacoes', 0);

        Notification::assertNothingSent();
    }

    public function test_rejeita_alteracoes_a_audicao_textual_historica(): void
    {
        $historica = $this->texto->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        foreach ([true, false, null] as $estado) {
            try {
                $this->alternar($this->texto, $estado);

                self::fail('A audição textual não devia ser alterada.');
            } catch (NotFoundHttpException $excecao) {
                self::assertSame(404, $excecao->getStatusCode());
            }

            $this->assertDatabaseCount('audicoes', 1);

            $this->assertDatabaseHas('audicoes', [
                'id' => $historica->id,
                'utilizador_id' => $this->utilizador->id,
                'tipo_audivel' => $this->texto->getMorphClass(),
                'audivel_id' => $this->texto->id,
            ]);
        }

        Notification::assertNothingSent();
    }

    public function test_reverte_todas_as_audicoes_quando_transacao_falha(): void
    {
        try {
            DB::transaction(function (): void {
                $this->alternar($this->publicacao, true);

                $this->assertDatabaseCount('audicoes', 3);

                throw new RuntimeException('Falha simulada.');
            });

            self::fail('A transação devia ter falhado.');
        } catch (RuntimeException $excecao) {
            self::assertSame('Falha simulada.', $excecao->getMessage());
        }

        $this->assertDatabaseCount('audicoes', 0);
    }

    public function test_rejeita_entidade_de_outra_publicacao(): void
    {
        $outra = MetalThursday::factory()->create();

        $this->expectException(LogicException::class);

        $this->alternar($outra, true);
    }

    public function test_regularizacao_simula_e_completa_audicoes_sem_perder_historico(): void
    {
        $completo = Utilizador::factory()->create();
        $parcial = Utilizador::factory()->create();

        foreach ([$this->publicacao, $this->musica] as $audivel) {
            $audivel->audicoes()->create([
                'utilizador_id' => $this->utilizador->id,
            ]);
        }

        foreach ([$this->musica, $this->lancamento] as $audivel) {
            $audivel->audicoes()->create([
                'utilizador_id' => $completo->id,
            ]);
        }

        $this->musica->audicoes()->create([
            'utilizador_id' => $parcial->id,
        ]);

        $antes = DB::table('audicoes')->orderBy('id')->get()->toArray();

        $esperado = ['globais' => 1, 'individuais' => 1];

        self::assertSame($esperado, $this->regularizar());

        self::assertEquals(
            $antes,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        self::assertSame($esperado, $this->regularizar(true));

        $this->assertDatabaseCount('audicoes', 7);

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->musica, true);
        $this->afirmarEstado($this->lancamento, true);
        $this->afirmarEstado($this->texto, false);

        $this->assertDatabaseHas('audicoes', [
            'utilizador_id' => $completo->id,
            'tipo_audivel' => $this->publicacao->getMorphClass(),
            'audivel_id' => $this->publicacao->id,
        ]);

        $this->assertDatabaseMissing('audicoes', [
            'utilizador_id' => $parcial->id,
            'tipo_audivel' => $this->publicacao->getMorphClass(),
            'audivel_id' => $this->publicacao->id,
        ]);

        foreach ($antes as $registo) {
            self::assertEquals(
                $registo,
                DB::table('audicoes')->where('id', $registo->id)->first(),
            );
        }

        $depois = DB::table('audicoes')->orderBy('id')->get()->toArray();

        self::assertSame(
            ['globais' => 0, 'individuais' => 0],
            $this->regularizar(true),
        );

        self::assertEquals(
            $depois,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    public function test_regularizacao_preserva_publicacoes_textuais_e_audicoes_eliminadas(): void
    {
        foreach ([$this->publicacao, $this->musica, $this->texto] as $audivel) {
            $audivel->audicoes()->create([
                'utilizador_id' => $this->utilizador->id,
            ]);
        }

        $this->musica->deleteOrFail();
        $this->lancamento->deleteOrFail();

        $antes = DB::table('audicoes')->orderBy('id')->get()->toArray();

        self::assertSame(
            ['globais' => 0, 'individuais' => 0],
            $this->regularizar(true),
        );

        self::assertEquals(
            $antes,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    public function test_regularizacao_reverte_alteracoes_perante_falha(): void
    {
        $this->publicacao->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        try {
            DB::transaction(function (): void {
                self::assertSame(
                    ['globais' => 0, 'individuais' => 2],
                    $this->regularizar(true),
                );

                $this->assertDatabaseCount('audicoes', 3);

                throw new RuntimeException('Falha simulada.');
            });

            self::fail('A transação devia ter falhado.');
        } catch (RuntimeException $excecao) {
            self::assertSame('Falha simulada.', $excecao->getMessage());
        }

        $this->assertDatabaseCount('audicoes', 1);

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->musica, false);
        $this->afirmarEstado($this->lancamento, false);

        Notification::assertNothingSent();
    }

    /**
     * @return array{globais: int, individuais: int}
     */
    private function regularizar(bool $aplicar = false): array
    {
        return DB::transaction(function () use ($aplicar): array {
            $publicacao = MetalThursday::query()
                ->whereKey($this->publicacao->id)
                ->lockForUpdate()
                ->firstOrFail();

            return app(ServicoSincronizacaoAudicoes::class)
                ->regularizarHistorico($publicacao, $aplicar);
        });
    }

    public function test_falha_na_edicao_reverte_tambem_o_recalculo_das_audicoes(): void
    {
        $this->alternar($this->musica, true);

        $antes = DB::table('audicoes')
            ->orderBy('id')->get()->toArray();

        try {
            DB::transaction(function (): void {
                $this->editarPublicacao([
                    $this->dadosMusica(),
                    $this->dadosTexto(),
                ]);

                $this->afirmarEstado($this->publicacao, true);
                $this->assertSoftDeleted($this->lancamento);

                throw new RuntimeException('Falha simulada apos edicao.');
            });

            self::fail('A transacao devia ter falhado.');
        } catch (RuntimeException $excecao) {
            self::assertSame(
                'Falha simulada apos edicao.',
                $excecao->getMessage(),
            );
        }

        $this->afirmarEstado($this->publicacao, false);
        $this->afirmarEstado($this->musica, true);

        self::assertTrue(
            SeccaoMetalThursday::query()
                ->whereKey($this->lancamento->id)
                ->exists(),
        );

        self::assertEquals(
            $antes,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    public function test_nova_seccao_musical_reabre_progresso_de_todos_os_utilizadores(): void
    {
        $this->lancamento->deleteOrFail();

        $this->alternar($this->publicacao, true);

        $outro = Utilizador::factory()->create();

        foreach ([$this->publicacao, $this->musica] as $audivel) {
            $audivel->audicoes()->create([
                'utilizador_id' => $outro->id,
            ]);
        }

        $anteriores = $this->musica->audicoes()
            ->orderBy('id')->get()->toArray();

        $nova = $this->dadosMusica();
        $nova['id'] = null;
        $nova['titulo'] = 'Nova escolha musical';

        $this->editarPublicacao([
            $this->dadosMusica(),
            $this->dadosTexto(),
            $nova,
        ]);

        $this->assertSame(0, $this->publicacao->audicoes()->count());

        self::assertEquals(
            $anteriores,
            $this->musica->audicoes()->orderBy('id')->get()->toArray(),
        );

        $this->assertDatabaseCount('audicoes', 2);

        Notification::assertNothingSent();
    }

    public function test_remover_seccao_em_falta_conclui_publicacao(): void
    {
        $this->alternar($this->musica, true);

        $outro = Utilizador::factory()->create();

        $historica = $this->lancamento->audicoes()->create([
            'utilizador_id' => $outro->id,
        ]);

        $this->afirmarEstado($this->publicacao, false);

        $this->editarPublicacao([
            $this->dadosMusica(),
            $this->dadosTexto(),
        ]);

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->musica, true);

        $this->assertSoftDeleted($this->lancamento);

        $this->assertDatabaseHas('audicoes', [
            'id' => $historica->id,
        ]);

        $this->assertDatabaseMissing('audicoes', [
            'utilizador_id' => $outro->id,
            'tipo_audivel' => $this->publicacao->getMorphClass(),
            'audivel_id' => $this->publicacao->id,
        ]);

        Notification::assertNothingSent();
    }

    public function test_remover_todas_as_musicas_permite_marcacao_global_manual(): void
    {
        $this->alternar($this->publicacao, true);

        $this->editarPublicacao([$this->dadosTexto()]);

        $this->afirmarEstado($this->publicacao, false);

        $this->assertDatabaseCount('audicoes', 2);

        self::assertTrue($this->alternar($this->publicacao, true));

        $this->afirmarEstado($this->publicacao, true);

        $antes = $this->publicacao->audicoes()->firstOrFail()->getAttributes();

        $texto = $this->dadosTexto();
        $texto['descricao'] = 'Descrição textual atualizada.';

        $this->editarPublicacao([$texto]);

        self::assertSame(
            $antes,
            $this->publicacao->audicoes()->firstOrFail()->getAttributes(),
        );

        Notification::assertNothingSent();
    }

    public function test_reordenacao_e_edicao_textual_preservam_audicoes(): void
    {
        $this->lancamento->deleteOrFail();

        $this->alternar($this->publicacao, true);

        $antes = DB::table('audicoes')->orderBy('id')->get()->toArray();

        $musica = $this->dadosMusica();
        $musica['descricao'] = 'Descrição musical atualizada.';

        $texto = $this->dadosTexto();
        $novoTexto = $texto;
        $novoTexto['id'] = null;
        $novoTexto['descricao'] = 'Nova secção exclusivamente textual.';

        $this->editarPublicacao([
            $texto,
            $novoTexto,
            $musica,
        ]);

        self::assertEquals(
            $antes,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        $this->afirmarEstado($this->publicacao, true);

        Notification::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosMusica(): array
    {
        return [
            'id' => $this->musica->id,
            'tipo_seccao_id' => $this->musica->tipo_seccao_id,
            'artista_id' => $this->musica->artista_id,
            'titulo' => $this->musica->titulo,
            'ano' => $this->musica->ano,
            'descricao' => $this->musica->descricao,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosTexto(): array
    {
        return [
            'id' => $this->texto->id,
            'tipo_seccao_id' => $this->texto->tipo_seccao_id,
            'descricao' => $this->texto->descricao,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $seccoes
     */
    private function editarPublicacao(array $seccoes): void
    {
        $this->publicacao = app(ServicoPersistenciaMetalThursday::class)->atualizar(
            $this->publicacao,
            [
                'edicao_id' => $this->publicacao->edicao_id,
                'data' => $this->publicacao->data->format('Y-m-d'),
                'nome' => $this->publicacao->nome,
                'autor_id' => $this->publicacao->autor_id,
                'seccoes' => $seccoes,
            ],
        );
    }

    private function criarSeccao(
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
            ->paraMetalThursday($this->publicacao)
            ->doTipo($tipo)
            ->naOrdem($ordem)
            ->create();
    }

    private function alternar(
        MetalThursday|SeccaoMetalThursday $audivel,
        ?bool $estado,
    ): bool {
        return DB::transaction(function () use ($audivel, $estado): bool {
            $publicacao = MetalThursday::query()
                ->whereKey($this->publicacao->id)
                ->lockForUpdate()
                ->firstOrFail();

            $entidade = $audivel instanceof MetalThursday
                ? MetalThursday::query()->lockForUpdate()->findOrFail($audivel->id)
                : SeccaoMetalThursday::query()->lockForUpdate()->findOrFail($audivel->id);

            return app(ServicoSincronizacaoAudicoes::class)->alternar(
                $publicacao,
                $entidade,
                $this->utilizador->id,
                $estado,
            );
        });
    }

    private function afirmarEstado(
        MetalThursday|SeccaoMetalThursday $audivel,
        bool $estado,
    ): void {
        self::assertSame(
            $estado,
            $audivel->audicoes()
                ->where('utilizador_id', $this->utilizador->id)
                ->exists(),
        );
    }
}
