<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Notificacoes;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use App\Servicos\Notificacoes\NotificadorMencoes;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class NotificadorMencoesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function enfileira_uma_vez_por_destinatario_mesmo_apos_repor_mencao(): void
    {
        [$autor, $destinatario, $publicacao, $comentario] = $this->contexto();
        $dados = [$this->ocorrencia($destinatario), $this->ocorrencia($destinatario, 8)];
        $servico = app(ServicoMencoesUtilizadores::class);
        $notificador = app(NotificadorMencoes::class);

        DB::transaction(function () use ($autor, $destinatario, $publicacao, $comentario, $dados, $servico, $notificador): void {
            $pendentes = $servico->sincronizar($comentario, $autor, $dados);
            self::assertSame([$destinatario->id], $pendentes);
            self::assertSame($pendentes, $notificador->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
            $this->assertDatabaseCount('trabalhos_fila', 1);
            self::assertNotNull(MencaoComentario::query()->firstOrFail()->notificada_em);

            self::assertSame([], $notificador->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
            $servico->sincronizar($comentario, $autor, []);
            self::assertSame([], $servico->sincronizar($comentario, $autor, $dados));
            self::assertSame([], $notificador->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
            $this->assertDatabaseCount('trabalhos_fila', 1);
            self::assertNotNull(MencaoComentario::query()->firstOrFail()->notificada_em);
        });
    }

    #[Test]
    public function rollback_exterior_reverte_mencoes_e_trabalhos_de_ambos_os_canais(): void
    {
        [$autor, $destinatario, $publicacao, $comentario] = $this->contexto();
        $this->seed(PermissaoEmailSeeder::class);
        $permissao = PermissaoEmail::query()->where('identificador', IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes->value)->firstOrFail();
        $destinatario->permissoesEmail()->sync([$permissao->id]);

        try {
            DB::transaction(function () use ($autor, $destinatario, $publicacao, $comentario): void {
                $pendentes = app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, [$this->ocorrencia($destinatario)]);
                self::assertSame($pendentes, app(NotificadorMencoes::class)->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
                $this->assertDatabaseCount('trabalhos_fila', 2);
                self::assertNotNull(MencaoComentario::query()->firstOrFail()->notificada_em);

                throw new RuntimeException('Reverter operação exterior.');
            });
            self::fail('A transação devia ter sido revertida.');
        } catch (RuntimeException $erro) {
            self::assertSame('Reverter operação exterior.', $erro->getMessage());
        }

        $this->assertDatabaseCount('mencoes_comentarios', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
    }

    #[Test]
    public function falha_no_despacho_nao_assinala_mencao_como_notificada(): void
    {
        [$autor, $destinatario, $publicacao, $comentario] = $this->contexto();
        DB::transaction(function () use ($autor, $destinatario, $publicacao, $comentario): void {
            $pendentes = app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, [$this->ocorrencia($destinatario)]);
            $despachante = Mockery::mock(Dispatcher::class);
            $despachante->shouldReceive('send')->once()->andThrow(new RuntimeException('Falha intencional.'));

            try {
                (new NotificadorMencoes($despachante))->notificarPendentes($comentario, $autor, $publicacao, $pendentes);
                self::fail('O despacho devia ter falhado.');
            } catch (RuntimeException $erro) {
                self::assertSame('Falha intencional.', $erro->getMessage());
            }

            self::assertNull(MencaoComentario::query()->firstOrFail()->notificada_em);
            $this->assertDatabaseCount('trabalhos_fila', 0);
            self::assertSame($pendentes, app(NotificadorMencoes::class)->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
            $this->assertDatabaseCount('trabalhos_fila', 1);
        });
    }

    #[Test]
    public function seccao_futura_permanece_pendente_ate_a_publicacao(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Nome']);
        DB::transaction(function () use ($autor, $destinatario, $publicacao, $seccao): void {
            $pendentes = app(ServicoMencoesUtilizadores::class)->sincronizar($seccao, $autor, [$this->ocorrencia($destinatario)]);
            $notificador = app(NotificadorMencoes::class);
            $this->travelTo($publicacao->data->copy()->subDay());
            try {
                self::assertSame([], $notificador->notificarPendentes($seccao, $autor, $publicacao, $pendentes));
                self::assertNull(MencaoSeccao::query()->firstOrFail()->notificada_em);
                $this->assertDatabaseCount('trabalhos_fila', 0);
            } finally {
                $this->travelBack();
            }

            self::assertSame($pendentes, $notificador->notificarPendentes($seccao, $autor, $publicacao, $pendentes));
            self::assertNotNull(MencaoSeccao::query()->firstOrFail()->notificada_em);
            $this->assertDatabaseCount('trabalhos_fila', 1);
        });
    }

    #[Test]
    public function ignora_destinatarios_indisponiveis_mencoes_removidas_e_publicacao_incorreta(): void
    {
        [$autor, $destinatario, $publicacao, $comentario] = $this->contexto();
        $outraPublicacao = MetalThursday::factory()->create();
        $servico = app(ServicoMencoesUtilizadores::class);
        $notificador = app(NotificadorMencoes::class);
        DB::transaction(function () use ($autor, $destinatario, $publicacao, $comentario, $outraPublicacao, $servico, $notificador): void {
            $pendentes = $servico->sincronizar($comentario, $autor, [$this->ocorrencia($destinatario)]);
            self::assertSame([], $notificador->notificarPendentes($comentario, $autor, $outraPublicacao, $pendentes));
            DB::table('utilizadores')->where('id', $destinatario->id)->update(['email_verified_at' => null]);
            self::assertSame([], $notificador->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
            DB::table('utilizadores')->where('id', $destinatario->id)->update(['email_verified_at' => now()]);
            $servico->sincronizar($comentario, $autor, []);
            self::assertSame([], $notificador->notificarPendentes($comentario, $autor, $publicacao, $pendentes));
            self::assertNull(MencaoComentario::query()->firstOrFail()->notificada_em);
            $this->assertDatabaseCount('trabalhos_fila', 0);
        });
    }

    #[Test]
    public function rejeita_fila_noutra_ligacao_sem_alterar_historico(): void
    {
        [$autor, $destinatario, $publicacao, $comentario] = $this->contexto();
        DB::transaction(function () use ($autor, $destinatario, $publicacao, $comentario): void {
            $pendentes = app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, [$this->ocorrencia($destinatario)]);
            $ligacaoOriginal = config('queue.connections.database.connection');
            config(['queue.connections.database.connection' => 'outra_ligacao']);
            try {
                app(NotificadorMencoes::class)->notificarPendentes($comentario, $autor, $publicacao, $pendentes);
                self::fail('A configuração devia ter sido rejeitada.');
            } catch (LogicException $erro) {
                self::assertStringContainsString('mesma ligação MariaDB', $erro->getMessage());
            } finally {
                config(['queue.connections.database.connection' => $ligacaoOriginal]);
            }
            self::assertNull(MencaoComentario::query()->firstOrFail()->notificada_em);
            $this->assertDatabaseCount('trabalhos_fila', 0);
        });
    }

    /** @return array{Utilizador, Utilizador, MetalThursday, Comentario} */
    private function contexto(): array
    {
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => '@Nome e @Nome',
            'comentario_pai_id' => null,
        ]);

        return [$autor, $destinatario, $publicacao, $comentario];
    }

    /** @return array{utilizador_id: int, inicio: int, comprimento: int} */
    private function ocorrencia(Utilizador $utilizador, int $inicio = 0): array
    {
        return ['utilizador_id' => $utilizador->id, 'inicio' => $inicio, 'comprimento' => 5];
    }
}
