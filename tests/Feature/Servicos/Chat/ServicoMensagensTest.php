<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use App\Servicos\Chat\ServicoMensagens;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ServicoMensagensTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function envia_mensagens_para_a_geral_com_sequencia_e_atividade(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoMensagens::class);

        $primeiro = $servico->enviar($autor, $geral, "  Olá!\r\nMetalThursday  ", $this->chave());
        $segundo = $servico->enviar($autor, $geral, 'Outra mensagem.', $this->chave());

        self::assertTrue($primeiro['novo']);
        self::assertTrue($segundo['novo']);
        self::assertSame("Olá!\nMetalThursday", $primeiro['mensagem']->conteudo);
        self::assertSame($autor->id, $primeiro['mensagem']->utilizador_id);
        self::assertSame($geral->id, $primeiro['mensagem']->conversa_id);
        self::assertSame(1, $primeiro['mensagem']->sequencia);
        self::assertSame(1, $primeiro['mensagem']->versao);
        self::assertSame(2, $segundo['mensagem']->sequencia);
        self::assertSame(2, $segundo['mensagem']->versao);
        self::assertSame(2, $geral->refresh()->ultima_versao);
        self::assertEquals($segundo['mensagem']->refresh()->created_at, $geral->ultima_atividade_em);
        $this->assertDatabaseCount('mensagens', 2);
        $this->assertDatabaseHas('participantes_conversas', [
            'conversa_id' => $geral->id,
            'utilizador_id' => $autor->id,
            'ultima_sequencia_lida' => 0,
        ]);
    }

    #[Test]
    public function repeticao_da_submissao_nao_cria_mensagem_nem_altera_atividade(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        $original = $servico->enviar($autor, $geral, 'Olá!', $chave);
        $atividade = $geral->refresh()->ultima_atividade_em;

        $this->travel(1)->minutes();
        $repetido = $servico->enviar($autor, $geral, ' Olá! ', strtoupper($chave));

        self::assertFalse($repetido['novo']);
        self::assertSame($original['mensagem']->id, $repetido['mensagem']->id);
        self::assertSame(1, $geral->refresh()->ultima_versao);
        self::assertEquals($atividade, $geral->ultima_atividade_em);
        $this->assertDatabaseCount('mensagens', 1);

        $servico->enviar($autor, $geral, 'Olá!', $this->chave());
        $this->assertDatabaseCount('mensagens', 2);
    }

    #[Test]
    public function chave_repetida_com_outro_conteudo_conversa_ou_resposta_gera_conflito(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();
        $original = $servico->enviar($autor, $geral, 'Mensagem.', $chave)['mensagem'];

        $this->confirmarEstadoHttp(
            Response::HTTP_CONFLICT,
            static fn () => $servico->enviar($autor, $geral, 'Diferente.', $chave),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_CONFLICT,
            static fn () => $servico->enviar($autor, $privada, 'Mensagem.', $chave),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_CONFLICT,
            static fn () => $servico->enviar($autor, $geral, 'Mensagem.', $chave, $original->id),
        );

        $this->assertDatabaseCount('mensagens', 1);
        self::assertSame(0, $privada->refresh()->ultima_versao);
        self::assertSame(1, $geral->refresh()->ultima_versao);
    }

    #[Test]
    public function utilizadores_distintos_podem_utilizar_a_mesma_chave(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        self::assertTrue($servico->enviar($primeiro, $geral, 'Primeiro.', $chave)['novo']);
        self::assertTrue($servico->enviar($segundo, $geral, 'Segundo.', $chave)['novo']);

        $this->assertDatabaseCount('mensagens', 2);
        self::assertSame(2, $geral->refresh()->ultima_versao);
    }

    #[Test]
    public function rejeita_conteudo_e_chave_invalidos_sem_alterar_a_conversa(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        foreach (['', " \t\n", "\u{00A0}\u{2003}", str_repeat('á', 2001), "\xFF", "a\x00b"] as $conteudo) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->enviar($autor, $geral, $conteudo, $chave),
            );
        }

        $this->confirmarEstadoHttp(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            static fn () => $servico->enviar($autor, $geral, 'Mensagem.', 'invalida'),
        );

        $this->assertDatabaseCount('mensagens', 0);
        $this->assertDatabaseCount('participantes_conversas', 0);
        self::assertSame(0, $geral->refresh()->ultima_versao);
        self::assertNull($geral->ultima_atividade_em);

        $limite = str_repeat('á', 2000);
        self::assertSame($limite, $servico->enviar($autor, $geral, $limite, $chave)['mensagem']->conteudo);
    }

    #[Test]
    public function participantes_privados_podem_enviar_mas_terceiros_nao(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoMensagens::class);

        self::assertTrue($servico->enviar($primeiro, $conversa, 'Olá.', $this->chave())['novo']);
        self::assertTrue($servico->enviar($segundo, $conversa, 'Olá!', $this->chave())['novo']);

        foreach ([PapelUtilizador::Utilizador, PapelUtilizador::Administrador, PapelUtilizador::SuperAdministrador] as $papel) {
            $terceiro = Utilizador::factory()->comPapel($papel)->create();
            $chave = $this->chave();

            $this->confirmarEstadoHttp(
                Response::HTTP_NOT_FOUND,
                static fn () => $servico->enviar($terceiro, $conversa, 'Não autorizado.', $chave),
            );
        }

        $this->assertDatabaseCount('mensagens', 2);
    }

    #[Test]
    public function bloqueio_em_qualquer_sentido_impede_envio_e_repeticao_privada(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        $servico->enviar($primeiro, $conversa, 'Original.', $chave);

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $segundo->id,
            'bloqueado_id' => $primeiro->id,
        ]);

        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->enviar($primeiro, $conversa, 'Original.', $chave),
        );
        $outraChave = $this->chave();
        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->enviar($segundo, $conversa, 'Resposta.', $outraChave),
        );

        self::assertSame(1, $conversa->refresh()->ultima_versao);
        self::assertTrue($servico->enviar($primeiro, $this->geral(), 'Geral.', $this->chave())['novo']);
        $this->assertDatabaseCount('mensagens', 2);
    }

    #[Test]
    public function revalida_a_privacidade_dos_dois_membros(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        foreach ([$primeiro, $segundo] as $membro) {
            DB::table('utilizadores')->where('id', $membro->id)->update(['permitir_mensagens_privadas' => false]);

            $this->confirmarEstadoHttp(
                Response::HTTP_FORBIDDEN,
                static fn () => $servico->enviar($primeiro, $conversa, 'Mensagem.', $chave),
            );

            DB::table('utilizadores')->where('id', $membro->id)->update(['permitir_mensagens_privadas' => true]);
        }

        self::assertSame(0, $conversa->refresh()->ultima_versao);
        self::assertTrue($servico->enviar($primeiro, $conversa, 'Mensagem.', $chave)['novo']);
    }

    #[Test]
    public function revalida_a_verificacao_do_autor_e_do_destinatario(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $conversa = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $geral = $this->geral();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        DB::table('utilizadores')->where('id', $segundo->id)->update(['email_verified_at' => null]);

        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->enviar($primeiro, $conversa, 'Mensagem.', $chave),
        );

        DB::table('utilizadores')->where('id', $primeiro->id)->update(['email_verified_at' => null]);

        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->enviar($primeiro, $geral, 'Mensagem.', $chave),
        );

        $this->assertDatabaseCount('mensagens', 0);
    }

    #[Test]
    public function resposta_exige_mensagem_existente_na_mesma_conversa_e_nao_eliminada(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $servico = app(ServicoMensagens::class);
        $referencia = $servico->enviar($autor, $geral, 'Original.', $this->chave())['mensagem'];

        $resposta = $servico->enviar($outro, $geral, 'Resposta.', $this->chave(), $referencia->id)['mensagem'];
        self::assertSame($referencia->id, $resposta->mensagem_resposta_id);

        $chave = $this->chave();
        $this->confirmarEstadoHttp(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            static fn () => $servico->enviar($autor, $privada, 'Resposta.', $chave, $referencia->id),
        );
        foreach ([0, -1, $resposta->id + 100] as $identificador) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->enviar($autor, $geral, 'Resposta.', $chave, $identificador),
            );
        }

        $referencia->conteudo = null;
        $referencia->conteudo_eliminado_em = now();
        $referencia->eliminado_por_id = $autor->id;
        $referencia->versao = 3;
        $referencia->save();
        $geral->ultima_versao = 3;
        $geral->save();

        $this->confirmarEstadoHttp(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            static fn () => $servico->enviar($autor, $geral, 'Resposta.', $chave, $referencia->id),
        );

        $this->assertDatabaseCount('mensagens', 2);
        self::assertSame(3, $geral->refresh()->ultima_versao);
        self::assertSame(0, $privada->refresh()->ultima_versao);
    }

    #[Test]
    public function utiliza_a_versao_da_conversa_e_preserva_o_cursor_de_leitura(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();

        Mensagem::factory()->naConversa($geral, $outro, 4)->create([
            'versao' => 7,
            'editado_em' => now(),
        ]);

        $servico = app(ServicoMensagens::class);
        $mensagem = $servico->enviar($autor, $geral, 'Nova.', $this->chave())['mensagem'];

        self::assertSame(8, $mensagem->sequencia);
        self::assertSame(8, $mensagem->versao);

        $estado = ParticipanteConversa::query()->where('utilizador_id', $autor->id)->firstOrFail();
        self::assertSame(4, $estado->ultima_sequencia_lida);

        $servico->enviar($autor, $geral, 'Outra.', $this->chave());
        self::assertSame(4, $estado->refresh()->ultima_sequencia_lida);
        self::assertSame(9, $geral->refresh()->ultima_versao);
    }

    #[Test]
    public function envio_e_revertido_quando_a_transacao_exterior_falha(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoMensagens::class);
        $chave = $this->chave();

        try {
            DB::transaction(static function () use ($servico, $autor, $geral, $chave): void {
                $servico->enviar($autor, $geral, 'Mensagem.', $chave);

                throw new RuntimeException('Reverter envio.');
            });

            self::fail('A transação devia ter sido revertida.');
        } catch (RuntimeException $erro) {
            self::assertSame('Reverter envio.', $erro->getMessage());
        }

        $this->assertDatabaseCount('mensagens', 0);
        $this->assertDatabaseCount('participantes_conversas', 0);
        self::assertSame(0, $geral->refresh()->ultima_versao);
        self::assertNull($geral->ultima_atividade_em);
        self::assertTrue($servico->enviar($autor, $geral, 'Mensagem.', $chave)['novo']);
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }

    private function chave(): string
    {
        return Str::uuid()->toString();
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
