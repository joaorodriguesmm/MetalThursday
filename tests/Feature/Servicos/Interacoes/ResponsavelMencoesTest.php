<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use App\Servicos\Notificacoes\NotificadorMencoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ResponsavelMencoesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function editor_posterior_nao_substitui_responsavel_nas_mencoes_mantidas(): void
    {
        [$autor, $editor, $destinatario, $publicacao, $comentario] = $this->contexto();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Nome']);
        $dados = $this->dados($destinatario);
        $servico = app(ServicoMencoesUtilizadores::class);

        DB::transaction(function () use ($autor, $editor, $destinatario, $comentario, $seccao, $dados, $servico): void {
            $servico->sincronizar($comentario, $autor, $dados);
            $servico->sincronizar($seccao, $editor, $dados);
            $comentario->updateOrFail(['conteudo' => 'Olá @Nome']);
            $servico->sincronizar($comentario, $editor, $this->dados($destinatario, 4));
            $servico->sincronizar($seccao, $autor, $dados);
        });

        $mencaoComentario = MencaoComentario::query()->firstOrFail();
        $mencaoSeccao = MencaoSeccao::query()->firstOrFail();
        self::assertSame($autor->id, $mencaoComentario->causador_id);
        self::assertTrue($mencaoComentario->causador?->is($autor) ?? false);
        self::assertSame($editor->id, $mencaoSeccao->causador_id);
        self::assertTrue($mencaoSeccao->causador?->is($editor) ?? false);
    }

    #[Test]
    public function reposicao_pendente_regista_novo_responsavel_mas_preserva_historico_despachado(): void
    {
        [$autor, $editor, $destinatario, $publicacao, $comentario] = $this->contexto();
        $dados = $this->dados($destinatario);
        $servico = app(ServicoMencoesUtilizadores::class);

        DB::transaction(function () use ($autor, $editor, $destinatario, $publicacao, $comentario, $dados, $servico): void {
            $servico->sincronizar($comentario, $autor, $dados);
            $servico->sincronizar($comentario, $autor, []);
            self::assertSame([$destinatario->id], $servico->sincronizar($comentario, $editor, $dados));
            $mencao = MencaoComentario::query()->firstOrFail();
            self::assertSame($editor->id, $mencao->causador_id);

            $notificador = app(NotificadorMencoes::class);
            self::assertSame([], $notificador->notificarPendentes($comentario, $autor, $publicacao, [$destinatario->id]));
            $this->assertDatabaseCount('trabalhos_fila', 0);
            self::assertNull($mencao->refresh()->notificada_em);
            self::assertSame([$destinatario->id], $notificador->notificarPendentes($comentario, $editor, $publicacao, [$destinatario->id]));
            $this->assertDatabaseCount('trabalhos_fila', 1);

            $servico->sincronizar($comentario, $editor, []);
            self::assertSame([], $servico->sincronizar($comentario, $autor, $dados));
            self::assertSame($editor->id, $mencao->refresh()->causador_id);
            self::assertNotNull($mencao->notificada_em);
        });
    }

    #[Test]
    public function eliminacao_do_responsavel_preserva_mencao_sem_atribuir_autoria_incorreta(): void
    {
        [$autor, $editor, $destinatario, $publicacao, $comentario] = $this->contexto();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Nome']);
        $dados = $this->dados($destinatario);
        $servico = app(ServicoMencoesUtilizadores::class);
        DB::transaction(function () use ($autor, $editor, $destinatario, $publicacao, $comentario, $seccao, $dados, $servico): void {
            $servico->sincronizar($comentario, $editor, $dados);
            $servico->sincronizar($seccao, $editor, $dados);
            DB::table('utilizadores')->where('id', $editor->id)->delete();
            $servico->sincronizar($comentario, $autor, $dados);
            $servico->sincronizar($seccao, $autor, $dados);

            $mencaoComentario = MencaoComentario::query()->firstOrFail();
            $mencaoSeccao = MencaoSeccao::query()->firstOrFail();
            self::assertNull($mencaoComentario->causador_id);
            self::assertNull($mencaoSeccao->causador_id);
            self::assertNull($mencaoComentario->removida_em);
            self::assertNull($mencaoSeccao->removida_em);
            self::assertSame([], app(NotificadorMencoes::class)->notificarPendentes($seccao, $autor, $publicacao, [$destinatario->id]));
            $this->assertDatabaseCount('trabalhos_fila', 0);
        });
    }

    /** @return array{Utilizador, Utilizador, Utilizador, MetalThursday, Comentario} */
    private function contexto(): array
    {
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $editor = Utilizador::factory()->create(['nome' => 'Editor']);
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => '@Nome',
            'comentario_pai_id' => null,
        ]);

        return [$autor, $editor, $destinatario, $publicacao, $comentario];
    }

    /** @return list<array{utilizador_id: int, inicio: int, comprimento: int}> */
    private function dados(Utilizador $destinatario, int $inicio = 0): array
    {
        return [['utilizador_id' => $destinatario->id, 'inicio' => $inicio, 'comprimento' => 5]];
    }
}
