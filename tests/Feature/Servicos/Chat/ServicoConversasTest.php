<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use App\Servicos\Chat\ServicoConversas;
use App\Servicos\Chat\ServicoParticipantesConversas;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ServicoConversasTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function obtem_a_conversa_geral_predefinida_sem_criar_registos(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);

        $geral = $servico->obterGeral($utilizador);

        self::assertSame(TipoConversa::Coletiva, $geral->tipo);
        self::assertSame('geral', $geral->chave);
        self::assertSame($geral->id, $servico->obterGeral($utilizador)->id);

        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function rejeita_acesso_a_geral_por_utilizador_inelegivel(): void
    {
        $servico = app(ServicoConversas::class);
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->obterGeral($naoVerificado),
        );

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function cria_conversa_privada_canonica_e_reutiliza_em_ambos_os_sentidos(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);

        $conversa = $servico->obterOuCriarPrivada($segundo, $primeiro);

        self::assertSame(TipoConversa::Privada, $conversa->tipo);
        self::assertSame($primeiro->id, $conversa->utilizador_inferior_id);
        self::assertSame($segundo->id, $conversa->utilizador_superior_id);
        self::assertSame("privada:{$primeiro->id}:{$segundo->id}", $conversa->chave);
        self::assertNull($conversa->nome);
        self::assertSame(0, $conversa->ultima_versao);
        self::assertNull($conversa->ultima_atividade_em);

        self::assertSame($conversa->id, $servico->obterOuCriarPrivada($primeiro, $segundo)->id);
        self::assertSame($conversa->id, $servico->obterOuCriarPrivada($segundo, $primeiro)->id);

        $this->assertDatabaseCount('conversas', 2);
        $this->assertDatabaseCount('participantes_conversas', 2);
        $this->assertDatabaseCount('mensagens', 0);

        foreach ([$primeiro, $segundo] as $utilizador) {
            $this->assertDatabaseHas('participantes_conversas', [
                'conversa_id' => $conversa->id,
                'utilizador_id' => $utilizador->id,
                'ultima_sequencia_lida' => 0,
                'silenciada' => false,
                'arquivada_em' => null,
            ]);
        }
    }

    #[Test]
    public function cria_conversas_distintas_para_pares_distintos(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);

        $conversa = $servico->obterOuCriarPrivada($primeiro, $segundo);
        $outra = $servico->obterOuCriarPrivada($primeiro, $terceiro);

        self::assertNotSame($conversa->id, $outra->id);
        $this->assertDatabaseCount('conversas', 3);
    }

    #[Test]
    public function rejeita_conversa_com_o_proprio_ou_membros_nao_persistidos(): void
    {
        $utilizador = Utilizador::factory()->create();
        $naoPersistido = Utilizador::factory()->make();
        $servico = app(ServicoConversas::class);

        $this->confirmarEstadoHttp(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            static fn () => $servico->obterOuCriarPrivada($utilizador, $utilizador),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->obterOuCriarPrivada($utilizador, $naoPersistido),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->obterOuCriarPrivada($naoPersistido, $utilizador),
        );

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function impede_novas_conversas_quando_existe_bloqueio_em_qualquer_sentido(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $segundo->id,
        ]);

        foreach ([[$primeiro, $segundo], [$segundo, $primeiro]] as [$autor, $destinatario]) {
            $this->confirmarEstadoHttp(
                Response::HTTP_FORBIDDEN,
                static fn () => $servico->obterOuCriarPrivada($autor, $destinatario),
            );
        }

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function revalida_a_preferencia_atual_dos_dois_membros_antes_de_criar(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);

        foreach ([$primeiro, $segundo] as $utilizador) {
            DB::table('utilizadores')->where('id', $utilizador->id)->update([
                'permitir_mensagens_privadas' => false,
            ]);

            $this->confirmarEstadoHttp(
                Response::HTTP_FORBIDDEN,
                static fn () => $servico->obterOuCriarPrivada($primeiro, $segundo),
            );

            DB::table('utilizadores')->where('id', $utilizador->id)->update([
                'permitir_mensagens_privadas' => true,
            ]);
        }

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function impede_criacao_quando_qualquer_membro_nao_esta_elegivel(): void
    {
        $ativo = Utilizador::factory()->create();
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();
        $servico = app(ServicoConversas::class);

        foreach ([$suspenso, $naoVerificado] as $inelegivel) {
            $this->confirmarEstadoHttp(
                Response::HTTP_FORBIDDEN,
                static fn () => $servico->obterOuCriarPrivada($ativo, $inelegivel),
            );
            $this->confirmarEstadoHttp(
                Response::HTTP_FORBIDDEN,
                static fn () => $servico->obterOuCriarPrivada($inelegivel, $ativo),
            );
        }

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function conversa_existente_permanece_acessivel_quando_o_envio_e_bloqueado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);
        $conversa = $servico->obterOuCriarPrivada($primeiro, $segundo);

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $segundo->id,
        ]);

        DB::table('utilizadores')->where('id', $segundo->id)->update([
            'permitir_mensagens_privadas' => false,
        ]);

        self::assertSame($conversa->id, $servico->obterOuCriarPrivada($primeiro, $segundo)->id);
        self::assertSame($conversa->id, $servico->obterOuCriarPrivada($segundo, $primeiro)->id);

        $this->assertDatabaseCount('conversas', 2);
        $this->assertDatabaseCount('mensagens', 0);
    }

    #[Test]
    public function autor_que_perde_elegibilidade_nao_pode_obter_conversa_existente(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);
        $conversa = $servico->obterOuCriarPrivada($primeiro, $segundo);

        DB::table('utilizadores')->where('id', $primeiro->id)->update([
            'email_verified_at' => null,
        ]);

        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->obterOuCriarPrivada($primeiro, $segundo),
        );
        self::assertSame($conversa->id, $servico->obterOuCriarPrivada($segundo, $primeiro)->id);
        $this->assertDatabaseCount('conversas', 2);
    }

    #[Test]
    public function superadministrador_pode_iniciar_mas_membro_apenas_obtem_conversa_existente(): void
    {
        $membro = Utilizador::factory()->create();
        $superadministrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $servico = app(ServicoConversas::class);

        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->obterOuCriarPrivada($membro, $superadministrador),
        );

        $conversa = $servico->obterOuCriarPrivada($superadministrador, $membro);

        self::assertSame($conversa->id, $servico->obterOuCriarPrivada($membro, $superadministrador)->id);
        $this->assertDatabaseCount('conversas', 2);
    }

    #[Test]
    public function reutilizacao_da_conversa_preserva_os_estados_individuais(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);
        $participantes = app(ServicoParticipantesConversas::class);

        $conversa = $servico->obterOuCriarPrivada($primeiro, $segundo);

        Mensagem::factory()->naConversa($conversa, $primeiro, 1)->create();

        $participantes->registarLeitura($segundo, $conversa, 1);
        $participantes->definirSilencio($segundo, $conversa, true);
        $estado = $participantes->definirArquivo($segundo, $conversa, true);

        $outro = ParticipanteConversa::query()
            ->where('conversa_id', $conversa->id)
            ->where('utilizador_id', $primeiro->id)
            ->firstOrFail();

        $atributosConversa = $conversa->refresh()->getAttributes();
        $atributosEstado = $estado->getAttributes();
        $atributosOutro = $outro->getAttributes();

        $reutilizada = $servico->obterOuCriarPrivada($segundo, $primeiro);

        self::assertSame($atributosConversa, $reutilizada->getAttributes());
        self::assertSame($atributosEstado, $estado->refresh()->getAttributes());
        self::assertSame($atributosOutro, $outro->refresh()->getAttributes());

        $this->assertDatabaseCount('conversas', 2);
        $this->assertDatabaseCount('participantes_conversas', 2);
    }

    #[Test]
    public function criacao_e_revertida_quando_a_transacao_exterior_falha(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $servico = app(ServicoConversas::class);

        try {
            DB::transaction(function () use ($servico, $primeiro, $segundo): void {
                $servico->obterOuCriarPrivada($primeiro, $segundo);
                $this->assertDatabaseCount('conversas', 2);
                $this->assertDatabaseCount('participantes_conversas', 2);

                throw new RuntimeException('Reverter criação.');
            });

            self::fail('A transação devia ter sido revertida.');
        } catch (RuntimeException $erro) {
            self::assertSame('Reverter criação.', $erro->getMessage());
        }

        self::assertSame(0, Conversa::query()->where('tipo', TipoConversa::Privada)->count());
        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    private function confirmarEstadoHttp(int $estado, Closure $operacao): void
    {
        try {
            $operacao();

            self::fail('A operação devia ter sido rejeitada.');
        } catch (HttpExceptionInterface $erro) {
            self::assertSame($estado, $erro->getStatusCode());
        }
    }
}
