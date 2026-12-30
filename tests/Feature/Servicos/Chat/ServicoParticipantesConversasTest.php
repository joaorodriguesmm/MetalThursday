<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use App\Servicos\Chat\ServicoParticipantesConversas;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ServicoParticipantesConversasTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function inicializa_estado_individual_da_geral_sem_duplicar(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoParticipantesConversas::class);

        $estado = $servico->obterOuCriar($utilizador, $geral);

        self::assertSame($utilizador->id, $estado->utilizador_id);
        self::assertSame($geral->id, $estado->conversa_id);
        self::assertSame(0, $estado->ultima_sequencia_lida);
        self::assertFalse($estado->silenciada);
        self::assertNull($estado->arquivada_em);
        self::assertSame($estado->id, $servico->obterOuCriar($utilizador, $geral)->id);

        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function primeira_entrada_na_geral_utiliza_ultima_sequencia_e_nao_versao(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();
        $geral = $this->geral();

        Mensagem::factory()->naConversa($geral, $autor, 4)->create([
            'versao' => 7,
            'editado_em' => now(),
        ]);

        $servico = app(ServicoParticipantesConversas::class);
        $estado = $servico->obterOuCriar($membro, $geral);

        self::assertSame(7, $geral->refresh()->ultima_versao);
        self::assertSame(4, $estado->ultima_sequencia_lida);

        Mensagem::factory()->naConversa($geral, $autor, 8)->create();

        self::assertSame(4, $servico->obterOuCriar($membro, $geral)->ultima_sequencia_lida);
    }

    #[Test]
    public function recuperacao_de_estado_privado_comeca_na_sequencia_zero(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        Mensagem::factory()->naConversa($conversa, $primeiro, 1)->create();

        $servico = app(ServicoParticipantesConversas::class);

        self::assertSame(0, $servico->obterOuCriar($segundo, $conversa)->ultima_sequencia_lida);
        self::assertSame(0, $servico->obterOuCriar($primeiro, $conversa)->ultima_sequencia_lida);
        $this->assertDatabaseCount('participantes_conversas', 2);
    }

    #[Test]
    public function estado_de_participacao_nao_concede_acesso_a_terceiros(): void
    {
        $conversa = Conversa::factory()->create();
        $terceiro = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $estado = ParticipanteConversa::factory()->paraConversa($conversa, $terceiro)->create();
        $servico = app(ServicoParticipantesConversas::class);

        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->obterOuCriar($terceiro, $conversa),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->definirSilencio($terceiro, $conversa, true),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->registarLeitura($terceiro, $conversa, 0),
        );

        self::assertFalse($estado->refresh()->silenciada);
    }

    #[Test]
    public function revalida_eligibilidade_mesmo_quando_ja_existe_estado(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoParticipantesConversas::class);
        $estado = $servico->obterOuCriar($utilizador, $geral);

        DB::table('utilizadores')->where('id', $utilizador->id)->update([
            'email_verified_at' => null,
        ]);

        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->definirSilencio($utilizador, $geral, true),
        );

        self::assertFalse($estado->refresh()->silenciada);
    }

    #[Test]
    public function leitura_avanca_sem_recuar_e_sem_alterar_o_outro_participante(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoParticipantesConversas::class);

        Mensagem::factory()->naConversa($conversa, $primeiro, 1)->create();
        Mensagem::factory()->naConversa($conversa, $primeiro, 3)->create();

        $outro = $servico->obterOuCriar($primeiro, $conversa);

        $estado = $servico->registarLeitura($segundo, $conversa, 3);
        self::assertSame(3, $estado->ultima_sequencia_lida);

        self::assertSame(3, $servico->registarLeitura($segundo, $conversa, 1)->ultima_sequencia_lida);
        self::assertSame(3, $servico->registarLeitura($segundo, $conversa, 3)->ultima_sequencia_lida);
        self::assertSame(0, $outro->refresh()->ultima_sequencia_lida);
    }

    #[Test]
    public function rejeita_sequencia_negativa_inexistente_ou_de_outra_conversa(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoParticipantesConversas::class);

        Mensagem::factory()->naConversa($conversa, $primeiro, 3)->create();
        Mensagem::factory()->naConversa($this->geral(), $primeiro, 7)->create();

        foreach ([-1, 2, 7, 100] as $sequencia) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->registarLeitura($segundo, $conversa, $sequencia),
            );
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function silenciar_e_repor_silencio_preserva_leitura_e_estado_do_outro_membro(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoParticipantesConversas::class);

        Mensagem::factory()->naConversa($conversa, $primeiro, 3)->create();
        $servico->registarLeitura($segundo, $conversa, 3);

        $outro = $servico->obterOuCriar($primeiro, $conversa);
        $estado = $servico->definirSilencio($segundo, $conversa, true);

        self::assertTrue($estado->silenciada);
        self::assertSame(3, $estado->ultima_sequencia_lida);
        self::assertFalse($outro->refresh()->silenciada);

        $this->travel(1)->minutes();
        $repetido = $servico->definirSilencio($segundo, $conversa, true);
        self::assertEquals($estado->updated_at, $repetido->updated_at);

        self::assertFalse($servico->definirSilencio($segundo, $conversa, false)->silenciada);
    }

    #[Test]
    public function arquivo_privado_e_individual_e_idempotente(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoParticipantesConversas::class);

        $outro = $servico->obterOuCriar($primeiro, $conversa);
        $servico->definirSilencio($segundo, $conversa, true);

        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00:00'));
        $estado = $servico->definirArquivo($segundo, $conversa, true);

        self::assertTrue($estado->estaArquivada());
        self::assertTrue($estado->silenciada);
        self::assertFalse($outro->refresh()->estaArquivada());

        $this->travel(1)->minutes();

        self::assertEquals(
            $estado->arquivada_em,
            $servico->definirArquivo($segundo, $conversa, true)->arquivada_em,
        );
        self::assertFalse($servico->definirArquivo($segundo, $conversa, false)->estaArquivada());
    }

    #[Test]
    public function geral_pode_ser_silenciada_mas_nao_arquivada(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoParticipantesConversas::class);

        $estado = $servico->definirSilencio($utilizador, $geral, true);

        $this->confirmarEstadoHttp(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            static fn () => $servico->definirArquivo($utilizador, $geral, true),
        );

        self::assertTrue($estado->refresh()->silenciada);
        self::assertNull($estado->arquivada_em);
    }

    #[Test]
    public function bloqueio_privado_nao_impede_gestao_do_proprio_estado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $segundo->id,
        ]);

        $servico = app(ServicoParticipantesConversas::class);

        self::assertTrue($servico->definirSilencio($segundo, $conversa, true)->silenciada);
        self::assertTrue($servico->definirArquivo($segundo, $conversa, true)->estaArquivada());
    }

    #[Test]
    public function alteracao_de_estado_e_revertida_quando_a_transacao_exterior_falha(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoParticipantesConversas::class);

        try {
            DB::transaction(function () use ($servico, $utilizador, $geral): void {
                $servico->definirSilencio($utilizador, $geral, true);

                throw new RuntimeException('Reverter estado.');
            });

            self::fail('A transação devia ter sido revertida.');
        } catch (RuntimeException $erro) {
            self::assertSame('Reverter estado.', $erro->getMessage());
        }

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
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
