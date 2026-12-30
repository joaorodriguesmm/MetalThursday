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

final class ControladorListagemConversasTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function visitante_nao_pode_listar_conversas(): void
    {
        $this->getJson(route('chat.conversas.indice'))->assertUnauthorized();
    }

    #[Test]
    public function membros_nao_verificados_ou_suspensos_nao_podem_listar_conversas(): void
    {
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($naoVerificado, 'sessao')
            ->getJson(route('chat.conversas.indice'))
            ->assertForbidden();

        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();

        $this->flushSession();
        $this->actingAs($suspenso, 'sessao')
            ->getJson(route('chat.conversas.indice'))
            ->assertForbidden();

        $this->assertGuest('sessao');
    }

    #[Test]
    public function devolve_a_geral_e_os_estados_sem_criar_participacoes_nem_permitir_cache(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();

        $resposta = $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertExactJson([
                'geral' => [
                    'id' => $geral->id,
                    'tipo' => 'coletiva',
                    'nome' => 'Geral',
                    'interlocutor' => null,
                    'ultima_versao' => 0,
                    'ultima_atividade_em' => null,
                    'ultima_mensagem' => null,
                    'nao_lidas' => 0,
                    'pode_enviar' => true,
                    'estado' => [
                        'conversa_id' => $geral->id,
                        'ultima_sequencia_lida' => 0,
                        'silenciada' => false,
                        'arquivada_em' => null,
                    ],
                ],
                'privadas' => [],
                'arquivadas' => false,
                'proxima_pagina' => null,
            ]);

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function exclui_conversas_de_terceiros_e_nao_expoe_dados_internos(): void
    {
        $autor = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $propria = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $alheia = Conversa::factory()->privadaEntre($outro, $terceiro)->create();

        $mensagem = Mensagem::factory()->naConversa($propria, $outro)->create([
            'conteudo' => 'Mensagem autorizada.',
        ]);
        Mensagem::factory()->naConversa($alheia, $outro)->create([
            'conteudo' => 'Mensagem privada de terceiros.',
        ]);
        ParticipanteConversa::factory()->paraConversa($alheia, $autor)->create();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.conversas.indice', ['utilizador_id' => $outro->id]))
            ->assertOk()
            ->assertJsonCount(1, 'privadas')
            ->assertJsonPath('privadas.0.id', $propria->id)
            ->assertJsonPath('privadas.0.nome', $outro->nome)
            ->assertJsonPath('privadas.0.interlocutor.id', $outro->id)
            ->assertJsonPath('privadas.0.ultima_mensagem.id', $mensagem->id)
            ->assertJsonPath('privadas.0.ultima_mensagem.conteudo', 'Mensagem autorizada.')
            ->assertJsonPath('privadas.0.nao_lidas', 1)
            ->assertJsonMissing(['conteudo' => 'Mensagem privada de terceiros.'])
            ->assertJsonMissingPath('privadas.0.chave')
            ->assertJsonMissingPath('privadas.0.utilizador_inferior_id')
            ->assertJsonMissingPath('privadas.0.utilizador_superior_id')
            ->assertJsonMissingPath('privadas.0.interlocutor.email')
            ->assertJsonMissingPath('privadas.0.interlocutor.permitir_mensagens_privadas')
            ->assertJsonMissingPath('privadas.0.ultima_mensagem.chave_submissao')
            ->assertJsonMissingPath('privadas.0.ultima_mensagem.assinatura_submissao')
            ->assertJsonMissingPath('privadas.0.ultima_mensagem.autor.email')
            ->assertJsonMissingPath('privadas.0.estado.utilizador_id');

        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function pagina_conversas_ativas_e_arquivadas_separadamente(): void
    {
        $autor = Utilizador::factory()->create();
        $membros = Utilizador::factory()->count(3)->create();
        $geral = $this->geral();

        $primeira = Conversa::factory()->privadaEntre($autor, $membros[0])->create();
        $segunda = Conversa::factory()->privadaEntre($autor, $membros[1])->create();
        $arquivada = Conversa::factory()->privadaEntre($autor, $membros[2])->create();

        ParticipanteConversa::factory()->paraConversa($arquivada, $autor)->create([
            'arquivada_em' => now(),
        ]);
        ParticipanteConversa::factory()->paraConversa($primeira, $membros[0])->create([
            'arquivada_em' => now(),
        ]);

        $this->actingAs($autor, 'sessao');

        $this->getJson(route('chat.conversas.indice', ['limite' => 1]))
            ->assertOk()
            ->assertJsonPath('geral.id', $geral->id)
            ->assertJsonCount(1, 'privadas')
            ->assertJsonPath('privadas.0.id', $segunda->id)
            ->assertJsonPath('arquivadas', false)
            ->assertJsonPath('proxima_pagina', 2);

        $this->getJson(route('chat.conversas.indice', ['limite' => 1, 'pagina' => 2]))
            ->assertOk()
            ->assertJsonPath('geral.id', $geral->id)
            ->assertJsonCount(1, 'privadas')
            ->assertJsonPath('privadas.0.id', $primeira->id)
            ->assertJsonPath('proxima_pagina', null);

        $this->getJson(route('chat.conversas.indice', ['arquivadas' => 1]))
            ->assertOk()
            ->assertJsonPath('geral.id', $geral->id)
            ->assertJsonCount(1, 'privadas')
            ->assertJsonPath('privadas.0.id', $arquivada->id)
            ->assertJsonPath('arquivadas', true)
            ->assertJsonPath('proxima_pagina', null);

        $this->assertDatabaseCount('participantes_conversas', 2);
    }

    #[Test]
    public function reflete_as_alteracoes_de_leitura_silenciamento_e_arquivo(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();

        Mensagem::factory()->naConversa($privada, $outro, 1)->create();
        Mensagem::factory()->naConversa($privada, $autor, 2)->create();
        Mensagem::factory()->naConversa($privada, $outro, 4)->create();

        $this->actingAs($autor, 'sessao');

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonPath('privadas.0.nao_lidas', 2)
            ->assertJsonPath('privadas.0.estado.ultima_sequencia_lida', 0);

        $this->patchJson(route('chat.conversas.leitura', $privada), ['sequencia' => 1])->assertOk();
        $this->patchJson(route('chat.conversas.silencio', $privada), ['silenciada' => true])->assertOk();

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonPath('privadas.0.nao_lidas', 1)
            ->assertJsonPath('privadas.0.estado.ultima_sequencia_lida', 1)
            ->assertJsonPath('privadas.0.estado.silenciada', true);

        $this->patchJson(route('chat.conversas.arquivo', $privada), ['arquivada' => true])->assertOk();

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonCount(0, 'privadas');

        $this->getJson(route('chat.conversas.indice', ['arquivadas' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'privadas')
            ->assertJsonPath('privadas.0.nao_lidas', 1)
            ->assertJsonPath('privadas.0.estado.silenciada', true);

        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function bloqueio_e_privacidade_nao_ocultam_a_conversa_mas_impedem_envio(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();

        Mensagem::factory()->naConversa($privada, $outro)->create();
        $this->actingAs($autor, 'sessao');

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonPath('privadas.0.pode_enviar', true);

        DB::table('utilizadores')->where('id', $outro->id)->update(['permitir_mensagens_privadas' => false]);

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonPath('privadas.0.id', $privada->id)
            ->assertJsonPath('privadas.0.pode_enviar', false)
            ->assertJsonPath('privadas.0.nao_lidas', 1)
            ->assertJsonPath('geral.pode_enviar', true);

        DB::table('utilizadores')->where('id', $outro->id)->update(['permitir_mensagens_privadas' => true]);
        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $outro->id,
            'bloqueado_id' => $autor->id,
        ]);

        $this->getJson(route('chat.conversas.indice'))
            ->assertOk()
            ->assertJsonPath('privadas.0.id', $privada->id)
            ->assertJsonPath('privadas.0.pode_enviar', false)
            ->assertJsonPath('privadas.0.nao_lidas', 1);

        $this->postJson(route('chat.mensagens.enviar', $privada), [
            'conteudo' => 'Mensagem.',
            'chave_submissao' => Str::uuid()->toString(),
        ])->assertForbidden();
    }

    #[Test]
    public function valida_os_parametros_da_listagem(): void
    {
        $autor = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');

        foreach ([
            ['pagina', 0],
            ['pagina', 1001],
            ['limite', 0],
            ['limite', 101],
            ['arquivadas', 'sim'],
        ] as [$campo, $valor]) {
            $this->getJson(route('chat.conversas.indice', [$campo => $valor]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campo);
        }
    }

    #[Test]
    public function listagem_partilha_o_limite_das_consultas_independente_do_envio(): void
    {
        config(['chat.limites_pedidos_http.leituras_por_minuto' => 2]);

        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();

        $this->actingAs($autor, 'sessao');

        $this->getJson(route('chat.conversas.indice'))->assertOk();
        $this->getJson(route('chat.mensagens.historico', $geral))->assertOk();
        $this->getJson(route('chat.conversas.indice'))->assertTooManyRequests();

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            'conteudo' => 'Mensagem.',
            'chave_submissao' => Str::uuid()->toString(),
        ])->assertCreated();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->getJson(route('chat.conversas.indice'))
            ->assertOk();
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }
}
