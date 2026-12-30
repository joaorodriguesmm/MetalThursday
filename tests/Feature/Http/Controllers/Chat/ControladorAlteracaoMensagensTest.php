<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorAlteracaoMensagensTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function edita_e_elimina_sem_alterar_sequencia_e_sincroniza_revisoes(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();
        $mensagem = Mensagem::factory()->naConversa($geral, $autor)->create();
        $rotas = ['conversa' => $geral, 'mensagem' => $mensagem];

        $this->actingAs($autor, 'sessao')
            ->patchJson(route('chat.mensagens.editar', $rotas), ['versao' => 1, 'conteudo' => 'Revista'])
            ->assertOk()
            ->assertJsonPath('mensagem.sequencia', 1)
            ->assertJsonPath('mensagem.versao', 2)
            ->assertJsonPath('mensagem.conteudo', 'Revista');

        $this->patchJson(route('chat.mensagens.editar', $rotas), ['versao' => 1, 'conteudo' => 'Desatualizada'])
            ->assertConflict();

        $this->patchJson(route('chat.mensagens.editar', $rotas), ['versao' => 1, 'conteudo' => 'Revista'])
            ->assertOk()
            ->assertJsonPath('mensagem.versao', 2);

        $this->deleteJson(route('chat.mensagens.eliminar', $rotas), ['versao' => 2])
            ->assertOk()
            ->assertJsonPath('mensagem.sequencia', 1)
            ->assertJsonPath('mensagem.versao', 3)
            ->assertJsonPath('mensagem.conteudo', null)
            ->assertJsonPath('mensagem.mencoes', []);

        $this->deleteJson(route('chat.mensagens.eliminar', $rotas), ['versao' => 2])
            ->assertOk()
            ->assertJsonPath('mensagem.versao', 3);

        $this->getJson(route('chat.mensagens.sincronizar', ['conversa' => $geral, 'apos_versao' => 1]))
            ->assertOk()
            ->assertJsonPath('mensagens.0.id', $mensagem->id)
            ->assertJsonPath('mensagens.0.versao', 3);

        $this->assertDatabaseCount('mensagens', 1);
    }

    #[Test]
    public function terceiros_nao_alteram_mensagens_e_bloqueio_so_impede_edicao(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $mensagem = Mensagem::factory()->naConversa($privada, $autor)->create();
        $rotas = ['conversa' => $privada, 'mensagem' => $mensagem];
        $versao = ['versao' => 1];

        $this->actingAs($terceiro, 'sessao')
            ->deleteJson(route('chat.mensagens.eliminar', $rotas), $versao)
            ->assertNotFound();

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->deleteJson(route('chat.mensagens.eliminar', $rotas), $versao)
            ->assertForbidden();

        $this->patchJson(route('chat.bloqueios.definir', $autor), ['bloqueado' => true])->assertOk();

        $this->flushSession();
        $this->actingAs($autor, 'sessao')
            ->patchJson(route('chat.mensagens.editar', $rotas), [...$versao, 'conteudo' => 'Revista'])
            ->assertForbidden();

        $this->deleteJson(route('chat.mensagens.eliminar', $rotas), $versao)
            ->assertOk()
            ->assertJsonPath('mensagem.conteudo', null);
    }
}
