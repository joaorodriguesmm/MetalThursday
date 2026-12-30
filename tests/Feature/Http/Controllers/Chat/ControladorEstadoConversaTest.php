<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorEstadoConversaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function visitantes_nao_podem_alterar_o_estado_de_conversas(): void
    {
        $geral = $this->geral();

        foreach ($this->operacoes() as $rota => $dados) {
            $this->patchJson(route($rota, $geral), $dados)->assertUnauthorized();
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function membros_nao_verificados_ou_suspensos_nao_alteram_estado(): void
    {
        $geral = $this->geral();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($naoVerificado, 'sessao');

        foreach ($this->operacoes() as $rota => $dados) {
            $this->patchJson(route($rota, $geral), $dados)->assertForbidden();
        }

        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();

        $this->flushSession();
        $this->actingAs($suspenso, 'sessao')
            ->patchJson(route('chat.conversas.leitura', $geral), ['sequencia' => 0])
            ->assertForbidden();

        $this->assertGuest('sessao');
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function leitura_avanca_sem_recuar_e_sem_alterar_o_outro_participante(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        $estadoOutro = ParticipanteConversa::factory()->paraConversa($conversa, $segundo)->create();

        Mensagem::factory()->naConversa($conversa, $segundo, 3)->create();
        Mensagem::factory()->naConversa($conversa, $segundo, 7)->create();
        $atividade = $conversa->refresh()->ultima_atividade_em;

        $this->actingAs($primeiro, 'sessao');

        $url = route('chat.conversas.leitura', $conversa);
        $resposta = $this->patchJson($url, [
            'sequencia' => 3,
            'utilizador_id' => $segundo->id,
            'silenciada' => true,
        ])
            ->assertOk()
            ->assertExactJson([
                'estado' => [
                    'conversa_id' => $conversa->id,
                    'ultima_sequencia_lida' => 3,
                    'silenciada' => false,
                    'arquivada_em' => null,
                ],
            ]);

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));

        $this->patchJson($url, ['sequencia' => '7'])
            ->assertOk()
            ->assertJsonPath('estado.ultima_sequencia_lida', 7);

        $this->patchJson($url, ['sequencia' => 3])
            ->assertOk()
            ->assertJsonPath('estado.ultima_sequencia_lida', 7);

        self::assertSame(0, $estadoOutro->refresh()->ultima_sequencia_lida);
        self::assertFalse($estadoOutro->silenciada);
        self::assertSame(7, $conversa->refresh()->ultima_versao);
        self::assertEquals($atividade, $conversa->ultima_atividade_em);

        $this->assertDatabaseHas('participantes_conversas', [
            'conversa_id' => $conversa->id,
            'utilizador_id' => $primeiro->id,
            'ultima_sequencia_lida' => 7,
            'silenciada' => false,
        ]);
    }

    #[Test]
    public function rejeita_sequencias_inexistentes_ou_de_outra_conversa_sem_criar_estado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        Mensagem::factory()->naConversa($privada, $segundo, 3)->create();
        Mensagem::factory()->naConversa($this->geral(), $segundo, 5)->create();

        $this->actingAs($primeiro, 'sessao');
        $url = route('chat.conversas.leitura', $privada);

        foreach ([2, 5, 100] as $sequencia) {
            $this->patchJson($url, ['sequencia' => $sequencia])->assertUnprocessable();
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
        self::assertSame(3, $privada->refresh()->ultima_versao);
    }

    #[Test]
    public function silenciar_e_repor_silencio_preserva_leitura_e_arquivo(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        Mensagem::factory()->naConversa($privada, $segundo, 2)->create();

        $estado = ParticipanteConversa::factory()->paraConversa($privada, $primeiro)->create([
            'ultima_sequencia_lida' => 2,
            'arquivada_em' => now(),
        ]);
        $outro = ParticipanteConversa::factory()->paraConversa($privada, $segundo)->create();

        $this->actingAs($primeiro, 'sessao');
        $url = route('chat.conversas.silencio', $privada);
        $arquivo = $estado->arquivada_em?->toIso8601String();

        $this->patchJson($url, ['silenciada' => true, 'arquivada' => false])
            ->assertOk()
            ->assertJsonPath('estado.silenciada', true)
            ->assertJsonPath('estado.ultima_sequencia_lida', 2)
            ->assertJsonPath('estado.arquivada_em', $arquivo);

        $estado->refresh();
        $data = $estado->updated_at;

        $this->travel(1)->minutes();
        $this->patchJson($url, ['silenciada' => '1'])->assertOk()->assertJsonPath('estado.silenciada', true);

        self::assertEquals($data, $estado->refresh()->updated_at);

        $this->patchJson($url, ['silenciada' => false])
            ->assertOk()
            ->assertJsonPath('estado.silenciada', false)
            ->assertJsonPath('estado.ultima_sequencia_lida', 2)
            ->assertJsonPath('estado.arquivada_em', $arquivo);

        self::assertFalse($outro->refresh()->silenciada);
        self::assertNull($outro->arquivada_em);
    }

    #[Test]
    public function arquivo_privado_e_individual_e_idempotente(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        Mensagem::factory()->naConversa($privada, $segundo, 2)->create();
        $estado = ParticipanteConversa::factory()->paraConversa($privada, $primeiro)->create([
            'silenciada' => true,
            'ultima_sequencia_lida' => 2,
        ]);
        $outro = ParticipanteConversa::factory()->paraConversa($privada, $segundo)->create();

        $this->actingAs($primeiro, 'sessao');
        $url = route('chat.conversas.arquivo', $privada);

        $resposta = $this->patchJson($url, ['arquivada' => true])
            ->assertOk()
            ->assertJsonPath('estado.silenciada', true)
            ->assertJsonPath('estado.ultima_sequencia_lida', 2);

        $arquivo = $resposta->json('estado.arquivada_em');
        self::assertIsString($arquivo);
        self::assertTrue($estado->refresh()->estaArquivada());

        $this->travel(1)->minutes();

        $this->patchJson($url, ['arquivada' => true])
            ->assertOk()
            ->assertJsonPath('estado.arquivada_em', $arquivo);

        $this->patchJson($url, ['arquivada' => false])
            ->assertOk()
            ->assertJsonPath('estado.arquivada_em', null)
            ->assertJsonPath('estado.silenciada', true)
            ->assertJsonPath('estado.ultima_sequencia_lida', 2);

        self::assertFalse($estado->refresh()->estaArquivada());
        self::assertFalse($outro->refresh()->estaArquivada());
        self::assertFalse($outro->silenciada);
    }

    #[Test]
    public function geral_pode_ser_silenciada_mas_nao_arquivada(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();

        $this->actingAs($autor, 'sessao');

        $this->patchJson(route('chat.conversas.arquivo', $geral), ['arquivada' => true])
            ->assertUnprocessable();

        $this->assertDatabaseCount('participantes_conversas', 0);

        $this->patchJson(route('chat.conversas.silencio', $geral), ['silenciada' => true])
            ->assertOk()
            ->assertJsonPath('estado.silenciada', true)
            ->assertJsonPath('estado.arquivada_em', null);

        $this->patchJson(route('chat.conversas.arquivo', $geral), ['arquivada' => false])
            ->assertUnprocessable();

        $this->assertDatabaseHas('participantes_conversas', [
            'conversa_id' => $geral->id,
            'utilizador_id' => $autor->id,
            'silenciada' => true,
            'arquivada_em' => null,
        ]);
    }

    #[Test]
    public function participantes_bloqueados_podem_gerir_o_proprio_estado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        Mensagem::factory()->naConversa($privada, $segundo, 1)->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $segundo->id,
            'bloqueado_id' => $primeiro->id,
        ]);
        DB::table('utilizadores')->where('id', $segundo->id)->update(['permitir_mensagens_privadas' => false]);

        $this->actingAs($primeiro, 'sessao');

        $this->patchJson(route('chat.conversas.leitura', $privada), ['sequencia' => 1])
            ->assertOk()->assertJsonPath('estado.ultima_sequencia_lida', 1);

        $this->patchJson(route('chat.conversas.silencio', $privada), ['silenciada' => true])
            ->assertOk()->assertJsonPath('estado.silenciada', true);

        $resposta = $this->patchJson(route('chat.conversas.arquivo', $privada), ['arquivada' => true])
            ->assertOk();

        self::assertIsString($resposta->json('estado.arquivada_em'));

        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function oculta_conversas_privadas_de_terceiros_antes_de_validar_o_pedido(): void
    {
        config(['app.debug' => false]);

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        foreach ([PapelUtilizador::Utilizador, PapelUtilizador::Administrador, PapelUtilizador::SuperAdministrador] as $papel) {
            $terceiro = Utilizador::factory()->comPapel($papel)->create();
            $this->flushSession();
            $this->actingAs($terceiro, 'sessao');

            foreach (array_keys($this->operacoes()) as $rota) {
                $negada = $this->patchJson(route($rota, $privada), [])->assertNotFound();
                $inexistente = $this->patchJson(route($rota, $privada->id + 100), [])->assertNotFound();

                self::assertSame($inexistente->json(), $negada->json());
            }
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function valida_dados_de_leitura_silenciamento_e_arquivo(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $this->actingAs($autor, 'sessao');

        foreach ([
            ['chat.conversas.leitura', 'sequencia', -1],
            ['chat.conversas.leitura', 'sequencia', 'invalida'],
            ['chat.conversas.silencio', 'silenciada', 'sim'],
            ['chat.conversas.arquivo', 'arquivada', 2],
        ] as [$rota, $campo, $valor]) {
            $this->patchJson(route($rota, $privada), [$campo => $valor])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campo);

            $this->patchJson(route($rota, $privada), [])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campo);
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function limite_de_estado_e_independente_da_consulta_e_do_envio(): void
    {
        config([
            'chat.limites_pedidos_http.estado_por_minuto' => 2,
            'chat.limites_pedidos_http.leituras_por_minuto' => 1,
            'chat.limites_pedidos_http.escritas_por_minuto' => 1,
        ]);

        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();

        $this->actingAs($autor, 'sessao');
        $this->patchJson(route('chat.conversas.leitura', $geral), ['sequencia' => 0])->assertOk();
        $this->patchJson(route('chat.conversas.silencio', $geral), ['silenciada' => true])->assertOk();
        $this->patchJson(route('chat.conversas.leitura', $geral), ['sequencia' => 0])->assertTooManyRequests();

        $this->getJson(route('chat.conversas.geral'))->assertOk();

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            'conteudo' => 'Mensagem.',
            'chave_submissao' => Str::uuid()->toString(),
        ])->assertCreated();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->patchJson(route('chat.conversas.silencio', $geral), ['silenciada' => true])
            ->assertOk();
    }

    /**
     * @return array<string, array<string, int|bool>>
     */
    private function operacoes(): array
    {
        return [
            'chat.conversas.leitura' => ['sequencia' => 0],
            'chat.conversas.silencio' => ['silenciada' => true],
            'chat.conversas.arquivo' => ['arquivada' => true],
        ];
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }
}
