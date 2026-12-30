<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\DenunciaMensagem;
use App\Models\Chat\Mensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorModeracaoChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function denuncia_preserva_versao_e_nao_concede_acesso_a_conversas_privadas(): void
    {
        $autor = Utilizador::factory()->create();
        $denunciante = Utilizador::factory()->create();
        $moderador = Utilizador::factory()->comPapel(PapelUtilizador::Administrador)->create();
        $privada = Conversa::factory()->privadaEntre($autor, $denunciante)->create();
        $mensagem = Mensagem::factory()->naConversa($privada, $autor)->create(['conteudo' => 'Conteúdo denunciado']);
        Mensagem::factory()->naConversa($privada, $autor, 2)->create(['conteudo' => 'Conteúdo privado não denunciado']);
        $rota = route('chat.mensagens.denunciar', ['conversa' => $privada, 'mensagem' => $mensagem]);
        $dados = ['versao' => 1, 'motivo' => 'ofensivo'];

        $this->actingAs($moderador, 'sessao')->postJson($rota, $dados)->assertNotFound();

        $this->flushSession();
        $this->actingAs($autor, 'sessao')->postJson($rota, $dados)->assertForbidden();

        $this->flushSession();
        $this->actingAs($denunciante, 'sessao')->postJson($rota, ['versao' => 1, 'motivo' => 'outro'])->assertUnprocessable();
        $this->postJson($rota, ['versao' => 2, 'motivo' => 'spam'])->assertConflict();
        $this->postJson($rota, [...$dados, 'conteudo_denunciado' => 'Conteúdo falsificado'])->assertCreated()->assertJsonPath('criada', true);
        $this->postJson($rota, $dados)->assertOk()->assertJsonPath('criada', false);

        $denuncia = DenunciaMensagem::query()->sole();
        $this->assertSame('Conteúdo denunciado', $denuncia->conteudo_denunciado);
        $this->assertSame(1, $denuncia->versao_mensagem);
        $this->assertDatabaseCount('denuncias_mensagens', 1);
        $this->get(route('chat.moderacao.indice'))->assertForbidden();

        $this->flushSession();
        $this->actingAs($moderador, 'sessao')->get(route('chat.moderacao.indice'))
            ->assertOk()
            ->assertSee('Conteúdo denunciado')
            ->assertDontSee('Conteúdo privado não denunciado');

        $this->getJson(route('chat.mensagens.historico', ['conversa' => $privada]))->assertNotFound();
        $this->patch(route('chat.moderacao.decidir', ['denuncia' => $denuncia]), ['estado' => 'aceite'])
            ->assertRedirect(route('chat.moderacao.indice'));

        $this->assertDatabaseHas('mensagens', [
            'id' => $mensagem->id,
            'conteudo' => null,
            'eliminado_por_id' => $moderador->id,
            'sequencia' => 1,
            'versao' => 3,
        ]);
        $this->assertDatabaseHas('denuncias_mensagens', [
            'id' => $denuncia->id,
            'estado' => 'aceite',
            'moderador_id' => $moderador->id,
            'conteudo_denunciado' => 'Conteúdo denunciado',
        ]);
    }

    #[Test]
    public function impede_conflitos_de_interesse_e_preserva_uma_edicao_posterior(): void
    {
        $autor = Utilizador::factory()->comPapel(PapelUtilizador::Administrador)->create();
        $denunciante = Utilizador::factory()->create();
        $moderador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();
        $mensagem = Mensagem::factory()->naConversa($geral, $autor)->create();
        $rotas = ['conversa' => $geral, 'mensagem' => $mensagem];

        $this->actingAs($denunciante, 'sessao')->postJson(route('chat.mensagens.denunciar', $rotas), [
            'versao' => 1, 'motivo' => 'spam',
        ])->assertCreated();
        $denuncia = DenunciaMensagem::query()->sole();
        $rota = route('chat.moderacao.decidir', ['denuncia' => $denuncia]);

        $this->flushSession();
        $this->actingAs($autor, 'sessao')->patch($rota, ['estado' => 'aceite'])->assertNotFound();
        $this->patchJson(route('chat.mensagens.editar', $rotas), ['versao' => 1, 'conteudo' => 'Versão revista'])->assertOk();

        $this->flushSession();
        $this->actingAs($moderador, 'sessao')->patch($rota, ['estado' => 'aceite'])->assertRedirect(route('chat.moderacao.indice'));
        $this->assertDatabaseHas('mensagens', ['id' => $mensagem->id, 'conteudo' => 'Versão revista', 'versao' => 2]);
        $this->assertSame(EstadoDenunciaMensagem::Aceite, $denuncia->refresh()->estado);
        $this->patch($rota, ['estado' => 'rejeitada'])->assertConflict();
    }
}
