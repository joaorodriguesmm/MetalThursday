<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoInteracaoUtilizador;
use App\Notifications\NotificacaoMencaoUtilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MencoesComentariosHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function publica_comentario_com_mencao_e_preserva_texto(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), [
            'conteudo' => '🤘 @Álvaro!',
            'mencoes' => [$this->mencao($destinatario, 2)],
        ])->assertCreated()->assertJsonPath('comentario.conteudo', '🤘 @Álvaro!');

        $mencao = MencaoComentario::query()->sole();
        self::assertSame($destinatario->id, $mencao->utilizador_id);
        self::assertSame([['inicio' => 2, 'comprimento' => 7, 'texto' => '@Álvaro']], $mencao->ocorrencias);
        self::assertNotNull($mencao->notificada_em);
        Notification::assertSentTo($destinatario, NotificacaoMencaoUtilizador::class);
        Notification::assertNotSentTo($destinatario, NotificacaoInteracaoUtilizador::class);
    }

    #[Test]
    public function guarda_mencoes_em_comentario_de_seccao_e_resposta(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create();
        $dados = ['conteudo' => '@Álvaro', 'mencoes' => [$this->mencao($destinatario)]];
        $this->actingAs($autor, 'sessao')->postJson($this->url($seccao), $dados)->assertCreated();
        $pai = Comentario::query()->sole();
        $this->postJson(route('comentarios.respostas.guardar', $pai), $dados)->assertCreated();
        $this->assertDatabaseCount('mencoes_comentarios', 2);
    }

    #[Test]
    public function rejeita_mencao_invalida_sem_criar_comentario_ou_submissao(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $chave = (string) Str::uuid();
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), [
            'conteudo' => '@Outro', 'mencoes' => [$this->mencao($destinatario)], 'chave_submissao' => $chave,
        ])->assertUnprocessable()->assertJsonValidationErrors('mencoes');
        $this->assertDatabaseCount('comentarios', 0);
        $this->assertDatabaseCount('submissoes_comentarios', 0);
        $this->assertDatabaseCount('mencoes_comentarios', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function repeticao_preserva_mencoes_e_rejeita_destinatario_diferente(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $outro = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $dados = ['conteudo' => '@Álvaro e @Álvaro', 'chave_submissao' => (string) Str::uuid(),
            'mencoes' => [$this->mencao($destinatario), $this->mencao($outro, 10)]];
        $url = $this->url($publicacao);
        $this->actingAs($autor, 'sessao')->postJson($url, $dados)->assertCreated()->assertJsonPath('submissao_repetida', false);
        $dados['mencoes'] = array_reverse($dados['mencoes']);
        $this->postJson($url, $dados)->assertCreated()->assertJsonPath('submissao_repetida', true);
        $dados['mencoes'] = [$this->mencao($outro), $this->mencao($destinatario, 10)];
        $this->postJson($url, $dados)->assertConflict();
        $this->assertDatabaseCount('comentarios', 1);
        $this->assertDatabaseCount('mencoes_comentarios', 2);
        $this->assertDatabaseCount('submissoes_comentarios', 1);
    }

    #[Test]
    public function edicao_invalida_reverte_texto_e_preserva_mencao(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $comentario = $this->publicar($autor, $destinatario, $publicacao);
        $this->patchJson(route('comentarios.atualizar', $comentario), [
            'conteudo' => '@Outro', 'mencoes' => [$this->mencao($destinatario)],
        ])->assertUnprocessable()->assertJsonValidationErrors('mencoes');
        self::assertSame('@Álvaro', $comentario->fresh()->conteudo);
        self::assertNull(MencaoComentario::query()->sole()->removida_em);
    }

    #[Test]
    public function edicao_preserva_mencoes_omitidas_sem_alterar_texto_e_exige_lista_ao_altera_lo(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $comentario = $this->publicar($autor, $destinatario, $publicacao);
        $url = route('comentarios.atualizar', $comentario);
        $this->patchJson($url, ['conteudo' => '@Álvaro'])->assertOk();
        self::assertNull(MencaoComentario::query()->sole()->removida_em);
        $this->patchJson($url, ['conteudo' => 'Outro texto'])->assertUnprocessable()->assertJsonValidationErrors('mencoes');
        self::assertSame('@Álvaro', $comentario->fresh()->conteudo);
        $this->patchJson($url, ['conteudo' => 'Olá @Álvaro', 'mencoes' => [$this->mencao($destinatario, 4)]])->assertOk();
        self::assertSame(4, MencaoComentario::query()->sole()->ocorrencias[0]['inicio']);
        $this->patchJson($url, ['conteudo' => 'Outro texto', 'mencoes' => []])->assertOk();
        self::assertNotNull(MencaoComentario::query()->sole()->removida_em);
    }

    #[Test]
    public function edicao_sem_metadados_consulta_estado_atual_das_mencoes_com_bloqueio(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $comentario = $this->publicar($autor, $destinatario, $publicacao);
        $url = route('comentarios.atualizar', $comentario);

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $this->patchJson($url, ['conteudo' => 'Texto alterado'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('mencoes');

            $consultas = array_filter(
                DB::getQueryLog(),
                static fn (array $consulta): bool => str_contains(strtolower($consulta['query']), 'mencoes_comentarios'),
            );

            self::assertNotEmpty($consultas);
            self::assertTrue(collect($consultas)->contains(
                static fn (array $consulta): bool => str_contains(strtolower($consulta['query']), 'for update'),
            ));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame('@Álvaro', $comentario->fresh()->conteudo);
        self::assertNull(MencaoComentario::query()->sole()->removida_em);

        $this->patchJson($url, ['conteudo' => '@Álvaro', 'mencoes' => []])->assertOk();
        $this->patchJson($url, ['conteudo' => 'Texto sem menções'])->assertOk();
        self::assertSame('Texto sem menções', $comentario->fresh()->conteudo);
        self::assertNotNull(MencaoComentario::query()->sole()->removida_em);
    }

    #[Test]
    public function eliminacao_logica_remove_mencoes_ativas_preservando_historico(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $comentario = $this->publicar($autor, $destinatario, $publicacao);
        $this->deleteJson(route('comentarios.eliminar', $comentario))->assertOk();
        $mencao = MencaoComentario::query()->sole();
        self::assertNotNull($mencao->removida_em);
        self::assertSame([], $mencao->ocorrencias);
    }

    #[Test]
    public function eliminacao_com_respostas_remove_mencoes_ativas_do_marcador(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $comentario = $this->publicar($autor, $destinatario, $publicacao);
        $this->postJson(route('comentarios.respostas.guardar', $comentario), ['conteudo' => 'Resposta'])->assertCreated();
        $this->deleteJson(route('comentarios.eliminar', $comentario))->assertOk()->assertJsonPath('modo_eliminacao', 'marcador');
        self::assertNotNull(MencaoComentario::query()->sole()->removida_em);
        self::assertTrue($comentario->fresh()->temConteudoEliminado());
    }

    /** @return array{Utilizador, Utilizador, MetalThursday} */
    private function contexto(): array
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);

        return [$autor, $destinatario, MetalThursday::factory()->comAutor($destinatario)->create()];
    }

    private function publicar(Utilizador $autor, Utilizador $destinatario, MetalThursday $publicacao): Comentario
    {
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), [
            'conteudo' => '@Álvaro', 'mencoes' => [$this->mencao($destinatario)],
        ])->assertCreated();

        return Comentario::query()->sole();
    }

    private function url(MetalThursday|SeccaoMetalThursday $alvo): string
    {
        return route('comentarios.guardar', [
            'tipoComentavel' => $alvo instanceof MetalThursday ? 'metal-thursday' : 'seccao-metal-thursday',
            'identificadorComentavel' => $alvo->id,
        ]);
    }

    /** @return array{utilizador_id: int, inicio: int, comprimento: int} */
    private function mencao(Utilizador $utilizador, int $inicio = 0): array
    {
        return ['utilizador_id' => $utilizador->id, 'inicio' => $inicio, 'comprimento' => 7];
    }
}
