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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorConsultaChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function visitantes_nao_podem_consultar_o_chat(): void
    {
        $geral = $this->geral();

        $this->getJson(route('chat.conversas.geral'))->assertUnauthorized();
        $this->getJson(route('chat.mensagens.historico', $geral))->assertUnauthorized();
        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 0]))->assertUnauthorized();
    }

    #[Test]
    public function membros_nao_verificados_nao_podem_consultar_o_chat(): void
    {
        $utilizador = Utilizador::factory()->naoVerificado()->create();
        $geral = $this->geral();

        $this->actingAs($utilizador, 'sessao');

        $this->getJson(route('chat.conversas.geral'))->assertForbidden();
        $this->getJson(route('chat.mensagens.historico', $geral))->assertForbidden();
        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 0]))->assertForbidden();
    }

    #[Test]
    public function membro_suspenso_nao_consulta_o_chat(): void
    {
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $utilizador = Utilizador::factory()->suspensoPor($super)->create();

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('chat.conversas.geral'))
            ->assertForbidden();

        $this->assertGuest('sessao');
    }

    #[Test]
    public function geral_devolve_apenas_os_dados_publicos_da_conversa(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->getJson(route('chat.conversas.geral'))
            ->assertOk()
            ->assertExactJson([
                'conversa' => [
                    'id' => $geral->id,
                    'tipo' => 'coletiva',
                    'nome' => 'Geral',
                ],
            ]);

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function historico_devolve_mensagens_paginadas_e_dados_publicos_do_autor(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();

        $primeira = Mensagem::factory()->naConversa($geral, $outro, 1)->create();
        $segunda = Mensagem::factory()->naConversa($geral, $utilizador, 2)->create([
            'conteudo' => '<b>Texto literal.</b>',
            'mensagem_resposta_id' => $primeira->id,
        ]);

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->getJson(route('chat.mensagens.historico', ['conversa' => $geral, 'limite' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'mensagens')
            ->assertJsonPath('tem_mais', true)
            ->assertJsonPath('proxima_sequencia', 2)
            ->assertJsonPath('versao_conversa', 2)
            ->assertJsonPath('mensagens.0.id', $segunda->id)
            ->assertJsonPath('mensagens.0.conversa_id', $geral->id)
            ->assertJsonPath('mensagens.0.utilizador_id', $utilizador->id)
            ->assertJsonPath('mensagens.0.autor.id', $utilizador->id)
            ->assertJsonPath('mensagens.0.autor.nome', $utilizador->nome)
            ->assertJsonPath('mensagens.0.autor.url_fotografia', $utilizador->url_fotografia)
            ->assertJsonPath('mensagens.0.propria', true)
            ->assertJsonPath('mensagens.0.conteudo', '<b>Texto literal.</b>')
            ->assertJsonPath('mensagens.0.mensagem_resposta_id', $primeira->id)
            ->assertJsonPath('mensagens.0.sequencia', 2)
            ->assertJsonPath('mensagens.0.versao', 2)
            ->assertJsonMissingPath('mensagens.0.chave_submissao')
            ->assertJsonMissingPath('mensagens.0.assinatura_submissao')
            ->assertJsonMissingPath('mensagens.0.autor.email')
            ->assertJsonMissingPath('mensagens.0.autor.password')
            ->assertJsonMissingPath('mensagens.0.autor.permitir_mensagens_privadas')
            ->assertJsonMissingPath('mensagens.0.autor.fotografia')
            ->assertJsonMissingPath('mensagens.0.eliminado_por_id');

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));

        $this->getJson(route('chat.mensagens.historico', ['conversa' => $geral, 'antes_de' => 2, 'limite' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'mensagens')
            ->assertJsonPath('mensagens.0.id', $primeira->id)
            ->assertJsonPath('mensagens.0.propria', false)
            ->assertJsonPath('tem_mais', false)
            ->assertJsonPath('proxima_sequencia', null);

        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function sincronizacao_devolve_edicoes_e_eliminacoes_em_ordem_de_versao(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();

        $editada = Mensagem::factory()->naConversa($geral, $utilizador, 1)->create([
            'versao' => 5,
            'editado_em' => now(),
            'conteudo' => 'Texto revisto.',
        ]);
        $eliminada = Mensagem::factory()->naConversa($geral, $utilizador, 2)->create([
            'versao' => 6,
            'conteudo' => null,
            'conteudo_eliminado_em' => now(),
            'eliminado_por_id' => $utilizador->id,
        ]);

        $this->actingAs($utilizador, 'sessao');

        $resposta = $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 2, 'limite' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'mensagens')
            ->assertJsonPath('mensagens.0.id', $editada->id)
            ->assertJsonPath('mensagens.0.conteudo', 'Texto revisto.')
            ->assertJsonPath('mensagens.0.versao', 5)
            ->assertJsonPath('proxima_versao', 5)
            ->assertJsonPath('versao_conversa', 6)
            ->assertJsonPath('tem_mais', true);

        self::assertNotNull($resposta->json('mensagens.0.editado_em'));
        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));

        $resposta = $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 5]))
            ->assertOk()
            ->assertJsonCount(1, 'mensagens')
            ->assertJsonPath('mensagens.0.id', $eliminada->id)
            ->assertJsonPath('mensagens.0.conteudo', null)
            ->assertJsonPath('proxima_versao', 6)
            ->assertJsonPath('tem_mais', false)
            ->assertJsonMissingPath('mensagens.0.eliminado_por_id');

        self::assertNotNull($resposta->json('mensagens.0.conteudo_eliminado_em'));

        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 6]))
            ->assertOk()
            ->assertJsonCount(0, 'mensagens')
            ->assertJsonPath('proxima_versao', 6)
            ->assertJsonPath('tem_mais', false);
    }

    #[Test]
    public function terceiros_recebem_a_mesma_resposta_para_conversa_privada_e_inexistente(): void
    {
        config(['app.debug' => false]);

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        Mensagem::factory()->naConversa($privada, $primeiro)->create();

        foreach ([PapelUtilizador::Utilizador, PapelUtilizador::Administrador, PapelUtilizador::SuperAdministrador] as $papel) {
            $terceiro = Utilizador::factory()->comPapel($papel)->create();
            $this->flushSession();
            $this->actingAs($terceiro, 'sessao');

            $inexistente = $this->getJson(route('chat.mensagens.historico', $privada->id + 100))
                ->assertNotFound();

            $negada = $this->getJson(route('chat.mensagens.historico', ['conversa' => $privada, 'limite' => 0]))
                ->assertNotFound();

            self::assertSame($inexistente->json(), $negada->json());

            $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $privada, 'apos_versao' => 0]))
                ->assertNotFound();
        }

        $this->getJson(route('chat.mensagens.historico', '999999999999999999999999'))
            ->assertNotFound();
    }

    #[Test]
    public function participantes_bloqueados_continuam_a_consultar_o_historico_privado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $mensagem = Mensagem::factory()->naConversa($privada, $segundo)->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $segundo->id,
            'bloqueado_id' => $primeiro->id,
        ]);

        $this->actingAs($primeiro, 'sessao')
            ->getJson(route('chat.mensagens.historico', $privada))
            ->assertOk()
            ->assertJsonPath('mensagens.0.id', $mensagem->id);

        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $privada, 'apos_versao' => 0]))
            ->assertOk()
            ->assertJsonPath('mensagens.0.id', $mensagem->id);
    }

    #[Test]
    public function valida_parametros_de_historico_e_sincronizacao(): void
    {
        $utilizador = Utilizador::factory()->create();
        $geral = $this->geral();
        Mensagem::factory()->naConversa($geral, $utilizador, 1)->create();

        $this->actingAs($utilizador, 'sessao');

        foreach (['antes_de' => 0, 'limite' => 101] as $campo => $valor) {
            $this->getJson(route('chat.mensagens.historico', ['conversa' => $geral, $campo => $valor]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campo);
        }

        $this->getJson(route('chat.mensagens.sincronizar', $geral))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('apos_versao');

        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => -1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('apos_versao');

        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 2]))
            ->assertUnprocessable();
    }

    #[Test]
    public function limita_consultas_por_membro_e_partilha_o_limite_entre_rotas(): void
    {
        config(['chat.limites_pedidos_http.leituras_por_minuto' => 2]);

        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();

        $this->actingAs($utilizador, 'sessao');
        $this->getJson(route('chat.conversas.geral'))->assertOk();
        $this->getJson(route('chat.mensagens.historico', $geral))->assertOk();
        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 0]))->assertTooManyRequests();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->getJson(route('chat.conversas.geral'))
            ->assertOk();
    }

    #[Test]
    public function carrega_autores_em_conjunto_sem_consultas_por_mensagem(): void
    {
        $leitor = Utilizador::factory()->create();
        $autores = Utilizador::factory()->count(5)->create();
        $geral = $this->geral();

        foreach (range(1, 20) as $sequencia) {
            Mensagem::factory()->naConversa($geral, $autores[($sequencia - 1) % 5], $sequencia)->create();
        }

        $this->actingAs($leitor, 'sessao');
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->getJson(route('chat.mensagens.historico', $geral))
                ->assertOk()
                ->assertJsonCount(20, 'mensagens');

            $consultasAutores = array_filter(
                DB::getQueryLog(),
                static fn (array $consulta): bool => str_contains($consulta['query'], '`utilizadores`')
                    && str_contains($consulta['query'], '`nome`')
                    && str_contains($consulta['query'], '`fotografia`'),
            );

            self::assertCount(1, $consultasAutores);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }
}
