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

final class ControladorConversaPrivadaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function visitante_nao_pode_abrir_conversa_privada(): void
    {
        $outro = Utilizador::factory()->create();

        $this->postJson(route('chat.conversas.privada'), [
            'destinatario_id' => $outro->id,
        ])->assertUnauthorized();

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function contas_inelegiveis_nao_podem_abrir_conversas(): void
    {
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();
        $outro = Utilizador::factory()->create();
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();

        $this->actingAs($naoVerificado, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertForbidden();

        $this->flushSession();
        $this->actingAs($suspenso, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertForbidden();

        $this->assertGuest('sessao');
        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function cria_conversa_e_devolve_apenas_dados_publicos(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();

        $resposta = $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.conversas.privada'), [
                'destinatario_id' => $outro->id,
                'utilizador_id' => $terceiro->id,
                'tipo' => 'coletiva',
            ])
            ->assertCreated();

        $conversa = Conversa::query()->where('tipo', 'privada')->sole();

        $resposta->assertExactJson([
            'conversa' => [
                'id' => $conversa->id,
                'tipo' => 'privada',
                'nome' => $outro->nome,
            ],
        ]);

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        self::assertSame(min($autor->id, $outro->id), $conversa->utilizador_inferior_id);
        self::assertSame(max($autor->id, $outro->id), $conversa->utilizador_superior_id);

        $this->assertDatabaseCount('conversas', 2);
        $this->assertDatabaseCount('participantes_conversas', 2);
        $this->assertDatabaseCount('mensagens', 0);

        foreach ([$autor, $outro] as $membro) {
            $this->assertDatabaseHas('participantes_conversas', [
                'conversa_id' => $conversa->id,
                'utilizador_id' => $membro->id,
                'ultima_sequencia_lida' => 0,
            ]);
        }

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonPath('privadas.0.id', $conversa->id);
    }

    #[Test]
    public function reutiliza_a_mesma_conversa_em_ambos_os_sentidos(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertCreated();

        $conversa = Conversa::query()->where('tipo', 'privada')->sole();

        $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertOk()
            ->assertJsonPath('conversa.id', $conversa->id);

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $autor->id])
            ->assertOk()
            ->assertJsonPath('conversa.id', $conversa->id)
            ->assertJsonPath('conversa.nome', $autor->nome);

        $this->assertDatabaseCount('conversas', 2);
        $this->assertDatabaseCount('participantes_conversas', 2);
    }

    #[Test]
    public function valida_destinatario_e_impede_conversa_com_o_proprio(): void
    {
        $autor = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');

        foreach ([[], ['destinatario_id' => null], ['destinatario_id' => 0],
            ['destinatario_id' => -1], ['destinatario_id' => 'abc'],
            ['destinatario_id' => 1.5], ['destinatario_id' => [$autor->id]],
        ] as $dados) {
            $this->postJson(route('chat.conversas.privada'), $dados)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('destinatario_id');
        }

        $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $autor->id])
            ->assertUnprocessable();

        $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $autor->id + 100])
            ->assertNotFound();

        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function nao_cria_conversas_com_destinatarios_inelegiveis(): void
    {
        $autor = Utilizador::factory()->create();
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($autor, 'sessao');

        foreach ([$super, $suspenso, $naoVerificado] as $outro) {
            $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function impede_criacao_quando_qualquer_membro_desativa_mensagens_privadas(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');

        foreach ([$autor, $outro] as $membro) {
            DB::table('utilizadores')->where('id', $membro->id)->update(['permitir_mensagens_privadas' => false]);

            $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
                ->assertForbidden();

            DB::table('utilizadores')->where('id', $membro->id)->update(['permitir_mensagens_privadas' => true]);
        }

        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function impede_criacao_quando_existe_bloqueio_em_qualquer_sentido(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');

        foreach ([[$autor, $outro], [$outro, $autor]] as [$bloqueador, $bloqueado]) {
            $bloqueio = BloqueioUtilizador::factory()->create([
                'bloqueador_id' => $bloqueador->id,
                'bloqueado_id' => $bloqueado->id,
            ]);

            $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
                ->assertForbidden();

            $bloqueio->delete();
        }

        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function reabre_conversa_bloqueada_sem_alterar_o_estado_individual(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $mensagem = Mensagem::factory()->naConversa($conversa, $outro)->create();

        $estado = ParticipanteConversa::factory()->paraConversa($conversa, $autor)->create([
            'ultima_sequencia_lida' => $mensagem->sequencia,
            'silenciada' => true,
            'arquivada_em' => now(),
        ]);
        $atributos = $estado->refresh()->getRawOriginal();

        DB::table('utilizadores')->where('id', $outro->id)->update(['permitir_mensagens_privadas' => false]);
        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $outro->id,
            'bloqueado_id' => $autor->id,
        ]);

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertOk()
            ->assertJsonPath('conversa.id', $conversa->id);

        $this->getJson(route('chat.mensagens.historico', $conversa))
            ->assertOk()
            ->assertJsonPath('mensagens.0.id', $mensagem->id);

        $this->postJson(route('chat.mensagens.enviar', $conversa), [
            'conteudo' => 'Mensagem.',
            'chave_submissao' => Str::uuid()->toString(),
        ])->assertForbidden();

        self::assertSame($atributos, $estado->refresh()->getRawOriginal());
        $this->assertDatabaseCount('participantes_conversas', 1);
        $this->assertDatabaseCount('mensagens', 1);
    }

    #[Test]
    public function superadministrador_pode_iniciar_e_receber_resposta_em_conversa_existente(): void
    {
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($super, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertCreated();

        $conversa = Conversa::query()->where('tipo', 'privada')->sole();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $super->id])
            ->assertOk()
            ->assertJsonPath('conversa.id', $conversa->id);

        $this->postJson(route('chat.mensagens.enviar', $conversa), [
            'conteudo' => 'Resposta.',
            'chave_submissao' => Str::uuid()->toString(),
        ])->assertCreated();
    }

    #[Test]
    public function abertura_partilha_limite_de_escrita_por_utilizador(): void
    {
        config(['chat.limites_pedidos_http.escritas_por_minuto' => 2]);

        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertCreated();

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            'conteudo' => 'Mensagem.',
            'chave_submissao' => Str::uuid()->toString(),
        ])->assertCreated();

        $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertTooManyRequests();

        $this->getJson(route('chat.conversas.indice'))->assertOk();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->postJson(route('chat.conversas.privada'), ['destinatario_id' => $autor->id])
            ->assertOk();
    }
}
