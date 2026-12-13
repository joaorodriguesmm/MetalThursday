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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

final class AvaliacaoAudicaoTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA_GUARDADOS = 'conteudos_ouvir_mais_tarde';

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

        Notification::fake();

        $this->utilizador = Utilizador::factory()->create([
            'remover_guardados_ao_ouvir' => true,
        ]);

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
            ->doTipo(
                TipoSeccao::factory()
                    ->semDetalhes()
                    ->create(['identificador' => 'texto']),
            )
            ->paraMetalThursday($this->publicacao)
            ->naOrdem(3)
            ->create();

        $this->travelTo($this->publicacao->data->addDay());

        $this->actingAs($this->utilizador, 'sessao');
    }

    public function test_avaliacao_global_marca_publicacao_e_seccoes_musicais(): void
    {
        $this->avaliar($this->publicacao)
            ->assertOk()
            ->assertJsonPath('pontuacao_utilizador', 8.5)
            ->assertJsonPath('avaliacao_alterada', true)
            ->assertJsonPath('audicao.marcado_como_ouvido', true)
            ->assertJsonPath('audicao.audicao_adicionada', true)
            ->assertJsonPath('audicao.estado_audicao_publicacao', 'ouvidas')
            ->assertJsonCount(3, 'audicao.audicoes_sincronizadas')
            ->assertJsonPath(
                'mensagem',
                'Avaliação guardada e conteúdo marcado como ouvido.',
            );

        $this->afirmarAudicao($this->publicacao, true);
        $this->afirmarAudicao($this->seccaoMusica, true);
        $this->afirmarAudicao($this->seccaoLancamento, true);
        $this->afirmarAudicao($this->seccaoTexto, false);

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 3);
    }

    public function test_avaliacoes_individuais_concluem_progresso_global(): void
    {
        $this->avaliar($this->seccaoMusica)
            ->assertOk()
            ->assertJsonPath('audicao.estado_audicao_publicacao', 'parcial');

        $this->afirmarAudicao($this->publicacao, false);
        $this->afirmarAudicao($this->seccaoMusica, true);
        $this->afirmarAudicao($this->seccaoLancamento, false);

        $this->avaliar($this->seccaoLancamento)
            ->assertOk()
            ->assertJsonPath('audicao.estado_audicao_publicacao', 'ouvidas');

        $this->afirmarAudicao($this->publicacao, true);

        $this->assertDatabaseCount('audicoes', 3);
        $this->assertDatabaseCount('avaliacoes', 2);

        $this->assertDatabaseMissing('avaliacoes', [
            'utilizador_id' => $this->utilizador->id,
            'tipo_avaliavel' => $this->publicacao->getMorphClass(),
            'avaliavel_id' => $this->publicacao->id,
        ]);
    }

    public function test_seccao_textual_rejeita_avaliacoes_e_audicoes(): void
    {
        $this->guardarTodos();

        $this->avaliar($this->seccaoTexto)
            ->assertNotFound();

        $enderecoAvaliacao = route('avaliacoes.eliminar', [
            'tipoAvaliavel' => 'seccao-metal-thursday',
            'identificadorAvaliavel' => $this->seccaoTexto->id,
        ]);

        $this->deleteJson($enderecoAvaliacao)
            ->assertNotFound();

        $enderecoAudicao = route('audicoes.alternar', [
            'tipoAudivel' => 'seccao-metal-thursday',
            'identificadorAudivel' => $this->seccaoTexto->id,
        ]);

        $this->postJson($enderecoAudicao, ['estado_desejado' => true])
            ->assertNotFound();

        $this->postJson($enderecoAudicao, ['estado_desejado' => false])
            ->assertNotFound();

        $this->postJson($enderecoAudicao)
            ->assertNotFound();

        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 3);

        Notification::assertNothingSent();
    }

    public function test_avaliar_conteudo_ouvido_preserva_audicoes_e_guardados(): void
    {
        $this->alternarAudicao($this->publicacao, true);
        $this->guardarTodos();

        $audicoes = DB::table('audicoes')->orderBy('id')->get()->all();

        $guardados = DB::table(self::TABELA_GUARDADOS)
            ->orderBy('id')
            ->get()
            ->all();

        $this->travel(1)->hours();

        $this->avaliar($this->publicacao)
            ->assertOk()
            ->assertJsonPath('audicao.audicao_adicionada', false)
            ->assertJsonPath('audicao.guardados_sincronizados', [])
            ->assertJsonPath('mensagem', 'Avaliação guardada com sucesso.');

        $this->avaliar($this->publicacao, '9,5')
            ->assertOk()
            ->assertJsonPath('audicao.audicao_adicionada', false)
            ->assertJsonPath('mensagem', 'Avaliação atualizada com sucesso.');

        self::assertEquals(
            $audicoes,
            DB::table('audicoes')->orderBy('id')->get()->all(),
        );

        self::assertEquals(
            $guardados,
            DB::table(self::TABELA_GUARDADOS)->orderBy('id')->get()->all(),
        );
    }

    public function test_desmarcar_preserva_avaliacao_e_repetir_repõe_audicao(): void
    {
        $this->avaliar($this->seccaoMusica)->assertOk();

        $this->alternarAudicao($this->seccaoMusica, false);

        $avaliacao = DB::table('avaliacoes')->sole();

        $this->assertDatabaseCount('audicoes', 0);

        $this->avaliar($this->seccaoMusica)
            ->assertOk()
            ->assertJsonPath('avaliacao_alterada', false)
            ->assertJsonPath('audicao.audicao_adicionada', true)
            ->assertJsonPath('mensagem', 'Conteúdo marcado como ouvido.');

        self::assertEquals(
            $avaliacao,
            DB::table('avaliacoes')->sole(),
        );

        $this->afirmarAudicao($this->seccaoMusica, true);

        $this->avaliar($this->seccaoMusica)
            ->assertOk()
            ->assertJsonPath('avaliacao_alterada', false)
            ->assertJsonPath('audicao.audicao_adicionada', false);

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 1);
    }

    public function test_eliminar_avaliacao_preserva_audicoes(): void
    {
        $this->avaliar($this->publicacao)->assertOk();

        $this->deleteJson(route('avaliacoes.eliminar', [
            'tipoAvaliavel' => $this->tipo($this->publicacao),
            'identificadorAvaliavel' => $this->publicacao->id,
        ]))->assertOk();

        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('audicoes', 3);
    }

    public function test_avaliacao_remove_guardados_apenas_nas_transicoes(): void
    {
        $this->guardarTodos();

        $this->avaliar($this->seccaoMusica)
            ->assertOk()
            ->assertJsonPath('audicao.guardados_sincronizados', [
                [
                    'tipo_conteudo' => 'musica',
                    'identificador_conteudo' => $this->musica->id,
                    'guardado_para_ouvir_mais_tarde' => false,
                ],
            ]);

        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 2);

        self::assertTrue(
            app(ServicoOuvirMaisTarde::class)->definirEstado(
                $this->seccaoMusica,
                $this->utilizador->id,
                true,
                'musica',
                $this->musica->id,
            ),
        );

        $this->avaliar($this->seccaoLancamento)
            ->assertOk()
            ->assertJsonPath('audicao.estado_audicao_publicacao', 'ouvidas')
            ->assertJsonCount(2, 'audicao.guardados_sincronizados');

        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 1);

        $this->assertDatabaseHas(self::TABELA_GUARDADOS, [
            'utilizador_id' => $this->utilizador->id,
            'musica_id' => $this->musica->id,
        ]);
    }

    public function test_preferencia_desativada_preserva_guardados(): void
    {
        $this->utilizador->remover_guardados_ao_ouvir = false;
        $this->utilizador->saveOrFail();

        $this->guardarTodos();

        $this->avaliar($this->publicacao)
            ->assertOk()
            ->assertJsonPath('audicao.guardados_sincronizados', [])
            ->assertJsonPath('audicao.audicao_adicionada', true);

        $this->assertDatabaseCount('audicoes', 3);
        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 3);
    }

    public function test_avaliacao_historica_so_marca_ouvido_quando_guardada(): void
    {
        $this->seccaoMusica->avaliacoes()->create([
            'utilizador_id' => $this->utilizador->id,
            'pontuacao' => 6.5,
        ]);

        $this->assertDatabaseCount('audicoes', 0);

        $this->avaliar($this->seccaoMusica, '9,5')
            ->assertOk()
            ->assertJsonPath('avaliacao_alterada', true)
            ->assertJsonPath('audicao.audicao_adicionada', true)
            ->assertJsonPath(
                'mensagem',
                'Avaliação atualizada e conteúdo marcado como ouvido.',
            );

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 1);
    }

    public function test_falha_na_remocao_reverte_avaliacao_audicoes_e_guardados(): void
    {
        $this->guardarTodos();

        $antes = DB::table(self::TABELA_GUARDADOS)
            ->orderBy('id')
            ->get()
            ->all();

        $falhaAtiva = true;

        DB::connection()->beforeExecuting(
            static function (string $sql) use (&$falhaAtiva): void {
                $sql = strtolower($sql);

                if (
                    $falhaAtiva
                    && str_contains($sql, 'delete from')
                    && str_contains($sql, 'conteudos_ouvir_mais_tarde')
                    && str_contains($sql, 'musica_id')
                ) {
                    $falhaAtiva = false;

                    throw new RuntimeException('Falha simulada na remoção.');
                }
            },
        );

        $this->avaliar($this->publicacao)
            ->assertInternalServerError();

        self::assertFalse($falhaAtiva);

        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('audicoes', 0);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA_GUARDADOS)->orderBy('id')->get()->all(),
        );

        $this->avaliar($this->publicacao)->assertOk();

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 3);
        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 0);
    }

    public function test_avaliacao_preserva_dados_de_outros_utilizadores(): void
    {
        $outro = Utilizador::factory()->create();

        $this->seccaoMusica->avaliacoes()->create([
            'utilizador_id' => $outro->id,
            'pontuacao' => 6.5,
        ]);

        $this->seccaoMusica->audicoes()->create([
            'utilizador_id' => $outro->id,
        ]);

        self::assertTrue(
            app(ServicoOuvirMaisTarde::class)->definirEstado(
                $this->publicacao,
                $outro->id,
                true,
                'metal_thursday',
                $this->publicacao->id,
            ),
        );

        $this->guardarTodos();

        $anteriores = [];

        foreach (['avaliacoes', 'audicoes', self::TABELA_GUARDADOS] as $tabela) {
            $anteriores[$tabela] = DB::table($tabela)
                ->where('utilizador_id', $outro->id)
                ->orderBy('id')
                ->get()
                ->all();
        }

        $this->avaliar($this->publicacao)->assertOk();

        $this->assertDatabaseCount('avaliacoes', 2);
        $this->assertDatabaseCount('audicoes', 4);
        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 1);

        $this->alternarAudicao($this->publicacao, false);

        $this->assertDatabaseCount('avaliacoes', 2);
        $this->assertDatabaseCount('audicoes', 1);

        foreach ($anteriores as $tabela => $registos) {
            self::assertEquals(
                $registos,
                DB::table($tabela)
                    ->where('utilizador_id', $outro->id)
                    ->orderBy('id')
                    ->get()
                    ->all(),
            );
        }
    }

    public function test_pontuacao_invalida_nao_altera_audicoes_nem_guardados(): void
    {
        $this->guardarTodos();

        $this->avaliar($this->publicacao, '10,5')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pontuacao');

        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount(self::TABELA_GUARDADOS, 3);

        Notification::assertNothingSent();
    }

    public function test_consultas_de_avaliacao_e_audicao_nao_crescem_por_seccao(): void
    {
        $this->avaliar($this->publicacao)->assertOk();

        $this->alternarAudicao($this->publicacao, false);

        $primeirasConsultas = $this->contarConsultasAvaliacaoAudicao(3);

        $this->alternarAudicao($this->publicacao, false);

        $tipo = TipoSeccao::query()
            ->whereKey($this->seccaoMusica->tipo_seccao_id)
            ->firstOrFail();

        for ($ordem = 4; $ordem <= 9; $ordem++) {
            $musica = Musica::factory()->create();

            SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipo)
                ->paraMetalThursday($this->publicacao)
                ->naOrdem($ordem)
                ->create([
                    'musica_id' => $musica->id,
                    'titulo' => $musica->titulo,
                ]);
        }

        $segundasConsultas = $this->contarConsultasAvaliacaoAudicao(9);

        self::assertGreaterThan(0, $primeirasConsultas['avaliacoes']);
        self::assertGreaterThan(0, $primeirasConsultas['audicoes']);

        self::assertSame(
            $primeirasConsultas,
            $segundasConsultas,
            'As consultas de leitura nao devem crescer por seccao.',
        );

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 9);
    }

    /**
     * @return array{avaliacoes: int, audicoes: int}
     */
    private function contarConsultasAvaliacaoAudicao(int $totalEstados): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->avaliar($this->publicacao)
                ->assertOk()
                ->assertJsonPath('avaliacao_alterada', false)
                ->assertJsonPath('audicao.audicao_adicionada', true)
                ->assertJsonCount(
                    $totalEstados,
                    'audicao.audicoes_sincronizadas',
                );

            $consultas = DB::getQueryLog();

            $totais = [
                'avaliacoes' => 0,
                'audicoes' => 0,
            ];

            foreach ($consultas as $consulta) {
                $sql = strtolower($consulta['query']);

                if (preg_match('/^\s*select\b/i', $sql) !== 1) {
                    continue;
                }

                foreach (array_keys($totais) as $tabela) {
                    if (str_contains($sql, $tabela)) {
                        $totais[$tabela]++;
                    }
                }
            }

            return $totais;
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function tipo(
        MetalThursday|SeccaoMetalThursday $entidade,
    ): string {
        return $entidade instanceof MetalThursday
            ? TipoEntidadeInteracao::MetalThursday->value
            : TipoEntidadeInteracao::SeccaoMetalThursday->value;
    }

    private function avaliar(
        MetalThursday|SeccaoMetalThursday $entidade,
        string $pontuacao = '8,5',
    ): TestResponse {
        return $this->postJson(route('avaliacoes.guardar', [
            'tipoAvaliavel' => $this->tipo($entidade),
            'identificadorAvaliavel' => $entidade->id,
        ]), [
            'pontuacao' => $pontuacao,
        ]);
    }

    private function alternarAudicao(
        MetalThursday|SeccaoMetalThursday $entidade,
        bool $estado,
    ): void {
        $this->postJson(route('audicoes.alternar', [
            'tipoAudivel' => $this->tipo($entidade),
            'identificadorAudivel' => $entidade->id,
        ]), [
            'estado_desejado' => $estado,
        ])->assertOk()->assertJsonPath('marcado_como_ouvido', $estado);
    }

    private function afirmarAudicao(
        MetalThursday|SeccaoMetalThursday $entidade,
        bool $estado,
    ): void {
        $dados = [
            'utilizador_id' => $this->utilizador->id,
            'tipo_audivel' => $entidade->getMorphClass(),
            'audivel_id' => $entidade->id,
        ];

        if ($estado) {
            $this->assertDatabaseHas('audicoes', $dados);
        } else {
            $this->assertDatabaseMissing('audicoes', $dados);
        }
    }

    private function guardarTodos(): void
    {
        foreach ([
            [$this->publicacao, 'metal_thursday', $this->publicacao->id],
            [$this->seccaoMusica, 'musica', $this->musica->id],
            [$this->seccaoLancamento, 'lancamento', $this->lancamento->id],
        ] as [$entidade, $tipo, $identificador]) {
            self::assertTrue(
                app(ServicoOuvirMaisTarde::class)->definirEstado(
                    $entidade,
                    $this->utilizador->id,
                    true,
                    $tipo,
                    $identificador,
                ),
            );
        }
    }
}
