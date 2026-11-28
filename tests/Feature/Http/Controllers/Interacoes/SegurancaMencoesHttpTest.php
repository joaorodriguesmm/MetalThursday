<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SegurancaMencoesHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    /** @return array<string, array{string}> */
    public static function manipulacoes(): array
    {
        return [
            'lista demasiado extensa' => ['limite'],
            'intervalos sobrepostos' => ['sobreposicao'],
            'posicao negativa' => ['negativo'],
            'comprimento superior ao texto' => ['comprimento'],
            'identificador fracionario' => ['fracao'],
            'responsavel injetado' => ['causador'],
            'historico injetado' => ['historico'],
            'lista associativa' => ['associativa'],
        ];
    }

    #[Test]
    #[DataProvider('manipulacoes')]
    public function pedido_manipulado_nao_persiste_conteudo_nem_notifica(string $manipulacao): void
    {
        Notification::fake();
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $mencao = $this->mencao($destinatario);
        $mencoes = match ($manipulacao) {
            'limite' => array_fill(0, 51, $mencao),
            'sobreposicao' => [$mencao, $mencao],
            'negativo' => [array_replace($mencao, ['inicio' => -1])],
            'comprimento' => [array_replace($mencao, ['comprimento' => PHP_INT_MAX])],
            'fracao' => [array_replace($mencao, ['utilizador_id' => $destinatario->id + 0.5])],
            'causador' => [$mencao + ['causador_id' => $destinatario->id]],
            'historico' => [$mencao + ['notificada_em' => '2026-01-01 00:00:00']],
            'associativa' => ['selecionada' => $mencao],
        };

        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), [
            'conteudo' => '@Álvaro',
            'mencoes' => $mencoes,
            'chave_submissao' => (string) Str::uuid(),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('comentarios', 0);
        $this->assertDatabaseCount('mencoes_comentarios', 0);
        $this->assertDatabaseCount('submissoes_comentarios', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function autor_autenticado_prevalece_sobre_responsavel_injetado_no_pedido(): void
    {
        Notification::fake();
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $terceiro = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), [
            'conteudo' => '@Álvaro',
            'mencoes' => [$this->mencao($destinatario)],
            'causador_id' => $terceiro->id,
            'utilizador_id' => $terceiro->id,
        ])->assertCreated();

        self::assertSame($autor->id, Comentario::query()->sole()->utilizador_id);
        $mencao = MencaoComentario::query()->sole();
        self::assertSame($autor->id, $mencao->causador_id);
        self::assertSame($destinatario->id, $mencao->utilizador_id);
    }

    #[Test]
    public function terceiro_nao_pode_substituir_ou_remover_mencoes_de_comentario_alheio(): void
    {
        Notification::fake();
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $terceiro = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), [
            'conteudo' => '@Álvaro',
            'mencoes' => [$this->mencao($destinatario)],
        ])->assertCreated();

        $comentario = Comentario::query()->sole();
        $antes = MencaoComentario::query()->sole()->getAttributes();
        $this->actingAs($terceiro, 'sessao');

        foreach ([[$this->mencao($terceiro)], []] as $mencoes) {
            $this->patchJson(route('comentarios.atualizar', $comentario), [
                'conteudo' => '@Álvaro',
                'mencoes' => $mencoes,
            ])->assertForbidden();

            self::assertSame('@Álvaro', $comentario->refresh()->conteudo);
            self::assertSame($antes, MencaoComentario::query()->sole()->getAttributes());
        }
        Notification::assertNothingSentTo($terceiro);
    }

    #[Test]
    public function destinatario_que_perdeu_verificacao_apos_pesquisa_nao_pode_ser_mencionado(): void
    {
        Notification::fake();
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $this->actingAs($autor, 'sessao')
            ->getJson(route('utilizadores.mencoes', ['pesquisa' => 'Álvaro']))
            ->assertOk()->assertJsonPath('utilizadores.0.id', $destinatario->id);

        DB::table('utilizadores')->where('id', $destinatario->id)->update(['email_verified_at' => null]);

        $this->postJson($this->url($publicacao), [
            'conteudo' => '@Álvaro',
            'mencoes' => [$this->mencao($destinatario)],
        ])->assertUnprocessable()->assertJsonValidationErrors('mencoes');

        $this->assertDatabaseCount('comentarios', 0);
        $this->assertDatabaseCount('mencoes_comentarios', 0);
        Notification::assertNothingSent();
    }

    /** @return array{Utilizador, Utilizador, MetalThursday} */
    private function contexto(): array
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);

        return [$autor, $destinatario, MetalThursday::factory()->comAutor($destinatario)->create()];
    }

    /** @return array{utilizador_id: int, inicio: int, comprimento: int} */
    private function mencao(Utilizador $utilizador): array
    {
        return ['utilizador_id' => $utilizador->id, 'inicio' => 0, 'comprimento' => 7];
    }

    private function url(MetalThursday $publicacao): string
    {
        return route('comentarios.guardar', [
            'tipoComentavel' => 'metal-thursday',
            'identificadorComentavel' => $publicacao->id,
        ]);
    }
}
