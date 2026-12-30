<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorEnvioMensagemTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function visitantes_nao_podem_enviar_mensagens(): void
    {
        $geral = $this->geral();

        $this->postJson(route('chat.mensagens.enviar', $geral), $this->dados())
            ->assertUnauthorized();

        $this->assertDatabaseCount('mensagens', 0);
    }

    #[Test]
    public function utilizadores_nao_verificados_ou_suspensos_nao_podem_enviar(): void
    {
        $geral = $this->geral();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($naoVerificado, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $geral), $this->dados())
            ->assertForbidden();

        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();

        $this->flushSession();
        $this->actingAs($suspenso, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $geral), $this->dados())
            ->assertForbidden();

        $this->assertGuest('sessao');
        $this->assertDatabaseCount('mensagens', 0);
    }

    #[Test]
    public function publica_mensagem_e_devolve_apenas_os_dados_publicos(): void
    {
        $autor = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $geral = $this->geral();
        $outra = Conversa::factory()->privadaEntre($autor, $terceiro)->create();

        $this->actingAs($autor, 'sessao');

        $resposta = $this->postJson(route('chat.mensagens.enviar', $geral), [
            ...$this->dados("  Olá!\r\nMetalThursday  "),
            'utilizador_id' => $terceiro->id,
            'conversa_id' => $outra->id,
            'sequencia' => 999,
            'versao' => 999,
        ])
            ->assertCreated()
            ->assertJsonPath('submissao_repetida', false)
            ->assertJsonPath('mensagem.conversa_id', $geral->id)
            ->assertJsonPath('mensagem.utilizador_id', $autor->id)
            ->assertJsonPath('mensagem.autor.nome', $autor->nome)
            ->assertJsonPath('mensagem.propria', true)
            ->assertJsonPath('mensagem.conteudo', "Olá!\nMetalThursday")
            ->assertJsonPath('mensagem.sequencia', 1)
            ->assertJsonPath('mensagem.versao', 1)
            ->assertJsonPath('mensagem.mensagem_resposta_id', null)
            ->assertJsonMissingPath('mensagem.chave_submissao')
            ->assertJsonMissingPath('mensagem.assinatura_submissao')
            ->assertJsonMissingPath('mensagem.autor.email')
            ->assertJsonMissingPath('mensagem.autor.password');

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        $mensagem = Mensagem::query()->sole();
        self::assertSame($mensagem->id, $resposta->json('mensagem.id'));
        self::assertSame($autor->id, $mensagem->utilizador_id);
        self::assertSame($geral->id, $mensagem->conversa_id);
        self::assertSame(1, $geral->refresh()->ultima_versao);
        self::assertSame(0, $outra->refresh()->ultima_versao);

        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 0]))
            ->assertOk()
            ->assertJsonPath('mensagens.0.id', $mensagem->id)
            ->assertJsonPath('proxima_versao', 1);
    }

    #[Test]
    public function repeticao_idempotente_devolve_o_registo_existente_com_estado_200(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $dados = $this->dados();

        $this->actingAs($autor, 'sessao');

        $primeira = $this->postJson(route('chat.mensagens.enviar', $geral), $dados)
            ->assertCreated();

        $atividade = $geral->refresh()->ultima_atividade_em;
        $this->travel(1)->minutes();

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            ...$dados,
            'conteudo' => ' Mensagem. ',
            'chave_submissao' => strtoupper($dados['chave_submissao']),
        ])
            ->assertOk()
            ->assertJsonPath('submissao_repetida', true)
            ->assertJsonPath('mensagem.id', $primeira->json('mensagem.id'))
            ->assertJsonPath('mensagem.versao', 1);

        $this->assertDatabaseCount('mensagens', 1);
        self::assertSame(1, $geral->refresh()->ultima_versao);
        self::assertEquals($atividade, $geral->ultima_atividade_em);
    }

    #[Test]
    public function reutilizacao_da_chave_com_dados_diferentes_devolve_conflito(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $dados = $this->dados();

        $this->actingAs($autor, 'sessao');

        $this->postJson(route('chat.mensagens.enviar', $geral), $dados)
            ->assertCreated();

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            ...$dados,
            'conteudo' => 'Outra mensagem.',
        ])->assertConflict();

        $this->postJson(route('chat.mensagens.enviar', $privada), $dados)
            ->assertConflict();

        $this->assertDatabaseCount('mensagens', 1);
        self::assertSame(0, $privada->refresh()->ultima_versao);
    }

    #[Test]
    public function valida_texto_chave_e_identificador_da_resposta(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();

        $this->actingAs($autor, 'sessao');

        foreach (['', " \t\n", "\u{00A0}\u{2003}", "a\x01b", str_repeat('á', 2001), ['texto']] as $conteudo) {
            $this->postJson(route('chat.mensagens.enviar', $geral), [
                ...$this->dados(),
                'conteudo' => $conteudo,
            ])->assertUnprocessable()->assertJsonValidationErrors('conteudo');
        }

        $this->postJson(route('chat.mensagens.enviar', $geral), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['conteudo', 'chave_submissao']);

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            ...$this->dados(),
            'chave_submissao' => 'invalida',
        ])->assertUnprocessable()->assertJsonValidationErrors('chave_submissao');

        foreach ([0, -1, 'invalido'] as $identificador) {
            $this->postJson(route('chat.mensagens.enviar', $geral), [
                ...$this->dados(),
                'mensagem_resposta_id' => $identificador,
            ])->assertUnprocessable()->assertJsonValidationErrors('mensagem_resposta_id');
        }

        $this->assertDatabaseCount('mensagens', 0);
        $this->assertDatabaseCount('participantes_conversas', 0);
        self::assertSame(0, $geral->refresh()->ultima_versao);
    }

    #[Test]
    public function limite_de_texto_e_aplicado_apos_a_normalizacao(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $texto = str_repeat('á', 1998);

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $geral), $this->dados($texto."\r\nx"))
            ->assertCreated()
            ->assertJsonPath('mensagem.conteudo', $texto."\nx");

        self::assertSame(2000, mb_strlen(Mensagem::query()->sole()->conteudo ?? '', 'UTF-8'));
    }

    #[Test]
    public function permite_responder_apenas_a_mensagens_validas_da_mesma_conversa(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $original = Mensagem::factory()->naConversa($geral, $outro)->create();
        $eliminada = Mensagem::factory()->naConversa($geral, $outro, 2)->create([
            'versao' => 3,
            'conteudo' => null,
            'conteudo_eliminado_em' => now(),
            'eliminado_por_id' => $outro->id,
        ]);

        $this->actingAs($autor, 'sessao');

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            ...$this->dados(),
            'mensagem_resposta_id' => (string) $original->id,
        ])
            ->assertCreated()
            ->assertJsonPath('mensagem.mensagem_resposta_id', $original->id)
            ->assertJsonPath('mensagem.versao', 4);

        $this->postJson(route('chat.mensagens.enviar', $privada), [
            ...$this->dados(),
            'mensagem_resposta_id' => $original->id,
        ])->assertUnprocessable();

        $this->postJson(route('chat.mensagens.enviar', $geral), [
            ...$this->dados(),
            'mensagem_resposta_id' => $eliminada->id,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('mensagens', 3);
    }

    #[Test]
    public function oculta_uma_conversa_privada_de_terceiros_antes_de_validar_o_pedido(): void
    {
        config(['app.debug' => false]);

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        foreach ([PapelUtilizador::Utilizador, PapelUtilizador::Administrador, PapelUtilizador::SuperAdministrador] as $papel) {
            $terceiro = Utilizador::factory()->comPapel($papel)->create();
            $this->flushSession();
            $this->actingAs($terceiro, 'sessao');

            $negada = $this->postJson(route('chat.mensagens.enviar', $privada), [])
                ->assertNotFound();

            $inexistente = $this->postJson(route('chat.mensagens.enviar', $privada->id + 100), [])
                ->assertNotFound();

            self::assertSame($inexistente->json(), $negada->json());
        }

        $this->postJson(route('chat.mensagens.enviar', '999999999999999999999999'), [])
            ->assertNotFound();

        $this->assertDatabaseCount('mensagens', 0);
    }

    #[Test]
    public function participantes_podem_enviar_ate_ser_alterada_a_privacidade_ou_o_bloqueio(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        $this->actingAs($primeiro, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $privada), $this->dados())
            ->assertCreated();

        DB::table('utilizadores')->where('id', $segundo->id)->update(['permitir_mensagens_privadas' => false]);

        $this->postJson(route('chat.mensagens.enviar', $privada), [])
            ->assertForbidden();

        DB::table('utilizadores')->where('id', $segundo->id)->update(['permitir_mensagens_privadas' => true]);

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $segundo->id,
            'bloqueado_id' => $primeiro->id,
        ]);

        $this->postJson(route('chat.mensagens.enviar', $privada), $this->dados())
            ->assertForbidden();

        $this->getJson(route('chat.mensagens.historico', $privada))
            ->assertOk()
            ->assertJsonCount(1, 'mensagens');

        $this->assertDatabaseCount('mensagens', 1);
    }

    #[Test]
    public function limite_de_escrita_e_independente_da_consulta_e_segmentado_por_membro(): void
    {
        config([
            'chat.limites_pedidos_http.escritas_por_minuto' => 2,
            'chat.limites_pedidos_http.leituras_por_minuto' => 1,
        ]);

        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();

        $this->actingAs($autor, 'sessao');
        $this->postJson(route('chat.mensagens.enviar', $geral), $this->dados())->assertCreated();
        $this->getJson(route('chat.conversas.geral'))->assertOk();
        $this->getJson(route('chat.conversas.geral'))->assertTooManyRequests();
        $this->postJson(route('chat.mensagens.enviar', $geral), $this->dados())->assertCreated();
        $this->postJson(route('chat.mensagens.enviar', $geral), $this->dados())->assertTooManyRequests();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $geral), $this->dados())
            ->assertCreated();

        $this->assertDatabaseCount('mensagens', 3);
    }

    /**
     * @return array{conteudo: string, chave_submissao: string}
     */
    private function dados(string $conteudo = 'Mensagem.'): array
    {
        return [
            'conteudo' => $conteudo,
            'chave_submissao' => Str::uuid()->toString(),
        ];
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }
}
