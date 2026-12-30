<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Policies\PoliticaConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class PoliticaConversaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function regista_a_politica_de_conversas_no_laravel(): void
    {
        self::assertInstanceOf(PoliticaConversa::class, Gate::getPolicyFor(Conversa::class));
    }

    #[Test]
    public function visitante_nao_pode_utilizar_o_chat(): void
    {
        $gate = Gate::forUser(null);
        $utilizador = Utilizador::factory()->create();

        self::assertTrue($gate->denies('viewAny', Conversa::class));
        self::assertTrue($gate->denies('view', $this->geral()));
        self::assertTrue($gate->denies('enviarMensagem', $this->geral()));
        self::assertTrue($gate->denies('iniciarConversaPrivada', [Conversa::class, $utilizador]));
    }

    #[Test]
    public function membros_elegiveis_de_todos_os_papeis_podem_utilizar_a_conversa_geral(): void
    {
        foreach (PapelUtilizador::cases() as $papel) {
            $utilizador = Utilizador::factory()->comPapel($papel)->create();
            $gate = Gate::forUser($utilizador);

            self::assertTrue($gate->allows('viewAny', Conversa::class));
            self::assertTrue($gate->allows('view', $this->geral()));
            self::assertTrue($gate->allows('enviarMensagem', $this->geral()));
        }
    }

    #[Test]
    public function conta_inelegivel_nao_pode_utilizar_o_chat(): void
    {
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        foreach ([$suspenso, $naoVerificado] as $utilizador) {
            $gate = Gate::forUser($utilizador);

            self::assertTrue($gate->denies('viewAny', Conversa::class));
            self::assertTrue($gate->denies('view', $this->geral()));
            self::assertTrue($gate->denies('enviarMensagem', $this->geral()));
            self::assertTrue($gate->denies('iniciarConversaPrivada', [Conversa::class, $responsavel]));
        }
    }

    #[Test]
    public function participantes_autorizados_podem_consultar_e_enviar_mensagens_privadas(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            $gate = Gate::forUser($utilizador);

            self::assertTrue($gate->allows('view', $conversa));
            self::assertTrue($gate->allows('enviarMensagem', $conversa));
        }

        self::assertTrue(Gate::forUser($primeiro)->allows(
            'iniciarConversaPrivada',
            [Conversa::class, $segundo],
        ));
    }

    #[Test]
    public function oculta_conversas_privadas_de_terceiros_sem_excecoes_administrativas(): void
    {
        $conversa = Conversa::factory()->create();

        foreach (PapelUtilizador::cases() as $papel) {
            $utilizador = Utilizador::factory()->comPapel($papel)->create();
            $gate = Gate::forUser($utilizador);

            self::assertTrue($gate->allows('viewAny', Conversa::class));

            foreach (['view', 'enviarMensagem'] as $capacidade) {
                $resposta = $gate->inspect($capacidade, $conversa);

                self::assertTrue($resposta->denied());
                self::assertSame(Response::HTTP_NOT_FOUND, $resposta->status());
            }
        }
    }

    #[Test]
    public function bloqueio_preserva_consulta_mas_proibe_envio_e_inicio_privado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $segundo->id,
        ]);

        foreach ([[$primeiro, $segundo], [$segundo, $primeiro]] as [$autor, $destinatario]) {
            $gate = Gate::forUser($autor);

            self::assertTrue($gate->allows('view', $conversa));
            self::assertTrue($gate->denies('enviarMensagem', $conversa));
            self::assertNull($gate->inspect('enviarMensagem', $conversa)->status());
            self::assertTrue($gate->denies('iniciarConversaPrivada', [Conversa::class, $destinatario]));
        }
    }

    #[Test]
    public function alteracao_da_preferencia_proibe_envio_sem_ocultar_historico(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $gate = Gate::forUser($primeiro);

        self::assertTrue($gate->allows('enviarMensagem', $conversa));

        DB::table('utilizadores')->where('id', $segundo->id)->update([
            'permitir_mensagens_privadas' => false,
        ]);

        self::assertTrue($gate->allows('view', $conversa));
        self::assertTrue($gate->denies('enviarMensagem', $conversa));
        self::assertTrue($gate->denies('iniciarConversaPrivada', [Conversa::class, $segundo]));
    }

    #[Test]
    public function superadministrador_pode_iniciar_conversa_e_receber_resposta(): void
    {
        $membro = Utilizador::factory()->create();
        $superadministrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();

        self::assertTrue(Gate::forUser($membro)->denies(
            'iniciarConversaPrivada',
            [Conversa::class, $superadministrador],
        ));
        self::assertTrue(Gate::forUser($superadministrador)->allows(
            'iniciarConversaPrivada',
            [Conversa::class, $membro],
        ));

        $conversa = Conversa::factory()->privadaEntre($membro, $superadministrador)->create();

        self::assertTrue(Gate::forUser($membro)->allows('enviarMensagem', $conversa));
    }

    #[Test]
    public function permissao_de_listagem_respeita_estado_atual_da_conta(): void
    {
        $utilizador = Utilizador::factory()->create();
        $gate = Gate::forUser($utilizador);

        self::assertTrue($gate->allows('viewAny', Conversa::class));

        DB::table('utilizadores')->where('id', $utilizador->id)->update([
            'email_verified_at' => null,
        ]);

        self::assertTrue($gate->denies('viewAny', Conversa::class));
    }

    #[Test]
    public function capacidades_nao_definidas_nao_sao_autorizadas(): void
    {
        $superadministrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $gate = Gate::forUser($superadministrador);

        self::assertTrue($gate->denies('create', Conversa::class));
        self::assertTrue($gate->denies('update', $this->geral()));
        self::assertTrue($gate->denies('delete', $this->geral()));
        self::assertTrue($gate->denies('forceDelete', $this->geral()));
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }
}
