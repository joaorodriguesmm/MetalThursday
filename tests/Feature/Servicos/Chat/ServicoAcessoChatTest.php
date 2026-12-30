<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoAcessoChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoAcessoChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function membros_elegiveis_de_todos_os_papeis_acedem_a_conversa_geral(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $geral = $this->geral();

        foreach (PapelUtilizador::cases() as $papel) {
            $utilizador = Utilizador::factory()->comPapel($papel)->create();

            self::assertTrue($servico->podeConsultarConversa($utilizador, $geral));
            self::assertTrue($servico->podeEnviarMensagem($utilizador, $geral));
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
        $this->assertDatabaseCount('mensagens', 0);
    }

    #[Test]
    public function rejeita_membros_nao_verificados_e_suspensos_na_conversa_geral(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $geral = $this->geral();
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        foreach ([$suspenso, $naoVerificado] as $utilizador) {
            self::assertFalse($servico->podeConsultarConversa($utilizador, $geral));
            self::assertFalse($servico->podeEnviarMensagem($utilizador, $geral));
        }
    }

    #[Test]
    public function participantes_elegiveis_podem_consultar_e_enviar_sem_registo_de_leitura(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            self::assertTrue($servico->podeConsultarConversa($utilizador, $conversa));
            self::assertTrue($servico->podeEnviarMensagem($utilizador, $conversa));
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function terceiros_nao_acedem_a_conversas_privadas_independentemente_do_papel(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $conversa = Conversa::factory()->create();

        foreach (PapelUtilizador::cases() as $papel) {
            $terceiro = Utilizador::factory()->comPapel($papel)->create();

            self::assertFalse($servico->podeConsultarConversa($terceiro, $conversa));
            self::assertFalse($servico->podeEnviarMensagem($terceiro, $conversa));
        }
    }

    #[Test]
    public function bloqueio_em_qualquer_sentido_impede_envio_e_inicio_mas_preserva_historico(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        foreach ([[$primeiro, $segundo], [$segundo, $primeiro]] as [$bloqueador, $bloqueado]) {
            $bloqueio = BloqueioUtilizador::factory()->create([
                'bloqueador_id' => $bloqueador->id,
                'bloqueado_id' => $bloqueado->id,
            ]);

            foreach ([[$primeiro, $segundo], [$segundo, $primeiro]] as [$autor, $destinatario]) {
                self::assertTrue($servico->podeConsultarConversa($autor, $conversa));
                self::assertFalse($servico->podeEnviarMensagem($autor, $conversa));
                self::assertFalse($servico->podeIniciarConversaPrivada($autor, $destinatario));
                self::assertTrue($servico->podeEnviarMensagem($autor, $this->geral()));
            }

            $bloqueio->delete();

            self::assertTrue($servico->podeEnviarMensagem($primeiro, $conversa));
            self::assertTrue($servico->podeEnviarMensagem($segundo, $conversa));
        }
    }

    #[Test]
    public function preferencia_privada_de_qualquer_participante_impede_envio_sem_remover_historico(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            DB::table('utilizadores')->where('id', $utilizador->id)->update([
                'permitir_mensagens_privadas' => false,
            ]);

            foreach ([[$primeiro, $segundo], [$segundo, $primeiro]] as [$autor, $destinatario]) {
                self::assertTrue($servico->podeConsultarConversa($autor, $conversa));
                self::assertFalse($servico->podeEnviarMensagem($autor, $conversa));
                self::assertFalse($servico->podeIniciarConversaPrivada($autor, $destinatario));
                self::assertTrue($servico->podeEnviarMensagem($autor, $this->geral()));
            }

            DB::table('utilizadores')->where('id', $utilizador->id)->update([
                'permitir_mensagens_privadas' => true,
            ]);

            self::assertTrue($servico->podeEnviarMensagem($primeiro, $conversa));
        }
    }

    #[Test]
    public function bloqueio_de_terceiro_nao_afeta_conversa_privada(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $terceiro->id,
        ]);

        self::assertTrue($servico->podeEnviarMensagem($primeiro, $conversa));
        self::assertTrue($servico->podeEnviarMensagem($segundo, $conversa));
        self::assertTrue($servico->podeIniciarConversaPrivada($primeiro, $segundo));
    }

    #[Test]
    public function participante_inelegivel_nao_consulta_e_o_outro_conserva_o_historico(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $ativo = Utilizador::factory()->create();
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        foreach ([$suspenso, $naoVerificado] as $inelegivel) {
            $conversa = Conversa::factory()->privadaEntre($ativo, $inelegivel)->create();

            self::assertTrue($servico->podeConsultarConversa($ativo, $conversa));
            self::assertFalse($servico->podeConsultarConversa($inelegivel, $conversa));
            self::assertFalse($servico->podeEnviarMensagem($ativo, $conversa));
            self::assertFalse($servico->podeEnviarMensagem($inelegivel, $conversa));
            self::assertFalse($servico->podeIniciarConversaPrivada($ativo, $inelegivel));
            self::assertFalse($servico->podeIniciarConversaPrivada($inelegivel, $ativo));
        }
    }

    #[Test]
    public function respeita_o_estado_atual_da_verificacao_do_utilizador(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();

        self::assertTrue($servico->podeConsultarConversa($utilizador, $geral));

        DB::table('utilizadores')->where('id', $utilizador->id)->update([
            'email_verified_at' => null,
        ]);

        self::assertFalse($servico->podeConsultarConversa($utilizador, $geral));
        self::assertFalse($servico->podeEnviarMensagem($utilizador, $geral));
    }

    #[Test]
    public function iniciar_conversa_privada_exige_membros_distintos_e_persistidos(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $naoPersistido = Utilizador::factory()->make();

        self::assertTrue($servico->podeIniciarConversaPrivada($primeiro, $segundo));
        self::assertTrue($servico->podeIniciarConversaPrivada($segundo, $primeiro));
        self::assertFalse($servico->podeIniciarConversaPrivada($primeiro, $primeiro));
        self::assertFalse($servico->podeIniciarConversaPrivada($primeiro, $naoPersistido));
        self::assertFalse($servico->podeIniciarConversaPrivada($naoPersistido, $primeiro));
        self::assertFalse($servico->podeConsultarConversa($naoPersistido, $this->geral()));
        self::assertFalse($servico->podeEnviarMensagem($primeiro, new Conversa));
    }

    #[Test]
    public function superadministrador_pode_iniciar_mas_recebe_respostas_apenas_em_conversa_existente(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $membro = Utilizador::factory()->create();
        $superadministrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();

        self::assertFalse($servico->podeIniciarConversaPrivada($membro, $superadministrador));
        self::assertTrue($servico->podeIniciarConversaPrivada($superadministrador, $membro));

        $conversa = Conversa::factory()->privadaEntre($membro, $superadministrador)->create();

        self::assertTrue($servico->podeConsultarConversa($membro, $conversa));
        self::assertTrue($servico->podeEnviarMensagem($membro, $conversa));
        self::assertTrue($servico->podeEnviarMensagem($superadministrador, $conversa));
    }

    #[Test]
    public function atributos_locais_da_conversa_nao_permitem_contornar_autorizacao(): void
    {
        $servico = app(ServicoAcessoChat::class);
        $conversa = Conversa::factory()->create();
        $terceiro = Utilizador::factory()->create();

        $conversa->utilizador_inferior_id = $terceiro->id;

        self::assertFalse($servico->podeConsultarConversa($terceiro, $conversa));
        self::assertFalse($servico->podeEnviarMensagem($terceiro, $conversa));
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }
}
