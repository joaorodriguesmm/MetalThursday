<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoParticipantesConversas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorIndicadoresChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function mensagens_privadas_geram_um_alerta_sem_conteudo_e_leitura_atualiza_indicadores(): void
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $destinatario)->create();
        $dados = ['conteudo' => 'Conteúdo reservado', 'chave_submissao' => Str::uuid()->toString()];

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $privada), $dados)
            ->assertCreated();

        $this->postJson(route('chat.mensagens.enviar', $privada), $dados)->assertOk();

        $this->getJson(route('chat.indicadores'))->assertExactJson([
            'mensagens_nao_lidas' => 0,
            'notificacoes_nao_lidas' => 0,
        ]);

        $alerta = $destinatario->notificacoesPorLer()->sole();
        self::assertSame('Nova mensagem privada', $alerta->data['titulo']);
        self::assertSame(route('chat.indice', ['conversa' => $privada->id], false), $alerta->data['ligacao']);
        self::assertStringNotContainsString('Conteúdo reservado', json_encode($alerta->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $this->flushSession();
        $this->actingAs($terceiro, 'sessao')
            ->getJson(route('chat.indicadores'))->assertExactJson([
                'mensagens_nao_lidas' => 0,
                'notificacoes_nao_lidas' => 0,
            ]);
        $this->getJson(route('chat.conversas.resumo', $privada))->assertNotFound();

        $this->flushSession();
        $this->actingAs($destinatario, 'sessao')
            ->getJson(route('chat.indicadores'))->assertExactJson([
                'mensagens_nao_lidas' => 1,
                'notificacoes_nao_lidas' => 1,
            ]);

        $this->patchJson(route('chat.conversas.leitura', $privada), ['sequencia' => 1])->assertOk();
        $this->getJson(route('chat.indicadores'))->assertExactJson([
            'mensagens_nao_lidas' => 0,
            'notificacoes_nao_lidas' => 0,
        ]);
    }

    #[Test]
    public function geral_conta_mensagens_mas_so_notifica_mencoes(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create(['nome' => 'Utilizador Teste']);
        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();
        app(ServicoParticipantesConversas::class)->obterOuCriar($membro, $geral);

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $geral), [
                'conteudo' => 'Olá a todos',
                'chave_submissao' => Str::uuid()->toString(),
            ])->assertCreated();

        $texto = '@'.$membro->nome;
        $this->postJson(route('chat.mensagens.enviar', $geral), [
            'conteudo' => $texto,
            'chave_submissao' => Str::uuid()->toString(),
            'mencoes' => [['utilizador_id' => $membro->id, 'inicio' => 0, 'comprimento' => mb_strlen($texto)]],
        ])->assertCreated();

        $this->flushSession();
        $this->actingAs($membro, 'sessao')
            ->getJson(route('chat.indicadores'))->assertExactJson([
                'mensagens_nao_lidas' => 2,
                'notificacoes_nao_lidas' => 1,
            ]);

        self::assertSame('Menção no chat', $membro->notificacoesPorLer()->sole()->data['titulo']);
    }

    #[Test]
    public function silenciar_e_arquivar_preservam_a_contagem_mas_nao_geram_alertas(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $membro)->create();
        $participantes = app(ServicoParticipantesConversas::class);
        $participantes->definirSilencio($membro, $privada, true);
        $participantes->definirArquivo($membro, $privada, true);

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $privada), [
                'conteudo' => 'Mensagem silenciosa',
                'chave_submissao' => Str::uuid()->toString(),
            ])->assertCreated();

        $this->flushSession();
        $this->actingAs($membro, 'sessao')
            ->getJson(route('chat.indicadores'))->assertExactJson([
                'mensagens_nao_lidas' => 1,
                'notificacoes_nao_lidas' => 0,
            ]);
        $this->getJson(route('chat.conversas.resumo', $privada))
            ->assertOk()
            ->assertJsonPath('conversa.id', $privada->id)
            ->assertJsonPath('conversa.nao_lidas', 1)
            ->assertJsonPath('conversa.estado.silenciada', true);
    }
}
