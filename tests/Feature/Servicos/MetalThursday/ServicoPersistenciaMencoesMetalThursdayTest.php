<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\TipoSeccao;
use App\Notifications\NotificacaoMencaoUtilizador;
use App\Servicos\MetalThursday\ServicoNotificacaoPublicacaoMetalThursday;
use App\Servicos\MetalThursday\ServicoPersistenciaMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoPersistenciaMencoesMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function cria_seccao_com_mencao_sem_registar_notificacao(): void
    {
        [$autor, $dados] = $this->contexto();
        $publicacao = $this->servico()->criar($dados, $autor);
        $mencao = MencaoSeccao::query()->sole();
        self::assertSame($publicacao->seccoes->sole()->id, $mencao->seccao_metal_thursday_id);
        self::assertSame($dados['seccoes'][0]['mencoes'][0]['utilizador_id'], $mencao->utilizador_id);
        self::assertNull($mencao->notificada_em);
        self::assertNull($mencao->removida_em);
        self::assertSame('🤘 @Álvaro', $publicacao->seccoes->sole()->descricao);
    }

    #[Test]
    public function criacao_invalida_reverte_publicacao_seccoes_e_reservas(): void
    {
        [$autor, $dados] = $this->contexto();
        $dados['seccoes'][0]['descricao'] = '🤘 @Outro!';
        $this->confirmarRejeicao(fn () => $this->servico()->criar($dados, $autor));
        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
        $this->assertDatabaseCount('reservas_metal_thursday', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 0);
    }

    #[Test]
    public function edicao_preserva_mencoes_omitidas_e_rejeita_alteracao_de_texto(): void
    {
        [$autor, $dados] = $this->contexto();
        $publicacao = $this->servico()->criar($dados, $autor);
        $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;
        unset($dados['seccoes'][0]['mencoes']);
        $publicacao = $this->servico()->atualizar($publicacao, $dados, $autor);
        self::assertNull(MencaoSeccao::query()->sole()->removida_em);

        $dados['seccoes'][0]['descricao'] = 'Outro texto.';
        $this->confirmarRejeicao(fn () => $this->servico()->atualizar($publicacao, $dados, $autor));
        self::assertSame('🤘 @Álvaro', $publicacao->seccoes()->sole()->descricao);
        self::assertNull(MencaoSeccao::query()->sole()->removida_em);
    }

    #[Test]
    public function edicao_desloca_mencao_e_remove_explicitamente_preservando_historico(): void
    {
        [$autor, $dados] = $this->contexto();
        $publicacao = $this->servico()->criar($dados, $autor);
        $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;
        $dados['seccoes'][0]['descricao'] = 'Olá @Álvaro';
        $dados['seccoes'][0]['mencoes'][0]['inicio'] = 4;
        $publicacao = $this->servico()->atualizar($publicacao, $dados, $autor);
        $mencao = MencaoSeccao::query()->sole();
        self::assertSame(4, $mencao->ocorrencias[0]['inicio']);
        $dados['seccoes'][0]['mencoes'] = [];
        $dados['seccoes'][0]['descricao'] = 'Outro texto.';
        $this->servico()->atualizar($publicacao, $dados, $autor);
        self::assertNotNull($mencao->refresh()->removida_em);
        self::assertSame([], $mencao->ocorrencias);
        $this->assertDatabaseCount('mencoes_seccoes', 1);
    }

    #[Test]
    public function rejeita_instancia_desatualizada_em_edicao_interna(): void
    {
        [$autor, $dados] = $this->contexto();

        $publicacao = $this->servico()->criar($dados, $autor);

        $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;
        $dados['nome'] = 'Primeira edição';

        $atualizada = $this->servico()->atualizar(
            $publicacao,
            $dados,
            $autor,
        );

        self::assertSame(0, $publicacao->versao_edicao);
        self::assertSame(1, $atualizada->versao_edicao);

        $dados['nome'] = 'Alteração desatualizada';

        try {
            $this->servico()->atualizar(
                $publicacao,
                $dados,
                $autor,
            );

            self::fail('A edição desatualizada devia ter sido rejeitada.');
        } catch (ValidationException $excecao) {
            self::assertArrayHasKey(
                'versao_edicao',
                $excecao->errors(),
            );
        }

        $atualizada->refresh();

        self::assertSame('Primeira edição', $atualizada->nome);
        self::assertSame(1, $atualizada->versao_edicao);

        $dados['nome'] = 'Segunda edição legítima';

        $atualizada = $this->servico()->atualizar(
            $atualizada,
            $dados,
            $autor,
        );

        self::assertSame('Segunda edição legítima', $atualizada->nome);
        self::assertSame(2, $atualizada->versao_edicao);
        $this->assertDatabaseCount('mencoes_seccoes', 1);
    }

    #[Test]
    public function eliminar_seccao_desativa_mencoes_sem_apagar_historico(): void
    {
        [$autor, $dados] = $this->contexto();
        $dados['seccoes'][] = [
            'tipo_seccao_id' => $dados['seccoes'][0]['tipo_seccao_id'],
            'descricao' => 'Outra secção.',
        ];
        $publicacao = $this->servico()->criar($dados, $autor);
        $seccao = $publicacao->seccoes()->where('ordem', 1)->sole();
        $dados['seccoes'][1]['id'] = $publicacao->seccoes()->where('ordem', 2)->sole()->id;
        $dados['seccoes'] = [$dados['seccoes'][1]];
        $this->servico()->atualizar($publicacao, $dados, $autor);
        $this->assertSoftDeleted('seccoes_metal_thursday', ['id' => $seccao->id]);
        self::assertNotNull(MencaoSeccao::query()->sole()->removida_em);
    }

    #[Test]
    public function edicao_de_publicacao_processada_despacha_mencao_uma_vez(): void
    {
        Notification::fake();
        [$autor, $dados] = $this->contexto();
        $destinatario = Utilizador::query()->findOrFail($dados['seccoes'][0]['mencoes'][0]['utilizador_id']);
        $iniciais = $dados;
        $iniciais['seccoes'][0]['descricao'] = 'Descrição inicial.';
        $iniciais['seccoes'][0]['mencoes'] = [];
        $publicacao = $this->servico()->criar($iniciais, $autor);
        self::assertTrue(app(ServicoNotificacaoPublicacaoMetalThursday::class)->processar($publicacao));
        $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;

        $publicacao = $this->servico()->atualizar($publicacao, $dados, $autor);
        Notification::assertSentToTimes($destinatario, NotificacaoMencaoUtilizador::class, 1);
        $mencao = MencaoSeccao::query()->sole();
        self::assertNotNull($mencao->notificada_em);
        $this->servico()->atualizar($publicacao, $dados, $autor);
        Notification::assertSentToTimes($destinatario, NotificacaoMencaoUtilizador::class, 1);
        self::assertEquals($mencao->notificada_em, $mencao->refresh()->notificada_em);
    }

    #[Test]
    public function edicao_futura_aguarda_processamento_inicial(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-01-07 12:00:00'));
        try {
            [$autor, $dados] = $this->contexto();
            $destinatario = Utilizador::query()->findOrFail($dados['seccoes'][0]['mencoes'][0]['utilizador_id']);
            $iniciais = $dados;
            $iniciais['seccoes'][0]['descricao'] = 'Descrição inicial.';
            $iniciais['seccoes'][0]['mencoes'] = [];
            $publicacao = $this->servico()->criar($iniciais, $autor);
            $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;
            $publicacao = $this->servico()->atualizar($publicacao, $dados, $autor);
            self::assertNull(MencaoSeccao::query()->sole()->notificada_em);
            Notification::assertNothingSent();

            $this->travelTo(CarbonImmutable::parse('2026-01-08 12:00:00'));
            // Mesmo após a data chegar, a edição não antecipa o aviso inicial.
            $this->servico()->atualizar($publicacao, $dados, $autor);
            Notification::assertNothingSent();
            self::assertTrue(app(ServicoNotificacaoPublicacaoMetalThursday::class)->processar($publicacao));
            Notification::assertSentToTimes($destinatario, NotificacaoMencaoUtilizador::class, 1);
            self::assertNotNull(MencaoSeccao::query()->sole()->notificada_em);
        } finally {
            $this->travelBack();
        }
    }

    #[Test]
    public function edicao_publicada_sem_aviso_inicial_notifica_apenas_novas_mencoes(): void
    {
        Notification::fake();
        [$autor, $dados] = $this->contexto();
        $destinatarioInicial = Utilizador::query()->findOrFail($dados['seccoes'][0]['mencoes'][0]['utilizador_id']);
        $novoDestinatario = Utilizador::factory()->create(['nome' => 'Bruno']);
        $publicacao = $this->servico()->criar($dados, $autor);
        self::assertTrue($publicacao->estaPublicada());
        self::assertNull($publicacao->publicacao_notificada_em);
        $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;
        $dados['seccoes'][] = [
            'tipo_seccao_id' => $dados['seccoes'][0]['tipo_seccao_id'],
            'descricao' => '@Bruno',
            'mencoes' => [['utilizador_id' => $novoDestinatario->id, 'inicio' => 0, 'comprimento' => 6]],
        ];

        $atualizada = $this->servico()->atualizar($publicacao, $dados, $autor);
        Notification::assertSentToTimes($novoDestinatario, NotificacaoMencaoUtilizador::class, 1);
        Notification::assertNotSentTo($destinatarioInicial, NotificacaoMencaoUtilizador::class);
        self::assertNull($atualizada->publicacao_notificada_em);
        self::assertNull(MencaoSeccao::query()->where('utilizador_id', $destinatarioInicial->id)->sole()->notificada_em);
        self::assertNotNull(MencaoSeccao::query()->where('utilizador_id', $novoDestinatario->id)->sole()->notificada_em);
        $dados['seccoes'][1]['id'] = $atualizada->seccoes()->where('ordem', 2)->sole()->id;
        $this->servico()->atualizar($atualizada, $dados, $autor);
        Notification::assertSentToTimes($novoDestinatario, NotificacaoMencaoUtilizador::class, 1);
        Notification::assertNotSentTo($destinatarioInicial, NotificacaoMencaoUtilizador::class);

        self::assertTrue(app(ServicoNotificacaoPublicacaoMetalThursday::class)->processar($atualizada));
        Notification::assertSentToTimes($destinatarioInicial, NotificacaoMencaoUtilizador::class, 1);
        Notification::assertSentToTimes($novoDestinatario, NotificacaoMencaoUtilizador::class, 1);
    }

    #[Test]
    public function falha_no_despacho_reverte_edicao_e_mencao(): void
    {
        [$autor, $dados] = $this->contexto();
        $iniciais = $dados;
        $iniciais['seccoes'][0]['descricao'] = 'Descrição inicial.';
        $iniciais['seccoes'][0]['mencoes'] = [];
        $publicacao = $this->servico()->criar($iniciais, $autor);
        DB::table('metal_thursdays')->where('id', $publicacao->id)->update(['publicacao_notificada_em' => now()]);
        $dados['seccoes'][0]['id'] = $publicacao->seccoes->sole()->id;
        $quantidadeTrabalhos = DB::table('trabalhos_fila')->count();
        $ligacaoOriginal = config('queue.connections.database.connection');
        config(['queue.connections.database.connection' => 'ligacao_incompativel']);
        try {
            $this->servico()->atualizar($publicacao, $dados, $autor);
            self::fail('O despacho devia ter sido rejeitado.');
        } catch (LogicException $excecao) {
            self::assertStringContainsString('mesma ligação MariaDB', $excecao->getMessage());
        } finally {
            config(['queue.connections.database.connection' => $ligacaoOriginal]);
        }

        self::assertSame('Descrição inicial.', $publicacao->seccoes()->sole()->descricao);
        $this->assertDatabaseCount('mencoes_seccoes', 0);
        $this->assertDatabaseCount('trabalhos_fila', $quantidadeTrabalhos);
    }

    /** @return array{Utilizador, array<string, mixed>} */
    private function contexto(): array
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
        )->create();
        $tipo = TipoSeccao::factory()->semDetalhes()->create();
        $this->actingAs($autor, 'sessao');

        return [$autor, [
            'edicao_id' => $edicao->id,
            'data' => '2026-01-08',
            'nome' => null,
            'autor_id' => $autor->id,
            'proximo_nomeado_id' => $destinatario->id,
            'seccoes' => [[
                'tipo_seccao_id' => $tipo->id,
                'descricao' => '🤘 @Álvaro',
                'mencoes' => [['utilizador_id' => $destinatario->id, 'inicio' => 2, 'comprimento' => 7]],
            ]],
        ]];
    }

    private function servico(): ServicoPersistenciaMetalThursday
    {
        return app(ServicoPersistenciaMetalThursday::class);
    }

    private function confirmarRejeicao(\Closure $operacao): void
    {
        try {
            $operacao();
            self::fail('A menção inválida devia ter sido rejeitada.');
        } catch (ValidationException $excecao) {
            self::assertArrayHasKey('seccoes.0.mencoes', $excecao->errors());
        }
    }
}
